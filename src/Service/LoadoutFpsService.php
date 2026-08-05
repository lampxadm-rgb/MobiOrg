<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Model\LoadoutFps;
use PDO;

class LoadoutFpsService
{
    private PDO $db;
    private ?ScwService $scwService = null;
    private ?RoleService $roleService = null;

    public function __construct(?ScwService $scwService = null, ?RoleService $roleService = null)
    {
        $this->db = Database::getInstance()->getConnection();
        $this->scwService = $scwService;
        $this->roleService = $roleService;
    }

    private function getScwService(): ScwService
    {
        return $this->scwService ??= new ScwService();
    }

    private function getRoleService(): RoleService
    {
        return $this->roleService ??= new RoleService();
    }

    public function getLoadoutsByRoles(array $discordRoleIds): array
    {
        if (empty($discordRoleIds)) {
            return [];
        }

        $inQuery = implode(',', array_fill(0, count($discordRoleIds), '?'));
        
        $query = "
            SELECT p.*
            FROM loadouts_fps p
            JOIN units_loadouts r ON p.id = r.loadout_id
            WHERE r.role_id IN ($inQuery)
            ORDER BY p.set_name ASC
        ";

        $stmt = $this->db->prepare($query);
        $stmt->execute($discordRoleIds);
        $results = [];
        
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $loadout = new LoadoutFps($row);
            $loadout->roles = $this->getLoadoutRoles((int) $loadout->id);
            $results[] = $loadout;
        }
        
        return $results;
    }

    public function getLoadoutsNotForRoles(array $discordRoleIds): array
    {
        $query = "
            SELECT p.*
            FROM loadouts_fps p
            WHERE p.id NOT IN (
                SELECT loadout_id FROM units_loadouts" . (empty($discordRoleIds) ? "" : " WHERE role_id IN (" . implode(',', array_fill(0, count($discordRoleIds), '?')) . ")") . "
            )
            ORDER BY p.set_name ASC
        ";

        $stmt = $this->db->prepare($query);
        $stmt->execute($discordRoleIds);
        $results = [];
        
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $loadout = new LoadoutFps($row);
            $loadout->roles = $this->getLoadoutRoles((int) $loadout->id);
            $results[] = $loadout;
        }
        
        return $results;
    }

    public function getAllLoadouts(): array
    {
        $query = "SELECT * FROM loadouts_fps ORDER BY set_name ASC";
        $stmt = $this->db->query($query);
        $results = [];
        
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $loadout = new LoadoutFps($row);
            $loadout->roles = $this->getLoadoutRoles((int) $loadout->id);
            $results[] = $loadout;
        }
        
        return $results;
    }

    public function getLoadoutById(int $id): ?LoadoutFps
    {
        $query = "SELECT * FROM loadouts_fps WHERE id = ?";
        $stmt = $this->db->prepare($query);
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$row) return null;
        
        $loadout = new LoadoutFps($row);
        $loadout->roles = $this->getLoadoutRoles($id);
        
        return $loadout;
    }

    public function saveLoadout(array $data, array $roleIds = []): int
    {
        $this->db->beginTransaction();
        
        try {
            $weaponIdsJson = json_encode($data['weapon_ids'] ?? []);
            
            if (empty($data['id'])) {
                // Insert
                $query = "
                    INSERT INTO loadouts_fps (set_name, undersuit_id, helmet_id, torso_id, arms_id, legs_id, backpack_id, weapon_ids, creator_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?::jsonb, ?)
                    RETURNING id
                ";
                $stmt = $this->db->prepare($query);
                $stmt->execute([
                    $data['set_name'],
                    $data['undersuit_id'] ?: null,
                    $data['helmet_id'] ?: null,
                    $data['torso_id'] ?: null,
                    $data['arms_id'] ?: null,
                    $data['legs_id'] ?: null,
                    $data['backpack_id'] ?: null,
                    $weaponIdsJson,
                    $data['creator_id'] ?: null
                ]);
                $id = (int) $stmt->fetchColumn();
            } else {
                // Update
                $id = (int)$data['id'];
                $query = "
                    UPDATE loadouts_fps
                    SET set_name = ?, undersuit_id = ?, helmet_id = ?, torso_id = ?, arms_id = ?, legs_id = ?, backpack_id = ?, weapon_ids = ?::jsonb, updated_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                ";
                $stmt = $this->db->prepare($query);
                $stmt->execute([
                    $data['set_name'],
                    $data['undersuit_id'] ?: null,
                    $data['helmet_id'] ?: null,
                    $data['torso_id'] ?: null,
                    $data['arms_id'] ?: null,
                    $data['legs_id'] ?: null,
                    $data['backpack_id'] ?: null,
                    $weaponIdsJson,
                    $id
                ]);
            }
            
            // Sync roles
            $delStmt = $this->db->prepare("DELETE FROM units_loadouts WHERE loadout_id = ?");
            $delStmt->execute([$id]);
            
            if (!empty($roleIds)) {
                $insertRoleQuery = "INSERT INTO units_loadouts (loadout_id, role_id) VALUES (?, ?)";
                $insStmt = $this->db->prepare($insertRoleQuery);
                foreach ($roleIds as $roleId) {
                    $insStmt->execute([$id, $roleId]);
                }
            }
            
            $this->db->commit();
            return $id;
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function deleteLoadout(int $id): void
    {
        $stmt = $this->db->prepare("DELETE FROM loadouts_fps WHERE id = ?");
        $stmt->execute([$id]);
    }

    private function getLoadoutRoles(int $loadoutId): array
    {
        $query = "SELECT role_id FROM units_loadouts WHERE loadout_id = ?";
        $stmt = $this->db->prepare($query);
        $stmt->execute([$loadoutId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    }

    public function getItemsMap(): array
    {
        $map = [];
        foreach ($this->getScwService()->getAllItems() as $row) {
            $map[$row['id']] = $row['name'];
        }
        return $map;
    }

    public function getRolesMap(): array
    {
        return $this->getRoleService()->getDiscordRoleNameMap();
    }

    public function getFpsItems(): array
    {
        $items = $this->getScwService()->getFpsItems();

        $grouped = [];
        foreach ($items as $item) {
            $grouped[$item['category']][] = $item;
        }
        return $grouped;
    }
}
