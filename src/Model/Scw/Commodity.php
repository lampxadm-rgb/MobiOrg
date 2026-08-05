<?php

declare(strict_types=1);

namespace App\Model\Scw;

class Commodity extends ScwBaseModel
{
    public ?int $id = null;
    public ?string $uuid = null;
    public ?string $name = null;
    public ?string $slug = null;
    public ?string $key = null;
    public ?string $display_name = null;
    public ?string $description = null;
    public ?string $commodity_groups = null;
    public ?bool $is_mineable = null;
    public ?string $kind = null;
    public int|float|null $density_g_per_cc = null;
    public ?string $photo_url = null;
    public ?string $raw_json = null;
    public ?string $updated_at = null;
}