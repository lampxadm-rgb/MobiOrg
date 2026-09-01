<?php

namespace App\Model;

class Operation
{
    public int $id;
    public string $type;
    public string $status;
    public ?int $created_by;
    public ?string $created_by_username = null;
    public ?string $description;
    public ?int $source_operation_id = null;
    public ?int $portal_order_id = null;
    // Seller org id (portal registry) for CROSS_ORG_PURCHASE draft carts and
    // orders — one cart per (buyer, seller org). NULL for other op types.
    public ?int $portal_seller_org_id = null;
    public string $created_at;
    public string $updated_at;

    // Display transaction chosen for the current history context.
    public ?int $display_transaction_id = null;
    public ?string $display_transaction_type = null;
    public ?int $display_transaction_amount = null;
    public ?string $display_transaction_sign = null;
    public ?string $display_transaction_status = null;
    public ?int $display_initiator_user_id = null;
    public ?string $display_initiator_role_context = null;
    public ?string $display_initiator_username = null;
    public ?int $display_target_user_id = null;
    public ?string $display_target_role_context = null;
    public ?string $display_target_username = null;
    public ?string $display_transaction_notes = null;

    // Manager info
    public ?string $manager_role = null;
    public ?int $manager_user_id = null;
    public ?string $manager_username = null;

    /** @var array<int, \App\Model\Transaction> */
    public array $transactions = [];

    /** @var array<int, \App\Model\DiscordEvent> */
    public array $events = [];

    /** @var array<int, \App\Model\AssetLog> */
    public array $asset_logs = [];

    public function getId(): int
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getCreatedBy(): ?int
    {
        return $this->created_by;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getCreatedAt(): string
    {
        return $this->created_at;
    }
}
