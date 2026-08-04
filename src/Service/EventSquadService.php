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
                SELECT m.*, u.username, u.discord_nick, u.display_name, u.discord_name, u.discord_id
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
     * Generate a short tag from the event title for per-event net isolation.
     *
     * Algorithm: take the first 2 chars of the first word + "-" + first 5 chars
     * of the second word (if any). Single word: up to 10 chars. Uppercase,
     * alphanumeric + hyphen only. If the tag collides with another active
     * event's tag, a numeric suffix is appended (e.g. "OP-STOR2").
     *
     * @param int $eventId
     * @return string|null  The tag, or null if the event has no title.
     */
    public function generateEventTag(int $eventId): ?string
    {
        $stmt = $this->db->prepare("SELECT name FROM discord_events WHERE id = ?");
        $stmt->execute([$eventId]);
        $title = (string)$stmt->fetchColumn();
        if ($title === '') {
            return null;
        }

        // Build the base tag from the title.
        $words = preg_split('/\s+/', trim($title)) ?: [];
        $words = array_filter($words, fn($w) => $w !== '');
        if (empty($words)) {
            return null;
        }

        $first = $this->sanitizeTagPart($words[0], 2);
        if (count($words) > 1) {
            $second = $this->sanitizeTagPart($words[1], 5);
            $base = $first . '-' . $second;
        } else {
            $base = $this->sanitizeTagPart($words[0], 10);
        }
        if ($base === '') {
            $base = 'EV' . $eventId;
        }

        // Ensure uniqueness among active events (end_time + safety_delay > NOW).
        $sc = $this->starComms();
        $safetyDelay = $sc->isNetGenerationActive() ? $sc->getNetSafetyDelayHours() : 2;
        $stmtCheck = $this->db->prepare("
            SELECT starcomms_event_tag FROM discord_events
            WHERE starcomms_event_tag IS NOT NULL
              AND (end_time + INTERVAL '1 hour' * ?) > NOW()
              AND id <> ?
        ");
        $stmtCheck->execute([$safetyDelay, $eventId]);
        $used = array_flip(array_filter(array_map('strval', $stmtCheck->fetchAll(\PDO::FETCH_COLUMN))));

        $tag = $base;
        $suffix = 2;
        while (isset($used[$tag])) {
            $tag = $base . $suffix;
            $suffix++;
            // Safety: if the base + suffix exceeds 10 chars, truncate base.
            if (strlen($tag) > 10) {
                $tag = substr($base, 0, 10 - strlen((string)$suffix)) . $suffix;
            }
        }

        return strtoupper(substr($tag, 0, 10));
    }

    /**
     * Sanitize a word fragment for use in a tag: uppercase, strip non-alphanumeric.
     */
    private function sanitizeTagPart(string $word, int $maxLen): string
    {
        $clean = preg_replace('/[^A-Za-z0-9]/', '', $word) ?? '';
        return strtoupper(substr($clean, 0, $maxLen));
    }

    /**
     * Check if another simultaneously-active event has a squad with the same
     * name that uses the base net name (starcomms_event_tag IS NULL).
     *
     * @param int    $eventId
     * @param string $squadName
     * @return bool
     */
    public function hasNetNameConflict(int $eventId, string $squadName): bool
    {
        $sc = $this->starComms();
        $safetyDelay = $sc->isNetGenerationActive() ? $sc->getNetSafetyDelayHours() : 2;
        $stmt = $this->db->prepare("
            SELECT 1
            FROM discord_event_squads s
            JOIN discord_events e ON s.event_id = e.id
            WHERE s.name = ?
              AND s.starcomms_net_uid IS NOT NULL
              AND e.id <> ?
              AND e.starcomms_event_tag IS NULL
              AND (e.end_time + INTERVAL '1 hour' * ?) > NOW()
            LIMIT 1
        ");
        $stmt->execute([$squadName, $eventId, $safetyDelay]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Check if another simultaneously-active event has squad leaders that would
     * conflict on the permanent leader net.
     *
     * @param int $eventId
     * @return bool
     */
    public function hasLeaderNetConflict(int $eventId): bool
    {
        $sc = $this->starComms();
        $safetyDelay = $sc->isNetGenerationActive() ? $sc->getNetSafetyDelayHours() : 2;
        $stmt = $this->db->prepare("
            SELECT 1
            FROM discord_event_squad_members m
            JOIN discord_event_squads s ON m.squad_id = s.id
            JOIN discord_events e ON s.event_id = e.id
            WHERE m.is_leader = 1
              AND e.id <> ?
              AND e.starcomms_leader_net_uid IS NULL
              AND (e.end_time + INTERVAL '1 hour' * ?) > NOW()
            LIMIT 1
        ");
        $stmt->execute([$eventId, $safetyDelay]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Persist the event tag and/or per-event leader net UID on the event row.
     */
    private function updateEventStarCommsMeta(int $eventId, ?string $tag, ?string $leaderNetUid): void
    {
        $stmt = $this->db->prepare(
            "UPDATE discord_events SET starcomms_event_tag = ?, starcomms_leader_net_uid = ? WHERE id = ?"
        );
        $stmt->execute([$tag, $leaderNetUid, $eventId]);
    }

    /**
     * Get the persisted event tag (from discord_events.starcomms_event_tag).
     * Returns null if no tag is set (event uses base net names).
     */
    private function getEventTag(int $eventId): ?string
    {
        $stmt = $this->db->prepare("SELECT starcomms_event_tag FROM discord_events WHERE id = ?");
        $stmt->execute([$eventId]);
        $tag = $stmt->fetchColumn();
        return ($tag !== false && $tag !== null && $tag !== '') ? (string)$tag : null;
    }

    /**
     * Get the persisted per-event leader net UID (from discord_events).
     * Returns null if the event uses the permanent leader net.
     */
    private function getEventLeaderNetUid(int $eventId): ?string
    {
        $stmt = $this->db->prepare("SELECT starcomms_leader_net_uid FROM discord_events WHERE id = ?");
        $stmt->execute([$eventId]);
        $uid = $stmt->fetchColumn();
        return ($uid !== false && $uid !== null && $uid !== '') ? (string)$uid : null;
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

        // ── Per-event net isolation ───────────────────────────────
        //
        // If any squad name conflicts with another simultaneously-active event
        // (same name, base naming), generate a tag for this event and prefix
        // all local nets with [TAG] to avoid collisions on the Star Comms shard.
        // Tagged nets are usa-e-getta: no archive/restore via archive_uid.
        $eventTag = $this->getEventTag($eventId);
        $needsTag = false;
        if ($eventTag === null) {
            foreach ($squads as $squad) {
                if ($this->hasNetNameConflict($eventId, $squad['name'])) {
                    $needsTag = true;
                    break;
                }
            }
            if ($needsTag) {
                $eventTag = $this->generateEventTag($eventId);
                if ($eventTag !== null) {
                    $this->updateEventStarCommsMeta($eventId, $eventTag, null);
                }
            }
        }

        $results = [];
        foreach ($squads as $squad) {
            $squadId = (int)$squad['id'];
            $name    = $squad['name'];
            $netUid  = $squad['starcomms_net_uid'] ?? null;

            // When a tag is active, the net name is prefixed with [TAG].
            $netName = ($eventTag !== null) ? "[{$eventTag}] {$name}" : $name;

            $entry = [
                'squad_id' => $squadId,
                'name'     => $name,
                'net_uid'  => $netUid,
                'ok'       => false,
            ];

            // Create or restore the net if it doesn't exist yet.
            if (!$netUid) {
                // Tagged nets are usa-e-getta: never restore from archive_uid
                // (the archive_uid belongs to the base name, not the tagged name).
                $archiveUid = ($eventTag === null) ? ($squad['starcomms_archive_uid'] ?? null) : null;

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
                    // No archive UID (or tagged net) — create a brand-new net.
                    $netUid = $sc->createNet($netName);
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
     * If another simultaneously-active event is also using the permanent
     * leader net, this event creates its own per-event leader net
     * ("[TAG] LeaderNetName") instead, tracked via
     * discord_events.starcomms_leader_net_uid. The per-event leader net is
     * archived when the event ends + safety delay (not permanent).
     *
     * @param int $eventId
     */
    public function syncLeaderNet(int $eventId): void
    {
        $sc = $this->starComms();
        if (!$sc->isNetGenerationActive()) {
            return;
        }

        // Collect all current leader Discord IDs across all squads in this event.
        $newLeaderIds = $this->getSquadLeadersDiscordIds($eventId);

        // If there are no leaders in this event, skip (nothing to sync).
        if (empty($newLeaderIds)) {
            return;
        }

        // ── Per-event leader net isolation ────────────────────────
        //
        // Check if this event already has a per-event leader net (from a
        // previous publish). If not, check for conflict with another active
        // event. If conflict, create a per-event leader net with [TAG] prefix.
        $eventLeaderUid = $this->getEventLeaderNetUid($eventId);
        $eventTag = $this->getEventTag($eventId);

        if ($eventLeaderUid !== null) {
            // Already using a per-event leader net — sync to it.
            $leaderNetUid = $eventLeaderUid;
        } elseif ($this->hasLeaderNetConflict($eventId)) {
            // Conflict detected — create a per-event leader net.
            $leaderNetName = $sc->getLeaderNetName();
            $tagPrefix = $eventTag !== null ? "[{$eventTag}] " : '';
            $netName = $tagPrefix . $leaderNetName;
            $leaderNetUid = $sc->createNet($netName);
            if ($leaderNetUid === null) {
                error_log("[StarComms] Failed to create per-event leader net for event {$eventId}");
                return;
            }
            $this->updateEventStarCommsMeta($eventId, $eventTag, $leaderNetUid);
        } else {
            // No conflict — use the permanent leader net.
            $leaderNetUid = $this->ensureLeaderNet();
            if ($leaderNetUid === null) {
                return;
            }
        }

        // Assign new leaders.
        $sc->bulkAssignments($leaderNetUid, $newLeaderIds, 'assign');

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

        // Archive per-event leader nets for ended events.
        // These are created when another active event is using the permanent
        // leader net simultaneously. They are NOT permanent and should be
        // archived + their tracking columns cleared when the event ends.
        $stmtEventLeaders = $this->db->prepare("
            SELECT e.id AS event_id, e.starcomms_leader_net_uid, e.end_time
            FROM discord_events e
            WHERE e.starcomms_leader_net_uid IS NOT NULL
              AND e.end_time < NOW()
        ");
        $stmtEventLeaders->execute();
        foreach ($stmtEventLeaders->fetchAll(\PDO::FETCH_ASSOC) as $evRow) {
            $evNetUid = (string)$evRow['starcomms_leader_net_uid'];

            // Skip if it's the permanent leader net (shouldn't be, but safety check)
            if ($leaderNetUid !== '' && $evNetUid === $leaderNetUid) {
                continue;
            }

            $endTime = strtotime($evRow['end_time']);
            $safetyDeadline = $endTime + (int)($safetyDelay * 3600);

            $reason = null;
            $roster = $sc->getNetRoster($evNetUid);
            if (empty($roster)) {
                $reason = 'empty';
            } elseif (time() >= $safetyDeadline) {
                $reason = 'safety_delay';
            }

            if ($reason !== null) {
                $sc->archiveNet($evNetUid);
                // Clear both per-event columns: the leader net UID and the tag.
                $stmt = $this->db->prepare(
                    "UPDATE discord_events SET starcomms_leader_net_uid = NULL, starcomms_event_tag = NULL WHERE id = ?"
                );
                $stmt->execute([(int)$evRow['event_id']]);
                $archived[] = [
                    'event_id' => (int)$evRow['event_id'],
                    'net_uid'  => $evNetUid,
                    'reason'   => $reason,
                    'type'     => 'per_event_leader',
                ];
            }
        }

        // Clean up event tags for ended events whose squad nets have all been archived.
        // (The tag column is also cleared in the per-event leader block above, but
        // events without a per-event leader net need a separate cleanup pass.)
        $stmtTagCleanup = $this->db->prepare("
            SELECT e.id AS event_id, e.end_time
            FROM discord_events e
            WHERE e.starcomms_event_tag IS NOT NULL
              AND e.starcomms_leader_net_uid IS NULL
              AND e.end_time < NOW()
              AND NOT EXISTS (
                  SELECT 1 FROM discord_event_squads s
                  WHERE s.event_id = e.id AND s.starcomms_net_uid IS NOT NULL
              )
        ");
        $stmtTagCleanup->execute();
        foreach ($stmtTagCleanup->fetchAll(\PDO::FETCH_ASSOC) as $tagRow) {
            $endTime = strtotime($tagRow['end_time'] ?? '');
            // Only clear the tag after safety delay has passed.
            $safetyDeadline = $endTime + (int)($safetyDelay * 3600);
            if (time() >= $safetyDeadline) {
                $stmt = $this->db->prepare("UPDATE discord_events SET starcomms_event_tag = NULL WHERE id = ?");
                $stmt->execute([(int)$tagRow['event_id']]);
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

    /** Sentinel value for the consolidated shard-level launcher link row. */
    private const RELAY_SHARD_SENTINEL = '__shard__';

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
     * Find a reusable relay net UID for the same partner org + squad name on
     * another active event. Returns the net UID if found, null otherwise.
     *
     * This prevents duplicate relay nets when:
     * - The collab_relay_nets row for the current event was lost but the net
     *   still exists on the shard (re-sync after partial data loss).
     * - The same partner squad participates in multiple simultaneous events
     *   hosted by the same org — the partner shares one net across events
     *   (relay nets are org-slug scoped, not event-scoped on the shard).
     *
     * @param int    $partnerOrgId
     * @param string $squadName  Squad name or RELAY_LEADER_SENTINEL for leader net.
     * @param int    $excludeEventId  Current event (don't match self).
     * @return string|null
     */
    private function findReusableRelayNetUid(int $partnerOrgId, string $squadName, int $excludeEventId): ?string
    {
        $sc = $this->starComms();
        $safetyDelay = $sc->isNetGenerationActive() ? $sc->getNetSafetyDelayHours() : 2;
        $stmt = $this->db->prepare("
            SELECT rn.starcomms_net_uid
            FROM collab_relay_nets rn
            JOIN discord_events e ON rn.event_id = e.id
            WHERE rn.partner_org_id = ?
              AND rn.partner_squad_name = ?
              AND rn.starcomms_net_uid IS NOT NULL
              AND rn.event_id <> ?
              AND (e.end_time + INTERVAL '1 hour' * ?) > NOW()
            LIMIT 1
        ");
        $stmt->execute([$partnerOrgId, $squadName, $excludeEventId, $safetyDelay]);
        $uid = $stmt->fetchColumn();
        return ($uid !== false && $uid !== null && $uid !== '') ? (string)$uid : null;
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
                $netName = "[{$partnerSlug}] {$squadName}";

                // Stale-UID guard: if the DB has a net UID but the net was
                // manually deleted from the shard (or archived by another
                // path), treat it as missing and recreate. This prevents
                // silent sync failures where the row exists but the net is gone.
                if ($netUid !== null && !$sc->netExists((string)$netUid, $netName)) {
                    error_log("[StarComms Relay] Stale net UID {$netUid} for partner {$partnerOrgId}:{$squadName} — recreating");
                    $netUid = null;
                }

                if ($netUid === null) {
                    // Dedup: look for an existing relay net for the same partner
                    // org + squad name on another active event (end_time + safety
                    // delay > NOW). If found, reuse the net UID instead of creating
                    // a duplicate. This prevents duplicate nets on re-sync when the
                    // collab_relay_nets row was lost but the net still exists on the
                    // shard, and also avoids creating duplicate nets for the same
                    // partner squad across simultaneous events that share the same
                    // partner.
                    $netUid = $this->findReusableRelayNetUid($partnerOrgId, $squadName, $eventId);

                    if ($netUid === null) {
                        // No reusable net — create a new one.
                        $netUid = $sc->createNet($netName);
                    }

                    if ($netUid !== null) {
                        // Per-net rows track only the net UID; the launcher link
                        // is consolidated at the shard level (see __shard__ row below).
                        $stmt = $this->db->prepare(
                            'INSERT INTO collab_relay_nets
                                (event_id, partner_org_id, partner_squad_name, starcomms_net_uid, uri_link_id, launcher_url, direct_uri)
                             VALUES (?, ?, ?, ?, NULL, NULL, NULL)
                             ON CONFLICT (event_id, partner_org_id, partner_squad_name) DO UPDATE SET
                                starcomms_net_uid = EXCLUDED.starcomms_net_uid,
                                uri_link_id = EXCLUDED.uri_link_id,
                                launcher_url = EXCLUDED.launcher_url,
                                direct_uri = EXCLUDED.direct_uri'
                        );
                        $stmt->execute([
                            $eventId, $partnerOrgId, $squadName, $netUid,
                        ]);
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
            $leaderNetName = "[{$partnerSlug}] " . $sc->getLeaderNetName();

            // Stale-UID guard for the partner leader net (same as per-squad nets).
            if ($leaderNetUid !== null && !$sc->netExists((string)$leaderNetUid, $leaderNetName)) {
                error_log("[StarComms Relay] Stale leader net UID {$leaderNetUid} for partner {$partnerOrgId} — recreating");
                $leaderNetUid = null;
            }

            if (!empty($leaderIds)) {
                $desiredKeys[$leaderKey] = true;

                if ($leaderNetUid === null) {
                    // Dedup: look for an existing partner leader net on another
                    // active event. Reuse if found, otherwise create new.
                    $leaderNetUid = $this->findReusableRelayNetUid($partnerOrgId, self::RELAY_LEADER_SENTINEL, $eventId);

                    if ($leaderNetUid === null) {
                        // Create new partner leader net.
                        $leaderNetUid = $sc->createNet($leaderNetName);
                    }

                    if ($leaderNetUid !== null) {
                        // Per-net rows track only the net UID; launcher link is
                        // consolidated at the shard level (see __shard__ row below).
                        $stmt = $this->db->prepare(
                            'INSERT INTO collab_relay_nets
                                (event_id, partner_org_id, partner_squad_name, starcomms_net_uid, uri_link_id, launcher_url, direct_uri)
                             VALUES (?, ?, ?, ?, NULL, NULL, NULL)
                             ON CONFLICT (event_id, partner_org_id, partner_squad_name) DO UPDATE SET
                                starcomms_net_uid = EXCLUDED.starcomms_net_uid,
                                uri_link_id = EXCLUDED.uri_link_id,
                                launcher_url = EXCLUDED.launcher_url,
                                direct_uri = EXCLUDED.direct_uri'
                        );
                        $stmt->execute([
                            $eventId, $partnerOrgId, self::RELAY_LEADER_SENTINEL, $leaderNetUid,
                        ]);
                    }
                }

                if ($leaderNetUid !== null) {
                    $currentAssigned = $sc->getNetAssignments($leaderNetUid);
                    $sc->syncExternalMembers($leaderNetUid, $currentAssigned, $leaderIds);
                }
            }
        }

        // Archive nets for removed squads/orgs (in existing but not in desired).
        // The __shard__ row is excluded — it has no net UID and is managed
        // separately by the consolidated launcher logic below.
        foreach ($existing as $key => $netUid) {
            [, $keySquadName] = explode(':', $key, 2);
            if ($keySquadName === self::RELAY_SHARD_SENTINEL) {
                continue;
            }
            if (!isset($desiredKeys[$key]) && $netUid !== null) {
                $sc->archiveNet($netUid);
                // Safety net: revoke any per-net launcher link from legacy data
                // (current per-net rows have null uri_link_id since launcher
                // links are consolidated at the shard level).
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

        // --- Consolidated shard-level launcher link ---
        // The join:org-link URI action connects the user to the *shard* (not a
        // specific net), so a single link per event suffices. Net membership
        // is handled server-side by bulkAssignments() — users auto-join all
        // nets they're assigned to upon connecting to the shard. Creating one
        // link per squad produced N identical links pointing at the same shard.
        $shardKey = '0:' . self::RELAY_SHARD_SENTINEL;
        $shardLauncher = $existingLaunchers[$shardKey] ?? null;
        if (($shardLauncher === null || empty($shardLauncher['uri_link_id'])) && !empty($partnerOrgs)) {
            // Fetch the event title for a cosmetic link name (purely display).
            $stmtTitle = $this->db->prepare('SELECT name FROM discord_events WHERE id = ?');
            $stmtTitle->execute([$eventId]);
            $eventTitle = (string)$stmtTitle->fetchColumn();
            $linkName = $eventTitle !== '' ? "Relay: {$eventTitle}" : 'Relay';

            $shardLauncher = $sc->createRelayLauncherLink($linkName);
            if ($shardLauncher !== null) {
                $stmt = $this->db->prepare(
                    'INSERT INTO collab_relay_nets
                        (event_id, partner_org_id, partner_squad_name, starcomms_net_uid, uri_link_id, launcher_url, direct_uri)
                     VALUES (?, 0, ?, NULL, ?, ?, ?)
                     ON CONFLICT (event_id, partner_org_id, partner_squad_name) DO UPDATE SET
                        uri_link_id = EXCLUDED.uri_link_id,
                        launcher_url = EXCLUDED.launcher_url,
                        direct_uri = EXCLUDED.direct_uri'
                );
                $stmt->execute([
                    $eventId, self::RELAY_SHARD_SENTINEL,
                    $shardLauncher['link_id'] ?? null,
                    $shardLauncher['launcher_url'] ?? null,
                    $shardLauncher['direct_uri'] ?? null,
                ]);
            }
        }

        // Push the single shard launcher URL to every partner org (same URL
        // for everyone — the shard link is not org-specific).
        if ($shardLauncher !== null && !empty($shardLauncher['launcher_url']) && !empty($partnerOrgs)) {
            $urls = [[
                'squad_name'   => self::RELAY_SHARD_SENTINEL,
                'launcher_url' => $shardLauncher['launcher_url'],
                'direct_uri'   => $shardLauncher['direct_uri'] ?? null,
                'net_name'     => 'Star Comms',
            ]];
            foreach ($partnerOrgs as $partner) {
                $pOrgId = (int)$partner['org']['id'];
                try {
                    $eventCollab->pushStarCommsLaunchers($shareId, $pOrgId, $urls);
                } catch (\Throwable $e) {
                    error_log("[StarComms Relay] pushStarCommsLaunchers failed for org {$pOrgId}: " . $e->getMessage());
                }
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

        // Revoke the consolidated shard-level launcher link first (if present).
        $stmtShard = $this->db->prepare(
            'SELECT uri_link_id FROM collab_relay_nets
             WHERE event_id = ? AND partner_squad_name = ?'
        );
        $stmtShard->execute([$eventId, self::RELAY_SHARD_SENTINEL]);
        $shardLinkId = $stmtShard->fetchColumn();
        if ($shardLinkId !== false && $shardLinkId !== null && $shardLinkId !== '') {
            $sc->revokeUriLink((string)$shardLinkId);
        }

        // Archive all per-net nets (the __shard__ row has a null net UID and
        // is naturally skipped by the netUid check below).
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
            // Safety net: revoke any per-net launcher links from legacy data
            // (current per-net rows have null uri_link_id since launcher links
            // are consolidated at the shard level).
            $linkId = $row['uri_link_id'] ?? null;
            if ($linkId !== null && $linkId !== '') {
                $sc->revokeUriLink($linkId);
            }
        }

        // Delete all tracking rows (ON DELETE CASCADE also handles this via event FK,
        // but we clean up explicitly in case the event isn't deleted yet)
        $stmt = $this->db->prepare('DELETE FROM collab_relay_nets WHERE event_id = ?');
        $stmt->execute([$eventId]);

        // Archive the per-event leader net if one exists for this event.
        $leaderNetUid = $this->getEventLeaderNetUid($eventId);
        $permanentUid = $sc->getLeaderNetUid();
        if ($leaderNetUid !== null && $leaderNetUid !== $permanentUid) {
            $sc->archiveNet($leaderNetUid);
        }

        // Clear per-event Star Comms columns (tag + leader net UID).
        $this->updateEventStarCommsMeta($eventId, null, null);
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
