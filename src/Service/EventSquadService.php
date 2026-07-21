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

    public function createSquad(int $eventId, string $name): bool
    {
        if (!$name) return false;
        $stmt = $this->db->prepare("INSERT INTO discord_event_squads (event_id, name) VALUES (?, ?)");
        return $stmt->execute([$eventId, $name]);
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

            // Create the net if it doesn't exist yet.
            if (!$netUid) {
                $netUid = $sc->createNet($name);
                if ($netUid === null) {
                    $entry['error'] = 'createNet failed';
                    $results[] = $entry;
                    continue;
                }
                // Persist the net UID.
                $stmt = $this->db->prepare("UPDATE discord_event_squads SET starcomms_net_uid = ? WHERE id = ?");
                $stmt->execute([$netUid, $squadId]);
                $entry['net_uid'] = $netUid;
            }

            // Assign all current members.
            $discordIds = $this->getSquadMemberDiscordIds($squadId);
            if (!empty($discordIds)) {
                $sc->bulkAssignments($netUid, $discordIds, 'assign');
            }
            $entry['ok'] = true;
            $results[] = $entry;
        }
        return $results;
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
        foreach ($rows as $row) {
            $netUid  = (string)$row['starcomms_net_uid'];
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
}
