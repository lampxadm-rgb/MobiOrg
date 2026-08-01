<?php

namespace App\Model;

class EventCategory
{
    public ?int $id = null;
    public string $category;
    public ?string $roles = null;
    public ?string $channel_id = null;
    public float $credits = 0.0;
    public ?string $sell_group = null;
    public float $percentage = 0.0;
    public bool $allow_join = true;
    public bool $allow_maybe = false;
    public bool $allow_decline = true;
    public bool $allow_remove = true;
    public bool $shareable = false;

    // Helper method to get decoded roles
    public function getRolesArray(): array
    {
        if (empty($this->roles)) {
            return [];
        }
        return json_decode($this->roles, true) ?: [];
    }
}