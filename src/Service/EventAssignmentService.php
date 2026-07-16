<?php
declare(strict_types=1);

namespace App\Service;

use App\Enum\LocationType;
use App\Core\Database;
use PDO;

class EventAssignmentService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function getEventParticipants(int $eventId): array
    {
        $stmtP = $this->db->prepare("
            SELECT u.id as user_id, u.username, u.discord_nick, u.display_name, u.discord_name 
            FROM discord_event_signups s
            JOIN users u ON s.user_id = u.id
            WHERE s.event_id = ? AND s.status IN (?, ?)
            ORDER BY u.discord_nick, u.discord_name
        ");
        $stmtP->execute([$eventId, \App\Enum\EventSubscriptionStatus::ACCEPTED->value, \App\Enum\EventSubscriptionStatus::MAYBE->value]);
        return $stmtP->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function getAssignmentsForParticipants(int $eventId, array $participantIds): array
    {
        if (empty($participantIds)) {
            return [];
        }

        $assignmentsMap = [];
        $in = str_repeat('?,', count($participantIds) - 1) . '?';

        $stmtA = $this->db->prepare("
            SELECT a.*, v.name as vehicle_name, 
                   c.name as city_name, s.name as station_name, o.name as outpost_name
            FROM discord_event_assignments a
            JOIN uex_vehicles v ON a.vehicle_id = v.id
            LEFT JOIN uex_cities c ON (a.location_type = 'city' AND a.location_id = c.id)
            LEFT JOIN uex_space_stations s ON (a.location_type = 'station' AND a.location_id = s.id)
            LEFT JOIN uex_outposts o ON (a.location_type = 'outpost' AND a.location_id = o.id)
            WHERE a.event_id = ? AND a.user_id IN ($in)
        ");
        
        $paramsA = array_merge([$eventId], $participantIds);
        $stmtA->execute($paramsA);

        foreach ($stmtA->fetchAll(PDO::FETCH_ASSOC) as $a) {
            $assignmentsMap[$a['user_id']] = $a;
        }
        
        return $assignmentsMap;
    }

    public function getUserVehiclesForParticipants(array $participantIds): array
    {
        if (empty($participantIds)) {
            return [];
        }

        $userVehiclesMap = [];
        $in = str_repeat('?,', count($participantIds) - 1) . '?';

        $stmtV = $this->db->prepare("
            SELECT uv.user_id, v.id as vehicle_id, v.name as vehicle_name 
            FROM users_vehicles uv
            JOIN uex_vehicles v ON uv.vehicle = v.id
            WHERE uv.user_id IN ($in)
            ORDER BY v.name ASC
        ");
        
        $stmtV->execute($participantIds);

        foreach ($stmtV->fetchAll(PDO::FETCH_ASSOC) as $v) {
            $userVehiclesMap[$v['user_id']][] = \App\Model\UserVehicle::fromArray($v);
        }

        return $userVehiclesMap;
    }


    public function assignVehicle(int $eventId, int $userId, int $vehicleId, string $locType, int $locId): bool
    {
        $stmtStatus = $this->db->prepare("SELECT status FROM discord_event_signups WHERE event_id = ? AND user_id = ?");
        $stmtStatus->execute([$eventId, $userId]);
        $signup = $stmtStatus->fetch(PDO::FETCH_ASSOC);

        if ($signup && in_array($signup['status'], [\App\Enum\EventSubscriptionStatus::ACCEPTED->value, \App\Enum\EventSubscriptionStatus::MAYBE->value])) {
            if (LocationType::isValid($locType) && $locId > 0) {
                $stmt = $this->db->prepare("
                    INSERT INTO discord_event_assignments (event_id, user_id, vehicle_id, location_id, location_type)
                    VALUES (?, ?, ?, ?, ?)
                    ON CONFLICT (event_id, user_id) DO UPDATE SET 
                        vehicle_id = EXCLUDED.vehicle_id,
                        location_id = EXCLUDED.location_id,
                        location_type = EXCLUDED.location_type
                ");
                return $stmt->execute([$eventId, $userId, $vehicleId, $locId, $locType]);
            }
        }
        return false;
    }

    public function removeAssignment(int $eventId, int $userId): bool
    {
        $stmt = $this->db->prepare("DELETE FROM discord_event_assignments WHERE event_id = ? AND user_id = ?");
        return $stmt->execute([$eventId, $userId]);
    }
}