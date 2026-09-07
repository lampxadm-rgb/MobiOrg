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
     *
     * The payload is the FULL list of current guild roles (see
     * sync_all_roles in bot/dsc_portal.py: every role except @everyone and
     * integration-managed roles). This method reconciles the whole table:
     *
     *  1. PRUNE — deletes rows whose discord_role_id is NOT in the payload.
     *     Roles deleted on Discord must disappear from role_configurations:
     *     a deleted role's mapping is permanently dead (a re-created role
     *     gets a new snowflake ID) and a stale row with a system_role
     *     configured (e.g. admin) would keep granting privileges to users
     *     whose cached users.discord_roles still contain the old ID.
     *  2. UPSERT — inserts new roles (without system access) and updates
     *     the names of existing ones.
     *
     * Both steps run in a single transaction. Stale role IDs remaining in
     * users.discord_roles JSON caches become harmless after the prune:
     * hasSystemRole() no longer maps them.
     *
     * @param array $rolesData Full list of current guild roles: ['id' => '...', 'name' => '...']
     * @return array{synced: int, pruned: int} Counts for logging
     */
    public function syncDiscordRoles(array $rolesData): array
    {
        // Normalize: keep only entries with a non-empty id. The prune list and
        // the upsert loop must work on the SAME set — a null id in the NOT IN
        // list would make the predicate never match (silently disabling the
        // prune), so ids are filtered once up front.
        $roleIds = [];
        $cleanRoles = [];
        foreach ($rolesData as $role) {
            if (empty($role['id'])) continue;
            $cleanRoles[] = $role;
            $roleIds[] = (string)$role['id'];
        }

        // Defensive guard: an empty payload would prune the ENTIRE table.
        // The bot always sends the full guild role list (a guild cannot have
        // zero roles — @everyone always exists and is just filtered out),
        // so an empty list means a malformed payload — do nothing.
        if ($cleanRoles === []) {
            return ['synced' => 0, 'pruned' => 0];
        }

        $db = Database::getInstance()->getConnection();

        // Prepare statement for Insert/Update
        // Postgres ON CONFLICT syntax
        $stmt = $db->prepare("
            INSERT INTO role_configurations (discord_role_id, discord_role_name, system_role) 
            VALUES (?, ?, '')
            ON CONFLICT (discord_role_id) 
            DO UPDATE SET discord_role_name = EXCLUDED.discord_role_name
        ");

        // Prune statement — deletes rows not present in the payload
        $placeholders = implode(',', array_fill(0, count($roleIds), '?'));
        $pruneStmt = $db->prepare("
            DELETE FROM role_configurations
            WHERE discord_role_id NOT IN ($placeholders)
        ");

        $db->beginTransaction();
        try {
            foreach ($cleanRoles as $role) {
                $stmt->execute([
                    $role['id'],
                    $role['name'] ?? trans('roles.unknown_role')
                ]);
            }

            $pruneStmt->execute($roleIds);
            $pruned = $pruneStmt->rowCount();
            $db->commit();
        } catch (\Exception $e) {
            $db->rollBack();
            throw $e;
        }
        
        // Invalidate cache
        $this->roleMap = [];
        $this->roleData = [];
        $this->loaded = false;

        return ['synced' => count($cleanRoles), 'pruned' => $pruned];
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
     * @param array $userRoles raw roles array from User model (decoded JSON)
     *
     * Handles two formats of discord_roles:
     * - Object format: [{"id": "123", "name": "Admin"}, ...]
     * - String format: ["123", "456", ...]
     */
    public function hasSystemRole(array $userRoles, SystemRole $targetRole): bool
    {
        $this->loadMappings();

        foreach ($userRoles as $role) {
            if (is_array($role)) {
                // Object format: {"id": "123", "name": "Admin"} — id may be int or string in JSON
                $rid = (string)($role['id'] ?? '');
            } elseif (is_string($role)) {
                // String format: "123" (plain role ID)
                $rid = $role;
            } elseif (is_object($role)) {
                $rid = (string)($role->id ?? '');
            } else {
                continue;
            }
            if (!$rid) continue;

            // Check Owner & Admin Bypass
            if (($rid === 'DISCORD_OWNER' || $rid === 'DISCORD_ADMIN') && $targetRole === SystemRole::ADMIN) {
                return true;
            }

            if (isset($this->roleMap[$rid])) {
                $mappedRole = SystemRole::tryFrom($this->roleMap[$rid]);
                if ($mappedRole === $targetRole) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Check if a list of user roles contains ANY of the given raw Discord
     * role ids (no role_configurations mapping involved).
     *
     * Used by the licence assigner check (system_settings
     * 'licence_assign_roles') where the enabled values are plain
     * discord_role_id strings.
     *
     * @param array $userRoles      raw roles array from User model (decoded JSON)
     * @param array<int, string> $roleIds enabled Discord role ids
     */
    public function userHasDiscordRoleId(array $userRoles, array $roleIds): bool
    {
        if ($roleIds === []) {
            return false;
        }

        foreach ($userRoles as $role) {
            if (is_array($role)) {
                // Object format: {"id": "123", "name": "Admin"} — id may be int or string in JSON
                $rid = (string)($role['id'] ?? '');
            } elseif (is_string($role)) {
                // String format: "123" (plain role ID)
                $rid = $role;
            } elseif (is_object($role)) {
                $rid = (string)($role->id ?? '');
            } else {
                continue;
            }
            if ($rid !== '' && in_array($rid, $roleIds, true)) {
                return true;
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
        // A system role may map to multiple Discord role IDs (e.g. UNIT_ROLE has one per squad).
        // Use getRolesBySystemRole() to get ALL mapped Discord role IDs.
        $roleMappings = $this->getRolesBySystemRole($role);

        if (empty($roleMappings)) {
            return [];
        }

        // The discord_roles column stores data in two possible formats:
        // 1. Object format (from Bot sync): [{"id": "123", "name": "Admin"}, ...]
        // 2. String format (from Discord OAuth): ["123", "456", ...]
        //
        // We must match BOTH formats using PostgreSQL JSONB @> operator:
        // - Object format: discord_roles @> '[{"id": "123"}]'
        // - String format:  discord_roles @> '"123"' (array contains the string element)
        //
        // Additionally, Discord role IDs are sometimes stored as integers in the
        // object format, so we also check numeric variants.

        $conditions = [];
        $params = [];

        foreach ($roleMappings as $roleMapping) {
            $roleId = (string)($roleMapping['role_id'] ?? '');
            if ($roleId === '') {
                continue;
            }

            // Object format with string id
            $conditions[] = '(discord_roles @> CAST(? AS jsonb) OR discord_roles @> CAST(? AS jsonb) OR discord_roles @> CAST(? AS jsonb))';
            $params[] = '[{"id": "' . $roleId . '"}]';

            // Object format with numeric id (if roleId is numeric)
            if (is_numeric($roleId)) {
                $params[] = '[{"id": ' . $roleId . '}]';
            } else {
                $params[] = '[{"id": "' . $roleId . '"}]'; // fallback, same as string
            }

            // String format: plain array of role ID strings
            $params[] = '"' . $roleId . '"';
        }

        if (empty($conditions)) {
            return [];
        }

        $whereClause = implode(' OR ', $conditions);

        $sql = "SELECT id, username FROM users 
                WHERE locked = false 
                AND ($whereClause)";

        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Get all unlocked users who have a specific Discord role ID in their discord_roles.
     * 
     * Unlike getUsersByRole() which takes a SystemRole enum and resolves all
     * mapped Discord role IDs, this method directly queries by a single Discord
     * role ID. Used for non-system Discord roles (e.g. "Reclute") that are not
     * mapped to any SystemRole enum value.
     *
     * Handles the same two discord_roles formats as getUsersByRole():
     * - Object format: [{"id": "123", "name": "Admin"}, ...]
     * - String format: ["123", "456", ...]
     *
     * @param string $discordRoleId The Discord role ID to match
     * @return array<int, array{id: int, username: string}>
     */
    public function getUsersByDiscordRoleId(string $discordRoleId): array
    {
        if ($discordRoleId === '') {
            return [];
        }

        $roleId = $discordRoleId;

        // Build conditions for both discord_roles formats (same as getUsersByRole)
        $conditions = [];
        $params = [];

        // Object format with string id
        $conditions[] = '(discord_roles @> CAST(? AS jsonb) OR discord_roles @> CAST(? AS jsonb) OR discord_roles @> CAST(? AS jsonb))';
        $params[] = '[{"id": "' . $roleId . '"}]';

        // Object format with numeric id (if roleId is numeric)
        if (is_numeric($roleId)) {
            $params[] = '[{"id": ' . $roleId . '}]';
        } else {
            $params[] = '[{"id": "' . $roleId . '"}]';
        }

        // String format: plain array of role ID strings
        $params[] = '"' . $roleId . '"';

        $whereClause = implode(' OR ', $conditions);

        $sql = "SELECT id, username FROM users 
                WHERE locked = false 
                AND ($whereClause)";

        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Get the Discord role name for a given Discord role ID from role_configurations.
     *
     * @param string $discordRoleId
     * @return string|null The role name, or null if not found
     */
    public function getDiscordRoleName(string $discordRoleId): ?string
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT discord_role_name FROM role_configurations WHERE discord_role_id = ?");
        $stmt->execute([$discordRoleId]);
        $result = $stmt->fetchColumn();
        return $result !== false ? (string)$result : null;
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

    /**
     * Returns a map of discord_role_id => discord_role_name for all
     * role_configurations where discord_role_id IS NOT NULL.
     *
     * @return array<string, string>
     */
    public function getDiscordRoleNameMap(): array
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->query("SELECT discord_role_id, discord_role_name FROM role_configurations WHERE discord_role_id IS NOT NULL");
        $map = [];
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $map[$row['discord_role_id']] = $row['discord_role_name'];
        }
        return $map;
    }

    /**
     * Fetch a single role configuration row by its Discord role ID.
     *
     * @param string $discordRoleId
     * @return array<string,mixed>|null The full row as an associative array, or null if not found
     */
    public function getRoleConfiguration(string $discordRoleId): ?array
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT * FROM role_configurations WHERE discord_role_id = ?");
        $stmt->execute([$discordRoleId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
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
        // Parse discord_roles which can be in two formats:
        // 1. Object format: [{"id": "123", "name": "Admin"}, ...]
        // 2. String format: ["123", "456", ...]
        $userRoles = json_decode($userRolesJson, true) ?: [];
        foreach ($userRoles as $role) {
            if (is_array($role)) {
                $rid = (string)($role['id'] ?? '');
            } else {
                // Plain string format — the role IS the ID
                $rid = (string)$role;
            }
            if ($rid !== '') {
                $userRoleIds[] = $rid;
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

            // Build JSON snippets for matching all discord_roles formats:
            // - Object format with string id: [{"id": "123"}]
            // - Object format with numeric id: [{"id": 123}]
            // - String format: "123"
            $unitConditions = [];
            $unitParams = [];
            $unitConditions[] = '(discord_roles @> CAST(? AS jsonb) OR discord_roles @> CAST(? AS jsonb) OR discord_roles @> CAST(? AS jsonb))';
            $unitParams[] = '[{"id": "' . $unitDiscordRoleId . '"}]';
            if (is_numeric($unitDiscordRoleId)) {
                $unitParams[] = '[{"id": ' . $unitDiscordRoleId . '}]';
            } else {
                $unitParams[] = '[{"id": "' . $unitDiscordRoleId . '"}]';
            }
            $unitParams[] = '"' . $unitDiscordRoleId . '"';

            // Build captain role matching conditions (same three-format approach)
            $captainConditions = [];
            $captainParams = [];
            foreach ($captainDiscordRoleIds as $capRoleId) {
                $captainConditions[] = '(discord_roles @> CAST(? AS jsonb) OR discord_roles @> CAST(? AS jsonb) OR discord_roles @> CAST(? AS jsonb))';
                $captainParams[] = '[{"id": "' . $capRoleId . '"}]';
                if (is_numeric($capRoleId)) {
                    $captainParams[] = '[{"id": ' . $capRoleId . '}]';
                } else {
                    $captainParams[] = '[{"id": "' . $capRoleId . '"}]';
                }
                $captainParams[] = '"' . $capRoleId . '"';
            }
            $captainWhere = implode(' OR ', $captainConditions);

            $sql = "SELECT id, username FROM users
                    WHERE locked = false
                    AND id != ?
                    AND (" . implode(' AND ', $unitConditions) . ")
                    AND ($captainWhere)
                    LIMIT 1";

            $params = array_merge([$userId], $unitParams, $captainParams);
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

