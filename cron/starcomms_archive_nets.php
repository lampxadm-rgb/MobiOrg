#!/usr/bin/env php
<?php
/**
 * cron/starcomms_archive_nets.php
 *
 * Archives Star Comms nets for ended events.  A net is archived when its
 * roster is empty OR after the configurable safety delay (default 2h)
 * after the event's end_time — whichever comes first.
 *
 * Run every 5-10 minutes via crontab, e.g.:
 *   starcomms_archive: php /var/www/dsc/html/cron/starcomms_archive_nets.php >> /var/log/dsc_starcomms_archive.log 2>&1
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->safeLoad();

$globalTimezone = $_ENV['TIMEZONE'] ?? 'UTC';
date_default_timezone_set($globalTimezone);

// --- Lock guard ---
$lockFile = sys_get_temp_dir() . '/dsc_starcomms_archive.lock';
if (file_exists($lockFile)) {
    $age = time() - (int)@filemtime($lockFile);
    if ($age < 600) {
        echo "[" . date('Y-m-d H:i:s') . "] Another starcomms_archive instance is running (lock age {$age}s). Skipping.\n";
        exit(0);
    }
    @unlink($lockFile);
}
file_put_contents($lockFile, (string)time());
register_shutdown_function(function () use ($lockFile) {
    @unlink($lockFile);
});

echo "[" . date('Y-m-d H:i:s') . "] Star Comms net archival check starting...\n";

try {
    $squadService = new \App\Service\EventSquadService();
    $archived = $squadService->archiveEndedEventNets();

    if (empty($archived)) {
        echo "No nets to archive.\n";
    } else {
        foreach ($archived as $a) {
            echo "  Archived net {$a['net_uid']} (squad {$a['squad_id']}, event {$a['event_id']}, reason: {$a['reason']})\n";
        }
        echo "Archived " . count($archived) . " net(s).\n";
    }
    exit(0);
} catch (\Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}