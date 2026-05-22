<?php

declare(strict_types=1);

namespace App\Model;

class LoadoutFps
{
    public ?int $id = null;
    public string $name;
    public ?int $undersuitId = null;
    public ?int $helmetId = null;
    public ?int $coreId = null;
    public ?int $armsId = null;
    public ?int $legsId = null;
    public ?int $backpackId = null;
    public ?int $creatorId = null;
    public array $weaponIds = [];
    public ?string $createdAt = null;
    public ?string $updatedAt = null;

    // Associated roles via units_loadouts
    public array $roles = [];

    public function __construct(array $data = [])
    {
        if (isset($data['id'])) {
            $this->id = (int) $data['id'];
        }
        if (isset($data['set_name'])) {
            $this->name = $data['set_name'];
        }
        if (isset($data['undersuit_id'])) {
            $this->undersuitId = (int) $data['undersuit_id'];
        }
        if (isset($data['helmet_id'])) {
            $this->helmetId = (int) $data['helmet_id'];
        }
        if (isset($data['torso_id'])) {
            $this->coreId = (int) $data['torso_id'];
        }
        if (isset($data['arms_id'])) {
            $this->armsId = (int) $data['arms_id'];
        }
        if (isset($data['legs_id'])) {
            $this->legsId = (int) $data['legs_id'];
        }
        if (isset($data['backpack_id'])) {
            $this->backpackId = (int) $data['backpack_id'];
        }
        if (isset($data['creator_id'])) {
            $this->creatorId = (int) $data['creator_id'];
        }
        if (isset($data['weapon_ids'])) {
            $this->weaponIds = is_string($data['weapon_ids']) ? json_decode($data['weapon_ids'], true) ?: [] : $data['weapon_ids'];
        }
        if (isset($data['created_at'])) {
            $this->createdAt = $data['created_at'];
        }
        if (isset($data['updated_at'])) {
            $this->updatedAt = $data['updated_at'];
        }
    }
}
