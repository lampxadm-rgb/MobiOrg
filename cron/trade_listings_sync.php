#!/usr/bin/env php
<?php
/**
 * cron/trade_listings_sync.php
 *
 * Periodic synchronization for cross-org merchant trade listings:
 *   Pushes this org's merchant asset listings (assets with role_context='merchant'
 *   + merchant_price.auec > 0) to the portal via TradeCollabService.
 *
 * Only runs if share_trade is enabled in the org's collab settings.
 *
 * Run every 5 minutes via crontab, e.g.:
 *   trade_listings_sync: php /var/www/html/cron/trade_listings_sync.php >> /var/log/dsc_trade_sync.log 2>&1
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/Core/helpers.php';

use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->safeLoad();

$globalTimezone = $_ENV['TIMEZONE'] ?? 'UTC';
date_default_timezone_set($globalTimezone);

// --- Lock guard ---
$lockFile = sys_get_temp_dir() . '/dsc_trade_listings_sync.lock';
if (file_exists($lockFile)) {
    $age = time() - (int)@filemtime($lockFile);
    if ($age < 300) {
        echo "[" . date('Y-m-d H:i:s') . "] Another trade_listings_sync instance is running (lock age {$age}s). Skipping.\n";
        exit(0);
    }
    @unlink($lockFile);
}
file_put_contents($lockFile, getmypid());

register_shutdown_function(function () use ($lockFile) {
    @unlink($lockFile);
});

echo "[" . date('Y-m-d H:i:s') . "] Starting trade listings sync...\n";

try {
    $collabClient = new \App\Service\CollabClientService();
    $settings = $collabClient->getSettings();

    if ($settings === null) {
        echo "[" . date('Y-m-d H:i:s') . "] Could not fetch collab settings from portal. Skipping.\n";
        exit(0);
    }

    if (empty($settings['share_trade'])) {
        echo "[" . date('Y-m-d H:i:s') . "] share_trade is not enabled. Skipping.\n";
        exit(0);
    }

    $assetService = new \App\Service\AssetService();
    $listings = $assetService->buildMerchantListingSnapshot();

    echo "[" . date('Y-m-d H:i:s') . "] Built " . count($listings) . " merchant listing(s).\n";

    // Diff check: only push when the listing snapshot actually changed since
    // the last successful push. This avoids hitting the portal registry API
    // every 5 minutes with identical data (log flood + unnecessary DB writes).
    $stateFile = sys_get_temp_dir() . '/dsc_trade_listings_hash.txt';
    $currentHash = md5(json_encode($listings) ?: '');
    $lastHash = (string)@file_get_contents($stateFile);

    if ($currentHash === $lastHash) {
        echo "[" . date('Y-m-d H:i:s') . "] Listings unchanged (hash match). Skipping push.\n";
    } else {
        $tradeService = new \App\Service\TradeCollabService();
        $result = $tradeService->pushListings($listings);

        if ($result === null) {
            echo "[" . date('Y-m-d H:i:s') . "] ERROR: pushListings failed (portal unreachable).\n";
        } elseif (isset($result['error'])) {
            echo "[" . date('Y-m-d H:i:s') . "] ERROR: pushListings returned error: " . $result['error'] . "\n";
        } else {
            // Only record the hash on a successful push
            @file_put_contents($stateFile, $currentHash);
            echo "[" . date('Y-m-d H:i:s') . "] Pushed " . ($result['count'] ?? 0) . " listing(s) to portal.\n";
        }
    }
} catch (\Throwable $e) {
    echo "[" . date('Y-m-d H:i:s') . "] EXCEPTION: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}

echo "[" . date('Y-m-d H:i:s') . "] Trade listings sync complete.\n";