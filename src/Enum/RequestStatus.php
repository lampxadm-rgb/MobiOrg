<?php

declare(strict_types=1);

namespace App\Enum;

enum RequestStatus: string
{
    case PENDING = 'PENDING';
    case APPROVED = 'APPROVED';
    case DENIED = 'DENIED';
    case CANCELLED = 'CANCELLED';
}
