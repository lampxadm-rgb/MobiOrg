<?php
declare(strict_types=1);

namespace App\Service;

use App\Core\Database;

class EventSquadService
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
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
            return $stmt->execute([$squadId, $userId]);
        }
        return false;
    }

    public function removeMember(int $squadId, int $userId): bool
    {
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
}
