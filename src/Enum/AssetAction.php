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
    case SHARE = 'SHARE';
    case UNSHARE = 'UNSHARE';
    case REQUEST = 'REQUEST';
    case APPROVE = 'APPROVE';
    case DENY = 'DENY';
}
