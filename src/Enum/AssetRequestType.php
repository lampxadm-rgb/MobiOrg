<?php

declare(strict_types=1);

namespace App\Enum;

enum AssetRequestType: string
{
    case DONATION = 'DONATION';
    case TRANSFER_OFFER = 'TRANSFER_OFFER';
    case SHARED_REQUEST = 'SHARED_REQUEST';
    case PURCHASE = 'PURCHASE';

    public function label(): string
    {
        return trans('assets.request_type.' . strtolower($this->value));
    }
}