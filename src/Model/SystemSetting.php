<?php

namespace App\Model;

class SystemSetting
{
    public string $setting_key;
    public ?string $setting_value = null;
    public ?string $created_at = null;
    public ?string $updated_at = null;
}
