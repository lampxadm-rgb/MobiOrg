<?php
declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Model\VehicleLoadout;
use PDO;
use PDOException;

/**
 * VehicleLoadoutService — business logic for the vehicle loadout library.
 *
 * Loadouts are per vehicle model (scw_vehicles.id), user-owned, and sharable.
 * Each loadout stores an Erkul.games DPS Calculator URL that encodes the
 * vehicle's full component configuration. Users configure loadouts on
 * erkul.games, copy the share URL, and save it here.
 *
 * Only the owner can overwrite their loadout; anyone can copy one via saveAs().
 * The currently-selected loadout for a user's vehicle instance is tracked in
 * users_vehicles_selected_loadout (one per user-vehicle; NULL = default).
 */
class VehicleLoadoutService
{
    private PDO $db;

    /** Maximum allowed Erkul URL length. */
    private const MAX_URL_LENGTH = 2048;

    /** Required URL prefix for Erkul.games links. */
    private const ERKUL_PREFIX = 'https://erkul.games/';

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    /**
     * Validate an Erkul.games URL.
     *
     * @throws \InvalidArgumentException if the URL is invalid
     */
    private function validateErkulUrl(string $url): void
    {
        if ($url === '') {
            throw new \InvalidArgumentException('url_required');
        }
        if (mb_strlen($url) > self::MAX_URL_LENGTH) {
            throw new \InvalidArgumentException('url_too_long');
        }
        if (!str_starts_with($url, self::ERKUL_PREFIX)) {
            throw new \InvalidArgumentException('url_invalid');
        }
    }

    /**
     * Get all loadouts for a vehicle model (across all users), with owner
     * names. Used to populate the loadout selector dropdown.
     *
     * @return array<int, VehicleLoadout>
     */
    public function getLoadoutsForVehicle(int $vehicleId): array
    {
        $stmt = $this->db->prepare(
            "SELECT vl.*, u.display_name AS owner_name
             FROM vehicle_loadouts vl
             LEFT JOIN users u ON u.id = vl.user_id
             WHERE vl.vehicle_id = :vid
             ORDER BY (vl.user_id = :uid) DESC, vl.name ASC"
        );
        // Order: current user's loadouts first, then by name.
        // :uid is bound to the same placeholder below; if no user context,
        // ordering falls back to name-only (no harm).
        $stmt->bindValue(':vid', $vehicleId, PDO::PARAM_INT);
        $stmt->bindValue(':uid', 0, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map([VehicleLoadout::class, 'fromArray'], $rows ?: []);
    }

    /**
     * Get all loadouts for a vehicle model, with the current user's loadouts
     * ordered first. Returns each loadout with owner name + isOwner flag.
     *
     * @return array<int, array{id:int,name:string,erkul_url:string,owner_name:?string,is_owner:bool}>
     */
    public function getLoadoutsForVehicleWithOwnership(int $vehicleId, int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT vl.id, vl.name, vl.erkul_url, vl.user_id, u.display_name AS owner_name
             FROM vehicle_loadouts vl
             LEFT JOIN users u ON u.id = vl.user_id
             WHERE vl.vehicle_id = :vid
             ORDER BY (vl.user_id = :uid) DESC, vl.name ASC"
        );
        $stmt->execute([':vid' => $vehicleId, ':uid' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $result = [];
        foreach ($rows ?: [] as $row) {
            $result[] = [
                'id'         => (int)$row['id'],
                'name'       => (string)$row['name'],
                'erkul_url'  => (string)($row['erkul_url'] ?? ''),
                'owner_name' => $row['owner_name'],
                'is_owner'   => ((int)$row['user_id']) === $userId,
            ];
        }
        return $result;
    }

    /**
     * Get a single loadout by id, with owner name.
     */
    public function getLoadoutById(int $id): ?VehicleLoadout
    {
        $stmt = $this->db->prepare(
            "SELECT vl.*, u.display_name AS owner_name
             FROM vehicle_loadouts vl
             LEFT JOIN users u ON u.id = vl.user_id
             WHERE vl.id = :id"
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? VehicleLoadout::fromArray($row) : null;
    }

    /**
     * Check if a user owns a loadout.
     */
    public function isOwner(int $loadoutId, int $userId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM vehicle_loadouts WHERE id = :id AND user_id = :uid"
        );
        $stmt->execute([':id' => $loadoutId, ':uid' => $userId]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Get the currently-selected loadout id for a user-vehicle instance.
     * Returns null when no selection exists (→ show default).
     */
    public function getSelectedLoadoutId(int $userVehicleId): ?int
    {
        $stmt = $this->db->prepare(
            "SELECT loadout_id FROM users_vehicles_selected_loadout
             WHERE user_vehicle_id = :uvid"
        );
        $stmt->execute([':uvid' => $userVehicleId]);
        $id = $stmt->fetchColumn();
        return $id !== false && $id !== null ? (int)$id : null;
    }

    /**
     * Get the currently-selected loadout for a user-vehicle instance.
     */
    public function getSelectedLoadout(int $userVehicleId): ?VehicleLoadout
    {
        $lid = $this->getSelectedLoadoutId($userVehicleId);
        if ($lid === null) {
            return null;
        }
        return $this->getLoadoutById($lid);
    }

    /**
     * Select a loadout for a user-vehicle instance (upsert).
     */
    public function selectLoadout(int $userVehicleId, int $loadoutId): void
    {
        $stmt = $this->db->prepare(
            "INSERT INTO users_vehicles_selected_loadout (user_vehicle_id, loadout_id)
             VALUES (:uvid, :lid)
             ON CONFLICT (user_vehicle_id)
             DO UPDATE SET loadout_id = EXCLUDED.loadout_id"
        );
        $stmt->execute([':uvid' => $userVehicleId, ':lid' => $loadoutId]);
    }

    /**
     * Clear the selected loadout for a user-vehicle instance (revert to default).
     */
    public function clearSelection(int $userVehicleId): void
    {
        $stmt = $this->db->prepare(
            "DELETE FROM users_vehicles_selected_loadout WHERE user_vehicle_id = :uvid"
        );
        $stmt->execute([':uvid' => $userVehicleId]);
    }

    /**
     * Create a new loadout. Validates uniqueness of (vehicle, user, name)
     * and validates the Erkul URL.
     *
     * @return int The new loadout id
     * @throws PDOException on duplicate name or DB error
     */
    public function saveLoadout(int $vehicleId, int $userId, string $name, string $erkulUrl): int
    {
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('name_required');
        }
        if (mb_strlen($name) > 100) {
            throw new \InvalidArgumentException('name_too_long');
        }

        $this->validateErkulUrl($erkulUrl);

        // Pre-check for duplicate name (vehicle_id, user_id, name) — gives a
        // clean error message instead of relying on the UNIQUE constraint
        // raising a PDOException with SQLSTATE 23505.
        $check = $this->db->prepare(
            "SELECT 1 FROM vehicle_loadouts
             WHERE vehicle_id = :vid AND user_id = :uid AND name = :name"
        );
        $check->execute([':vid' => $vehicleId, ':uid' => $userId, ':name' => $name]);
        if ($check->fetchColumn()) {
            throw new \InvalidArgumentException('name_taken');
        }

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO vehicle_loadouts (vehicle_id, user_id, name, erkul_url)
                 VALUES (:vid, :uid, :name, :erkul_url)
                 RETURNING id"
            );
            $stmt->execute([
                ':vid'       => $vehicleId,
                ':uid'       => $userId,
                ':name'      => $name,
                ':erkul_url' => $erkulUrl,
            ]);
            $id = $stmt->fetchColumn();
        } catch (PDOException $e) {
            // Race condition: another insert won — treat as duplicate name
            if ($e->getCode() === '23505') {
                throw new \InvalidArgumentException('name_taken');
            }
            throw $e;
        }
        if ($id === false) {
            throw new \RuntimeException('loadout_save_failed');
        }
        return (int)$id;
    }

    /**
     * Update an existing loadout's name and Erkul URL (owner only).
     *
     * @throws \InvalidArgumentException if not the owner or URL invalid
     */
    public function updateLoadout(int $loadoutId, int $userId, string $name, string $erkulUrl): void
    {
        if (!$this->isOwner($loadoutId, $userId)) {
            throw new \InvalidArgumentException('not_owner');
        }

        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('name_required');
        }
        if (mb_strlen($name) > 100) {
            throw new \InvalidArgumentException('name_too_long');
        }

        $this->validateErkulUrl($erkulUrl);

        // Check for duplicate name (excluding the current loadout)
        $check = $this->db->prepare(
            "SELECT 1 FROM vehicle_loadouts
             WHERE vehicle_id = (SELECT vehicle_id FROM vehicle_loadouts WHERE id = :id)
               AND user_id = :uid
               AND name = :name
               AND id <> :id"
        );
        $check->execute([':id' => $loadoutId, ':uid' => $userId, ':name' => $name]);
        if ($check->fetchColumn()) {
            throw new \InvalidArgumentException('name_taken');
        }

        $stmt = $this->db->prepare(
            "UPDATE vehicle_loadouts
             SET name = :name, erkul_url = :erkul_url, updated_at = NOW()
             WHERE id = :id"
        );
        $stmt->execute([
            ':name'      => $name,
            ':erkul_url' => $erkulUrl,
            ':id'        => $loadoutId,
        ]);
    }

    /**
     * Copy a loadout with a new name, transferring ownership to the caller.
     * Anyone can copy any loadout (own or others'). Validates uniqueness of
     * (vehicle, new owner, new name).
     *
     * @return int The new loadout id
     */
    public function saveAs(int $sourceId, int $userId, string $newName): int
    {
        $source = $this->getLoadoutById($sourceId);
        if (!$source) {
            throw new \InvalidArgumentException('not_found');
        }
        return $this->saveLoadout($source->vehicle_id, $userId, $newName, $source->erkul_url);
    }

    /**
     * Delete a loadout (owner or admin). Selections pointing to it fall back
     * to default via the ON DELETE SET NULL FK.
     *
     * @param bool $isAdmin When true, bypasses the owner check (admin can delete any loadout)
     * @throws \InvalidArgumentException if not the owner and not admin
     */
    public function deleteLoadout(int $loadoutId, int $userId, bool $isAdmin = false): void
    {
        if (!$isAdmin && !$this->isOwner($loadoutId, $userId)) {
            throw new \InvalidArgumentException('not_owner');
        }
        $stmt = $this->db->prepare("DELETE FROM vehicle_loadouts WHERE id = :id");
        $stmt->execute([':id' => $loadoutId]);
    }
}