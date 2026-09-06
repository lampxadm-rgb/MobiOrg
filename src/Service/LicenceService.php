<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\AbstractRepository;
use App\Enum\LicenceAssignmentType;
use App\Service\RoleService;
use App\Service\SystemSettingService;

/**
 * LicenceService
 *
 * Vehicle driving licences: licence types created by admins and per-user
 * assignments managed by admins or by Discord roles enabled via the
 * /admin/roles per-row toggle (system_settings key 'licence_assign_roles').
 *
 * Vehicle coverage is one of two modes per licence (see LicenceAssignmentType):
 * - manual: explicit list of scw_vehicles ids (vehicle_ids JSONB)
 * - auto:   career/role/size_class filters (AND across dimensions, OR within
 *           a dimension)
 *
 * Only non-concept vehicles (production_status IS DISTINCT FROM 'in-concept')
 * are ever considered — mirroring the event vehicle assignment rule. A NULL
 * production_status is treated as flight-ready (same defensive default as
 * UserVehicleService).
 */
class LicenceService extends AbstractRepository
{
    /**
     * scw_vehicles.size_class integer → label i18n key.
     * Mirrors $sizeMap in portal/src/Service/ScwService.php.
     */
    public const SIZE_CLASSES = [
        0 => 'snub',
        1 => 'vehicle',
        2 => 'small',
        3 => 'medium',
        4 => 'large',
        5 => 'capital',
    ];

    /** Regex for the licence short code (sigla), e.g. "A1", "B2", "LV". */
    public const CODE_PATTERN = '/^[a-zA-Z0-9]{1,8}$/';

    /** Regex for Unicode emoji / textual icons (🗼, 🚀, ♻️, ⭐). */
    public const ICON_PATTERN = '/^\X{1,16}$/u';

    private SystemSettingService $settings;

    public function __construct()
    {
        parent::__construct();
        $this->settings = new SystemSettingService();
    }

    // =========================================================================
    // Licence CRUD
    // =========================================================================

    /**
     * All licence types ordered by code.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAllLicences(): array
    {
        return $this->fetchAllAssoc(
            "SELECT * FROM licences ORDER BY code ASC"
        );
    }

    /**
     * Single licence by id.
     *
     * @return array<string, mixed>|null
     */
    public function getLicenceById(int $id): ?array
    {
        return $this->fetchAssoc("SELECT * FROM licences WHERE id = :id", ['id' => $id]);
    }

    /**
     * Create a licence. $data keys: code, name, description, icon,
     * assignment_type, vehicle_ids, career_filter, role_filter, size_filter.
     *
     * Returns the new licence id.
     */
    public function createLicence(array $data, int $createdBy): int
    {
        $row = $this->normalizeLicenceData($data);
        $this->execute(
            "INSERT INTO licences (code, name, description, icon, assignment_type,
                                   vehicle_ids, career_filter, role_filter, size_filter, created_by)
             VALUES (:code, :name, :description, :icon, :assignment_type,
                     :vehicle_ids, :career_filter, :role_filter, :size_filter, :created_by)",
            $row + ['created_by' => $createdBy]
        );
        return (int)$this->pdo()->lastInsertId('licences_id_seq');
    }

    /**
     * Update a licence. Same $data keys as createLicence().
     */
    public function updateLicence(int $id, array $data): bool
    {
        $row = $this->normalizeLicenceData($data);
        $stmt = $this->execute(
            "UPDATE licences
             SET code = :code, name = :name, description = :description,
                 icon = :icon, assignment_type = :assignment_type,
                 vehicle_ids = :vehicle_ids, career_filter = :career_filter,
                 role_filter = :role_filter, size_filter = :size_filter,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :id",
            $row + ['id' => $id]
        );
        return $stmt->rowCount() > 0;
    }

    public function deleteLicence(int $id): bool
    {
        $stmt = $this->execute("DELETE FROM licences WHERE id = :id", ['id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Is the licence code free (excludes a licence id when updating)?
     */
    public function codeExists(string $code, ?int $exceptLicenceId = null): bool
    {
        if ($exceptLicenceId !== null) {
            return $this->exists(
                "SELECT 1 FROM licences WHERE code = :code AND id <> :id",
                ['code' => $code, 'id' => $exceptLicenceId]
            );
        }
        return $this->exists("SELECT 1 FROM licences WHERE code = :code", ['code' => $code]);
    }

    /**
     * Normalize + validate licence payload. Shared by create/update.
     *
     * @return array<string, mixed>
     * @throws \InvalidArgumentException on invalid payload
     */
    private function normalizeLicenceData(array $data): array
    {
        $code = strtoupper(trim((string)($data['code'] ?? '')));
        if (!preg_match(self::CODE_PATTERN, $code)) {
            throw new \InvalidArgumentException(trans('licences.errors.invalid_code'));
        }

        $name = trim((string)($data['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100) {
            throw new \InvalidArgumentException(trans('licences.errors.invalid_name'));
        }

        $description = trim((string)($data['description'] ?? ''));
        if (mb_strlen($description) > 2000) {
            throw new \InvalidArgumentException(trans('licences.errors.invalid_description'));
        }

        $icon = trim((string)($data['icon'] ?? '🪪'));
        if (!preg_match(self::ICON_PATTERN, $icon)) {
            throw new \InvalidArgumentException(trans('licences.errors.invalid_icon'));
        }
        // Strip control characters — keep printable emoji/textual icons only
        $icon = preg_replace('/[\x{0000}-\x{0008}\x{000B}-\x{001F}\x{007F}]/u', '', $icon);
        if ($icon === '') {
            $icon = '🪪';
        }

        $type = LicenceAssignmentType::tryFrom((string)($data['assignment_type'] ?? 'manual'))
            ?? LicenceAssignmentType::MANUAL;

        $vehicleIds = array_values(array_unique(array_map('intval', (array)($data['vehicle_ids'] ?? []))));
        $vehicleIds = array_values(array_filter($vehicleIds, fn($v) => $v > 0));

        $careers = $this->normalizeStringList($data['career_filter'] ?? []);
        $roles = $this->normalizeStringList($data['role_filter'] ?? []);
        $sizes = array_values(array_unique(array_map('intval', (array)($data['size_filter'] ?? []))));
        $sizes = array_values(array_filter($sizes, fn($s) => array_key_exists($s, self::SIZE_CLASSES)));

        if ($type === LicenceAssignmentType::AUTO && $careers === [] && $roles === [] && $sizes === []) {
            throw new \InvalidArgumentException(trans('licences.errors.auto_requires_filter'));
        }

        return [
            'code'            => $code,
            'name'            => $name,
            'description'     => $description !== '' ? $description : null,
            'icon'            => $icon,
            'assignment_type' => $type->value,
            'vehicle_ids'     => json_encode($vehicleIds),
            'career_filter'   => json_encode($careers),
            'role_filter'     => json_encode($roles),
            'size_filter'     => json_encode($sizes),
        ];
    }

    /**
     * @param array<int|string, mixed> $values
     * @return array<int, string>
     */
    private function normalizeStringList(array $values): array
    {
        $out = [];
        foreach ($values as $v) {
            $s = trim((string)$v);
            if ($s !== '' && mb_strlen($s) <= 128) {
                $out[] = $s;
            }
        }
        return array_values(array_unique($out));
    }

    // =========================================================================
    // Vehicle sources / filters
    // =========================================================================

    /**
     * Selectable vehicles for the manual licence picker — non-concept only.
     *
     * DISTINCT ON (name) collapses duplicate rows (real rows vs ship-matrix
     * stubs) preferring rows with a UUID, mirroring UserVehicleService::getAllVehicles().
     * NULL production_status is treated as flight-ready (kept).
     *
     * @return array<int, array<string, mixed>> rows with id, name
     */
    public function getSelectableVehicles(): array
    {
        return $this->fetchAllAssoc("
            SELECT DISTINCT ON (name) id, name
            FROM scw_vehicles
            WHERE production_status IS DISTINCT FROM 'in-concept'
            ORDER BY name ASC, (uuid IS NOT NULL) DESC, id ASC
        ");
    }

    /**
     * Distinct careers among non-concept vehicles (for the auto filter UI).
     *
     * @return array<int, string>
     */
    public function getDistinctCareers(): array
    {
        return array_column(
            $this->fetchAllAssoc("
                SELECT DISTINCT career FROM scw_vehicles
                WHERE production_status IS DISTINCT FROM 'in-concept'
                  AND career IS NOT NULL AND career <> ''
                ORDER BY career ASC
            "),
            'career'
        );
    }

    /**
     * Distinct roles among non-concept vehicles (for the auto filter UI).
     *
     * @return array<int, string>
     */
    public function getDistinctRoles(): array
    {
        return array_column(
            $this->fetchAllAssoc("
                SELECT DISTINCT role FROM scw_vehicles
                WHERE production_status IS DISTINCT FROM 'in-concept'
                  AND role IS NOT NULL AND role <> ''
                ORDER BY role ASC
            "),
            'role'
        );
    }

    /**
     * Live preview of the vehicles matching the auto filters (non-concept).
     * AND across dimensions (career/role/size), OR within a dimension.
     *
     * @param array<int, string> $careers
     * @param array<int, string> $roles
     * @param array<int, int>    $sizes
     * @return array<int, array<string, mixed>> rows with id, name
     */
    public function previewVehicles(array $careers, array $roles, array $sizes): array
    {
        [$where, $params] = $this->buildAutoFilterSql($careers, $roles, $sizes);
        return $this->fetchAllAssoc("
            SELECT DISTINCT ON (name) id, name
            FROM scw_vehicles
            WHERE production_status IS DISTINCT FROM 'in-concept'
                  {$where}
            ORDER BY name ASC, (uuid IS NOT NULL) DESC, id ASC
        ", $params);
    }

    /**
     * Safe AND/OR filter builder using IN with individually bound params.
     * PDO pgsql does not support binding arrays, so each dimension expands to
     * an IN (...) list with named placeholders. Empty dimension = no
     * constraint on that dimension.
     *
     * @param array<int, string> $careers
     * @param array<int, string> $roles
     * @param array<int, int>    $sizes
     * @return array{0: string, 1: array<string, mixed>} [sql, params]
     */
    private function buildAutoFilterSql(array $careers, array $roles, array $sizes): array
    {
        $conditions = [];
        $params = [];

        $careers = array_values(array_unique(array_filter(array_map('strval', $careers), fn($c) => $c !== '')));
        $roles = array_values(array_unique(array_filter(array_map('strval', $roles), fn($r) => $r !== '')));
        $sizes = array_values(array_unique(array_filter(array_map('intval', $sizes), fn($s) => array_key_exists($s, self::SIZE_CLASSES))));

        if ($careers !== []) {
            $placeholders = [];
            foreach ($careers as $i => $career) {
                $key = 'career_' . $i;
                $placeholders[] = ':' . $key;
                $params[$key] = $career;
            }
            $conditions[] = 'career IN (' . implode(', ', $placeholders) . ')';
        }
        if ($roles !== []) {
            $placeholders = [];
            foreach ($roles as $i => $role) {
                $key = 'role_' . $i;
                $placeholders[] = ':' . $key;
                $params[$key] = $role;
            }
            $conditions[] = 'role IN (' . implode(', ', $placeholders) . ')';
        }
        if ($sizes !== []) {
            $placeholders = [];
            foreach ($sizes as $i => $size) {
                $key = 'size_' . $i;
                $placeholders[] = ':' . $key;
                $params[$key] = $size;
            }
            $conditions[] = 'size_class IN (' . implode(', ', $placeholders) . ')';
        }

        $sql = $conditions === [] ? '' : 'AND ' . implode(' AND ', $conditions);
        return [$sql, $params];
    }

    /**
     * Resolve the vehicle list of a single licence.
     * Manual: ids from JSONB, silently skipping ids that no longer resolve
     *         (stale after a SCW re-sync). Auto: filter query.
     *
     * @return array<int, array<string, mixed>> rows with id, name
     */
    public function getVehiclesForLicence(array $licence): array
    {
        $type = LicenceAssignmentType::tryFrom((string)($licence['assignment_type'] ?? 'manual'))
            ?? LicenceAssignmentType::MANUAL;

        if ($type === LicenceAssignmentType::AUTO) {
            return $this->previewVehicles(
                $this->jsonArray($licence['career_filter'] ?? []),
                $this->jsonArray($licence['role_filter'] ?? []),
                array_map('intval', $this->jsonArray($licence['size_filter'] ?? []))
            );
        }

        $ids = array_map('intval', $this->jsonArray($licence['vehicle_ids'] ?? []));
        if ($ids === []) {
            return [];
        }
        return $this->getVehiclesByIds($ids);
    }

    /**
     * Non-concept vehicles matching a list of scw_vehicles ids (stale ids
     * resolve to NULL names and are silently skipped).
     *
     * @param array<int, int> $ids
     * @return array<int, array<string, mixed>>
     */
    public function getVehiclesByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
        if ($ids === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $key = 'vid_' . $i;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }

        $rows = $this->fetchAllAssoc("
            SELECT v.id, v.name
            FROM scw_vehicles v
            WHERE v.id IN (" . implode(', ', $placeholders) . ")
              AND v.production_status IS DISTINCT FROM 'in-concept'
            ORDER BY v.name ASC
        ", $params);

        // DISTINCT ON (name) is not applicable with an explicit id list (it
        // would collapse legitimately distinct ids); dedup by name manually
        // preferring the first row per name (already ordered by name).
        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            $name = (string)$row['name'];
            if (isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;
            $out[] = $row;
        }
        return $out;
    }

    /**
     * Batch vehicle resolution for the /licences catalogue and the members
     * list: one query for all manual licences' ids, one for auto licences.
     *
     * @param array<int, array<string, mixed>> $licences
     * @return array<int, array<int, array<string, mixed>>> licence_id => vehicle rows
     */
    public function getVehiclesForLicencesBatch(array $licences): array
    {
        $out = [];
        $manualIds = [];
        $autoLicences = [];

        foreach ($licences as $licence) {
            $out[(int)$licence['id']] = [];
            $type = LicenceAssignmentType::tryFrom((string)($licence['assignment_type'] ?? 'manual'))
                ?? LicenceAssignmentType::MANUAL;
            if ($type === LicenceAssignmentType::AUTO) {
                $autoLicences[] = $licence;
            } else {
                foreach (array_map('intval', $this->jsonArray($licence['vehicle_ids'] ?? [])) as $vid) {
                    $manualIds[] = $vid;
                }
            }
        }

        // Manual: one query for the union of ids, then distribute by id -> name.
        if ($manualIds !== []) {
            $byId = [];
            foreach ($this->getVehiclesByIds($manualIds) as $row) {
                $byId[(int)$row['id']] = $row;
            }
            foreach ($licences as $licence) {
                $type = LicenceAssignmentType::tryFrom((string)($licence['assignment_type'] ?? 'manual'))
                    ?? LicenceAssignmentType::MANUAL;
                if ($type !== LicenceAssignmentType::MANUAL) {
                    continue;
                }
                foreach (array_map('intval', $this->jsonArray($licence['vehicle_ids'] ?? [])) as $vid) {
                    if (isset($byId[$vid])) {
                        $out[(int)$licence['id']][] = $byId[$vid];
                    }
                }
            }
        }

        // Auto: per-licence filter query (typically few auto licences).
        foreach ($autoLicences as $licence) {
            $out[(int)$licence['id']] = $this->previewVehicles(
                $this->jsonArray($licence['career_filter'] ?? []),
                $this->jsonArray($licence['role_filter'] ?? []),
                array_map('intval', $this->jsonArray($licence['size_filter'] ?? []))
            );
        }

        return $out;
    }

    /**
     * Decode a JSONB column value (already-decoded array or JSON string).
     *
     * @return array<int, mixed>
     */
    public function jsonArray(mixed $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return array_values($decoded);
            }
        }
        return [];
    }

    // =========================================================================
    // Assignments
    // =========================================================================

    /**
     * Assign a licence to a user. Idempotent (ON CONFLICT DO NOTHING).
     *
     * @return bool true if a new row was created, false if already assigned
     */
    public function assignLicence(int $userId, int $licenceId, int $assignedBy): bool
    {
        $stmt = $this->execute(
            "INSERT INTO user_licences (user_id, licence_id, assigned_by)
             VALUES (:user_id, :licence_id, :assigned_by)
             ON CONFLICT (user_id, licence_id) DO NOTHING",
            ['user_id' => $userId, 'licence_id' => $licenceId, 'assigned_by' => $assignedBy]
        );
        return $stmt->rowCount() > 0;
    }

    /**
     * Revoke a licence from a user.
     */
    public function revokeLicence(int $userId, int $licenceId): bool
    {
        $stmt = $this->execute(
            "DELETE FROM user_licences WHERE user_id = :user_id AND licence_id = :licence_id",
            ['user_id' => $userId, 'licence_id' => $licenceId]
        );
        return $stmt->rowCount() > 0;
    }

    /**
     * Licences assigned to one user (join with licence details).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLicencesForUser(int $userId): array
    {
        return $this->fetchAllAssoc("
            SELECT l.*, ul.assigned_at, ul.assigned_by
            FROM user_licences ul
            JOIN licences l ON l.id = ul.licence_id
            WHERE ul.user_id = :user_id
            ORDER BY l.code ASC
        ", ['user_id' => $userId]);
    }

    /**
     * Batch licence lookup for the members list.
     *
     * @param array<int, int> $userIds
     * @return array<int, array<int, array<string, mixed>>> user_id => licence rows (l.*)
     */
    public function getLicencesForUsers(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), fn($i) => $i > 0)));
        if ($userIds === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach ($userIds as $i => $id) {
            $key = 'uid_' . $i;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }

        $out = array_fill_keys($userIds, []);
        foreach ($this->fetchAllAssoc("
            SELECT ul.user_id, l.*
            FROM user_licences ul
            JOIN licences l ON l.id = ul.licence_id
            WHERE ul.user_id IN (" . implode(', ', $placeholders) . ")
            ORDER BY l.code ASC
        ", $params) as $row) {
            $out[(int)$row['user_id']][] = $row;
        }
        return $out;
    }

    /**
     * Licence holders for the admin assign modal (join user + assigner info).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLicenceHolders(int $licenceId): array
    {
        return $this->fetchAllAssoc("
            SELECT ul.id, ul.user_id, ul.assigned_at, ul.assigned_by,
                   u.username AS user_username, u.display_name AS user_display_name,
                   a.username AS assigner_username
            FROM user_licences ul
            JOIN users u ON u.id = ul.user_id
            LEFT JOIN users a ON a.id = ul.assigned_by
            WHERE ul.licence_id = :licence_id
            ORDER BY u.username ASC
        ", ['licence_id' => $licenceId]);
    }

    /**
     * Resolve a user id by username (for the assign autocomplete).
     */
    public function findUserIdByUsername(string $username): ?int
    {
        $id = $this->fetchColumn(
            "SELECT id FROM users WHERE LOWER(username) = LOWER(:username) LIMIT 1",
            ['username' => $username]
        );
        return $id !== null ? (int)$id : null;
    }

    // =========================================================================
    // Assigner roles (per-row toggle in /admin/roles)
    // =========================================================================

    /**
     * Discord role ids allowed to assign licences (CSV in system_settings
     * 'licence_assign_roles'). Admins are always allowed (checked separately
     * via user_can(ADMIN)) — never stored here.
     *
     * @return array<int, string>
     */
    public function getAssignerRoleIds(): array
    {
        $csv = $this->settings->get('licence_assign_roles', '') ?? '';
        return array_values(array_filter(array_map('trim', explode(',', $csv)), fn($r) => $r !== ''));
    }

    /**
     * Add/remove a Discord role from the assigner list (toggle in /admin/roles).
     * Persists an empty string when the list becomes empty (key removed by
     * SystemSettingService on null — we keep '' to preserve the row).
     */
    public function setAssignerFlag(string $discordRoleId, bool $enabled): void
    {
        if ($discordRoleId === '') {
            return;
        }
        $roles = $this->getAssignerRoleIds();
        if ($enabled) {
            if (!in_array($discordRoleId, $roles, true)) {
                $roles[] = $discordRoleId;
            }
        } else {
            $roles = array_values(array_filter($roles, fn($r) => $r !== $discordRoleId));
        }
        $this->settings->set('licence_assign_roles', $roles === [] ? '' : implode(',', $roles));
    }

    /**
     * Can the current user assign licences? ADMIN always; otherwise the user
     * must hold one of the enabled Discord roles.
     *
     * @param array<int, mixed> $userRoles raw $_SESSION['user_roles'] array
     */
    public function userCanAssign(array $userRoles): bool
    {
        if (user_can(\App\Enum\SystemRole::ADMIN)) {
            return true;
        }
        $enabled = $this->getAssignerRoleIds();
        if ($enabled === []) {
            return false;
        }
        $roleService = new RoleService();
        return $roleService->userHasDiscordRoleId($userRoles, $enabled);
    }
}