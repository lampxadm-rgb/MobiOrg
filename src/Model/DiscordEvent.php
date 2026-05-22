<?php

declare(strict_types=1);

namespace App\Model;

use App\Core\Database;
use PDO;

class DiscordEvent
{
    // Attributes match table columns
    public ?int $id = null;
    public ?string $discord_event_id = null;
    public ?string $discord_message_id = null;
    public ?string $discord_channel_id = null;
    public string $name = '';
    public int $category = 0;
    public ?string $description = null;
    public ?string $image = null; // Stored as blob/base64
    public string $start_time = '';
    public ?string $end_time = null;
    public int $entity_type = 3;
    public int $creator_id = 0;
    public ?string $created_at = null;
    public ?string $location_type = null;
    public ?int $location_id = null;
    
    // JSON strings
    public ?string $published_squads_data = null;
    public ?string $published_assignments_data = null;
    public ?string $useful_vehicle_ids = null;
    public ?string $published_useful_vehicle_ids = null;
    
    public int $attendance_checked = 0;
    public int $sell_group = 0;
    public int $needs_sync = 0;
    public int $equal = 0;
    public int $is_paid = 0;

    /**
     * Map database row to object
     */
    public static function fromArray(array $data): self
    {
        $event = new self();
        foreach ($data as $key => $value) {
            if (property_exists($event, $key)) {
                $event->$key = $value;
            }
        }
        return $event;
    }
}
