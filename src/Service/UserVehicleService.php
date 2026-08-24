<?php
declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Model\UserVehicle;
use App\Model\Scw\Vehicle;
use PDO;
use Exception;

class UserVehicleService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getUserVehicles(int $userId): array
    {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("
            SELECT uv.*, v.name as vehicle_name, v.photo_url AS photo, parent_v.name as loaner_source_name
            FROM users_vehicles uv 
            JOIN scw_vehicles v ON uv.vehicle = v.id 
            LEFT JOIN users_vehicles parent_uv ON uv.loaner_source_id = parent_uv.id
            LEFT JOIN scw_vehicles parent_v ON parent_uv.vehicle = parent_v.id
            WHERE uv.user_id = :user_id
            ORDER BY v.name ASC
        ");
        $stmt->execute([':user_id' => $userId]);
        
        $vehicles = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $vehicles[] = UserVehicle::fromArray($row);
        }
        return $vehicles;
    }

    
    public function getUserVehicle(int $userId, int $userVehicleId): ?UserVehicle
    {
        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("
            SELECT uv.*, v.name as vehicle_name, v.photo_url AS photo, parent_v.name as loaner_source_name,
                   v.id AS scw_vehicle_id, v.production_status
            FROM users_vehicles uv 
            JOIN scw_vehicles v ON uv.vehicle = v.id 
            LEFT JOIN users_vehicles parent_uv ON uv.loaner_source_id = parent_uv.id
            LEFT JOIN scw_vehicles parent_v ON parent_uv.vehicle = parent_v.id
            WHERE uv.user_id = :user_id AND uv.id = :uv_id
        ");
        $stmt->execute([':user_id' => $userId, ':uv_id' => $userVehicleId]);
        
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row) {
            return UserVehicle::fromArray($row);
        }
        return null;
    }

    public function getAllVehicles(): array
    {
        $pdo = $this->db->getConnection();
        // Lightweight query for the "Add Vehicle" dropdown.
        //
        // DISTINCT ON (name) collapses duplicate rows (real rows vs ship-matrix
        // stubs) into one per name, preferring rows with a UUID (real, not stub)
        // and then the lowest id as a stable tiebreaker. This is the cheap dedup
        // safety net retained from the original query.
        //
        // Only id/name/production_status are selected — the only fields consumed
        // by the dropdown in templates/user/vehicles.php. The ports/components
        // tie-breakers and SELECT * (which pulled the large raw_json column)
        // were removed for performance (the original query scanned + sorted the
        // full raw_json of every row). Vehicle::fromArray() handles the partial
        // row fine.
        $stmt = $pdo->query("
            SELECT DISTINCT ON (name) id, name, production_status
            FROM scw_vehicles
            ORDER BY name ASC,
                (uuid IS NOT NULL) DESC,
                id ASC
        ");

        $vehicles = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $vehicles[] = Vehicle::fromArray($row);
        }
        return $vehicles;
    }

    public function addVehicle(int $userId, int $vehicleId, bool $isPledge): void
    {
        $pdo = $this->db->getConnection();
        try {
            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("INSERT INTO users_vehicles (user_id, vehicle, pledge) VALUES (:uid, :vid, :pledge)");
            $stmt->execute([
                ':uid' => $userId,
                ':vid' => $vehicleId,
                ':pledge' => $isPledge ? 1 : 0
            ]);
            
            if ($isPledge) {
                $newId = (int)$pdo->lastInsertId('users_vehicles_id_seq');
                
                // Look up loaners from API-sourced raw_json data (by vehicle uuid)
                $loanerIds = $this->getLoanerVehicleIds($pdo, $vehicleId);
                
                if (!empty($loanerIds)) {
                    $loanersStr = implode(',', $loanerIds);
                    $pdo->prepare("UPDATE users_vehicles SET has_loaner = ? WHERE id = ?")->execute([$loanersStr, $newId]);
                    
                    $stmtInsL = $pdo->prepare("INSERT INTO users_vehicles (user_id, vehicle, pledge, loaner_source_id) VALUES (?, ?, 0, ?)");
                    foreach ($loanerIds as $lId) {
                        $stmtInsL->execute([$userId, (int)$lId, $newId]);
                    }
                }
            }
            
            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function removeVehicle(int $userId, int $userVehicleId): void
    {
        $pdo = $this->db->getConnection();
        // CASCADES in PostgreSQL handle the loaner records deletion automatically.
        $stmt = $pdo->prepare("DELETE FROM users_vehicles WHERE id = :id AND user_id = :uid");
        $stmt->execute([':id' => $userVehicleId, ':uid' => $userId]);
        
        if ($stmt->rowCount() === 0) {
            throw new Exception(trans('vehicles.errors.not_found'));
        }
    }

    public function updateLoaners(int $userId): int
    {
        $pdo = $this->db->getConnection();
        try {
            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("SELECT uv.id, uv.vehicle, uv.has_loaner 
                                   FROM users_vehicles uv 
                                   WHERE uv.user_id = :uid AND uv.pledge = 1");
            $stmt->execute([':uid' => $userId]);
            $pledgedVehicles = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $updatedCount = 0;

            foreach ($pledgedVehicles as $pv) {
                $parentId = (int)$pv['id'];
                $vehicleId = (int)$pv['vehicle'];
                
                // Get loaners from API-sourced raw_json data
                $realLoaners = $this->getLoanerVehicleIds($pdo, $vehicleId);

                $stmtCurr = $pdo->prepare("SELECT id, vehicle FROM users_vehicles WHERE loaner_source_id = ?");
                $stmtCurr->execute([$parentId]);
                $currentLoanerRows = $stmtCurr->fetchAll(PDO::FETCH_ASSOC);
                
                $existingLoanersMap = []; 
                foreach($currentLoanerRows as $row) {
                    $existingLoanersMap[(int)$row['vehicle']] = (int)$row['id'];
                }

                $toAdd = array_diff($realLoaners, array_keys($existingLoanersMap));
                $toRemoveIds = [];
                foreach(array_keys($existingLoanersMap) as $vid) {
                    if (!in_array($vid, $realLoaners, true)) {
                        $toRemoveIds[] = $existingLoanersMap[$vid];
                    }
                }

                if (!empty($toRemoveIds)) {
                    $placeholders = implode(',', array_fill(0, count($toRemoveIds), '?'));
                    $pdo->prepare("DELETE FROM users_vehicles WHERE id IN ($placeholders)")->execute($toRemoveIds);
                }

                if (!empty($toAdd)) {
                    $stmtIns = $pdo->prepare("INSERT INTO users_vehicles (user_id, vehicle, pledge, loaner_source_id) VALUES (?, ?, 0, ?)");
                    foreach($toAdd as $vid) {
                        $stmtIns->execute([$userId, $vid, $parentId]);
                    }
                }

                $newHasLoaner = !empty($realLoaners) ? implode(',', $realLoaners) : null;
                if ($pv['has_loaner'] !== $newHasLoaner) {
                    $pdo->prepare("UPDATE users_vehicles SET has_loaner = ? WHERE id = ?")->execute([$newHasLoaner, $parentId]);
                }
                
                if (!empty($toAdd) || !empty($toRemoveIds)) {
                    $updatedCount++;
                }
            }

            $pdo->commit();
            return $updatedCount;
            
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Get loaner vehicle IDs for a given vehicle from the API-sourced loaner data.
     *
     * The Star Citizen Wiki /api/vehicles endpoint includes a `loaner` array
     * (objects with uuid/name/slug) on each vehicle. This is stored verbatim in
     * scw_vehicles.raw_json (JSONB). We extract the loaner UUIDs from there and
     * resolve them to scw_vehicles.id values for compatibility with the
     * users_vehicles.vehicle FK.
     *
     * The scw_vehicle_loaners table has been removed (it required manual seeding
     * and could not be propagated via the generic ON CONFLICT (uuid) upsert due
     * to its composite PK). Loaners are now sourced exclusively from
     * scw_vehicles.raw_json->'loaner'.
     *
     * @param PDO $pdo Database connection
     * @param int $vehicleId The scw_vehicles.id of the parent vehicle
     * @return array<int> Array of scw_vehicles.id values for loaner vehicles
     */
    private function getLoanerVehicleIds(PDO $pdo, int $vehicleId): array
    {
        // Single query: expand the loaner array from raw_json and resolve each
        // loaner UUID back to its scw_vehicles.id. COALESCE guards against
        // null/missing loaner arrays (treated as empty).
        $stmt = $pdo->prepare(
            "SELECT lv.id\n"
            . "             FROM scw_vehicles v\n"
            . "             CROSS JOIN LATERAL jsonb_array_elements(\n"
            . "                 COALESCE(v.raw_json->'loaner', '[]'::jsonb)\n"
            . "             ) AS loaner_elem\n"
            . "             JOIN scw_vehicles lv ON lv.uuid = (loaner_elem->>'uuid')::uuid\n"
            . "             WHERE v.id = ?"
        );
        $stmt->execute([$vehicleId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

}
