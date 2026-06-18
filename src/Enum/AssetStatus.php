<?php

namespace App\Enum;

enum AssetStatus: string
{
    case STOCKED    = 'STOCKED';
    case REMOVED    = 'REMOVED';
    case EMPTY      = 'EMPTY';
    // Workflow states (ex-RequestStatus)
    case PENDING    = 'PENDING';
    case CLAIMED    = 'CLAIMED';
    case AVAILABLE  = 'AVAILABLE';
    case APPROVED   = 'APPROVED';
    case DENIED     = 'DENIED';
    case CANCELLED  = 'CANCELLED';
    case COMPLETED  = 'COMPLETED';

    public function label(): string
    {
        return trans('assets.status.' . strtolower($this->value));
    }
}
