<?php

namespace App\Enum;

enum SystemRole: string
{
    case ACCESS = 'access';
    case CAPTAIN = 'captain';
    case BANKER = 'banker';
    case STOREKEEPER = 'storekeeper';
    case ADMIN = 'admin';
    case MERCHANT = 'merchant';
    case UNIT_ROLE = 'unit_role';

    public function label(): string
    {
        return trans('roles.' . $this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::ACCESS => 'secondary',
            self::CAPTAIN => 'primary',
            self::BANKER => 'success',
            self::STOREKEEPER => 'warning text-dark',
            self::ADMIN => 'danger',
            self::MERCHANT => 'info text-dark',
            self::UNIT_ROLE => 'dark',
        };
    }
}
