<?php

declare(strict_types=1);

namespace App\Model;

use App\Enum\CreditSourceType;
use App\Enum\CreditStatus;

class UserCredit
{
    public int $id;
    public int $user_id;
    public float $amount;
    public string $source_type;
    public ?int $source_id = null;
    public ?int $operation_id = null;
    public string $status;
    public ?string $note = null;
    public ?string $created_at = null;
    public ?string $updated_at = null;

    // Join mappings – populated by queries
    public ?string $username = null;

    public function __construct(array $data = [])
    {
        if (isset($data['id'])) $this->id = (int)$data['id'];
        if (isset($data['user_id'])) $this->user_id = (int)$data['user_id'];
        if (isset($data['amount'])) $this->amount = (float)$data['amount'];
        $this->source_type = $data['source_type'] ?? CreditSourceType::OTHER->value;
        $this->source_id = isset($data['source_id']) ? (int)$data['source_id'] : null;
        $this->operation_id = isset($data['operation_id']) ? (int)$data['operation_id'] : null;
        $this->status = $data['status'] ?? CreditStatus::PENDING->value;
        $this->note = $data['note'] ?? null;
        $this->created_at = $data['created_at'] ?? null;
        $this->updated_at = $data['updated_at'] ?? null;

        $this->username = $data['username'] ?? null;
    }

    public function getSourceTypeEnum(): ?CreditSourceType
    {
        return CreditSourceType::tryFrom($this->source_type);
    }

    public function getStatusEnum(): ?CreditStatus
    {
        return CreditStatus::tryFrom($this->status);
    }

    public function isPositive(): bool
    {
        return $this->amount >= 0;
    }

    public function getFormattedAmount(): string
    {
        $sign = $this->amount >= 0 ? '+' : '';
        return $sign . number_format($this->amount, 2, ',', '.');
    }

    public function getStatusBadgeClass(): string
    {
        $enum = $this->getStatusEnum();
        if (!$enum) {
            return 'bg-secondary';
        }
        return match ($enum) {
            CreditStatus::PENDING => 'bg-warning',
            CreditStatus::CONFIRMED => 'bg-success',
        };
    }
}