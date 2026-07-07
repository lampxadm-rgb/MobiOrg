#!/usr/bin/env php
<?php
/**
 * cron/wipe_check.php
 *
 * Daily cron job that checks whether a scheduled wipe/annual close is due.
 *
 * Settings (system_settings):
 *   - wipe_scheduled_enabled  (0/1)
 *   - wipe_scheduled_date      (YYYY-MM-DD)
 *   - wipe_scheduled_scope     (currently only "annual")
 *   - wipe_keep_credits        (0/1)
 *
 * When enabled AND wipe_scheduled_date <= today, it executes the annual
 * close via WipeService::executeAnnualClose(), then disables the schedule
 * and notifies admins via NotificationService.
 *
 * Recommended crontab entry (runs daily at 03:00):
 *   0 3 * * * php /var/www/dsc_new/html/cron/wipe_check.php >> /var/log/dsc_wipe.log 2>&1
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->safeLoad();

$settingService = new \App\Service\SystemSettingService();
$globalTimezone = $settingService->get('timezone', 'Europe/Rome');
date_default_timezone_set($globalTimezone);

// --- Lock guard: prevent concurrent execution ---
$lockFile = sys_get_temp_dir() . '/dsc_wipe_check.lock';
if (file_exists($lockFile)) {
    $age = time() - (int)@filemtime($lockFile);
    if ($age < 3600) {
        echo "[" . date('Y-m-d H:i:s') . "] Another wipe_check instance is running (lock age {$age}s). Skipping.\n";
        exit(0);
    }
    // Stale lock (>1h) — remove it and continue.
    @unlink($lockFile);
}
file_put_contents($lockFile, (string)time());
register_shutdown_function(function () use ($lockFile) {
    @unlink($lockFile);
});

echo "[" . date('Y-m-d H:i:s') . "] Avvio controllo wipe programmato...\n";

// --- Read schedule settings ---
$enabled = (bool)$settingService->get('wipe_scheduled_enabled', '0');
$date    = $settingService->get('wipe_scheduled_date', '');
$scope   = $settingService->get('wipe_scheduled_scope', 'annual');
$keep    = (bool)$settingService->get('wipe_keep_credits', '0');

if (!$enabled) {
    echo "Wipe non abilitato. Uscita.\n";
    exit(0);
}
if (empty($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    echo "Data programmata non valida o mancante. Uscita.\n";
    exit(0);
}

$today    = date('Y-m-d');
$scheduled = $date;
if ($scheduled > $today) {
    echo "Wipe programmato per il {$scheduled}, oggi è {$today}. Non ancora dovuto.\n";
    exit(0);
}

echo "Wipe dovuto (programmato: {$scheduled}, scope: {$scope}). Avvio...\n";

// --- Execute ---
try {
    $backupService = new \App\Service\BackupService();
    $creditService = new \App\Service\CreditService();
    $wipeService   = new \App\Service\WipeService($backupService, $creditService);

    // Use a system user id for the cron-executed wipe. Try to find an admin;
    // fallback to user id 1 if no admin is found.
    $systemUserId = (int)\App\Core\Database::getInstance()->getConnection()
        ->query("SELECT id FROM users WHERE id IN (SELECT user_id FROM role_configurations WHERE role = 'admin') ORDER BY id LIMIT 1")
        ->fetchColumn();
    if ($systemUserId <= 0) {
        $systemUserId = 1;
    }

    $options = ['keep_credits' => $keep];
    $backupId = $wipeService->executeAnnualClose($options, $systemUserId);

    // Disable the schedule so it doesn't fire again.
    $settingService->set('wipe_scheduled_enabled', '0');

    echo "Wipe annuale eseguito. Backup #{$backupId} creato.\n";

    // Notify admins.
    try {
        $notif = new \App\Service\NotificationService();
        $notif->notifyRole(\App\Enum\SystemRole::ADMIN, "Chiusura annuale completata. Backup #{$backupId} creato. Consulta l'archivio backup dal pannello admin.", '/admin/wipe/backups');
    } catch (\Throwable $ne) {
        echo "Avviso: notifica admin fallita: " . $ne->getMessage() . "\n";
    }

    exit(0);
} catch (\Throwable $e) {
    echo "ERRORE durante il wipe: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}