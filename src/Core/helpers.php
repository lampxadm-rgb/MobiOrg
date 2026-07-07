<?php

// Functions helpers globali

use App\Core\Translator;
use App\Service\RoleService;
use App\Enum\SystemRole;

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return $_SESSION['csrf_token'] ?? '';
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
    }
}

if (!function_exists('user_can')) {
    /**
     * Check if the currently logged-in user has a specific System Role.
     */
    function user_can(SystemRole $role): bool
    {
        if (!isset($_SESSION['user_roles'])) {
            return false;
        }
        
        // We use a static instance to avoid reloading mappings multiple times in one request if called frequently
        static $roleService = null;
        if ($roleService === null) {
            $roleService = new RoleService();
        }

        return $roleService->hasSystemRole($_SESSION['user_roles'], $role);
    }
}
if (!function_exists('get_user_theme')) {
    function get_user_theme(): string
    {
        // Check if user object is already globally available or in session
        // For now, simpler approach: if logged in, query DB or cache.
        // Optimization: checking session user_theme (update login to store it?)
        // Let's assume we query if ID exists, or rely on a cookie if we want to avoid DB query on every page.
        // BUT: Requirements said "save in table users".
        if (isset($_SESSION['user_id'])) {
            // Check if we have it in session to avoid DB hit? 
            // Better: update AuthService to store 'theme_mode' in session on login/refresh.
            // Fallback: Query.
             static $cachedTheme = null;
             if ($cachedTheme) return $cachedTheme;

             $db = \App\Core\Database::getInstance()->getConnection();
             $stmt = $db->prepare("SELECT theme_mode FROM users WHERE id = ?");
             $stmt->execute([$_SESSION['user_id']]);
             $theme = $stmt->fetchColumn();
             return $cachedTheme = ($theme ?: 'auto');
        }
        return 'auto';
    }
}

if (!function_exists('get_site_branding')) {
    function get_site_branding(): array
    {
        static $branding = null;
        if ($branding === null) {
            $settingService = new \App\Service\SystemSettingService();
            $branding = $settingService->getAllBranding();
        }
        return $branding;
    }
}
if (!function_exists('trans')) {
    function trans(string $key, array $params = []): string
    {
        return Translator::get($key, $params);
    }
}

if (!function_exists('asset_quality_multiplier')) {
    /**
     * Calculate the quality-based price multiplier for an asset.
     *
     * Wrapper around AssetService::calculateQualityMultiplier() so templates
     * can apply the same quality scaling used in purchaseAsset()/approvePurchaseByOwner()
     * without instantiating the service.
     *
     * @param int $quality Asset quality score (0–1000+)
     * @return float Price multiplier (1.0 for Q ≤ 600, up to 10.0 for Q ≥ 1000)
     */
    function asset_quality_multiplier(int $quality): float
    {
        return \App\Service\AssetService::calculateQualityMultiplier($quality);
    }
}

if (!function_exists('__')) {
    /**
     * @deprecated Use trans() instead. Kept for backward compatibility only.
     */
    function __(string $key, array $params = []): string
    {
        return Translator::get($key, $params);
    }
}

if (!function_exists('config')) {
    function config(string $key, $default = null)
    {
        static $config = [];
        
        $parts = explode('.', $key);
        $file = array_shift($parts);

        // Load config file if not cached
        if (!isset($config[$file])) {
            $path = __DIR__ . '/../../config/' . $file . '.php';
            if (file_exists($path)) {
                $config[$file] = require $path;
            } else {
                return $default;
            }
        }

        // Navigate configuration array
        $value = $config[$file];
        foreach ($parts as $part) {
            if (is_array($value) && array_key_exists($part, $value)) {
                $value = $value[$part];
            } else {
                return $default;
            }
        }

        return $value;
    }
}
