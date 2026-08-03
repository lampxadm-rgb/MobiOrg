<?php
declare(strict_types=1);

namespace App\Service;

use App\Core\Database;

class EventSquadService
{
    private \PDO $db;
    private ?StarCommsService $starComms = null;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    /**
     * Lazy-load the Star Comms service (only instantiated when needed).
     */
    private function starComms(): StarCommsService
    {
        return $this->starComms ??= new StarCommsService();
    }

    public function getSquadsForEvent(int $eventId): array
    {
        $stmt = $this->db->prepare("SELECT * FROM discord_event_squads WHERE event_id = ? ORDER BY id ASC");
        $stmt->execute([$eventId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    public function getSquadMembers(array $squads): array
    {
        $squadMembers = [];
        if ($squads) {
            $squadIds = array_column($squads, 'id');
            $placeholders = str_repeat('?,', count($squadIds) - 1) . '?';
            $stmtM = $this->db->prepare("
                SELECT m.*, u.username, u.discord_nick, u.display_name, u.discord_name 
                FROM discord_event_squad_members m
                JOIN users u ON m.user_id = u.id
                WHERE m.squad_id IN ($placeholders)
            ");
            $stmtM->execute($squadIds);
            foreach ($stmtM->fetchAll(\PDO::FETCH_ASSOC) as $m) {
                $squadMembers[$m['squad_id']][] = $m;
            }
        }
        return $squadMembers;
    }

    public function getUnassignedParticipantsForEvent(int $eventId, array $squadMembers): array
    {
        $assignedUserIds = [];
        foreach ($squadMembers as $members) {
            foreach ($members as $m) {
                $assignedUserIds[] = $m['user_id'];
            }
        }

        $stmtU = $this->db->prepare("
            SELECT s.user_id, u.username, u.discord_nick, u.display_name, u.discord_name, u.discord_roles 
            FROM discord_event_signups s
            JOIN users u ON s.user_id = u.id
            WHERE s.event_id = ? AND s.status IN (?, ?)
        ");
        $stmtU->execute([$eventId, \App\Enum\EventSubscriptionStatus::ACCEPTED->value, \App\Enum\EventSubscriptionStatus::MAYBE->value]);
        
        $unassignedTmp = [];
        foreach ($stmtU->fetchAll(\PDO::FETCH_ASSOC) as $p) {
            if (!in_array($p['user_id'], $assignedUserIds)) {
                $unassignedTmp[] = $p;
            }
        }

        return $unassignedTmp;
    }

    public function createSquad(int $eventId, string $name, ?string $archiveUid = null): bool
    {
        if (!$name) return false;

        // Only reference the starcomms_archive_uid column when Star Comms is
        // active for this org. The column is added by the
        // add_starcomms_archive_uid migration, which may not be applied on
        // vhosts where Star Comms is disabled. Building the INSERT column
        // list dynamically avoids an "Undefined column" error in that case.
        // When Star Comms is enabled the column is populated later, during
        // publish, via generateStarCommsNets()/restoreNet() — it is not
        // required at squad-creation time, but we accept it from the form
        // (archived-net reuse) when the feature is active.
        if ($archiveUid !== null && $archiveUid === '') {
            $archiveUid = null;
        }

        if ($this->starComms()->isNetGenerationActive()) {
            $stmt = $this->db->prepare("INSERT INTO discord_event_squads (event_id, name, starcomms_archive_uid) VALUES (?, ?, ?)");
            return $stmt->execute([$eventId, $name, $archiveUid]);
        }

        $stmt = $this->db->prepare("INSERT INTO discord_event_squads (event_id, name) VALUES (?, ?)");
        return $stmt->execute([$eventId, $name]);
    }

    /**
     * List archived Star Comms nets available for reuse, excluding names
     * already used by squads in this event (to avoid duplicates).
     *
     * Returns [{uid, name}] or [] if Star Comms is disabled / API fails.
     *
     * @param int $eventId  Current event (to exclude already-used names).
     * @return array<int,array{uid: string, name: string}>
     */
    public function getArchivedNetsForReuse(int $eventId): array
    {
        $sc = $this->starComms();
        if (!$sc->isNetGenerationActive()) {
            return [];
        }

        $archived = $sc->listArchivedNets();
        if ($archived === null || empty($archived)) {
            return [];
        }

        // Exclude names already used by existing squads in this event.
        $stmt = $this->db->prepare("SELECT name FROM discord_event_squads WHERE event_id = ?");
        $stmt->execute([$eventId]);
        $usedNames = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        $usedLower = array_map('mb_strtolower', $usedNames);

        $result = [];
        foreach ($archived as $net) {
            if (!in_array(mb_strtolower($net['name']), $usedLower, true)) {
                $result[] = $net;
            }
        }
        return $result;
    }

    public function deleteSquad(int $eventId, int $squadId): bool
    {
        // Star Comms: archive the net (if any) before deleting the squad.
        $this->archiveSquadNet($squadId);

        $stmt = $this->db->prepare("DELETE FROM discord_event_squads WHERE id = ? AND event_id = ?");
        return $stmt->execute([$squadId, $eventId]);
    }

    public function addMember(int $eventId, int $squadId, int $userId): bool
    {
        $stmtStatus = $this->db->prepare("SELECT status FROM discord_event_signups WHERE event_id = ? AND user_id = ?");
        $stmtStatus->execute([$eventId, $userId]);
        $signup = $stmtStatus->fetch(\PDO::FETCH_ASSOC);

        if ($signup && in_array($signup['status'], [\App\Enum\EventSubscriptionStatus::ACCEPTED->value, \App\Enum\EventSubscriptionStatus::MAYBE->value])) {
            $stmt = $this->db->prepare("INSERT INTO discord_event_squad_members (squad_id, user_id) VALUES (?, ?) ON CONFLICT (squad_id, user_id) DO NOTHING");
            $ok = $stmt->execute([$squadId, $userId]);

            // Star Comms: assign the new member to the squad's net if it exists.
            if ($ok && $this->starComms()->isNetGenerationActive()) {
                $this->syncMemberToNet($squadId, $userId, 'assign');
            }
            return $ok;
        }
        return false;
    }

    public function removeMember(int $squadId, int $userId): bool
    {
        // Star Comms: unassign the member from the squad's net before removing.
        if ($this->starComms()->isNetGenerationActive()) {
            $this->syncMemberToNet($squadId, $userId, 'unassign');
        }

        $stmt = $this->db->prepare("DELETE FROM discord_event_squad_members WHERE squad_id = ? AND user_id = ?");
        return $stmt->execute([$squadId, $userId]);
    }

    public function updateMember(int $eventId, int $squadId, int $userId, ?int $setId, int $isLeader): bool
    {
        $stmtStatus = $this->db->prepare("SELECT status FROM discord_event_signups WHERE event_id = ? AND user_id = ?");
        $stmtStatus->execute([$eventId, $userId]);
        $signup = $stmtStatus->fetch(\PDO::FETCH_ASSOC);

        if ($signup && in_array($signup['status'], [\App\Enum\EventSubscriptionStatus::ACCEPTED->value, \App\Enum\EventSubscriptionStatus::MAYBE->value])) {
            // Enforce at-most-one leader per squad: when promoting a member
            // to leader, demote every other member of the same squad first.
            // This guarantees a single leader invariant regardless of the
            // UI state or concurrent requests.
            if ($isLeader) {
                $stmtClear = $this->db->prepare(
                    "UPDATE discord_event_squad_members SET is_leader = 0 WHERE squad_id = ? AND user_id <> ? AND is_leader = 1"
                );
                $stmtClear->execute([$squadId, $userId]);
            }

            $stmt = $this->db->prepare("UPDATE discord_event_squad_members SET set_id = ?, is_leader = ? WHERE squad_id = ? AND user_id = ?");
            return $stmt->execute([$setId, $isLeader, $squadId, $userId]);
        }
        return false;
    }

    // ── Star Comms integration ──────────────────────────────────────────
    //
    // The Star Comms integration creates one "net" (voice channel) per
    // squad and assigns squad members to it.  Nets are created when the
    // event is published (see ``generateStarCommsNets()``) and archived
    // when the event ends (see ``archiveEndedEventNets()`` in the archive
    // cron).  Member add/remove keep the assignments in sync.

    /**
     * Get the Discord snowflakes for the members of a squad.
     *
     * @param int $squadId
     * @return array<int,string>  Discord IDs (non-empty strings only).
     */
    public function getSquadMemberDiscordIds(int $squadId): array
    {
        // discord_id is a bigint column, so we check IS NOT NULL only.
        // (Comparing bigint <> '' causes a PostgreSQL cast error.)
        $stmt = $this->db->prepare("
            SELECT u.discord_id
            FROM discord_event_squad_members m
            JOIN users u ON m.user_id = u.id
            WHERE m.squad_id = ? AND u.discord_id IS NOT NULL
        ");
        $stmt->execute([$squadId]);
        return array_values(array_filter(
            array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN)),
            fn($id) => $id !== '' && $id !== '0'
        ));
    }

    /**
     * Create Star Comms nets for every squad of an event that does not yet
     * have a net, and assign all current members.  Called when the event is
     * published (hook in EventService::updatePublishedSquadsData).
     *
     * @param int $eventId
     * @return array  Per-squad result: [{squad_id, name, net_uid, ok, error?}].
     */
    public function generateStarCommsNets(int $eventId): array
    {
        $sc = $this->starComms();

        // ── Org-to-Org Relay ──────────────────────────────────────
        //
        // Every participating org (sender OR recipient) with a collab_share_id
        // pushes its own squad structure to the portal so the host can create
        // relay nets. This must run EVEN IF this org has no Star Comms Premium
        // (a non-Premium sender still needs to push its squad structure so the
        // Premium host can create relay nets for it). Only the Star Comms host
        // additionally syncs relay nets (requires Premium).
        // Auto-revoke (Level 3): if this org IS the host but Premium is no
        // longer active, archive relay nets + release host on the portal.
        $stmt = $this->db->prepare(
            'SELECT collab_share_id, is_shared_copy FROM discord_events WHERE id = ?'
        );
        $stmt->execute([$eventId]);
        $eventRow = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($eventRow && !empty($eventRow['collab_share_id'])) {
            $shareId = (int)$eventRow['collab_share_id'];

            // Every participant pushes its own squad structure (no Premium needed)
            $this->pushSquadStructureToPortal($eventId, $shareId);

            // Only the host syncs relay nets (or auto-releases if Premium lost)
            if ($this->isStarCommsHost($eventId)) {
                if ($sc->isNetGenerationActive()) {
                    $this->syncRelayNets($eventId, $shareId);
                } else {
                    // Level 3 auto-revoke: host lost Premium — archive + release
                    try {
                        $this->archiveAllRelayNets($eventId);
                    } catch (\Throwable $e) {
                        error_log('[StarComms Relay] auto-revoke archiveAllRelayNets failed: ' . $e->getMessage());
                    }
                    try {
                        (new EventCollabService())->releaseStarCommsHost($shareId);
                    } catch (\Throwable $e) {
                        error_log('[StarComms Relay] auto-revoke releaseStarCommsHost failed: ' . $e->getMessage());
                    }
                }
            }
        }

        // ── Local nets (requires Premium) ────────────────────────
        //
        // Create/manage this org's own Star Comms nets for its squads + leader
        // net. This only runs if the org has Premium; a non-Premium org skips
        // local net creation but still participates in the relay above (push
        // only, or host sync if it's the host with Premium).
        if (!$sc->isNetGenerationActive()) {
            return [];
        }

        $squads = $this->getSquadsForEvent($eventId);
        $results = [];
        foreach ($squads as $squad) {
            $squadId = (int)$squad['id'];
            $name    = $squad['name'];
            $netUid  = $squad['starcomms_net_uid'] ?? null;

            $entry = [
                'squad_id' => $squadId,
                'name'     => $name,
                'net_uid'  => $netUid,
                'ok'       => false,
            ];

            // Create or restore the net if it doesn't exist yet.
            if (!$netUid) {
                $archiveUid = $squad['starcomms_archive_uid'] ?? null;

                if ($archiveUid) {
                    // Restore a previously-archived net (preserves PTT/config).
                    $restore = $sc->restoreNet($archiveUid);
                    if ($restore['netUid'] !== null) {
                        $netUid = $restore['netUid'];
                        // Restore succeeded — persist net UID, clear archive UID (consumed).
                        $stmt = $this->db->prepare(
                            "UPDATE discord_event_squads SET starcomms_net_uid = ?, starcomms_archive_uid = NULL WHERE id = ?"
                        );
                        $stmt->execute([$netUid, $squadId]);
                        $entry['net_uid'] = $netUid;
                        $entry['restored'] = true;
                    } elseif ($restore['pending']) {
                        // Central-approved restore pending — keep archive UID, skip for now.
                        // The "Aggiorna" (needs_sync) button stays active; retry on next publish.
                        $entry['error'] = 'restore pending central approval';
                        $entry['pending'] = true;
                        $results[] = $entry;
                        continue;
                    } else {
                        $entry['error'] = 'restoreNet failed';
                        $results[] = $entry;
                        continue;
                    }
                } else {
                    // No archive UID — create a brand-new net.
                    $netUid = $sc->createNet($name);
                    if ($netUid === null) {
                        $entry['error'] = 'createNet failed';
                        $results[] = $entry;
                        continue;
                    }
                    $stmt = $this->db->prepare("UPDATE discord_event_squads SET starcomms_net_uid = ? WHERE id = ?");
                    $stmt->execute([$netUid, $squadId]);
                    $entry['net_uid'] = $netUid;
                }
            }

            // Assign all current members.
            $discordIds = $this->getSquadMemberDiscordIds($squadId);
            if (!empty($discordIds)) {
                $sc->bulkAssignments($netUid, $discordIds, 'assign');
            }
            $entry['ok'] = true;
            $results[] = $entry;
        }

        // ── Leader net ────────────────────────────────────────────
        //
        // A permanent, reused net that contains all squad leaders (is_leader=1)
        // from all squads in this event. Created once, never archived — members
        // are updated (assign new / unassign stale) on every publish.
        $this->syncLeaderNet($eventId);

        return $results;
    }

    /**
     * Ensure the permanent "Squad Leaders" net exists (create if missing)
     * and sync all current squad leaders (is_leader=1) across all squads of
     * the event.  Stale leaders (no longer a leader in any squad) are
     * unassigned via roster diff.
     *
     * @param int $eventId
     */
    public function syncLeaderNet(int $eventId): void
    {
        $sc = $this->starComms();
        if (!$sc->isNetGenerationActive()) {
            return;
        }

        $leaderNetUid = $this->ensureLeaderNet();
        if ($leaderNetUid === null) {
            return;
        }

        // Collect all current leader Discord IDs across all squads in this event.
        $newLeaderIds = $this->getSquadLeadersDiscordIds($eventId);

        // Assign new leaders.
        if (!empty($newLeaderIds)) {
            $sc->bulkAssignments($leaderNetUid, $newLeaderIds, 'assign');
        }

        // Unassign stale leaders (in the net but no longer a leader).
        $currentRoster = $sc->getNetRoster($leaderNetUid);
        if (!empty($currentRoster)) {
            $stale = array_diff($currentRoster, $newLeaderIds);
            if (!empty($stale)) {
                $sc->bulkAssignments($leaderNetUid, array_values($stale), 'unassign');
            }
        }
    }

    /**
     * Ensure the permanent leader net exists. Reads the stored UID from
     * system_settings; if empty, creates the net and persists the UID.
     *
     * @return string|null  The leader net UID, or null on failure.
     */
    public function ensureLeaderNet(): ?string
    {
        $sc = $this->starComms();
        if (!$sc->isNetGenerationActive()) {
            return null;
        }

        $uid = $sc->getLeaderNetUid();
        if ($uid !== '') {
            return $uid;
        }

        // Create the leader net for the first time.
        $name = $sc->getLeaderNetName();
        $uid = $sc->createNet($name);
        if ($uid !== null) {
            $sc->setLeaderNetUid($uid);
        }
        return $uid;
    }

    /**
     * Get the Discord snowflakes of all squad leaders (is_leader=1) across
     * all squads of an event.
     *
     * @param int $eventId
     * @return array<int,string>
     */
    public function getSquadLeadersDiscordIds(int $eventId): array
    {
        $stmt = $this->db->prepare("
            SELECT u.discord_id
            FROM discord_event_squad_members m
            JOIN discord_event_squads s ON m.squad_id = s.id
            JOIN users u ON m.user_id = u.id
            WHERE s.event_id = ? AND m.is_leader = 1 AND u.discord_id IS NOT NULL
        ");
        $stmt->execute([$eventId]);
        return array_values(array_filter(
            array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN)),
            fn($id) => $id !== '' && $id !== '0'
        ));
    }

    /**
     * Archive a single squad's Star Comms net (unassign members + remove
     * the net).  Safe to call when Star Comms is disabled or the squad has
     * no net — it's a no-op in those cases.
     *
     * @param int $squadId
     */
    public function archiveSquadNet(int $squadId): void
    {
        $stmt = $this->db->prepare("SELECT starcomms_net_uid FROM discord_event_squads WHERE id = ?");
        $stmt->execute([$squadId]);
        $netUid = $stmt->fetchColumn();
        if (!$netUid) {
            return;
        }

        $sc = $this->starComms();
        if ($sc->isNetGenerationActive()) {
            // Best-effort unassign + archive.
            $discordIds = $this->getSquadMemberDiscordIds($squadId);
            if (!empty($discordIds)) {
                $sc->bulkAssignments((string)$netUid, $discordIds, 'unassign');
            }
            $sc->archiveNet((string)$netUid);
        }

        // Clear the net UID regardless (so the row is clean even if the API
        // call failed — the net will be recreated on next publish if needed).
        $stmt = $this->db->prepare("UPDATE discord_event_squads SET starcomms_net_uid = NULL WHERE id = ?");
        $stmt->execute([$squadId]);
    }

    /**
     * Archive Star Comms nets for ended events.  Called by the
     * ``cron/starcomms_archive_nets.php`` job.  A net is archived when:
     *   (a) the roster for that net is empty, OR
     *   (b) ``NOW() > end_time + safety_delay`` (configurable, default 2h)
     * whichever comes first.  Finalization (attendance check) is NOT
     * affected — it still runs at end_time.
     *
     * @return array  Summary: [{event_id, squad_id, net_uid, reason}].
     */
    public function archiveEndedEventNets(): array
    {
        $sc = $this->starComms();
        if (!$sc->isNetGenerationActive()) {
            return [];
        }

        $safetyDelay = $sc->getNetSafetyDelayHours();

        // Select squads with active nets belonging to ended events.
        $stmt = $this->db->prepare("
            SELECT s.id AS squad_id, s.name, s.starcomms_net_uid, e.id AS event_id, e.end_time
            FROM discord_event_squads s
            JOIN discord_events e ON s.event_id = e.id
            WHERE s.starcomms_net_uid IS NOT NULL
              AND e.end_time < NOW()
        ");
        $stmt->execute();
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $archived = [];
        $leaderNetUid = $sc->getLeaderNetUid();
        foreach ($rows as $row) {
            $netUid  = (string)$row['starcomms_net_uid'];

            // Never archive the permanent leader net (it's reused across events).
            if ($leaderNetUid !== '' && $netUid === $leaderNetUid) {
                continue;
            }

            $endTime = strtotime($row['end_time']);
            $safetyDeadline = $endTime + (int)($safetyDelay * 3600);

            $reason = null;
            $roster = $sc->getNetRoster($netUid);
            if (empty($roster)) {
                $reason = 'empty';
            } elseif (time() >= $safetyDeadline) {
                $reason = 'safety_delay';
            }

            if ($reason !== null) {
                $sc->archiveNet($netUid);
                $stmt = $this->db->prepare("UPDATE discord_event_squads SET starcomms_net_uid = NULL WHERE id = ?");
                $stmt->execute([(int)$row['squad_id']]);
                $archived[] = [
                    'event_id' => (int)$row['event_id'],
                    'squad_id' => (int)$row['squad_id'],
                    'net_uid'  => $netUid,
                    'reason'   => $reason,
                ];
            }
        }

        // Also archive relay nets for ended events (partner squad nets + partner leader nets).
        // These are NOT permanent (unlike the host's own leader net) and should be archived
        // when the event ends.
        $stmtRelay = $this->db->prepare("
            SELECT rn.id, rn.partner_org_id, rn.partner_squad_name, rn.starcomms_net_uid, e.end_time
            FROM collab_relay_nets rn
            JOIN discord_events e ON rn.event_id = e.id
            WHERE rn.starcomms_net_uid IS NOT NULL
              AND e.end_time < NOW()
        ");
        $stmtRelay->execute();
        foreach ($stmtRelay->fetchAll(\PDO::FETCH_ASSOC) as $relayRow) {
            $relayNetUid = (string)$relayRow['starcomms_net_uid'];

            // Skip if it's the permanent leader net (shouldn't be, but safety check)
            if ($leaderNetUid !== '' && $relayNetUid === $leaderNetUid) {
                continue;
            }

            $endTime = strtotime($relayRow['end_time']);
            $safetyDeadline = $endTime + (int)($safetyDelay * 3600);

            $reason = null;
            $roster = $sc->getNetRoster($relayNetUid);
            if (empty($roster)) {
                $reason = 'empty';
            } elseif (time() >= $safetyDeadline) {
                $reason = 'safety_delay';
            }

            if ($reason !== null) {
                $sc->archiveNet($relayNetUid);
                $stmt = $this->db->prepare("DELETE FROM collab_relay_nets WHERE id = ?");
                $stmt->execute([(int)$relayRow['id']]);
                $archived[] = [
                    'event_id' => 0,
                    'partner_org_id' => (int)$relayRow['partner_org_id'],
                    'partner_squad_name' => $relayRow['partner_squad_name'],
                    'net_uid'  => $relayNetUid,
                    'reason'   => $reason,
                ];
            }
        }

        return $archived;
    }

    /**
     * Sync a single member's assignment to the squad's net.
     *
     * @param int    $squadId
     * @param int    $userId
     * @param string $action  ``assign`` or ``unassign``.
     */
    private function syncMemberToNet(int $squadId, int $userId, string $action): void
    {
        $stmt = $this->db->prepare("SELECT starcomms_net_uid FROM discord_event_squads WHERE id = ?");
        $stmt->execute([$squadId]);
        $netUid = $stmt->fetchColumn();
        if (!$netUid) {
            return;
        }

        $stmtUser = $this->db->prepare("SELECT discord_id FROM users WHERE id = ?");
        $stmtUser->execute([$userId]);
        $discordId = $stmtUser->fetchColumn();
        if ($discordId === false || $discordId === null) {
            return;
        }

        $this->starComms()->bulkAssignments((string)$netUid, [(string)$discordId], $action);
    }

    // ── Supporting Star Comms features ──────────────────────────────
    //
    // These methods wire the generic StarCommsService API operations to the
    // event/squad domain.  They are ready for future UI integration but do
    // not yet have dedicated admin/controller endpoints.

    /**
     * Temporarily assign a user (e.g. an observer) to a squad's Star Comms
     * net with an automatic expiry.  The user is auto-unassigned by Star
     * Comms after the TTL expires.
     *
     * @param int $squadId   Squad with an active net.
     * @param int $userId    User to assign temporarily.
     * @param int $expiresMinutes  TTL in minutes.
     * @return bool
     */
    public function addTemporaryObserver(int $squadId, int $userId, int $expiresMinutes): bool
    {
        $sc = $this->starComms();
        if (!$sc->isNetGenerationActive()) {
            return false;
        }

        $stmt = $this->db->prepare("SELECT starcomms_net_uid FROM discord_event_squads WHERE id = ?");
        $stmt->execute([$squadId]);
        $netUid = $stmt->fetchColumn();
        if (!$netUid) {
            return false;
        }

        $stmtUser = $this->db->prepare("SELECT discord_id FROM users WHERE id = ?");
        $stmtUser->execute([$userId]);
        $discordId = $stmtUser->fetchColumn();
        if ($discordId === false || $discordId === null) {
            return false;
        }

        return $sc->temporaryAssignment((string)$discordId, (string)$netUid, $expiresMinutes);
    }

    /**
     * Save the current event's squad structure (nets + assignments) as a
     * Star Comms preset.  Useful for recurring event layouts that can be
     * applied in one click on future events.
     *
     * @param int    $eventId
     * @param string $presetName  Name to save the preset under.
     * @return bool
     */
    public function saveEventAsPreset(int $eventId, string $presetName): bool
    {
        $sc = $this->starComms();
        if (!$sc->isNetGenerationActive()) {
            return false;
        }

        $squads = $this->getSquadsForEvent($eventId);
        $nets = [];
        $assignments = [];
        foreach ($squads as $squad) {
            $netUid = $squad['starcomms_net_uid'] ?? null;
            if (!$netUid) {
                continue;
            }
            $nets[] = ['name' => $squad['name'], 'netUid' => $netUid];
            $discordIds = $this->getSquadMemberDiscordIds((int)$squad['id']);
            foreach ($discordIds as $id) {
                $assignments[] = ['userId' => $id, 'netUid' => $netUid, 'action' => 'assign'];
            }
        }

        if (empty($nets)) {
            return false;
        }
        return $sc->savePreset($presetName, $nets, $assignments);
    }

    /**
     * Apply a previously saved Star Comms preset to the current event.
     * This recreates the nets and assignments from the preset snapshot.
     *
     * @param string $presetName
     * @return bool
     */
    public function applyPresetToEvent(string $presetName): bool
    {
        $sc = $this->starComms();
        if (!$sc->isNetGenerationActive()) {
            return false;
        }
        return $sc->applyPreset($presetName);
    }

    /**
     * Sync Discord role-to-net rules to Star Comms.  Maps UNIT_ROLE and
     * CAPTAIN role IDs to their corresponding squad nets so users are
     * auto-assigned based on their Discord roles.
     *
     * @param array $roleToNetMap  [{roleIds: [string], netUid: string, action: 'assign'}]
     * @return bool
     */
    public function syncRoleRules(array $roleToNetMap): bool
    {
        $sc = $this->starComms();
        if (!$sc->isNetGenerationActive()) {
            return false;
        }
        return $sc->setRules($roleToNetMap);
    }

    // -------------------------------------------------------------------------
    // Org-to-Org Relay (Star Comms shared event voice comms)
    // -------------------------------------------------------------------------

    /** Sentinel value for partner leader net tracking in collab_relay_nets. */
    private const RELAY_LEADER_SENTINEL = '__leaders__';

    /**
     * Build the per-squad structure for Star Comms relay (pushed to portal).
     *
     * @return array [{squad_name, members: [discord_ids], leader_discord_id}]
     */
    public function buildSquadStructureForRelay(int $eventId): array
    {
        $squads = $this->getSquadsForEvent($eventId);
        $members = $this->getSquadMembers($squads);

        $out = [];
        foreach ($squads as $squad) {
            $squadId = (int)$squad['id'];
            $squadMembers = $members[$squadId] ?? [];

            $discordIds = [];
            $leaderDiscordId = null;

            foreach ($squadMembers as $m) {
                if (!empty($m['discord_id'])) {
                    $discordIds[] = strval($m['discord_id']);
                    if ((int)($m['is_leader'] ?? 0) === 1) {
                        $leaderDiscordId = strval($m['discord_id']);
                    }
                }
            }

            $out[] = [
                'squad_name'        => $squad['name'],
                'members'           => $discordIds,
                'leader_discord_id' => $leaderDiscordId,
            ];
        }
        return $out;
    }

    /**
     * Push this org's squad structure to the portal for Star Comms relay.
     * Called on publish/re-sync when this org is a partner (not host).
     */
    public function pushSquadStructureToPortal(int $eventId, int $shareId): void
    {
        try {
            $squads = $this->buildSquadStructureForRelay($eventId);
            $eventCollab = new EventCollabService();
            $eventCollab->pushStarCommsMembers($shareId, $squads);
        } catch (\Throwable $e) {
            error_log("[StarComms Relay] pushSquadStructureToPortal failed: " . $e->getMessage());
        }
    }

    /**
     * Sync relay nets for all partner orgs (host-side operation).
     *
     * For each partner org's squad: create a net if it doesn't exist,
     * sync membership via diff. For each partner org: create/manage a
     * leader net containing all that org's squad leaders.
     *
     * Called after generateStarCommsNets() when this org is the Star Comms host.
     */
    public function syncRelayNets(int $eventId, int $shareId): void
    {
        $sc = $this->starComms();
        if (!$sc->isNetGenerationActive()) {
            return;
        }

        try {
            $eventCollab = new EventCollabService();
            $response = $eventCollab->getStarCommsMembers($shareId);
            $partnerOrgs = $response['members'] ?? [];
        } catch (\Throwable $e) {
            error_log("[StarComms Relay] getStarCommsMembers failed: " . $e->getMessage());
            return;
        }

        // Load existing relay net tracking rows (including launcher columns)
        $stmt = $this->db->prepare(
            'SELECT partner_org_id, partner_squad_name, starcomms_net_uid,
                    uri_link_id, launcher_url, direct_uri
             FROM collab_relay_nets WHERE event_id = ?'
        );
        $stmt->execute([$eventId]);
        $existingRows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $existing = [];
        $existingLaunchers = []; // key => [uri_link_id, launcher_url, direct_uri]
        foreach ($existingRows as $row) {
            $key = (int)$row['partner_org_id'] . ':' . $row['partner_squad_name'];
            $existing[$key] = $row['starcomms_net_uid'];
            $existingLaunchers[$key] = [
                'uri_link_id'  => $row['uri_link_id'] ?? null,
                'launcher_url' => $row['launcher_url'] ?? null,
                'direct_uri'   => $row['direct_uri'] ?? null,
            ];
        }

        // Build set of desired keys from portal data
        $desiredKeys = [];
        foreach ($partnerOrgs as $partner) {
            $partnerOrgId = (int)$partner['org']['id'];
            $partnerName = $partner['org']['name'] ?? 'Unknown';
            $partnerSlug = $partner['org']['slug'] ?? 'org-' . $partnerOrgId;
            $squads = $partner['squads'] ?? [];

            // Per-squad nets
            foreach ($squads as $squad) {
                $squadName = $squad['squad_name'] ?? 'Unknown';
                $members = $squad['members'] ?? [];
                $key = $partnerOrgId . ':' . $squadName;
                $desiredKeys[$key] = true;

                $netUid = $existing[$key] ?? null;

                if ($netUid === null) {
                    // New partner squad → create net + mint launcher link
                    $netName = "[{$partnerSlug}] {$squadName}";
                    $netUid = $sc->createNet($netName);
                    $launcher = null;
                    if ($netUid !== null) {
                        // Mint a launcher URL so partner members can reach this shard
                        $launcher = $sc->createRelayLauncherLink($netName);
                    }
                    if ($netUid !== null) {
                        $stmt = $this->db->prepare(
                            'INSERT INTO collab_relay_nets
                                (event_id, partner_org_id, partner_squad_name, starcomms_net_uid, uri_link_id, launcher_url, direct_uri)
                             VALUES (?, ?, ?, ?, ?, ?, ?)
                             ON CONFLICT (event_id, partner_org_id, partner_squad_name) DO UPDATE SET
                                starcomms_net_uid = EXCLUDED.starcomms_net_uid,
                                uri_link_id = EXCLUDED.uri_link_id,
                                launcher_url = EXCLUDED.launcher_url,
                                direct_uri = EXCLUDED.direct_uri'
                        );
                        $stmt->execute([
                            $eventId, $partnerOrgId, $squadName, $netUid,
                            $launcher['link_id'] ?? null,
                            $launcher['launcher_url'] ?? null,
                            $launcher['direct_uri'] ?? null,
                        ]);
                        if ($launcher !== null) {
                            $existingLaunchers[$key] = $launcher;
                        }
                    }
                }

                if ($netUid !== null) {
                    // Sync membership via diff
                    $currentAssigned = $sc->getNetAssignments($netUid);
                    $sc->syncExternalMembers($netUid, $currentAssigned, $members);
                }
            }

            // Partner leader net
            $leaderIds = [];
            foreach ($squads as $squad) {
                if (!empty($squad['leader_discord_id'])) {
                    $leaderIds[] = $squad['leader_discord_id'];
                }
            }

            $leaderKey = $partnerOrgId . ':' . self::RELAY_LEADER_SENTINEL;
            $leaderNetUid = $existing[$leaderKey] ?? null;

            if (!empty($leaderIds)) {
                $desiredKeys[$leaderKey] = true;

                if ($leaderNetUid === null) {
                    // Create partner leader net + mint launcher link
                    $leaderNetName = "[{$partnerSlug}] " . $sc->getLeaderNetName();
                    $leaderNetUid = $sc->createNet($leaderNetName);
                    $leaderLauncher = null;
                    if ($leaderNetUid !== null) {
                        $leaderLauncher = $sc->createRelayLauncherLink($leaderNetName);
                    }
                    if ($leaderNetUid !== null) {
                        $stmt = $this->db->prepare(
                            'INSERT INTO collab_relay_nets
                                (event_id, partner_org_id, partner_squad_name, starcomms_net_uid, uri_link_id, launcher_url, direct_uri)
                             VALUES (?, ?, ?, ?, ?, ?, ?)
                             ON CONFLICT (event_id, partner_org_id, partner_squad_name) DO UPDATE SET
                                starcomms_net_uid = EXCLUDED.starcomms_net_uid,
                                uri_link_id = EXCLUDED.uri_link_id,
                                launcher_url = EXCLUDED.launcher_url,
                                direct_uri = EXCLUDED.direct_uri'
                        );
                        $stmt->execute([
                            $eventId, $partnerOrgId, self::RELAY_LEADER_SENTINEL, $leaderNetUid,
                            $leaderLauncher['link_id'] ?? null,
                            $leaderLauncher['launcher_url'] ?? null,
                            $leaderLauncher['direct_uri'] ?? null,
                        ]);
                        if ($leaderLauncher !== null) {
                            $existingLaunchers[$leaderKey] = $leaderLauncher;
                        }
                    }
                }

                if ($leaderNetUid !== null) {
                    $currentAssigned = $sc->getNetAssignments($leaderNetUid);
                    $sc->syncExternalMembers($leaderNetUid, $currentAssigned, $leaderIds);
                }
            }
        }

        // Archive nets for removed squads/orgs (in existing but not in desired)
        foreach ($existing as $key => $netUid) {
            if (!isset($desiredKeys[$key]) && $netUid !== null) {
                $sc->archiveNet($netUid);
                // Revoke the launcher link if one was minted
                $launcher = $existingLaunchers[$key] ?? [];
                if (!empty($launcher['uri_link_id'])) {
                    $sc->revokeUriLink($launcher['uri_link_id']);
                }
                [$partnerOrgId, $squadName] = explode(':', $key, 2);
                $stmt = $this->db->prepare(
                    'DELETE FROM collab_relay_nets
                     WHERE event_id = ? AND partner_org_id = ? AND partner_squad_name = ?'
                );
                $stmt->execute([$eventId, (int)$partnerOrgId, $squadName]);
                unset($existingLaunchers[$key]);
            }
        }

        // Push launcher URLs to the portal so partner orgs can fetch them.
        // Group by partner org id → array of {squad_name, launcher_url, net_name}.
        $launchersByOrg = [];
        $netNameCache = [];
        // Rebuild net names from portal data for the launcher push
        foreach ($partnerOrgs as $partner) {
            $pOrgId = (int)$partner['org']['id'];
            $pSlug  = $partner['org']['slug'] ?? 'org-' . $pOrgId;
            foreach ($partner['squads'] ?? [] as $squad) {
                $sName = $squad['squad_name'] ?? 'Unknown';
                $key = $pOrgId . ':' . $sName;
                $launcher = $existingLaunchers[$key] ?? [];
                if (!empty($launcher['launcher_url'])) {
                    $launchersByOrg[$pOrgId][] = [
                        'squad_name'   => $sName,
                        'launcher_url' => $launcher['launcher_url'],
                        'direct_uri'   => $launcher['direct_uri'] ?? null,
                        'net_name'     => "[{$pSlug}] {$sName}",
                    ];
                }
            }
            // Leader net launcher
            $leaderKey = $pOrgId . ':' . self::RELAY_LEADER_SENTINEL;
            $leaderLauncher = $existingLaunchers[$leaderKey] ?? [];
            if (!empty($leaderLauncher['launcher_url'])) {
                $launchersByOrg[$pOrgId][] = [
                    'squad_name'   => self::RELAY_LEADER_SENTINEL,
                    'launcher_url' => $leaderLauncher['launcher_url'],
                    'direct_uri'   => $leaderLauncher['direct_uri'] ?? null,
                    'net_name'     => "[{$pSlug}] " . $sc->getLeaderNetName(),
                ];
            }
        }
        foreach ($launchersByOrg as $pOrgId => $urls) {
            try {
                $eventCollab->pushStarCommsLaunchers($shareId, $pOrgId, $urls);
            } catch (\Throwable $e) {
                error_log("[StarComms Relay] pushStarCommsLaunchers failed for org {$pOrgId}: " . $e->getMessage());
            }
        }
    }

    /**
     * Archive all relay nets for an event (before event deletion).
     */
    public function archiveAllRelayNets(int $eventId): void
    {
        $sc = $this->starComms();
        if (!$sc->isNetGenerationActive()) {
            return;
        }

        $stmt = $this->db->prepare(
            'SELECT partner_org_id, partner_squad_name, starcomms_net_uid,
                    uri_link_id
             FROM collab_relay_nets WHERE event_id = ?'
        );
        $stmt->execute([$eventId]);
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $netUid = $row['starcomms_net_uid'];
            if ($netUid !== null && $netUid !== '') {
                $sc->archiveNet($netUid);
            }
            // Revoke the launcher link if one was minted
            $linkId = $row['uri_link_id'] ?? null;
            if ($linkId !== null && $linkId !== '') {
                $sc->revokeUriLink($linkId);
            }
        }

        // Delete all tracking rows (ON DELETE CASCADE also handles this via event FK,
        // but we clean up explicitly in case the event isn't deleted yet)
        $stmt = $this->db->prepare('DELETE FROM collab_relay_nets WHERE event_id = ?');
        $stmt->execute([$eventId]);
    }

    /**
     * Check if this org is the Star Comms host for a shared event.
     * Uses a direct share lookup by id (works for both sender/outgoing and
     * recipient/incoming shares) rather than only listing outgoing shares.
     */
    public function isStarCommsHost(int $eventId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT collab_share_id FROM discord_events WHERE id = ?'
        );
        $stmt->execute([$eventId]);
        $shareId = $stmt->fetchColumn();
        if (!$shareId) {
            return false;
        }

        try {
            $eventCollab = new EventCollabService();
            $orgId = $eventCollab->getOrgIdForHost();
            if ($orgId === null) {
                return false;
            }

            // Direct lookup by share id — works for both outgoing (sender)
            // and incoming (recipient) shares. event_data contains the host.
            $detail = $eventCollab->getEventShareDetail((int)$shareId);
            $share = $detail['share'] ?? null;
            if ($share === null) {
                return false;
            }
            $eventData = $share['event_data'] ?? [];
            $hostOrgId = $eventData['starcomms_host_org_id'] ?? null;
            return $hostOrgId !== null && (int)$hostOrgId === $orgId;
        } catch (\Throwable $e) {
            error_log("[StarComms Relay] isStarCommsHost failed: " . $e->getMessage());
        }
        return false;
    }
}
