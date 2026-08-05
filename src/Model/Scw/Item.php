<?php

declare(strict_types=1);

namespace App\Model\Scw;

class Item extends ScwBaseModel
{
    public ?int $id = null;
    public ?string $uuid = null;
    public ?string $name = null;
    public ?string $slug = null;
    public ?string $class_name = null;
    public ?string $type = null;
    public ?string $sub_type = null;
    public ?string $classification = null;
    public ?string $classification_label = null;
    public ?string $manufacturer_code = null;
    public ?string $manufacturer_name = null;
    public ?int $size = null;
    public int|float|null $mass = null;
    public ?string $rarity = null;
    public ?string $description = null;
    public ?string $photo_url = null;
    public ?string $raw_json = null;
    public ?string $updated_at = null;
}