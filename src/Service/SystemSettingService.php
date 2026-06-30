<?php

namespace App\Service;

use App\Core\Database;
use PDO;

class SystemSettingService
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    /**
     * Get a specific setting value or default.
     */
    public function get(string $key, ?string $default = null): ?string
    {
        $stmt = $this->db->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return $val !== false ? $val : $default;
    }

    /**
     * Set a setting value.
     */
    public function set(string $key, ?string $value): void
    {
        if ($value === null) {
            $stmt = $this->db->prepare("DELETE FROM system_settings WHERE setting_key = ?");
            $stmt->execute([$key]);
        } else {
            $stmt = $this->db->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value, updated_at = CURRENT_TIMESTAMP");
            $stmt->execute([$key, $value]);
        }
    }

    /**
     * Get all branding settings.
     */
    public function getAllBranding(): array
    {
        $defaults = [
            'site_navbar_bg' => '#343a40',
            'site_navbar_text' => '#ffffff',
            'site_link_color' => '#0d6efd',
            'site_card_border_color' => 'rgba(0,0,0,0.125)'
        ];

        $stmt = $this->db->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key LIKE 'site_%'");
        $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

        // Merge DB values over defaults
        return array_merge($defaults, $rows);
    }

    public function getTaxPercentage(): float
    {
        return (float)$this->get('bank_transfer_tax_percentage', '0.5');
    }

    public function getBankCalculationMode(): bool
    {
        return (bool)$this->get('bank_calculation_mode', '0');
    }

    /**
     * Get the bank credit value used to convert donated aUEC into credits.
     * Returns 0.0 when the setting is missing or invalid (no credits generated).
     */
    public function getBankCreditValue(): float
    {
        $value = $this->get('bank_credit_value');
        if ($value === null) {
            return 0.0;
        }
        $creditValue = (float)$value;
        return $creditValue > 0 ? $creditValue : 0.0;
    }

    /**
     * Get the configured credit value awarded per unit when an asset is used
     * in an event. Returns 0.0 when not configured (no credits awarded).
     */
    public function getEventAssetCreditValue(): float
    {
        $value = $this->get('event_asset_credit_value');
        if ($value === null) {
            return 0.0;
        }
        $creditValue = (float)$value;
        return $creditValue > 0 ? $creditValue : 0.0;
    }
}