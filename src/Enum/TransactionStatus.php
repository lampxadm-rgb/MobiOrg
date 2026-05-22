<?php

namespace App\Enum;

enum TransactionStatus: string
{
    case PENDING = 'PENDING';
    case CONFIRMED = 'CONFIRMED';
    case REJECTED = 'REJECTED';
    case COMPLETED = 'COMPLETED';

    public function label(): string
    {
        return trans('bank.status.' . strtolower($this->value));
    }
}
