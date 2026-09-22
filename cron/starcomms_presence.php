#!/usr/bin/env php
<?php
/**
 * cron/starcomms_presence.php
 *
 * Monitors event presence from the Star Comms roster.  When Star Comms is
 * the configured presence source, this cron fetches the roster of
 * connected users every 60 seconds and increments ``minutes_present`` for
 * active event participants connected to the event's squad nets.
 *
 * Finalization (attendance check) is NOT handled here — the bot continues
 * to run ``finalize_events`` at end_time as usual.  This cron stops
 * incrementing once the event's end_time passes.
 *
 * Run every minute via crontab, e.g.:
 *   * * * * * php /var/www/dsc/html/cron/starcomms_presence.php >> /var/log/dsc_starcomms_presence.log 2>&1
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->safeLoad();

$globalTimezone = $_ENV['TIMEZONE'] ?? 'UTC';
date_default_timezone_set($globalTimezone);

// --- Lock guard (short — this runs every minute) ---
$lockFile = sys_get_temp_dir() . '/dsc_starcomms_presence.lock';
if (file_exists($lockFile)) {
    $age = time() - (int)@filemtime($lockFile);
    if ($age < 55) {
        // Another instance is still running (less than 55s). Skip.
        exit(0);
    }
    @unlink($lockFile);
}
file_put_contents($lockFile, (string)time());
register_shutdown_function(function () use ($lockFile) {
    @unlink($lockFile);
});

// --- Guards ---
$starComms = new \App\Service\StarCommsService();
if (!$starComms->isPresenceMonitoringActive()) {
    // Star Comms not enabled or not the configured presence source. Exit silently.
    exit(0);
}

// The cron interval (seconds). Should match the crontab schedule (60s).
$CRON_INTERVAL_SECONDS = 60;
$incrementMinutes = $CRON_INTERVAL_SECONDS / 60;

try {
    // Fetch the roster once (cached by the service).
    $roster = $starComms->getRoster();
    if ($roster === null) {
        echo "[" . date('Y-m-d H:i:s') . "] Failed to fetch Star Comms roster. Skipping.\n";
        exit(0);
    }

    // Build netUid → set(userId) map.
    $netUsers = [];
    foreach ($roster as $entry) {
        $netUid = $entry['netUid'];
        if (!isset($netUsers[$netUid])) {
            $netUsers[$netUid] = [];
        }
        $netUsers[$netUid][] = $entry['userId'];
    }

    // Fetch active events (start_time <= NOW() AND end_time >= NOW()).
    // Per-event toggle: events with use_starcomms = 0 do not use Star Comms
    // — the bot monitors their presence via Discord voice channels instead.
    $db = \App\Core\Database::getInstance()->getConnection();
    $stmt = $db->query("
        SELECT e.id
        FROM discord_events e
        WHERE e.start_time <= NOW() AND e.end_time >= NOW()
          AND e.use_starcomms = 1
    ");
    $eventIds = $stmt->fetchAll(\PDO::FETCH_COLUMN);

    if (empty($eventIds)) {
        exit(0);
    }

    $squadService = new \App\Service\EventSquadService();
    $eventService = new \App\Service\EventService();

    foreach ($eventIds as $eventId) {
        $eventId = (int)$eventId;
        $squads = $squadService->getSquadsForEvent($eventId);

        // Collect Discord IDs present across all the event's nets.
        $presentDiscordIds = [];
        foreach ($squads as $squad) {
            $netUid = $squad['starcomms_net_uid'] ?? null;
            if (!$netUid || !isset($netUsers[$netUid])) {
                continue;
            }
            foreach ($netUsers[$netUid] as $discordId) {
                $presentDiscordIds[] = $discordId;
            }
        }

        $presentDiscordIds = array_values(array_unique($presentDiscordIds));
        if (empty($presentDiscordIds)) {
            continue;
        }

        // Increment minutes_present via the shared EventService method.
        $updated = $eventService->updatePresences($eventId, $presentDiscordIds, $incrementMinutes);
        if ($updated > 0) {
            echo "[" . date('Y-m-d H:i:s') . "] Event {$eventId}: +{$incrementMinutes} min for {$updated} users (Star Comms roster).\n";
        }
    }

    exit(0);
} catch (\Throwable $e) {
    echo "[" . date('Y-m-d H:i:s') . "] ERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}