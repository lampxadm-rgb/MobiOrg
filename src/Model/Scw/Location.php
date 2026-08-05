<?php

declare(strict_types=1);

namespace App\Model\Scw;

class Location extends ScwBaseModel
{
    public ?int $id = null;
    public ?string $uuid = null;
    public ?string $name = null;
    public ?string $slug = null;
    public ?string $type_name = null;
    public ?string $parent_name = null;
    public ?string $parent_type = null;
    public ?string $star_system_name = null;
    public ?string $designation = null;
    public ?string $description = null;
    public ?string $photo_url = null;
    public ?string $raw_json = null;
    public ?string $updated_at = null;
}