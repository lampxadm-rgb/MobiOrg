<?php

declare(strict_types=1);

namespace App\Enum;

enum CreditStatus: string
{
    case PENDING = 'PENDING';
    case CONFIRMED = 'CONFIRMED';

    public function label(): string
    {
        return trans('credits.status_' . strtolower($this->value));
    }
}