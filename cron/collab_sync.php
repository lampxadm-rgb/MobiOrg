#!/usr/bin/env php
<?php
/**
 * cron/collab_sync.php
 *
 * Periodic synchronization for cross-org shared events:
 *   1. Push participant counts for all shared events to the portal.
 *   2. Pull event_data updates for accepted shared copies and sync local events.
 *
 * Run every 5 minutes via crontab, e.g.:
 *   collab_sync: php /var/www/dsc/html/cron/collab_sync.php >> /var/log/dsc_collab_sync.log 2>&1
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->safeLoad();

$globalTimezone = $_ENV['TIMEZONE'] ?? 'UTC';
date_default_timezone_set($globalTimezone);

// --- Lock guard ---
$lockFile = sys_get_temp_dir() . '/dsc_collab_sync.lock';
if (file_exists($lockFile)) {
    $age = time() - (int)@filemtime($lockFile);
    if ($age < 300) {
        echo "[" . date('Y-m-d H:i:s') . "] Another collab_sync instance is running (lock age {$age}s). Skipping.\n";
        exit(0);
    }
    // Stale lock — remove it
    @unlink($lockFile);
}
file_put_contents($lockFile, getmypid());

// Register shutdown function to clean up lock
register_shutdown_function(function () use ($lockFile) {
    @unlink($lockFile);
});

echo "[" . date('Y-m-d H:i:s') . "] Starting collab sync...\n";

try {
    $eventService = new \App\Service\EventService();
    $eventCollab = new \App\Service\EventCollabService();

    // 1. Push all shared events' participant counts
    $eventService->pushAllCollabParticipantCounts();
    echo "[" . date('Y-m-d H:i:s') . "] Pushed participant counts for all shared events.\n";

    // 2. Pull event_data updates for accepted shared copies
    $db = \App\Core\Database::getInstance()->getConnection();
    $stmt = $db->query(
        "SELECT id, collab_share_id, collab_last_sync
         FROM discord_events
         WHERE collab_share_id IS NOT NULL AND is_shared_copy = 1"
    );
    $sharedCopies = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    if (empty($sharedCopies)) {
        echo "[" . date('Y-m-d H:i:s') . "] No shared event copies to sync.\n";
    } else {
        // Fetch outgoing shares to get event_data (for sender's perspective)
        // Actually we need incoming shares — the recipient sees the share in incoming
        $incoming = $eventCollab->listIncomingEventShares(false);
        $incomingShares = $incoming['shares'] ?? [];

        // Also check outgoing (in case this org accepted a broadcast share it can see in incoming)
        // The portal keeps share status as 'pending' for broadcast shares even after acceptance
        // So we find the share by id in the incoming list
        $shareMap = [];
        foreach ($incomingShares as $share) {
            $shareMap[(int)$share['id']] = $share;
        }

        foreach ($sharedCopies as $copy) {
            $shareId = (int)$copy['collab_share_id'];
            $share = $shareMap[$shareId] ?? null;

            if ($share === null) {
                // Share not in incoming (might be cancelled or expired) — skip
                continue;
            }

            if ($share['status'] === 'cancelled') {
                echo "[" . date('Y-m-d H:i:s') . "] Share {$shareId} was cancelled by sender. Local event {$copy['id']} will no longer sync.\n";
                continue;
            }

            $eventDataUpdatedAt = $share['event_data_updated_at'] ?? null;
            $lastSync = $copy['collab_last_sync'] ?? null;

            // Check if event_data has been updated since last sync
            if ($eventDataUpdatedAt !== null && $lastSync !== null) {
                if (strtotime($eventDataUpdatedAt) <= strtotime($lastSync)) {
                    continue; // No updates
                }
            }

            // Sync local event with updated event_data
            $eventData = $share['event_data'] ?? [];
            if (!empty($eventData)) {
                $controller = new \App\Controller\AdminCollabController();
                // Use reflection to call the private syncLocalEventFromEventData via a public method
                // Actually, let's just update directly here
                $event = $eventService->getEventById((int)$copy['id']);
                if ($event === null) {
                    continue;
                }

                // Decode image
                $imageBlob = null;
                if (!empty($eventData['image_base64'])) {
                    $rawBytes = base64_decode($eventData['image_base64']);
                    if ($rawBytes !== false) {
                        $imageBlob = '\x' . bin2hex($rawBytes);
                    }
                }

                // Resolve location
                $locationType = $event['location_type'] ?? null;
                $locationId = $event['location_id'] ?? null;
                if (!empty($eventData['location_name'])) {
                    $resolved = resolveLocationByName($db, $eventData['location_name'], $eventData['location_type'] ?? null);
                    if ($resolved !== null) {
                        $locationType = $resolved['type'];
                        $locationId = $resolved['id'];
                    }
                }

                $stmtUpdate = $db->prepare(
                    'UPDATE discord_events
                     SET name = :name,
                         description = :description,
                         start_time = :start_time,
                         end_time = :end_time,
                         location_type = :loc_type,
                         location_id = :loc_id,
                         image = COALESCE(:image, image),
                         collab_last_sync = NOW(),
                         needs_sync = CASE WHEN discord_event_id IS NOT NULL THEN 1 ELSE needs_sync END
                     WHERE id = :id'
                );
                $stmtUpdate->execute([
                    ':id'          => (int)$copy['id'],
                    ':name'        => $eventData['title'] ?? $event['name'],
                    ':description' => $eventData['description'] ?? $event['description'],
                    ':start_time'  => $eventData['start_time'] ?? $event['start_time'],
                    ':end_time'    => $eventData['end_time'] ?? $event['end_time'],
                    ':loc_type'    => $locationType,
                    ':loc_id'      => $locationId,
                    ':image'       => $imageBlob,
                ]);

                echo "[" . date('Y-m-d H:i:s') . "] Synced event_data for share {$shareId} → local event {$copy['id']}.\n";

                // If this shared copy is already published on Discord, re-sync
                // the Discord event so the recipient's Discord event gets the
                // updated metadata (date/time, description, location, image).
                $updatedEvent = $eventService->getEventById((int)$copy['id']);
                if ($updatedEvent !== null && !empty($updatedEvent['discord_event_id'])) {
                    try {
                        $eventService->publishEventToDiscord((int)$copy['id']);
                        echo "[" . date('Y-m-d H:i:s') . "] Re-synced Discord event for shared copy {$copy['id']}.\n";
                    } catch (\Throwable $publishErr) {
                        echo "[" . date('Y-m-d H:i:s') . "] WARNING: Failed to re-sync Discord event for shared copy {$copy['id']}: " . $publishErr->getMessage() . "\n";
                    }
                }
            }
        }
    }

    echo "[" . date('Y-m-d H:i:s') . "] Collab sync complete.\n";
} catch (\Throwable $e) {
    echo "[" . date('Y-m-d H:i:s') . "] ERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}

// Clean up lock
@unlink($lockFile);

/**
 * Resolve a location by name, searching cities, stations, and outposts.
 *
 * @return array{type: string, id: int}|null
 */
function resolveLocationByName(\PDO $db, string $name, ?string $hintType = null): ?array
{
    $searchOrder = $hintType
        ? [[$hintType, locationTableForType($hintType)]]
        : [['city', 'uex_cities'], ['station', 'uex_space_stations'], ['outpost', 'uex_outposts']];

    foreach ($searchOrder as [$type, $table]) {
        if ($table === null) {
            continue;
        }
        $stmt = $db->prepare("SELECT id FROM {$table} WHERE name ILIKE :name LIMIT 1");
        $stmt->execute([':name' => $name]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            return ['type' => $type, 'id' => (int)$id];
        }
    }
    return null;
}

function locationTableForType(string $type): ?string
{
    return match ($type) {
        'city' => 'uex_cities',
        'station' => 'uex_space_stations',
        'outpost' => 'uex_outposts',
        default => null,
    };
}