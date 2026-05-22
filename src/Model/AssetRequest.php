<?php

declare(strict_types=1);

namespace App\Model;

use App\Enum\RequestStatus;

class AssetRequest
{
    public int $id;
    public int $asset_id;
    public int $requester_id;
    public ?string $requester_role_context;
    public ?RequestStatus $status = null;
    public float|int $quantity;
    public ?string $notes;
    public ?string $created_at;
    public ?string $updated_at;

    public ?string $requester_username = null;
    public ?Asset $asset = null;

    public function __construct(array $data = [])
    {
        if (isset($data['id'])) $this->id = (int)$data['id'];
        if (isset($data['asset_id'])) $this->asset_id = (int)$data['asset_id'];
        if (isset($data['requester_id'])) $this->requester_id = (int)$data['requester_id'];
        
        $this->requester_role_context = $data['requester_role_context'] ?? null;
        
        if (isset($data['status'])) $this->status = RequestStatus::tryFrom($data['status']);
        
        if (isset($data['quantity'])) $this->quantity = (float)$data['quantity'];
        
        $this->notes = $data['notes'] ?? null;
        $this->created_at = $data['created_at'] ?? null;
        $this->updated_at = $data['updated_at'] ?? null;

        $this->requester_username = $data['requester_username'] ?? null;
    }
}
