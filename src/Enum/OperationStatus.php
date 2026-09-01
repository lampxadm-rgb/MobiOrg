<?php

namespace App\Enum;

enum OperationStatus: string
{
    case DRAFT = 'DRAFT';
    case PENDING = 'PENDING';
    case COMPLETED = 'COMPLETED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return trans('operations.status.' . strtolower($this->value));
    }
}