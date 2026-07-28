<?php
/**
 * Dynamic PWA Web App Manifest (per-org).
 *
 * Replaces the static manifest.json "Test Push" artifact.
 * Reads org name + branding from config/system_settings so each org container
 * (and the dev host site) gets its own manifest without provisioning changes.
 *
 * No gcm_sender_id — irrelevant for VAPID/standard Web Push on modern browsers.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->safeLoad();

require_once __DIR__ . '/../src/Core/helpers.php';

// Session is not required, but start it so get_user_theme() doesn't fatal
// (it checks $_SESSION['user_id']). Safe to call without a user.
App\Core\AppMiddleware::startSession();

// --- Resolve org name ---
$orgName = config('app.name', 'Star Citizen Org Manager');
if ($orgName === '') {
    $orgName = 'Star Citizen Org Manager';
}
$shortName = mb_substr($orgName, 0, 12);

// --- Resolve branding colors ---
$branding = get_site_branding();
$baseColor = $branding['site_base_color'] ?? '#343a40';
$textColor = $branding['site_text_color'] ?? '#ffffff';

// --- Resolve logo ---
$logo = config('app.logo', false);
if (!$logo) {
    $logo = '/favicon.ico';
}

// --- Build manifest ---
$manifest = [
    'name'             => $orgName,
    'short_name'        => $shortName,
    'description'      => $orgName . ' — Star Citizen Org Manager',
    'start_url'         => '/',
    'display'          => 'standalone',
    'background_color' => $baseColor,
    'theme_color'      => $baseColor,
    'icons'            => [
        [
            'src'   => $logo,
            'sizes' => '192x192',
            'type'  => 'image/png',
            'purpose' => 'any maskable',
        ],
        [
            'src'   => $logo,
            'sizes' => '512x512',
            'type'  => 'image/png',
            'purpose' => 'any maskable',
        ],
    ],
];

header('Content-Type: application/manifest+json; charset=UTF-8');
header('Cache-Control: no-cache, must-revalidate');

echo json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);