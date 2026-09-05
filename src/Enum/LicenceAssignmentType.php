<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * How a driving licence resolves its covered vehicles.
 *
 * - MANUAL: an explicit list of scw_vehicles ids (licences.vehicle_ids JSONB).
 * - AUTO:   career/role/size_class filters (licences.career_filter /
 *           role_filter / size_filter JSONB arrays) — combined AND across
 *           dimensions, OR within a dimension. Only non-concept vehicles
 *           (production_status IS DISTINCT FROM 'in-concept') are matched.
 */
enum LicenceAssignmentType: string
{
    case MANUAL = 'manual';
    case AUTO = 'auto';

    public function label(): string
    {
        return trans('licences.type_' . $this->value);
    }
}