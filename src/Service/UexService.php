<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Enum\LocationType;
use PDO;

/**
 * UexService — Read-only access to UEX data in the local container DB.
 *
 * NOTE: UEX data sync and management has been moved to the portal.
 * The portal fetches data from the UEX API and propagates it to all
 * container DBs via docker exec psql. This service now only provides
 * read methods used by AssetController, EventController, etc.
 *
 * @see \App\Service\UexService (portal) for sync + propagation logic
 */
class UexService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    public function getSystemStats(): array
    {
        return [
            'categories' => $this->db->query("SELECT COUNT(*) FROM uex_items_category")->fetchColumn(),
            'items' => $this->db->query("SELECT COUNT(*) FROM uex_items")->fetchColumn(),
            'commodities' => $this->db->query("SELECT COUNT(*) FROM uex_commodities")->fetchColumn(),
            'star_systems' => $this->db->query("SELECT COUNT(*) FROM uex_star_systems")->fetchColumn(),
            'planets' => $this->db->query("SELECT COUNT(*) FROM uex_planets")->fetchColumn(),
            'orbits' => $this->db->query("SELECT COUNT(*) FROM uex_orbits")->fetchColumn(),
            'moons' => $this->db->query("SELECT COUNT(*) FROM uex_moons")->fetchColumn(),
            'cities' => $this->db->query("SELECT COUNT(*) FROM uex_cities")->fetchColumn(),
            'space_stations' => $this->db->query("SELECT COUNT(*) FROM uex_space_stations")->fetchColumn(),
            'outposts' => $this->db->query("SELECT COUNT(*) FROM uex_outposts")->fetchColumn(),
            'factions' => $this->db->query("SELECT COUNT(*) FROM uex_factions")->fetchColumn(),
            'jurisdictions' => $this->db->query("SELECT COUNT(*) FROM uex_jurisdictions")->fetchColumn(),
            'vehicles' => $this->db->query("SELECT COUNT(*) FROM uex_vehicles")->fetchColumn(),
        ];
    }

    public function getCategoriesNames(): array
    {
        return $this->db->query("SELECT id, name FROM uex_items_category ORDER BY name ASC")->fetchAll(PDO::FETCH_CLASS, \App\Model\Uex\Category::class);
    }

    public function getLocations(): array
    {
        $locations = [];

        // Single source of truth for location datasets.
        $sources = [
            [
                'type' => LocationType::CITY->value,
                'label' => trans('events.form.city_group'),
                'sql' => "SELECT id, name FROM uex_cities WHERE is_available = true ORDER BY name",
            ],
            [
                'type' => LocationType::STATION->value,
                'label' => trans('events.form.station_group'),
                'sql' => "SELECT id, name FROM uex_space_stations WHERE is_available = true ORDER BY name",
            ],
            [
                'type' => LocationType::OUTPOST->value,
                'label' => trans('events.form.outposts_group'),
                'sql' => "SELECT id, name FROM uex_outposts WHERE is_available = true ORDER BY name",
            ],
        ];

        foreach ($sources as $source) {
            $rows = $this->db->query($source['sql'])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows ?: [] as $row) {
                $locations[] = [
                    'type' => $source['type'],
                    'id' => (int)$row['id'],
                    'name' => (string)$row['name'],
                    'group_label' => $source['label'],
                ];
            }
        }
        
        return $locations;
    }

    public function getLocationName(string $type, int $id): ?string
    {
        $tableMapping = [
            LocationType::CITY->value => 'uex_cities',
            LocationType::STATION->value => 'uex_space_stations',
            LocationType::OUTPOST->value => 'uex_outposts'
        ];

        if (!isset($tableMapping[$type])) {
            return null;
        }

        $table = $tableMapping[$type];
        $stmt = $this->db->prepare("SELECT name FROM {$table} WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ? (string)$row['name'] : null;
    }

    public function getItemById(int $id): ?\App\Model\Uex\Item
    {
        $stmt = $this->db->prepare("SELECT * FROM uex_items WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $stmt->setFetchMode(\PDO::FETCH_CLASS, \App\Model\Uex\Item::class);
        return $stmt->fetch() ?: null;
    }

    public function getAllItems(): array
    {
        $stmt = $this->db->query("SELECT id, name FROM uex_items ORDER BY name ASC");
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getCommodityById(int $id): ?\App\Model\Uex\Commodity
    {
        $stmt = $this->db->prepare("SELECT * FROM uex_commodities WHERE id = :id");
        $stmt->execute(['id' => $id]);
        $stmt->setFetchMode(\PDO::FETCH_CLASS, \App\Model\Uex\Commodity::class);
        return $stmt->fetch() ?: null;
    }

    public function getAllCommodities(): array
    {
        $stmt = $this->db->query("SELECT id, name FROM uex_commodities ORDER BY name ASC");
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}
