<?php

declare(strict_types=1);

namespace App\Model\Scw;

class Vehicle extends ScwBaseModel
{
    public ?int $id = null;
    public ?string $uuid = null;
    public ?string $name = null;
    public ?string $slug = null;
    public ?string $game_name = null;
    public ?string $class_name = null;
    public ?string $manufacturer_code = null;
    public ?string $manufacturer_name = null;
    public ?int $chassis_id = null;
    public ?int $size_class = null;
    public ?string $career = null;
    public ?string $role = null;
    public ?bool $is_spaceship = null;
    public ?bool $is_vehicle = null;
    public ?bool $is_gravlev = null;
    public ?bool $is_power_suit = null;
    public int|float|null $cargo_capacity = null;
    public ?int $crew_min = null;
    public ?int $crew_max = null;
    public int|float|null $health = null;
    public int|float|null $shield_hp = null;
    public int|float|null $speed_scm = null;
    public int|float|null $speed_max = null;
    public int|float|null $pledge_price = null;
    public int|float|null $msrp = null;
    public ?string $pledge_url = null;
    public ?string $photo_url = null;
    public ?string $raw_json = null;
    public ?string $updated_at = null;
    public ?int $shipmatrix_id = null;
    public ?string $production_status = null;
    public ?string $production_note = null;
}