#!/usr/bin/env php
<?php
/**
 * cron/trade_orders_sync.php
 *
 * Periodic synchronization for cross-org merchant trade ORDERS (buyer side):
 *   Checks this org's outgoing orders on the portal. When the seller has
 *   confirmed dispatch (order status = 'completed'), the buyer's PENDING
 *   ASSET_PURCHASE bank_transaction is auto-confirmed to COMPLETED and
 *   increased by the in-game transfer tax (Star Citizen aUEC transfer fee).
 *
 * This complements the same auto-confirm logic that runs when the buyer
 * visits the /assets/trading page. The cron ensures offline buyers get
 * their transactions confirmed even without visiting the page.
 *
 * Run every 5 minutes via crontab, e.g.:
 *   trade_orders_sync: php /var/www/html/cron/trade_orders_sync.php >> /var/log/cron/trade_orders_sync.log 2>&1
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/Core/helpers.php';

use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->safeLoad();

$globalTimezone = $_ENV['TIMEZONE'] ?? 'UTC';
date_default_timezone_set($globalTimezone);

// --- Lock guard ---
$lockFile = sys_get_temp_dir() . '/dsc_trade_orders_sync.lock';
if (file_exists($lockFile)) {
    $age = time() - (int)@filemtime($lockFile);
    if ($age < 300) {
        echo "[" . date('Y-m-d H:i:s') . "] Another trade_orders_sync instance is running (lock age {$age}s). Skipping.\n";
        exit(0);
    }
    @unlink($lockFile);
}
file_put_contents($lockFile, getmypid());

register_shutdown_function(function () use ($lockFile) {
    @unlink($lockFile);
});

echo "[" . date('Y-m-d H:i:s') . "] Starting trade orders sync...\n";

try {
    $tradeService = new \App\Service\TradeCollabService();
    $assetService = new \App\Service\AssetService();

    // Fetch this org's outgoing orders (orders where this org is the buyer)
    $result = $tradeService->listOutgoingOrders();
    $orders = $result['orders'] ?? [];

    if (empty($orders)) {
        echo "[" . date('Y-m-d H:i:s') . "] No outgoing trade orders. Done.\n";
        exit(0);
    }

    $confirmed = 0;
    foreach ($orders as $order) {
        if (($order['status'] ?? '') !== 'completed') {
            continue;
        }
        $buyerOpId = (int)($order['buyer_local_op_id'] ?? 0);
        if ($buyerOpId <= 0) {
            continue;
        }
        try {
            if ($assetService->confirmCrossOrgPurchaseOnDispatch($buyerOpId)) {
                $confirmed++;
                echo "[" . date('Y-m-d H:i:s') . "] Auto-confirmed purchase for operation #{$buyerOpId} (order #{$order['id']}).\n";
            }
        } catch (\Exception $e) {
            echo "[" . date('Y-m-d H:i:s') . "] ERROR: auto-confirm failed for operation #{$buyerOpId}: " . $e->getMessage() . "\n";
        }
    }

    echo "[" . date('Y-m-d H:i:s') . "] Trade orders sync complete. {$confirmed} order(s) auto-confirmed.\n";
} catch (\Throwable $e) {
    echo "[" . date('Y-m-d H:i:s') . "] FATAL: " . $e->getMessage() . "\n";
    exit(1);
}