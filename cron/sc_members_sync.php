#!/usr/bin/env php
<?php
/**
 * cron/sc_members_sync.php
 *
 * Periodic synchronization of the Star Citizen org member roster.
 * Fetches the full roster from the SC API and upserts all rows into
 * the organization_members table, then re-links user_id for matching handles.
 *
 * Run daily via crontab, e.g.:
 *   0 3 * * * php /var/www/html/cron/sc_members_sync.php >> /var/log/cron/sc_members_sync.log 2>&1
 *
 * Also called on first container boot (see entrypoint.sh setup_database).
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->safeLoad();

$globalTimezone = $_ENV['TIMEZONE'] ?? 'UTC';
date_default_timezone_set($globalTimezone);

// --- Lock guard ---
$lockFile = sys_get_temp_dir() . '/dsc_sc_members_sync.lock';
if (file_exists($lockFile)) {
    $age = time() - (int)@filemtime($lockFile);
    if ($age < 300) {
        echo "[" . date('Y-m-d H:i:s') . "] Another sc_members_sync instance is running (lock age {$age}s). Skipping.\n";
        exit(0);
    }
    @unlink($lockFile);
}
file_put_contents($lockFile, getmypid());

register_shutdown_function(function () use ($lockFile) {
    @unlink($lockFile);
});

echo "[" . date('Y-m-d H:i:s') . "] Starting SC org members sync...\n";

try {
    $syncService = new \App\Service\ScMembersSyncService();
    $count = $syncService->syncAll();

    if ($count > 0) {
        echo "[" . date('Y-m-d H:i:s') . "] SC members sync complete: {$count} members synced.\n";
    } else {
        echo "[" . date('Y-m-d H:i:s') . "] SC members sync: no members returned (API unavailable or org slug not set).\n";
    }
} catch (\Exception $e) {
    echo "[" . date('Y-m-d H:i:s') . "] SC members sync ERROR: " . $e->getMessage() . "\n";
    exit(1);
}