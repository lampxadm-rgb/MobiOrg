<?php

$settingService = new \App\Service\SystemSettingService();

/**
 * Resolve the public site URL.
 *
 * The bot calls the PHP API on localhost:81, so HTTP_HOST is "127.0.0.1:81"
 * and cannot be used to determine the public vhost URL.
 *
 * Strategy:
 *  1. Use the saved system_settings.site_url (populated automatically from
 *     the first real browser request that hits the public vhost).
 *  2. If not saved yet, detect from the current request (works for browser
 *     requests arriving on the public vhost).
 *  3. Auto-save when a non-localhost URL is detected, so the bot API on :81
 *     can read it on subsequent calls.
 */
/*function _detect_site_url(\App\Service\SystemSettingService $settings): string
{
    // 1. Check saved value first
    $saved = $settings->get('site_url', '');
    if ($saved) {
        return $saved;
    }

    // 2. Detect from current request
    $scheme = 'http';
    if ((isset($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
    ) {
        $scheme = 'https';
    }

    $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';

    // Skip localhost/127.0.0.1 — can't determine public URL from bot API calls
    if (!$host || preg_match('/^(localhost|127\.0\.0\.1|::1)(:\d+)?$/', $host)) {
        return '';
    }

    $url = $scheme . '://' . $host;

    // 3. Auto-save for future bot API calls (best effort, ignore errors)
    try {
        $settings->set('site_url', $url);
    } catch (\Throwable $e) {
        // Ignore — will retry on next browser request
    }

    return $url;
}*/

return [
    'name' => $_ENV['ORG_NAME'] ?? '' ?: $settingService->get('org_name') ?: 'Star Citizen Org Manager',
    'tag' => $settingService->get('org_tag') ?: ($_ENV['ORG_SLUG'] ?? ''),
    'env' => $_ENV['APP_ENV'] ?? 'production',
    'debug' => (bool)($_ENV['APP_DEBUG'] ?? false),
    // 'url' => _detect_site_url($settingService),
    'url' => "https://" . ($_ENV['BASE_DOMAIN'] ?? ''),
    'logo' => $settingService->get('org_image') ?: (function() {
        $slug = strtolower($_ENV['ORG_SLUG'] ?? '');
        if ($slug === '') {
            return false;
        }
        $logoPath = '/uploads/org/org_logo_' . $slug . '.png';
        $absPath = dirname(__DIR__) . '/public' . $logoPath;
        return is_file($absPath) ? $logoPath : false;
    })(),
    'default_page_title' => 'Star Citizen Org Manager',
];
