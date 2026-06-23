<?php

declare(strict_types=1);

namespace App\Enum;

enum CreditSourceType: string
{
    case EVENT_CREDIT = 'EVENT_CREDIT';
    case DONATION_CREDIT = 'DONATION_CREDIT';
    case ASSET_PURCHASE = 'ASSET_PURCHASE';
    case MANUAL_ADJUSTMENT = 'MANUAL_ADJUSTMENT';
    case OTHER = 'OTHER';

    public function label(): string
    {
        return trans('credits.' . strtolower($this->value));
    }
}