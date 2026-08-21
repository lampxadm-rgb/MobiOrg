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
     * Get locations for event/assignment/asset location dropdowns.
     *
     * Locations are filtered by context:
     *   - 'event':  only locations with Hangar/Landing Pad/Docking amenities (for ship spawns)
     *   - 'asset':  only locations with Commodity Trading amenities (for asset storage)
     *   - null:     all landable locations (LandingZone + Manmade + Outpost)
     *
     * Celestial bodies (Moon, Planet, Asteroid, Star) are always excluded.
     *
     * Wiki location types (type_name) are mapped to the app's LocationType:
     *   - LandingZone → LANDING_ZONE
     *   - Manmade + radar_contact_type=SpaceStation → LANDING_ZONE
     *   - Manmade (non-station) / Outpost → OUTPOST
     *
     * @param string|null $context 'event' or 'asset' for amenity filtering, null for all
     * @return array<int, array{type: string, id: int, name: string, parent_name: string}>
     */
    public function getLocations(?string $context = null): array
    {
        $locations = [];

        // Base filter: only landable location types (exclude celestial bodies)
        // Manmade_VisibleOnInteraction are space stations that only appear on the
        // starmap when the player is nearby (e.g. Lagrange point stations like Checkmate).
        $sql = "SELECT id, name, type_name, radar_contact_type, parent_name
                FROM scw_locations
                WHERE type_name IN ('LandingZone', 'Manmade', 'Manmade_VisibleOnInteraction', 'Outpost')";

        $params = [];

        // Context-specific amenity filtering via JSONB containment
        if ($context === 'event') {
            // Locations with hangars or landing pads (for ship spawn assignment).
            // Amenity names verified against SCW API detail pages:
            //   Hangar L, Hangar XL, Landing Pad L, Landing Pad M, Landing Pad S,
            //   Landing Pad XL, Docking.
            // NOTE: "Hangar M" and "Hangar S" do NOT exist in the SCW API — no
            // location has them. "Landing Pad XL" exists (e.g. Levski) and was
            // previously missing from this filter.
            $sql .= " AND (amenities @> '\"Hangar L\"'::jsonb
                      OR amenities @> '\"Hangar XL\"'::jsonb
                      OR amenities @> '\"Landing Pad L\"'::jsonb
                      OR amenities @> '\"Landing Pad M\"'::jsonb
                      OR amenities @> '\"Landing Pad S\"'::jsonb
                      OR amenities @> '\"Landing Pad XL\"'::jsonb
                      OR amenities @> '\"Docking\"'::jsonb)";
        } elseif ($context === 'asset') {
            // Locations with commodity trading terminals (for asset storage)
            $sql .= " AND (amenities @> '\"Commodity Trading - Freight Elevator\"'::jsonb
                      OR amenities @> '\"Commodity Trading - Loading Dock\"'::jsonb)";
        }

        $sql .= " ORDER BY name";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows ?: [] as $row) {
            $typeName = $row['type_name'] ?? '';
            $radarType = $row['radar_contact_type'] ?? '';
            $appType = $this->mapLocationType($typeName, $radarType);

            $locations[] = [
                'type' => $appType,
                'id' => (int)$row['id'],
                'name' => (string)$row['name'],
                'parent_name' => (string)($row['parent_name'] ?? ''),
            ];
        }

        return $locations;
    }

    /**
     * Map a wiki location type_name + radar_contact_type to the app's LocationType enum value.
     *
     * The SCW API classifies locations by type.name (LandingZone, Manmade, Outpost, Moon, etc.)
     * and by radar_contact_type.name (SpaceStation, LandingPad, null). Space stations are
     * Manmade locations with radar_contact_type=SpaceStation.
     */
    private function mapLocationType(string $typeName, string $radarContactType = ''): string
    {
        $lower = strtolower($typeName);

        // LandingZone (cities like Lorville, New Babbage, Area18)
        if (str_contains($lower, 'landingzone') || str_contains($lower, 'landing zone')) {
            return LocationType::LANDING_ZONE->value;
        }
        // Space stations are Manmade with radar_contact_type=SpaceStation
        $radarLower = strtolower($radarContactType);
        if (str_contains($radarLower, 'spacestation')) {
            return LocationType::LANDING_ZONE->value;
        }
        // Everything else landable (Outpost, Manmade non-station) → outpost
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
     * Resolve a location type + id to a display label in the format
     * "name (parent_name)" using the scw_locations.parent_name column.
     *
     * The type param is kept for backward compatibility but unused — all
     * locations live in the unified scw_locations table.
     *
     * @return string|null Formatted label, or null if the location is not found.
     */
    public function getLocationLabel(string $type, int $id): ?string
    {
        $stmt = $this->db->prepare("SELECT name, parent_name FROM scw_locations WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        return $this->formatLocationLabel((string)$row['name'], (string)($row['parent_name'] ?? ''));
    }

    /**
     * Format a location name + parent_name into a display label.
     *
     * When parent_name is non-empty, returns "name (parent_name)";
     * otherwise returns just the name. Pure helper (no DB access) — usable
     * from templates that already have the fields from getLocations().
     */
    public static function formatLocationLabel(string $name, ?string $parentName): string
    {
        $parentName = trim((string)$parentName);
        return $parentName !== '' ? $name . ' (' . $parentName . ')' : $name;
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
        //
        // NOTE: 'Armor' type is SHIP armor (e.g. Ship.Armor.Heavy), NOT FPS armor.
        // FPS armor is covered by Char_Armor_* types (Helmet, Backpack, Undersuit,
        // Arms, Legs, Torso) which all have classification LIKE 'FPS.Armor%'.
        // The previous `OR type = 'Armor'` condition was dead code — those ship
        // armor items were caught by the query but discarded by mapItemCategory().
        $stmt = $this->db->query(
            "SELECT id, name, type, sub_type, classification
             FROM scw_items
             WHERE type = 'WeaponPersonal'
                OR classification LIKE 'FPS.Armor%'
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

        // Armor items — classification format: "FPS.Armor.Helmet", "FPS.Armor.Torso", etc.
        // The type column also carries the slot: "Char_Armor_Arms", "Char_Armor_Legs", etc.
        //
        // IMPORTANT: we must NOT use str_contains($classLower, 'arm') because every
        // armor classification contains "armor" (which includes "arm"), causing Legs
        // and Backpacks items to be misclassified as Arms. Instead we extract the
        // slot suffix (the segment after the last dot) and match against that.
        $classLower = strtolower($classification);
        $typeLower  = strtolower($type);

        // Extract the slot suffix from the classification (e.g. "fps.armor.legs" → "legs")
        $slot = '';
        if ($classLower !== '') {
            $parts = explode('.', $classLower);
            $slot = end($parts);
        }

        if ($slot === 'helmet' || str_contains($typeLower, '_helmet')) {
            return 'Helmets';
        }
        if ($slot === 'undersuit' || str_contains($typeLower, '_undersuit')) {
            return 'Undersuits';
        }
        if ($slot === 'torso' || str_contains($typeLower, '_torso')) {
            return 'Torso';
        }
        if ($slot === 'arms' || str_contains($typeLower, '_arms')) {
            return 'Arms';
        }
        if ($slot === 'legs' || str_contains($typeLower, '_legs')) {
            return 'Legs';
        }
        if ($slot === 'backpack' || str_contains($typeLower, '_backpack')) {
            return 'Backpacks';
        }

        // If it's an armor type but we can't determine the slot, skip it
        // (e.g. "Ship.Armor.Heavy" → slot "heavy" → not an FPS loadout item)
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
     * Get all vehicles (id + name + production_status) for the vehicle datalist.
     */
    public function getAllVehicles(): array
    {
        $stmt = $this->db->query(
            "SELECT id, name, photo_url, production_status
             FROM scw_vehicles
             ORDER BY name ASC"
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get a single vehicle by ID with all columns.
     */
    public function getVehicleById(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM scw_vehicles WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}
