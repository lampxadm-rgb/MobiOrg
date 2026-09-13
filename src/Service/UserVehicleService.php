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

    /**
     * Production statuses that mean the vehicle is flyable in-game right now.
     * Vehicles in ANY other status (e.g. 'in-concept', 'in-production',
     * 'announced') are not flyable and therefore receive loaners, mirroring
     * the in-game pledge loaner assignment. A vehicle with NULL status is
     * treated as flyable (defensive default — no loaner).
     *
     * Keep in sync with the NOT IN (...) list in getLoanerVehicleIds().
     */
    private const FLIGHT_READY_STATUSES = ['flight-ready', 'ready', 'released'];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getUserVehicles(int $userId): array
    {
        $pdo = $this->db->getConnection();
        // loaner_source_names (2026-09-05): aggregated label for the loaner row —
        // the names of ALL concept pledge vehicles of the user that currently
        // sponsor this loaner (e.g. "Hull D, Hull E" for a shared Hull C
        // loaner). Computed for loaner rows only (ON uv.loaner_source_id IS NOT
        // NULL) via a LATERAL join: it walks the user's pledge rows whose
        // vehicle passes the concept gate and whose raw_json->'loaner' array
        // contains this row's vehicle uuid. string_agg gives a deterministic
        // comma-separated list ordered by name. loaner_source_name (single
        // parent) is kept as fallback for rows whose source points at data the
        // gate no longer recognises (visible until the next loaner sync).
        $flightReady = implode("','", self::FLIGHT_READY_STATUSES);
        $stmt = $pdo->prepare("
            SELECT uv.*, v.name as vehicle_name, v.photo_url AS photo, parent_v.name as loaner_source_name,
                   sponsors.loaner_source_names
            FROM users_vehicles uv 
            JOIN scw_vehicles v ON uv.vehicle = v.id 
            LEFT JOIN users_vehicles parent_uv ON uv.loaner_source_id = parent_uv.id
            LEFT JOIN scw_vehicles parent_v ON parent_uv.vehicle = parent_v.id
            LEFT JOIN LATERAL (
                SELECT string_agg(pv.name, ', ' ORDER BY pv.name) AS loaner_source_names
                FROM users_vehicles puv
                JOIN scw_vehicles pv ON pv.id = puv.vehicle
                WHERE puv.user_id = uv.user_id
                  AND puv.loaner_source_id IS NULL
                  AND pv.production_status IS NOT NULL
                  AND pv.production_status NOT IN ('{$flightReady}')
                  AND EXISTS (
                      SELECT 1
                      FROM jsonb_array_elements(COALESCE(pv.raw_json->'loaner', '[]'::jsonb)) AS le
                      WHERE (le->>'uuid')::uuid = v.uuid
                  )
            ) sponsors ON uv.loaner_source_id IS NOT NULL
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

        /**
     * Org fleet view: ALL vehicles of ALL users, grouped by vehicle.
     *
     * Returns one entry per distinct vehicle (grouped by scw_vehicles.id)
     * with its metadata (name, photo, manufacturer, size) plus the full list
     * of owner rows. Loaner rows are included as owner entries with
     * is_loaner=true (a user can appear twice for the same vehicle — own
     * pledge/in-game row plus a loaner row coexist by design).
     *
     * Structure per vehicle:
     * [
     *   'vehicle' => ['vehicle_id', 'name', 'photo', 'manufacturer_name',
     *                'manufacturer_code', 'size_class', 'production_status'],
     *   'owners'  => [['user_id', 'username', 'is_loaner', 'pledge'], ...],
     *   'total'        => total owner rows (direct + loaner),
     *   'loaner_count' => owner rows that are loaners,
     * ]
     *
     * Sorted by manufacturer name, then vehicle name (SQL), owners sorted
     * by username. Excludes concept stubs implicitly: users_vehicles rows can
     * only be created through the add-vehicle dropdown / loaner resolution,
     * both of which prefer real (uuid) rows.
     *
     * Filters (2026-09-13): pledge rows are ALWAYS included. The two flags
     * control loaner rows and own in-game rows (pledge = 0, not a loaner)
     * respectively. A vehicle whose every owner row is filtered out simply
     * disappears from the result. Counts (total/loaner_count) reflect the
     * filtered rows, so the UI badges stay consistent with what is shown.
     */
    public function getFleetGroupedByVehicle(bool $includeLoaners = true, bool $includeInGame = true): array
    {
        $conditions = [];
        if (!$includeLoaners) {
            $conditions[] = 'uv.loaner_source_id IS NULL';
        }
        if (!$includeInGame) {
            // Exclude own in-game rows, but keep pledges AND loaners (a loaner
            // row is granted by a pledge — the sponsor stays visible either way).
            $conditions[] = '(uv.pledge = 1 OR uv.loaner_source_id IS NOT NULL)';
        }
        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $pdo = $this->db->getConnection();
        $stmt = $pdo->prepare("
            SELECT v.id AS vehicle_id, v.name, v.photo_url AS photo,
                   v.manufacturer_name, v.manufacturer_code, v.size_class,
                   v.production_status,
                   u.id AS user_id, u.username,
                   (uv.loaner_source_id IS NOT NULL) AS is_loaner,
                   uv.pledge
            FROM users_vehicles uv
            JOIN scw_vehicles v ON uv.vehicle = v.id
            JOIN users u ON u.id = uv.user_id
            {$where}
            ORDER BY v.manufacturer_name ASC NULLS LAST, v.name ASC, u.username ASC
        ");
        $stmt->execute();

        $fleet = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $vehicleId = (int)$row['vehicle_id'];
            if (!isset($fleet[$vehicleId])) {
                $fleet[$vehicleId] = [
                    'vehicle' => [
                        'vehicle_id'        => $vehicleId,
                        'name'              => $row['name'],
                        'photo'             => $row['photo'],
                        'manufacturer_name' => $row['manufacturer_name'],
                        'manufacturer_code' => $row['manufacturer_code'],
                        'size_class'        => $row['size_class'],
                        'production_status' => $row['production_status'],
                    ],
                    'owners'      => [],
                    'total'       => 0,
                    'loaner_count' => 0,
                ];
            }
            $isLoaner = (bool)$row['is_loaner'];
            $fleet[$vehicleId]['owners'][] = [
                'user_id'   => (int)$row['user_id'],
                'username'  => $row['username'],
                'is_loaner' => $isLoaner,
                'pledge'    => (bool)$row['pledge'],
            ];
            $fleet[$vehicleId]['total']++;
            if ($isLoaner) {
                $fleet[$vehicleId]['loaner_count']++;
            }
        }

        return array_values($fleet);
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
                
                // Look up loaners from API-sourced raw_json data (by vehicle uuid).
                // getLoanerVehicleIds() applies the concept gate — flight-ready
                // parents get no loaners even if the API still carries a stale
                // loaner array.
                $loanerIds = $this->getLoanerVehicleIds($pdo, $vehicleId);
                
                if (!empty($loanerIds)) {
                    $loanersStr = implode(',', $loanerIds);
                    $pdo->prepare("UPDATE users_vehicles SET has_loaner = ? WHERE id = ?")->execute([$loanersStr, $newId]);
                    
                    // Dedup (2026-09-05): a loaner vehicle is granted only ONCE
                    // per user, mirroring the in-game behaviour — multiple
                    // concept pledges sharing the same loaner (e.g. Hull D and
                    // Hull E both loan a Hull C) produce a single loaner row.
                    // An existing loaner row from another parent is skipped;
                    // ON CONFLICT DO NOTHING is a backstop for races and for
                    // DBs where the partial unique index exists.
                    $stmtExists = $pdo->prepare(
                        "SELECT 1 FROM users_vehicles WHERE user_id = ? AND vehicle = ? AND loaner_source_id IS NOT NULL"
                    );
                    $stmtInsL = $pdo->prepare(
                        "INSERT INTO users_vehicles (user_id, vehicle, pledge, loaner_source_id) VALUES (?, ?, 0, ?) ON CONFLICT DO NOTHING"
                    );
                    foreach ($loanerIds as $lId) {
                        $stmtExists->execute([$userId, (int)$lId]);
                        if ($stmtExists->fetchColumn() !== false) {
                            continue; // loaner already granted by another parent
                        }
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

        // Server-side guard (the UI button is already disabled): loaner rows
        // cannot be removed directly — their lifecycle is owned by the parent.
        $stmtCheck = $pdo->prepare("SELECT loaner_source_id FROM users_vehicles WHERE id = :id AND user_id = :uid");
        $stmtCheck->execute([':id' => $userVehicleId, ':uid' => $userId]);
        $row = $stmtCheck->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new Exception(trans('vehicles.errors.not_found'));
        }
        if ($row['loaner_source_id'] !== null) {
            throw new Exception(trans('vehicles.cannot_remove_loaner'));
        }

        // Dedup-aware deletion (2026-09-05): a loaner row survives the removal
        // of one of its parents if ANOTHER concept pledge of the same user
        // still generates it (in-game the loaner stays granted). Before the
        // CASCADE removes the children of this row, re-point each surviving
        // loaner to another valid sponsor (oldest pledge row first).
        $stmtChildren = $pdo->prepare(
            "SELECT c.id AS child_id, c.vehicle AS loaner_vehicle
               FROM users_vehicles c
              WHERE c.loaner_source_id = :pid"
        );
        $stmtChildren->execute([':pid' => $userVehicleId]);
        $children = $stmtChildren->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($children)) {
            $stmtReparent = $pdo->prepare(
                "UPDATE users_vehicles SET loaner_source_id = :sponsor WHERE id = :child"
            );
            foreach ($children as $child) {
                $sponsor = $this->findAlternateSponsorRowId($pdo, $userId, $userVehicleId, (int)$child['loaner_vehicle']);
                if ($sponsor !== null) {
                    $stmtReparent->execute([':sponsor' => $sponsor, ':child' => (int)$child['child_id']]);
                }
                // No alternate sponsor → leave the row: the parent DELETE
                // CASCADE below removes it (correct behaviour).
            }
        }

        // CASCADES in PostgreSQL remove the remaining loaner records automatically.
        $stmt = $pdo->prepare("DELETE FROM users_vehicles WHERE id = :id AND user_id = :uid");
        $stmt->execute([':id' => $userVehicleId, ':uid' => $userId]);
        
        if ($stmt->rowCount() === 0) {
            throw new Exception(trans('vehicles.errors.not_found'));
        }
    }

    /**
     * Find another pledge row of the user that still sponsors the given loaner
     * vehicle (used by removeVehicle() to re-parent loaner rows that survive
     * the removal of one of their parents).
     *
     * A sponsor is a row (loaner_source_id IS NULL, id != excludedId) whose
     * vehicle passes the concept gate AND whose raw_json->'loaner' array
     * contains the loaner vehicle's uuid. The oldest row (lowest id) wins,
     * giving a deterministic primary sponsor for lifecycle + display.
     *
     * @param PDO $pdo Database connection
     * @param int $userId The user owning the fleet
     * @param int $excludedId The users_vehicles.id being removed (old parent)
     * @param int $loanerVehicleId scw_vehicles.id of the loaner vehicle row
     * @return int|null users_vehicles.id of the new sponsor, or null if none
     */
    private function findAlternateSponsorRowId(PDO $pdo, int $userId, int $excludedId, int $loanerVehicleId): ?int
    {
        $flightReady = implode("','", self::FLIGHT_READY_STATUSES);
        $stmt = $pdo->prepare(
            "SELECT p.id\n"
            . "               FROM users_vehicles p\n"
            . "               JOIN scw_vehicles pv ON pv.id = p.vehicle\n"
            . "               JOIN scw_vehicles lv ON lv.id = :loaner_vid\n"
            . "              WHERE p.user_id = :uid\n"
            . "                AND p.id <> :excluded\n"
            . "                AND p.loaner_source_id IS NULL\n"
            . "                AND pv.production_status IS NOT NULL\n"
            . "                AND pv.production_status NOT IN ('{$flightReady}')\n"
            . "                AND EXISTS (\n"
            . "                    SELECT 1\n"
            . "                      FROM jsonb_array_elements(COALESCE(pv.raw_json->'loaner', '[]'::jsonb)) AS le\n"
            . "                     WHERE (le->>'uuid')::uuid = lv.uuid\n"
            . "                )\n"
            . "              ORDER BY p.id ASC\n"
            . "              LIMIT 1"
        );
        $stmt->execute([
            ':loaner_vid' => $loanerVehicleId,
            ':uid' => $userId,
            ':excluded' => $excludedId,
        ]);
        $sponsorId = $stmt->fetchColumn();
        return $sponsorId === false ? null : (int)$sponsorId;
    }

    /**
     * Re-sync the user's loaner rows against the API-sourced loaner data.
     *
     * Global algorithm (rewritten 2026-09-05 — previously a per-parent diff):
     *
     * 1. Load every pledge row of the user. For each, resolve its loaners via
     *    getLoanerVehicleIds() (concept-gated). This produces a map
     *    loanerVehicleId → [sponsoring parent row ids] and the union U of all
     *    loaner vehicles.
     * 2. Load the user's existing loaner rows (loaner_source_id IS NOT NULL).
     * 3. Rows whose vehicle ∉ U are deleted (stale loaners: the parent became
     *    flight-ready, was removed, or the API data changed).
     * 4. Each vehicle in U without an existing row is inserted exactly once
     *    (dedup — one loaner row per (user, vehicle), regardless of how many
     *    concept parents sponsor it). ON CONFLICT DO NOTHING is a backstop.
     * 5. Rows whose vehicle ∈ U but whose loaner_source_id is no longer a
     *    valid sponsor are re-pointed to the oldest valid sponsor.
     * 6. Every parent's has_loaner cache is refreshed (also clears stale
     *    caches on parents that no longer generate loaners, e.g. ones that
     *    became flight-ready since the last sync).
     *
     * The algorithm MUST be global (not per-parent): a per-parent diff would
     * fight the one-row-per-loaner invariant, since two parents share the
     * ownership of a single deduplicated loaner row.
     *
     * @param int $userId The user owning the fleet
     * @return int Number of parent pledge rows whose loaner set changed
     */
    public function updateLoaners(int $userId): int
    {
        $pdo = $this->db->getConnection();
        try {
            $pdo->beginTransaction();

            // --- 1. Resolve loaners for every pledge row (concept-gated) ---
            $stmt = $pdo->prepare(
                "SELECT uv.id, uv.vehicle, uv.has_loaner\n"
                . "               FROM users_vehicles uv\n"
                . "              WHERE uv.user_id = :uid AND uv.pledge = 1"
            );
            $stmt->execute([':uid' => $userId]);
            $pledgedVehicles = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $sponsorMap = [];   // loanerVehicleId => [parentRowId, ...]
            $parentLoaners = []; // parentRowId => [loanerVehicleId, ...]
            $unionLoanerIds = []; // all loaner vehicle ids (union)

            foreach ($pledgedVehicles as $pv) {
                $parentId = (int)$pv['id'];
                $vehicleId = (int)$pv['vehicle'];

                // Get loaners from API-sourced raw_json data (concept-gated).
                $realLoaners = $this->getLoanerVehicleIds($pdo, $vehicleId);

                $parentLoaners[$parentId] = $realLoaners;
                foreach ($realLoaners as $vid) {
                    $sponsorMap[$vid][] = $parentId;
                    $unionLoanerIds[$vid] = true;
                }
            }

            // --- 2. Load existing loaner rows ---
            $stmtCurr = $pdo->prepare(
                "SELECT id, vehicle, loaner_source_id FROM users_vehicles\n"
                . "               WHERE user_id = :uid AND loaner_source_id IS NOT NULL"
            );
            $stmtCurr->execute([':uid' => $userId]);
            $existingLoanerRows = $stmtCurr->fetchAll(PDO::FETCH_ASSOC);

            $existingByVehicle = []; // loanerVehicleId => row
            foreach ($existingLoanerRows as $lrow) {
                $existingByVehicle[(int)$lrow['vehicle']] = [
                    'id' => (int)$lrow['id'],
                    'loaner_source_id' => (int)$lrow['loaner_source_id'],
                ];
            }

            // --- 3. Delete stale loaner rows (vehicle no longer sponsored) ---
            $toDeleteIds = [];
            foreach ($existingByVehicle as $vid => $info) {
                if (!isset($unionLoanerIds[$vid])) {
                    $toDeleteIds[] = $info['id'];
                }
            }
            if (!empty($toDeleteIds)) {
                $placeholders = implode(',', array_fill(0, count($toDeleteIds), '?'));
                $pdo->prepare("DELETE FROM users_vehicles WHERE id IN ($placeholders)")->execute($toDeleteIds);
                foreach ($toDeleteIds as $delId) {
                    // Keep the in-memory map consistent for step 5 below.
                    foreach ($existingByVehicle as $vid => $info) {
                        if ($info['id'] === $delId) {
                            unset($existingByVehicle[$vid]);
                        }
                    }
                }
            }

            // --- 4. Insert missing loaner rows (dedup: one per vehicle) ---
            $stmtIns = $pdo->prepare(
                "INSERT INTO users_vehicles (user_id, vehicle, pledge, loaner_source_id)\n"
                . "               VALUES (?, ?, 0, ?) ON CONFLICT DO NOTHING"
            );
            foreach (array_keys($unionLoanerIds) as $vid) {
                if (isset($existingByVehicle[$vid])) {
                    continue; // already granted — never duplicate
                }
                $sponsors = $sponsorMap[$vid];
                sort($sponsors); // oldest sponsor row first (deterministic)
                $stmtIns->execute([$userId, (int)$vid, (int)$sponsors[0]]);
            }

            // --- 5. Re-point rows whose parent is no longer a valid sponsor ---
            // A source is valid if the parent row still exists, still sponsors
            // the loaner (vehicle ∈ its current loaner set), and the row itself
            // was not just deleted above.
            $stmtUpdate = $pdo->prepare(
                "UPDATE users_vehicles SET loaner_source_id = ? WHERE id = ?"
            );
            foreach ($existingByVehicle as $vid => $info) {
                $sponsors = $sponsorMap[$vid] ?? [];
                if (in_array($info['loaner_source_id'], $sponsors, true)) {
                    continue; // current source is still valid
                }
                if (empty($sponsors)) {
                    continue; // should not happen (step 3 deleted those rows)
                }
                sort($sponsors);
                $stmtUpdate->execute([(int)$sponsors[0], $info['id']]);
            }

            // --- 6. Refresh has_loaner cache on every parent ---
            $updatedCount = 0;
            $stmtCache = $pdo->prepare("UPDATE users_vehicles SET has_loaner = ? WHERE id = ?");
            foreach ($pledgedVehicles as $pv) {
                $parentId = (int)$pv['id'];
                $newHasLoaner = !empty($parentLoaners[$parentId])
                    ? implode(',', $parentLoaners[$parentId])
                    : null;
                if ($pv['has_loaner'] !== $newHasLoaner) {
                    $stmtCache->execute([$newHasLoaner, $parentId]);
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
     * IMPORTANT — concept gate (2026-09-05): the SCW API keeps stale `loaner`
     * arrays on vehicles that are now flight-ready (e.g. Zeus Mk II ES, Idris-P,
     * MOLE — their loaner data predates their in-game release and is no longer
     * assigned in-game). Loaners are therefore ONLY resolved for vehicles whose
     * production_status is NOT flight-ready (see FLIGHT_READY_STATUSES). A NULL
     * production_status is treated as flight-ready (no loaner). This mirrors the
     * in-game rule: loaners are only granted for pledges that cannot be flown.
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
        // null/missing loaner arrays (treated as empty). The production_status
        // gate skips flight-ready parents whose stale API loaner data must not
        // be assigned (values are class constants — safe to inline).
        $flightReady = implode("','", self::FLIGHT_READY_STATUSES);
        $stmt = $pdo->prepare(
            "SELECT lv.id\n"
            . "             FROM scw_vehicles v\n"
            . "             CROSS JOIN LATERAL jsonb_array_elements(\n"
            . "                 COALESCE(v.raw_json->'loaner', '[]'::jsonb)\n"
            . "             ) AS loaner_elem\n"
            . "             JOIN scw_vehicles lv ON lv.uuid = (loaner_elem->>'uuid')::uuid\n"
            . "             WHERE v.id = ?\n"
            . "               AND v.production_status IS NOT NULL\n"
            . "               AND v.production_status NOT IN ('{$flightReady}')"
        );
        $stmt->execute([$vehicleId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

}
