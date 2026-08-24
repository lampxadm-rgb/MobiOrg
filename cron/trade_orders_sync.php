#!/usr/bin/env php
<?php
/**
 * cron/trade_orders_sync.php
 *
 * Periodic synchronization for cross-org merchant trade ORDERS (seller side):
 *   Checks this org's incoming orders on the portal. When the buyer has
 *   confirmed receipt (order status = 'completed'), the seller's container
 *   auto-dispatches — deducts the sold asset quantity, confirms the PENDING
 *   CROSS_ORG_SALE bank_transaction to COMPLETED, and completes the seller's
 *   CROSS_ORG_SALE operation.
 *
 * This complements the same auto-dispatch logic that runs when the seller
 * visits the /assets/trading page. The cron ensures offline sellers get
 * their operations completed even without visiting the page.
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

    // -----------------------------------------------------------------
    // Seller-side auto-dispatch (Phase 4 removed from manual workflow):
    // When the buyer confirms receipt, the portal order status becomes
    // 'completed'. The seller's container detects this and auto-runs the
    // dispatch logic — deducts the sold asset quantity, confirms the
    // seller's PENDING CROSS_ORG_SALE transaction, and completes the
    // seller's operation. No manual "Confirm Dispatch" button needed.
    // -----------------------------------------------------------------
    $incomingResult = $tradeService->listIncomingOrders(false);
    $incomingOrders = $incomingResult['orders'] ?? [];

    if (empty($incomingOrders)) {
        echo "[" . date('Y-m-d H:i:s') . "] No incoming trade orders. Done.\n";
        exit(0);
    }

    $dispatched = 0;
    foreach ($incomingOrders as $order) {
        if (($order['status'] ?? '') !== 'completed') {
            continue;
        }
        $sellerOpId = (int)($order['seller_local_op_id'] ?? 0);
        if ($sellerOpId <= 0) {
            continue;
        }
        try {
            $assetService->confirmCrossOrgSaleDispatch($sellerOpId, 0);
            $dispatched++;
            echo "[" . date('Y-m-d H:i:s') . "] Auto-dispatched sale for operation #{$sellerOpId} (order #{$order['id']}).\n";
        } catch (\Exception $e) {
            echo "[" . date('Y-m-d H:i:s') . "] ERROR: auto-dispatch failed for operation #{$sellerOpId}: " . $e->getMessage() . "\n";
        }
    }

    echo "[" . date('Y-m-d H:i:s') . "] Trade orders sync complete. {$dispatched} seller order(s) auto-dispatched.\n";
} catch (\Throwable $e) {
    echo "[" . date('Y-m-d H:i:s') . "] FATAL: " . $e->getMessage() . "\n";
    exit(1);
}