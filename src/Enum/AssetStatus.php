<?php

namespace App\Enum;

enum AssetStatus: string
{
    case STOCKED = 'STOCKED';
    case REMOVED = 'REMOVED';
    case EMPTY = 'EMPTY';

    public function label(): string
    {
        return trans('assets.status.' . strtolower($this->value));
    }
}
