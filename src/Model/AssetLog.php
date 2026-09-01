<?php

declare(strict_types=1);

namespace App\Model;

use App\Enum\AssetAction;
use App\Enum\AssetRequestType;
use App\Enum\AssetStatus;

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

    // Workflow state fields (added by migration_asset_logs_workflow.sql)
    public string $status = AssetStatus::COMPLETED->value; // COMPLETED | PENDING | CLAIMED | AVAILABLE | APPROVED | DENIED | CANCELLED
    public ?string $request_type = null; // TRANSFER_OFFER | DONATION | SHARED_REQUEST | null (regular log)

    /**
     * Get the request_type as an AssetRequestType enum, or null if not a workflow log.
     */
    public function getRequestType(): ?AssetRequestType
    {
        return $this->request_type !== null ? AssetRequestType::tryFrom($this->request_type) : null;
    }
    public bool $is_offer = false;
    public ?string $updated_at = null;

    // Join mappings – populated by queries
    public ?string $initiator_username = null;
    public ?string $target_username = null;

    // For workflow requests list: original requester (from PENDING state, via LATERAL join)
    public ?int    $requester_id           = null;
    public ?string $requester_username      = null;
    public ?string $requester_role_context  = null;
    public ?string $original_notes         = null;

    // Asset reference (optional, joined in list queries)
    public ?string $asset_name  = null;
    public ?string $asset_model = null;

    // Cross-org trading cart item metadata (JSONB column item_data, decoded)
    // {listing_id, asset_ref, name, asset_type, reference_id, quality, unit_price, seller_org_id, seller_org_name}
    public ?array $item_data = null;

    public function getItemData(): ?array
    {
        if (is_array($this->item_data)) {
            return $this->item_data;
        }
        return null;
    }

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
        $this->target_username    = $data['target_username']    ?? null;
        $this->operation_id = isset($data['operation_id']) ? (int)$data['operation_id'] : null;

        // Workflow state
        $this->status       = $data['status']       ?? AssetStatus::COMPLETED->value;
        $this->request_type = $data['request_type'] ?? null;
        $this->is_offer     = isset($data['is_offer']) && (bool)$data['is_offer'];
        $this->updated_at   = $data['updated_at']   ?? null;

        // Requests-list extras
        $this->requester_id          = isset($data['requester_id'])          ? (int)$data['requester_id'] : null;
        $this->requester_username     = $data['requester_username']     ?? null;
        $this->requester_role_context = $data['requester_role_context'] ?? null;
        $this->original_notes        = $data['original_notes']         ?? null;
        $this->asset_name            = $data['asset_name']             ?? null;
        $this->asset_model           = $data['asset_model']            ?? null;

        // Cross-org cart item metadata (JSONB decoded by PDO pgsql driver
        // into an array, or a raw JSON string when fetched manually)
        if (isset($data['item_data'])) {
            if (is_array($data['item_data'])) {
                $this->item_data = $data['item_data'];
            } elseif (is_string($data['item_data']) && $data['item_data'] !== '') {
                $decoded = json_decode($data['item_data'], true);
                $this->item_data = is_array($decoded) ? $decoded : null;
            }
        }
    }
}
