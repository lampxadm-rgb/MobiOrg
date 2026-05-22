<?php

declare(strict_types=1);

namespace App\Model;

use App\Enum\AssetType;

class Asset
{
    public int $id;
    public ?AssetType $asset_type = null;
    public int $reference_id;
    public float|int $quantity;
    public int $quality;
    public int $owner_id;
    public ?string $role_context;
    public bool $is_shared;
    public ?int $sale_price;
    public ?string $location_type;
    public ?int $location_id;
    public ?string $notes;
    public ?string $status;
    public ?string $created_at;
    public ?string $updated_at;

    // Join props mappings
    public ?string $name = null;
    public ?string $owner_username = null;
    public ?string $location_name = null;
    public ?object $reference_item = null; // Populated externally
    public ?object $reference_commodity = null; // Populated externally

    public function __construct(array $data = [])
    {
        if (isset($data['id'])) $this->id = (int)$data['id'];
        if (isset($data['asset_type'])) $this->asset_type = AssetType::tryFrom($data['asset_type']);
        if (isset($data['reference_id'])) $this->reference_id = (int)$data['reference_id'];
        if (isset($data['quantity'])) $this->quantity = (float)$data['quantity'];
        if (isset($data['quality'])) $this->quality = (int)$data['quality'];
        if (isset($data['owner_id'])) $this->owner_id = (int)$data['owner_id'];
        $this->role_context = $data['role_context'] ?? null;
        if (isset($data['is_shared'])) $this->is_shared = (bool)$data['is_shared'];
        $this->sale_price = isset($data['sale_price']) ? (int)$data['sale_price'] : null;
        $this->location_type = $data['location_type'] ?? null;
        $this->location_id = isset($data['location_id']) ? (int)$data['location_id'] : null;
        $this->notes = $data['notes'] ?? null;
        $this->status = $data['status'] ?? 'STOCKED';
        $this->created_at = $data['created_at'] ?? null;
        $this->updated_at = $data['updated_at'] ?? null;

        $this->owner_username = $data['owner_username'] ?? null;
    }
}
