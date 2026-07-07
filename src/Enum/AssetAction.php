<?php

declare(strict_types=1);

namespace App\Enum;

enum AssetAction: string
{
    case ADD = 'ADD';
    case TRANSFER = 'TRANSFER';
    case BUY = 'BUY';
    case SELL = 'SELL';
    case DELETE = 'DELETE';
    case REMOVE = 'REMOVE';
    case SHARE = 'SHARE';
    case UNSHARE = 'UNSHARE';
    case REQUEST = 'REQUEST';
    case APPROVE = 'APPROVE';
    case DENY = 'DENY';
    case TRANSFER_OFFER = 'TRANSFER_OFFER';
    case EDIT = 'EDIT';
    case DESTROY = 'DESTROY';
    case DONATE = 'DONATE';   // Personal donates to Org
    case CLAIM = 'CLAIM';     // Systemrole claims a pending donation
    case USE = 'USE';         // Use asset in an event (quantity decrement on confirm)
    case INIT = 'INIT';         // Initial provenance log after annual close

    public function label(): string
    {
        return trans('assets.asset_action.' . strtolower($this->value));
    }
}
