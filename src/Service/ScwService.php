<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Enum\LocationType;
use App\Model\Scw\Item;
use App\Model\Scw\Commodity;
use PDO;

/**
 * ScwService — Read-only access to Star Citizen Wiki (scw_*) data in the
 * local container DB.
 *
 * The portal fetches data from the star-citizen.wiki API and propagates it
 * to all container DBs via docker exec psql. This service provides read
 * methods used by AssetController, EventController, etc.
 *
 * Replaces the former UexService (UEX Corp API).
 */
class ScwService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function getSystemStats(): array
    {
        return [
            'vehicles'    => $this->db->query("SELECT COUNT(*) FROM scw_vehicles")->fetchColumn(),
            'items'       => $this->db->query("SELECT COUNT(*) FROM scw_items")->fetchColumn(),
            'commodities' => $this->db->query("SELECT COUNT(*) FROM scw_commodities")->fetchColumn(),
            'locations'   => $this->db->query("SELECT COUNT(*) FROM scw_locations")->fetchColumn(),
            'manufacturers' => $this->db->query("SELECT COUNT(*) FROM scw_manufacturers")->fetchColumn(),
            'loaners'     => $this->db->query("SELECT COUNT(*) FROM scw_vehicles WHERE jsonb_array_length(COALESCE(raw_json->'loaner', '[]'::jsonb)) > 0")->fetchColumn(),
        ];
    }

    /**
     * Get locations for event/assignment location dropdowns.
     *
     * Returns locations grouped by type_name, mapped to the LocationType enum.
     * Wiki location types (type_name) are mapped to the app's LocationType:
     *   - LandingZone → CITY
     *   - Manmade (stations, outposts) → STATION or OUTPOST
     *   - Any other with "Station" in name → STATION
     *
     * @return array<int, array{type: string, id: int, name: string, group_label: string}>
     */
    public function getLocations(): array
    {
        $locations = [];

        // Fetch all locations and map them to app location types
        $stmt = $this->db->query(
            "SELECT id, name, type_name, parent_name FROM scw_locations
             ORDER BY name"
        );
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows ?: [] as $row) {
            $typeName = $row['type_name'] ?? '';
            $appType = $this->mapLocationType($typeName);

            $locations[] = [
                'type' => $appType,
                'id' => (int)$row['id'],
                'name' => (string)$row['name'],
                'group_label' => trans('events.form.' . $appType . '_group'),
            ];
        }

        return $locations;
    }

    /**
     * Map a wiki location type_name to the app's LocationType enum value.
     */
    private function mapLocationType(string $typeName): string
    {
        $lower = strtolower($typeName);

        if (str_contains($lower, 'landingzone') || str_contains($lower, 'landing zone')) {
            return LocationType::CITY->value;
        }
        if (str_contains($lower, 'station')) {
            return LocationType::STATION->value;
        }
        // Default to outpost for everything else (outposts, manmade, etc.)
        return LocationType::OUTPOST->value;
    }

    /**
     * Resolve a location type + id to a display name.
     *
     * With the unified scw_locations table, the type is no longer needed
     * for table routing — all locations are in one table. The type param
     * is kept for backward compatibility with existing callers.
     */
    public function getLocationName(string $type, int $id): ?string
    {
        $stmt = $this->db->prepare("SELECT name FROM scw_locations WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? (string)$row['name'] : null;
    }

    /**
     * Get a single item by ID.
     */
    public function getItemById(int $id): ?Item
    {
        $stmt = $this->db->prepare("SELECT * FROM scw_items WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $stmt->setFetchMode(PDO::FETCH_CLASS, Item::class);
        return $stmt->fetch() ?: null;
    }

    /**
     * Get all items (id + name) for dropdowns.
     */
    public function getAllItems(): array
    {
        $stmt = $this->db->query("SELECT id, name FROM scw_items ORDER BY name ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Fetch FPS-related items (weapons, armor) for loadout forms.
     *
     * The wiki API categorizes items by `type` and `classification`.
     * FPS weapons have `type = 'WeaponPersonal'`.
     * Armor items have `type` containing 'Armor' or `classification` starting with 'FPS.Armor'.
     *
     * @return array<int, array{id: int, name: string, category: string}>
     */
    public function getFpsItems(): array
    {
        // Map wiki classifications to the category groups used by LoadoutFpsService
        // The LoadoutFpsService groups items into: Helmets, Undersuits, Torso, Arms, Legs, Backpacks, Personal Weapons
        $stmt = $this->db->query(
            "SELECT id, name, type, sub_type, classification
             FROM scw_items
             WHERE type = 'WeaponPersonal'
                OR classification LIKE 'FPS.Armor%'
                OR type = 'Armor'
             ORDER BY name ASC"
        );
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $result = [];
        foreach ($rows ?: [] as $row) {
            $category = $this->mapItemCategory(
                $row['type'] ?? '',
                $row['classification'] ?? '',
                $row['sub_type'] ?? ''
            );
            if ($category !== null) {
                $result[] = [
                    'id' => (int)$row['id'],
                    'name' => (string)$row['name'],
                    'category' => $category,
                ];
            }
        }

        return $result;
    }

    /**
     * Map a wiki item to a loadout category group name.
     *
     * Returns one of: 'Personal Weapons', 'Helmets', 'Undersuits', 'Torso',
     * 'Arms', 'Legs', 'Backpacks', or null if the item is not a loadout item.
     */
    private function mapItemCategory(string $type, string $classification, string $subType): ?string
    {
        // Personal weapons
        if ($type === 'WeaponPersonal') {
            return 'Personal Weapons';
        }

        // Armor items — classification format: "FPS.Armur.Helmet", "FPS.Armur.Torso", etc.
        // or type = 'Armor' with sub_type containing the slot name
        $classLower = strtolower($classification);
        $subLower = strtolower($subType);

        if (str_contains($classLower, 'helmet') || str_contains($subLower, 'helmet')) {
            return 'Helmets';
        }
        if (str_contains($classLower, 'undersuit') || str_contains($subLower, 'undersuit')) {
            return 'Undersuits';
        }
        if (str_contains($classLower, 'torso') || str_contains($subLower, 'core') || str_contains($subLower, 'torso')) {
            return 'Torso';
        }
        if (str_contains($classLower, 'arm') || str_contains($subLower, 'arm')) {
            return 'Arms';
        }
        if (str_contains($classLower, 'leg') || str_contains($subLower, 'leg')) {
            return 'Legs';
        }
        if (str_contains($classLower, 'backpack') || str_contains($subLower, 'backpack') || str_contains($subLower, 'pack')) {
            return 'Backpacks';
        }

        // If it's an armor type but we can't determine the slot, skip it
        return null;
    }

    /**
     * Get a single commodity by ID.
     */
    public function getCommodityById(int $id): ?Commodity
    {
        $stmt = $this->db->prepare("SELECT * FROM scw_commodities WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $stmt->setFetchMode(PDO::FETCH_CLASS, Commodity::class);
        return $stmt->fetch() ?: null;
    }

    /**
     * Get all commodities (id + name) for dropdowns.
     */
    public function getAllCommodities(): array
    {
        $stmt = $this->db->query("SELECT id, name FROM scw_commodities ORDER BY name ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get all vehicles (id + name) for the vehicle datalist.
     */
    public function getAllVehicles(): array
    {
        $stmt = $this->db->query("SELECT id, name, photo_url FROM scw_vehicles ORDER BY name ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}