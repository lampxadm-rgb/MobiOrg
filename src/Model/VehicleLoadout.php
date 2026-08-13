<?php
declare(strict_types=1);

namespace App\Model;

/**
 * VehicleLoadout — a named, user-owned Erkul.games URL loadout for a
 * vehicle model (scw_vehicles).
 *
 * `erkul_url` stores the full Erkul.games DPS Calculator link that encodes
 * the vehicle's component configuration. Users configure loadouts on
 * erkul.games, copy the share URL, and paste it here.
 *
 * Loadouts are per vehicle model (not per user-vehicle instance) so they can
 * be shared across all users who own the same vehicle. The currently-selected
 * loadout for a user's vehicle instance is tracked in
 * users_vehicles_selected_loadout.
 */
class VehicleLoadout
{
    public ?int $id = null;
    public ?int $vehicle_id = null;
    public ?int $user_id = null;
    public string $name = '';
    public string $erkul_url = '';
    public ?string $created_at = null;
    public ?string $updated_at = null;

    // Joined properties
    public ?string $owner_name = null;

    public static function fromArray(array $data): self
    {
        $lo = new self();
        $lo->id         = isset($data['id']) ? (int)$data['id'] : null;
        $lo->vehicle_id = isset($data['vehicle_id']) ? (int)$data['vehicle_id'] : null;
        $lo->user_id    = isset($data['user_id']) ? (int)$data['user_id'] : null;
        $lo->name       = (string)($data['name'] ?? '');
        $lo->erkul_url  = (string)($data['erkul_url'] ?? '');
        $lo->owner_name = $data['owner_name'] ?? null;
        $lo->created_at = $data['created_at'] ?? null;
        $lo->updated_at = $data['updated_at'] ?? null;

        return $lo;
    }
}