#!/usr/bin/env php
<?php
/**
 * cron/trade_orders_sync.php
 *
 * Periodic synchronization for cross-org merchant trade ORDERS (buyer side):
 *   Checks this org's OUTGOING orders on the portal. When the seller has
 *   confirmed aUEC receipt (order status = 'completed'), the buyer's container
 *   auto-completes — adds the in-game transfer tax to the PENDING
 *   ASSET_PURCHASE bank_transaction, confirms it to COMPLETED, and completes
 *   the buyer's CROSS_ORG_PURCHASE operation.
 *
 * This complements the same auto-completion logic that runs when the buyer
 * visits the /assets/trading page. The cron ensures offline buyers get
 * their operations completed even without visiting the page.
 *
 * NOTE: The seller's side is now manual — the seller must press "Confirm
 * Transaction" on their CROSS_ORG_SALE operation detail page to confirm they
 * received the aUEC in-game. There is no seller-side auto-dispatch.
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
    // Buyer-side auto-completion:
    // When the seller confirms aUEC receipt, the portal order status
    // becomes 'completed'. The buyer's container detects this and auto-runs
    // the completion logic — adds the in-game transfer tax to the PENDING
    // ASSET_PURCHASE transaction, confirms it to COMPLETED, and completes
    // the buyer's CROSS_ORG_PURCHASE operation.
    // -----------------------------------------------------------------
    $outgoingResult = $tradeService->listOutgoingOrders();
    $outgoingOrders = $outgoingResult['orders'] ?? [];

    if (empty($outgoingOrders)) {
        echo "[" . date('Y-m-d H:i:s') . "] No outgoing trade orders. Done.\n";
        exit(0);
    }

    // Batch-fetch the local operation statuses so we only auto-complete
    // operations that are still PENDING.
    $buyerOpIds = [];
    foreach ($outgoingOrders as $order) {
        $opId = (int)($order['buyer_local_op_id'] ?? 0);
        if ($opId > 0) {
            $buyerOpIds[] = $opId;
        }
    }
    $opStatuses = $assetService->getOperationStatusesByIds($buyerOpIds);

    $completed = 0;
    foreach ($outgoingOrders as $order) {
        if (($order['status'] ?? '') !== 'completed') {
            continue;
        }
        $buyerOpId = (int)($order['buyer_local_op_id'] ?? 0);
        if ($buyerOpId <= 0) {
            continue;
        }
        // Only auto-complete if the local operation is still PENDING
        $opStatus = $opStatuses[$buyerOpId] ?? null;
        if ($opStatus !== \App\Enum\OperationStatus::PENDING->value) {
            continue;
        }
        try {
            $assetService->confirmCrossOrgPurchaseCompletion($buyerOpId, 0);
            $completed++;
            echo "[" . date('Y-m-d H:i:s') . "] Auto-completed purchase for operation #{$buyerOpId} (order #{$order['id']}).\n";
        } catch (\Exception $e) {
            echo "[" . date('Y-m-d H:i:s') . "] ERROR: auto-completion failed for operation #{$buyerOpId}: " . $e->getMessage() . "\n";
        }
    }

    echo "[" . date('Y-m-d H:i:s') . "] Trade orders sync complete. {$completed} buyer order(s) auto-completed.\n";
} catch (\Throwable $e) {
    echo "[" . date('Y-m-d H:i:s') . "] FATAL: " . $e->getMessage() . "\n";
    exit(1);
}