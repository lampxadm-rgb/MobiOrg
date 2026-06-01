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
    public ?int $target_id = null;
    public ?string $target_role_context = null;
    public bool $is_offer = false;
    public string $request_type = 'TRANSFER_OFFER'; // TRANSFER_OFFER | DONATION | SHARED_REQUEST
    public ?RequestStatus $status = null;
    public float|int $quantity;
    public ?string $notes;
    public ?string $created_at;
    public ?string $updated_at;

    public ?int $operation_id = null;
    public ?string $requester_username = null;
    public ?string $target_username = null;
    public ?Asset $asset = null;

    public function __construct(array $data = [])
    {
        if (isset($data['id'])) $this->id = (int)$data['id'];
        if (isset($data['asset_id'])) $this->asset_id = (int)$data['asset_id'];
        if (isset($data['requester_id'])) $this->requester_id = (int)$data['requester_id'];

        $this->requester_role_context = $data['requester_role_context'] ?? null;
        $this->target_id = isset($data['target_id']) ? (int)$data['target_id'] : null;
        $this->target_role_context = $data['target_role_context'] ?? null;
        $this->is_offer = !empty($data['is_offer']) && $data['is_offer'] !== 'f';
        $this->request_type = $data['request_type'] ?? 'TRANSFER_OFFER';
        $this->operation_id = isset($data['operation_id']) ? (int)$data['operation_id'] : null;

        if (isset($data['status'])) $this->status = RequestStatus::tryFrom($data['status']);

        if (isset($data['quantity'])) $this->quantity = (float)$data['quantity'];

        $this->notes = $data['notes'] ?? null;
        $this->created_at = $data['created_at'] ?? null;
        $this->updated_at = $data['updated_at'] ?? null;

        $this->requester_username = $data['requester_username'] ?? null;
        $this->target_username = $data['target_username'] ?? null;
    }
}
