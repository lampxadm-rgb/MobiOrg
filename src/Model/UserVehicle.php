<?php
declare(strict_types=1);

namespace App\Model;

class UserVehicle
{
    public ?int $id = null;
    public ?int $user_id = null;
    public ?int $vehicle_id = null;
    public ?bool $pledge = false;
    public ?int $loaner_source_id = null;
    public ?string $has_loaner = null;

    // Joined properties
    public ?string $vehicle_name = null;
    public ?string $photo = null;
    public ?string $loaner_source_name = null;
    public ?string $loaner_source_names = null;
    public ?string $production_status = null;
    public ?int $scw_vehicle_id = null;

    public static function fromArray(array $data): self
    {
        $uv = new self();
        $uv->id = isset($data['id']) ? (int)$data['id'] : null;
        $uv->user_id = isset($data['user_id']) ? (int)$data['user_id'] : null;
        $uv->vehicle_id = isset($data['vehicle_id']) ? (int)$data['vehicle_id'] : (isset($data['vehicle']) ? (int)$data['vehicle'] : null);
        $uv->pledge = isset($data['pledge']) ? (bool)$data['pledge'] : false;
        $uv->loaner_source_id = isset($data['loaner_source_id']) ? (int)$data['loaner_source_id'] : null;
        $uv->has_loaner = $data['has_loaner'] ?? null;

        $uv->vehicle_name = $data['vehicle_name'] ?? null;
        $uv->photo = $data['photo'] ?? null;
        $uv->loaner_source_name = $data['loaner_source_name'] ?? null;
        $uv->loaner_source_names = $data['loaner_source_names'] ?? null;
        $uv->production_status = $data['production_status'] ?? null;
        $uv->scw_vehicle_id = isset($data['scw_vehicle_id']) ? (int)$data['scw_vehicle_id'] : null;
        return $uv;
    }
}
