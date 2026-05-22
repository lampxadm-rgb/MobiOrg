<?php
declare(strict_types=1);

namespace App\Enum;

enum LocationType: string
{
    case CITY = 'city';
    case STATION = 'station';
    case OUTPOST = 'outpost';

    public static function values(): array
    {
        return array_map(static fn(self $type) => $type->value, self::cases());
    }

    public static function isValid(?string $type): bool
    {
        return $type !== null && self::tryFrom($type) !== null;
    }

    public static function parseComposite(string $value, string $separator = '|'): ?array
    {
        $parts = explode($separator, $value, 2);
        if (count($parts) !== 2) {
            return null;
        }

        $type = trim($parts[0]);
        $id = (int)trim($parts[1]);

        if (!self::isValid($type) || $id <= 0) {
            return null;
        }

        return ['type' => $type, 'id' => $id];
    }
}