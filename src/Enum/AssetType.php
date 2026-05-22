<?php

declare(strict_types=1);

namespace App\Enum;

enum AssetType: string
{
    case ITEM = 'ITEM';
    case COMMODITY = 'COMMODITY';

    public function label(): string
    {
        return match ($this) {
            self::ITEM => 'Item',
            self::COMMODITY => 'Commodity',
        };
    }
}
