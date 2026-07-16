<?php
declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Model\UserVehicle;
use App\Model\Uex\Vehicle;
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
            SELECT uv.*, v.name as vehicle_name, v.photo, parent_v.name as loaner_source_name
            FROM users_vehicles uv 
            JOIN uex_vehicles v ON uv.vehicle = v.id 
            LEFT JOIN users_vehicles parent_uv ON uv.loaner_source_id = parent_uv.id
            LEFT JOIN uex_vehicles parent_v ON parent_uv.vehicle = parent_v.id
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
            SELECT uv.*, v.name as vehicle_name, v.photo, parent_v.name as loaner_source_name
            FROM users_vehicles uv 
            JOIN uex_vehicles v ON uv.vehicle = v.id 
            LEFT JOIN users_vehicles parent_uv ON uv.loaner_source_id = parent_uv.id
            LEFT JOIN uex_vehicles parent_v ON parent_uv.vehicle = parent_v.id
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
        $stmt = $pdo->query("SELECT * FROM uex_vehicles ORDER BY name ASC");
        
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
                
                $stmtL = $pdo->prepare("SELECT ids_vehicles_loaners FROM uex_vehicles WHERE id = ?");
                $stmtL->execute([$vehicleId]);
                $loanersStr = $stmtL->fetchColumn();
                
                if (!empty($loanersStr)) {
                    $loanersStr = static::correctLoaners($vehicleId, (string)$loanersStr);
                    
                    if (!empty($loanersStr)) {
                        $pdo->prepare("UPDATE users_vehicles SET has_loaner = ? WHERE id = ?")->execute([$loanersStr, $newId]);
                        
                        $lIds = explode(',', $loanersStr);
                        $stmtInsL = $pdo->prepare("INSERT INTO users_vehicles (user_id, vehicle, pledge, loaner_source_id) VALUES (?, ?, 0, ?)");
                        foreach ($lIds as $lId) {
                            $lId = trim($lId);
                            if (is_numeric($lId)) {
                                $stmtInsL->execute([$userId, (int)$lId, $newId]);
                            }
                        }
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
            
            $stmt = $pdo->prepare("SELECT uv.id, uv.vehicle, uv.has_loaner, v.ids_vehicles_loaners 
                                   FROM users_vehicles uv 
                                   JOIN uex_vehicles v ON uv.vehicle = v.id 
                                   WHERE uv.user_id = :uid AND uv.pledge = 1");
            $stmt->execute([':uid' => $userId]);
            $pledgedVehicles = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $updatedCount = 0;

            foreach ($pledgedVehicles as $pv) {
                $parentId = (int)$pv['id'];
                $vehicleId = (int)$pv['vehicle'];
                
                $realLoanersStr = static::correctLoaners($vehicleId, (string)$pv['ids_vehicles_loaners']);
                
                $realLoaners = [];
                if (!empty($realLoanersStr)) {
                    $parts = explode(',', $realLoanersStr);
                    foreach($parts as $p) {
                        $p = trim($p);
                        if(is_numeric($p)) $realLoaners[] = (int)$p;
                    }
                }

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

    public static function correctLoaners(int $vehicleId, string $loanersStr): string
    {
        static $corrections = [
            167 => null,
            242 => null,
            267 => null,
            107 => null,
            174 => null,
            175 => null,
            191 => null,
            151 => '73',
            15  => null,
            16  => null,
            152 => '35,188',
            243 => null,
            256 => null,
            168 => null,
            169 => null,
            241 => null,
            236 => null,
            205 => null,
            207 => null,
            249 => null,
            142 => null,
            145 => null,
            59  => null,
            136 => null,
            103 => null,
        ];
        
        if (array_key_exists($vehicleId, $corrections)) {
            $val = $corrections[$vehicleId];
            if ($val === null) return '';
            return $val;
        }
        return $loanersStr;
    }
}
