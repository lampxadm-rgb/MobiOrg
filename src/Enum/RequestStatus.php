<?php

declare(strict_types=1);

namespace App\Enum;

enum RequestStatus: string
{
    case PENDING = 'PENDING';      // Initial state for all request types
    case CLAIMED = 'CLAIMED';      // Donation: a systemrole user claimed it; awaiting donor transfer confirm
    case AVAILABLE = 'AVAILABLE';  // Shared: owner confirmed availability; awaiting requester receipt confirm
    case APPROVED = 'APPROVED';    // Final approved / transferred state
    case DENIED = 'DENIED';        // Denied by any party
    case CANCELLED = 'CANCELLED';  // Cancelled by requester
}
