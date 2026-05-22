<?php

declare(strict_types=1);

namespace App\Model;

use App\Enum\AssetAction;

class AssetLog
{
    public int $id;
    public ?int $asset_id;
    public ?int $initiator_id;
    public ?string $initiator_role_context;
    public ?int $target_id;
    public ?string $target_role_context;
    public ?AssetAction $action = null;
    public float|int $quantity;
    public ?string $notes;
    public ?string $created_at;
    public ?int $operation_id = null;

    // Join mappings
    public ?string $initiator_username = null;
    public ?string $target_username = null;

    public function __construct(array $data = [])
    {
        if (isset($data['id'])) $this->id = (int)$data['id'];
        $this->asset_id = isset($data['asset_id']) ? (int)$data['asset_id'] : null;
        $this->initiator_id = isset($data['initiator_id']) ? (int)$data['initiator_id'] : null;
        $this->initiator_role_context = $data['initiator_role_context'] ?? null;
        $this->target_id = isset($data['target_id']) ? (int)$data['target_id'] : null;
        $this->target_role_context = $data['target_role_context'] ?? null;
        
        if (isset($data['action'])) $this->action = AssetAction::tryFrom($data['action']);
        
        if (isset($data['quantity'])) $this->quantity = (float)$data['quantity'];
        $this->notes = $data['notes'] ?? null;
        $this->created_at = $data['created_at'] ?? null;

        $this->initiator_username = $data['initiator_username'] ?? null;
        $this->target_username = $data['target_username'] ?? null;
        $this->operation_id = isset($data['operation_id']) ? (int)$data['operation_id'] : null;
    }
}
