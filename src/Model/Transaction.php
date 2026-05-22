<?php

namespace App\Model;

use App\Enum\TransactionType;
use App\Enum\TransactionStatus;

class Transaction
{
    public int $id;
    public string $transaction_type;
    public ?int $initiator_user_id = null;
    public ?string $initiator_role_context = null;
    public int $amount;
    public string $sign;
    public string $status;
    public ?int $target_user_id = null;
    public ?string $target_role_context = null;
    public ?string $notes = null;
    public ?int $operation_id = null;
    public bool $is_distributed = false;
    public string $created_at;
    public string $updated_at;
    
    // Additional fields that might come from JOINs (e.g. initiator_name, target_name)
    public ?string $initiator_name = null;
    public ?string $target_name = null;

    public function getTypeEnum(): ?TransactionType
    {
        return TransactionType::tryFrom($this->transaction_type);
    }

    public function getStatusEnum(): ?TransactionStatus
    {
        return TransactionStatus::tryFrom($this->status);
    }

    public function getFormattedAmount(): string
    {
        return number_format($this->amount, 0, ',', '.');
    }

    public function getStatusBadgeClass(): string
    {
        $enum = $this->getStatusEnum();
        if (!$enum) return 'bg-secondary';
        return match ($enum) {
            TransactionStatus::PENDING => 'bg-warning',
            TransactionStatus::CONFIRMED => 'bg-success',
            TransactionStatus::COMPLETED => 'bg-success',
            TransactionStatus::REJECTED => 'bg-danger',
            default => 'bg-secondary'
        };
    }
    
    public ?string $initiator_username = null;
    public ?string $target_username = null;

    public function getSignColorClass(): string
    {
        return $this->sign === '+' ? 'text-success' : 'text-danger';
    }
}
