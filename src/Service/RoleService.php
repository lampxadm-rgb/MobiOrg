<?php

namespace App\Service;

use App\Core\Database;
use App\Enum\SystemRole;
use App\Model\User;

class RoleService
{
    private array $roleMap = [];
    private array $roleData = [];
    private bool $loaded = false;

    public function __construct()
    {
        // Lazy load logic or load on demand
    }

    private function loadMappings(): void
    {
        if ($this->loaded) return;

        $db = Database::getInstance()->getConnection();
        $stmt = $db->query("SELECT id, discord_role_id, system_role FROM role_configurations");
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $this->roleData = $rows;
        foreach ($rows as $row) {
            $this->roleMap[$row['discord_role_id']] = $row['system_role'];
        }
        $this->loaded = true;
    }

    /**
     * Syncs roles provided by the Discord Bot.
     * Updates names, inserts new roles (without system access).
     * @param array $rolesData List of ['id' => '...', 'name' => '...']
     */
    public function syncDiscordRoles(array $rolesData): void
    {
        $db = Database::getInstance()->getConnection();
        
        // Prepare statement for Insert/Update
        // Postgres ON CONFLICT syntax
        $stmt = $db->prepare("
            INSERT INTO role_configurations (discord_role_id, discord_role_name, system_role) 
            VALUES (?, ?, '')
            ON CONFLICT (discord_role_id) 
            DO UPDATE SET discord_role_name = EXCLUDED.discord_role_name
        ");

        $db->beginTransaction();
        try {
            foreach ($rolesData as $role) {
                if (empty($role['id'])) continue;
                $stmt->execute([
                    $role['id'],
                    $role['name'] ?? 'Unknown Role'
                ]);
            }
            $db->commit();
        } catch (\Exception $e) {
            $db->rollBack();
            throw $e;
        }
        
        // Invalidate cache
        $this->roleMap = [];
        $this->roleData = [];
        $this->loaded = false;
    }

    public function getSystemRole(string $discordRoleId): ?SystemRole
    {
        $this->loadMappings();

        if (isset($this->roleMap[$discordRoleId])) {
            return SystemRole::tryFrom($this->roleMap[$discordRoleId]);
        }

        return null;
    }

    /**
     * Check if a list of user roles contains a specific System Role
     * @param array $userRoles raw roles array from User model
     */
    public function hasSystemRole(array $userRoles, SystemRole $targetRole): bool
    {
        $this->loadMappings();

        foreach ($userRoles as $role) {
            $rid = is_array($role) ? ($role['id'] ?? '') : ($role->id ?? '');
            if (!$rid) continue;

            // Check Owner Bypass (Legacy)
/*            if ($rid === 'DISCORD_OWNER' && $targetRole === SystemRole::ADMIN) {
                return true;
            }
RIATTIVARE DOPO TEST */
            if (isset($this->roleMap[$rid])) {
                $mappedRole = SystemRole::tryFrom($this->roleMap[$rid]);
                if ($mappedRole === $targetRole) {
                    return true;
                }
            }
        }
        return false;
    }

    public function hasAdministrationRole(User $user): bool
    {
        $adminRoles = [
            SystemRole::ADMIN,
            SystemRole::MERCHANT,
            SystemRole::STOREKEEPER,
            SystemRole::BANKER,
            SystemRole::CAPTAIN,
        ];

        foreach ($adminRoles as $role) {
            if ($this->hasSystemRole($user->getRolesArray(), $role)) {
                return true;
            }
        }
        return false;
    }

    public function hasUnitRole(User $user): bool
    {
        return $this->hasSystemRole($user->getRolesArray(), SystemRole::UNIT_ROLE);
    }

    public function getRoleId(SystemRole $role): ?int
    {
        $this->loadMappings();
        foreach ($this->roleData as $row) {
             if ($row['system_role'] === $role->value) {
                 return (int)$row['id'];
             }
        }
        return null;
    }

    public function getDiscordRoleId(SystemRole $role): ?string
    {
        $this->loadMappings();
        foreach ($this->roleData as $row) {
             if ($row['system_role'] === $role->value) {
                 return $row['discord_role_id'];
             }
        }
        return null;
    }

    public function getSystemRoleFromId(int $id): ?string
    {
        $this->loadMappings();
        foreach ($this->roleData as $row) {
             if ((int)$row['id'] === $id) {
                 return $row['system_role'];
             }
        }
        return null;
    }

    public function getUsersByRole(SystemRole $role): array
    {
        $roleId = $this->getDiscordRoleId($role);
        
        if (!$roleId) {
            return [];
        }

        // The discord bot often saves IDs as integers, but occasionally as strings.
        // We match both formats against the JSONB array.
        $sql = "
            SELECT id, username FROM users 
            WHERE locked = false 
            AND (
                discord_roles @> CAST(? AS jsonb)
                OR 
                discord_roles @> CAST(? AS jsonb)
            )
        ";

        $strJson = '[{"id": "' . $roleId . '"}]';
        // if $roleId is strictly numeric, we generate an unquoted numeric json snippet too
        $numJson = is_numeric($roleId) ? '[{"id": ' . $roleId . '}]' : $strJson;

        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare($sql);
        $stmt->execute([$strJson, $numJson]);
        
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getRolesBySystemRole(SystemRole $role): array
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT discord_role_id AS role_id, discord_role_name AS name FROM role_configurations WHERE system_role = ?");
        $stmt->execute([$role->value]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getAllRoleConfigurations(): array
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->query("SELECT * FROM role_configurations ORDER BY discord_role_name ASC");
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function updateSystemRoleConfiguration(string $discordRoleId, ?string $systemRoleValue): ?string
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("UPDATE role_configurations SET system_role = ? WHERE discord_role_id = ? RETURNING discord_role_name");
        $stmt->execute([$systemRoleValue, $discordRoleId]);
        return $stmt->fetchColumn() ?: null;
    }

    public function getRolesForEventConfiguration(): array
    {
        $allowed_roles = [
            SystemRole::CAPTAIN->value,
            SystemRole::BANKER->value,
            SystemRole::STOREKEEPER->value,
            SystemRole::MERCHANT->value
        ];
        
        $placeholders = implode(',', array_fill(0, count($allowed_roles), '?'));
        $db = Database::getInstance()->getConnection();
        
        $stmt = $db->prepare("SELECT * FROM role_configurations WHERE system_role IN ($placeholders) ORDER BY discord_role_name ASC");
        $stmt->execute($allowed_roles);
        
        return $stmt->fetchAll(\PDO::FETCH_OBJ);
    }

    /**
     * Given a user ID, find the Captain user who shares the same UNIT_ROLE squad.
     *
     * Logic:
     * 1. Get all UNIT_ROLE entries from role_configurations
     * 2. Check which UNIT_ROLE discord_role_ids the current user has in their discord_roles
     * 3. For each matching UNIT_ROLE, find Captain users who also have that UNIT_ROLE discord_role_id
     * 4. Return the first Captain found (id, username, unit_role_name) or null
     *
     * @param int $userId The user looking for their squad's Captain
     * @return array|null Captain user data ['id', 'username', 'unit_role_name'] or null
     */
    public function getCaptainForUserUnitRole(int $userId): ?array
    {
        $db = Database::getInstance()->getConnection();

        // 1. Get the current user's discord_roles JSON
        $stmt = $db->prepare("SELECT discord_roles FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $userRolesJson = $stmt->fetchColumn();
        if (!$userRolesJson) {
            return null;
        }
        $userRoleIds = [];
        $userRoles = json_decode($userRolesJson, true) ?: [];
        foreach ($userRoles as $role) {
            $rid = $role['id'] ?? '';
            if ($rid !== '') {
                $userRoleIds[] = (string)$rid;
            }
        }
        if (empty($userRoleIds)) {
            return null;
        }

        // 2. Get all UNIT_ROLE discord_role_ids from role_configurations
        $unitRoles = $this->getRolesBySystemRole(SystemRole::UNIT_ROLE);
        if (empty($unitRoles)) {
            return null;
        }

        // 3. Find which UNIT_ROLEs the user belongs to
        $matchingUnitRoles = [];
        foreach ($unitRoles as $unitRole) {
            $unitDiscordRoleId = (string)($unitRole['role_id'] ?? '');
            if (in_array($unitDiscordRoleId, $userRoleIds, true)) {
                $matchingUnitRoles[] = $unitRole;
            }
        }
        if (empty($matchingUnitRoles)) {
            return null;
        }

        // 4. Get the CAPTAIN discord_role_id(s)
        $captainDiscordRoleIds = [];
        $captainRoles = $this->getRolesBySystemRole(SystemRole::CAPTAIN);
        foreach ($captainRoles as $captainRole) {
            $captainDiscordRoleIds[] = (string)($captainRole['role_id'] ?? '');
        }
        if (empty($captainDiscordRoleIds)) {
            return null;
        }

        // 5. For each matching UNIT_ROLE, find Captain users who also have that UNIT_ROLE discord_role_id
        foreach ($matchingUnitRoles as $unitRole) {
            $unitDiscordRoleId = (string)($unitRole['role_id']);
            $unitRoleName = $unitRole['name'] ?? '';

            // Build JSON snippets for matching both string and numeric ID formats
            $strJson = '[{"id": "' . $unitDiscordRoleId . '"}]';
            $numJson = is_numeric($unitDiscordRoleId) ? '[{"id": ' . $unitDiscordRoleId . '}]' : $strJson;

            // Build captain role matching conditions
            $captainConditions = [];
            $captainParams = [];
            foreach ($captainDiscordRoleIds as $capRoleId) {
                $capStrJson = '[{"id": "' . $capRoleId . '"}]';
                $capNumJson = is_numeric($capRoleId) ? '[{"id": ' . $capRoleId . '}]' : $capStrJson;
                $captainConditions[] = '(discord_roles @> CAST(? AS jsonb) OR discord_roles @> CAST(? AS jsonb))';
                $captainParams[] = $capStrJson;
                $captainParams[] = $capNumJson;
            }
            $captainWhere = implode(' OR ', $captainConditions);

            $sql = "SELECT id, username FROM users
                    WHERE locked = false
                    AND id != ?
                    AND (discord_roles @> CAST(? AS jsonb) OR discord_roles @> CAST(? AS jsonb))
                    AND ($captainWhere)
                    LIMIT 1";

            $params = array_merge([$userId, $strJson, $numJson], $captainParams);
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $captain = $stmt->fetch(\PDO::FETCH_ASSOC);

            if ($captain) {
                $captain['unit_role_name'] = $unitRoleName;
                return $captain;
            }
        }

        return null;
    }
}

