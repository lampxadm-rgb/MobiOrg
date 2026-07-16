<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Enum\LocationType;
use Exception;
use PDO;

class UexService
{
    private PDO $db;

    private array $endpoints = [
        'categories' => [
            'url_template' => 'https://api.uexcorp.uk/2.0/categories',
            'table' => 'uex_items_category'
        ],
        'items' => [
            'url_template' => 'https://api.uexcorp.uk/2.0/items?id_category={id_category}',
            'table' => 'uex_items',
            'params_in_db' => ['id_category']
        ],
        'commodities' => [
            'url_template' => 'https://api.uexcorp.uk/2.0/commodities',
            'table' => 'uex_commodities'
        ],
        'star_systems' => [
            'url_template' => 'https://api.uexcorp.uk/2.0/star_systems',
            'table' => 'uex_star_systems'
        ],
        'planets' => [
            'url_template' => 'https://api.uexcorp.uk/2.0/planets',
            'table' => 'uex_planets'
        ],
        'orbits' => [
            'url_template' => 'https://api.uexcorp.uk/2.0/orbits',
            'table' => 'uex_orbits'
        ],
        'moons' => [
            'url_template' => 'https://api.uexcorp.uk/2.0/moons',
            'table' => 'uex_moons'
        ],
        'outposts' => [
            'url_template' => 'https://api.uexcorp.uk/2.0/outposts',
            'table' => 'uex_outposts'
        ],
        'factions' => [
            'url_template' => 'https://api.uexcorp.uk/2.0/factions',
            'table' => 'uex_factions'
        ],
        'jurisdictions' => [
            'url_template' => 'https://api.uexcorp.uk/2.0/jurisdictions',
            'table' => 'uex_jurisdictions'
        ],
        'cities' => [
            'url_template' => 'https://api.uexcorp.uk/2.0/cities',
            'table' => 'uex_cities'
        ],
        'space_stations' => [
            'url_template' => 'https://api.uexcorp.uk/2.0/space_stations',
            'table' => 'uex_space_stations'
        ],
        'vehicles' => [
            'url_template' => 'https://api.uexcorp.uk/2.0/vehicles',
            'table' => 'uex_vehicles'
        ]
    ];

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

    public function syncEndpoint(string $endpointKey, array $params = []): array
    {
        if (!isset($this->endpoints[$endpointKey])) {
            throw new Exception(trans('admin_uex.invalid_endpoint'));
        }

        $config = $this->endpoints[$endpointKey];
        $url = $config['url_template'];

        // Replace params in URL
        foreach ($params as $k => $v) {
            if (strpos($url, '{' . $k . '}') !== false) {
                $url = str_replace('{' . $k . '}', urlencode((string)$v), $url);
            }
        }

        // Additional query params for categories
        if ($endpointKey === 'categories') {
            $queryParams = [];
            foreach ($params as $k => $v) {
                if (!empty($v) && strpos($config['url_template'], '{' . $k . '}') === false) {
                    $queryParams[$k] = $v;
                }
            }
            if (!empty($queryParams)) {
                $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($queryParams);
            }
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERAGENT, 'DSC-App/2.0');
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) {
            throw new Exception(trans('admin_uex.api_error') . " HTTP $httpCode. $url");
        }

        $data = json_decode($response, true);
        if (!$data || !isset($data['data'])) {
            throw new Exception(trans('admin_uex.invalid_json'));
        }

        $items = $data['data'];
        if (!is_array($items) || count($items) === 0) {
            return ['imported' => 0, 'message' => trans('admin_uex.no_data')];
        }

        $table = $config['table'];
        $imported = $this->upsertData($table, $items, $params, $config);

        return ['imported' => $imported, 'message' => sprintf(trans('admin_uex.import_success'), $imported)];
    }

    private function upsertData(string $table, array $items, array $params, array $config): int
    {
        $stmt_cols = $this->db->prepare("SELECT column_name, data_type FROM information_schema.columns WHERE table_name = :table");
        $stmt_cols->execute(['table' => $table]);
        $describe_rows = $stmt_cols->fetchAll(PDO::FETCH_ASSOC);
        
        if (!$describe_rows) {
            throw new Exception(trans('admin_uex.table_not_found', ['table' => $table]));
        }

        $db_columns = [];
        $db_column_types = [];
        foreach ($describe_rows as $r) {
            $col = $r['column_name'];
            $db_columns[] = $col;
            $db_column_types[$col] = strtolower($r['data_type']);
        }

        $imported = 0;
        foreach ($items as $item) {
            $row_data = [];
            
            if (isset($config['params_in_db'])) {
                foreach ($config['params_in_db'] as $param) {
                    if (isset($params[$param]) && in_array($param, $db_columns)) {
                        $row_data[$param] = $params[$param];
                    }
                }
            }

            foreach ($db_columns as $col) {
                if (array_key_exists($col, $item)) {
                    $val = $item[$col];
                    if (is_array($val) || is_object($val)) {
                        $val = json_encode($val);
                    } elseif (is_string($val)) {
                        $val = html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    }

                    if (($col === 'date_added' || $col === 'date_modified') && is_numeric($val)) {
                        if ((int)$val === 0) {
                            $val = null;
                        } else {
                            $col_type = $db_column_types[$col] ?? '';
                            if (str_contains($col_type, 'time') || str_contains($col_type, 'date')) {
                                $val = date('Y-m-d H:i:s', (int)$val);
                            } else {
                                $val = (int)$val;
                            }
                        }
                    }
                    if ($val === '') $val = null;
                    
                    $row_data[$col] = $val;
                }
            }

            if (empty($row_data)) continue;

            $fields = array_keys($row_data);
            $placeholders = array_map(fn($f) => ":$f", $fields);
            
            $update_parts = [];
            foreach ($fields as $f) {
                if ($f === 'id') continue;
                $update_parts[] = "$f = EXCLUDED.$f";
            }

            $sql = "INSERT INTO \"$table\" (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $placeholders) . ")";
            if (!empty($update_parts)) {
                $sql .= " ON CONFLICT (id) DO UPDATE SET " . implode(', ', $update_parts);
            }

            $stmt = $this->db->prepare($sql);
            foreach($row_data as $k => $v) {
                if ($k === 'photo' && $v !== null) {
                    $stmt->bindValue(":$k", $v, PDO::PARAM_LOB);
                } else if (is_int($v)) {
                     $stmt->bindValue(":$k", $v, PDO::PARAM_INT);
                } else if (is_bool($v)) {
                     $stmt->bindValue(":$k", $v, PDO::PARAM_BOOL);
                } else {
                    $stmt->bindValue(":$k", $v, PDO::PARAM_STR); 
                }
            }

            if ($stmt->execute()) {
                $imported++;
            }
        }
        
        return $imported;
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
