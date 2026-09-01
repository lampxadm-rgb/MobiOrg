#!/usr/bin/env php
<?php
/**
 * cron/trade_orders_sync.php
 *
 * Periodic synchronization for cross-org merchant trade ORDERS (buyer + seller).
 * Asset and transaction are INDEPENDENT — each side handles its own half:
 *
 * Buyer side (outgoing orders):
 *   When the seller confirms aUEC receipt (order status = 'auec_confirmed' or
 *   'completed'), the buyer's container confirms the PENDING ASSET_PURCHASE
 *   bank_transaction (adds in-game transfer tax, confirms to COMPLETED). This
 *   is a PURE financial action — it does NOT touch the asset. On 'auec_confirmed',
 *   the operation stays PENDING (BUY log is still PENDING — the buyer hasn't
 *   confirmed receipt yet). On 'completed' (both confirmations done), the BUY
 *   log is already COMPLETED, so the operation auto-completes too.
 *
 * Seller side (incoming orders):
 *   - When the buyer confirms receipt (order status = 'receipt_confirmed' or
 *     'completed'): deduct the sold asset quantity + update the SELL asset_log
 *     to COMPLETED (via confirmCrossOrgSaleReceipt()). This is a PURE asset
 *     action — it does NOT touch the transaction.
 *   - When both confirmations are done (order status = 'completed'): complete
 *     the seller's CROSS_ORG_SALE operation (via confirmCrossOrgSaleCompletion()).
 *
 * This complements the same logic that runs on page-load (AssetController::
 * trading() for buyers, OperationController::show() for sellers). The cron
 * ensures offline users get their operations processed even without visiting
 * the page.
 *
 * NOTE: The seller's aUEC receipt confirmation (confirmCrossOrgSaleDispatch) and
 * the buyer's asset receipt confirmation (confirmCrossOrgReceipt) are manual
 * actions — the cron only handles the auto-detection of the other party's
 * confirmation.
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
        $orderStatus = ($order['status'] ?? '');
        // Process when the seller confirmed aUEC ('auec_confirmed') or when
        // both confirmations are done ('completed'). On 'auec_confirmed', the
        // ASSET_PURCHASE transaction is confirmed (with tax) but the operation
        // stays PENDING (BUY log is still PENDING). On 'completed', the BUY log
        // is already COMPLETED, so the operation auto-completes too.
        if ($orderStatus !== 'completed' && $orderStatus !== 'auec_confirmed') {
            continue;
        }
        $buyerOpId = (int)($order['buyer_local_op_id'] ?? 0);
        if ($buyerOpId <= 0) {
            continue;
        }
        // Only process if the local operation is still PENDING
        $opStatus = $opStatuses[$buyerOpId] ?? null;
        if ($opStatus !== \App\Enum\OperationStatus::PENDING->value) {
            continue;
        }
        try {
            $assetService->confirmCrossOrgPurchaseCompletion($buyerOpId, 0);
            $completed++;
            echo "[" . date('Y-m-d H:i:s') . "] Processed purchase for operation #{$buyerOpId} (order #{$order['id']}, status: {$orderStatus}).\n";
        } catch (\Exception $e) {
            echo "[" . date('Y-m-d H:i:s') . "] ERROR: auto-completion failed for operation #{$buyerOpId}: " . $e->getMessage() . "\n";
        }
    }

    echo "[" . date('Y-m-d H:i:s') . "] Buyer-side sync: {$completed} order(s) processed.\n";

    // -----------------------------------------------------------------
    // Seller-side asset deduction + operation completion:
    // - When portal = 'receipt_confirmed' (buyer confirmed receipt, seller
    //   hasn't confirmed aUEC yet) OR 'completed' (both done): deduct the
    //   sold asset quantity + update the SELL asset_log to COMPLETED (via
    //   confirmCrossOrgSaleReceipt()). Asset and transaction are independent.
    // - When portal = 'completed' (both confirmations done): complete the
    //   seller's CROSS_ORG_SALE operation (via confirmCrossOrgSaleCompletion()).
    // -----------------------------------------------------------------
    $incomingResult = $tradeService->listIncomingOrders();
    $incomingOrders = $incomingResult['orders'] ?? [];

    $sellerOpIds = [];
    foreach ($incomingOrders as $order) {
        $opId = (int)($order['seller_local_op_id'] ?? 0);
        if ($opId > 0) {
            $sellerOpIds[] = $opId;
        }
    }
    $sellerOpStatuses = $assetService->getOperationStatusesByIds($sellerOpIds);

    $saleReceiptProcessed = 0;
    $saleCompleted = 0;
    foreach ($incomingOrders as $order) {
        $orderStatus = ($order['status'] ?? '');
        $sellerOpId = (int)($order['seller_local_op_id'] ?? 0);
        if ($sellerOpId <= 0) {
            continue;
        }
        // Only process if the local operation is still PENDING
        $opStatus = $sellerOpStatuses[$sellerOpId] ?? null;
        if ($opStatus !== \App\Enum\OperationStatus::PENDING->value) {
            continue;
        }

        // Deduct asset + update SELL log to COMPLETED when buyer confirmed
        // receipt (portal = 'receipt_confirmed' or 'completed').
        if (in_array($orderStatus, ['receipt_confirmed', 'completed'], true)) {
            try {
                $assetService->confirmCrossOrgSaleReceipt($sellerOpId, 0);
                $saleReceiptProcessed++;
                echo "[" . date('Y-m-d H:i:s') . "] Deducted asset for sale operation #{$sellerOpId} (order #{$order['id']}, status: {$orderStatus}).\n";
            } catch (\Exception $e) {
                echo "[" . date('Y-m-d H:i:s') . "] ERROR: sale receipt (asset deduction) failed for operation #{$sellerOpId}: " . $e->getMessage() . "\n";
            }
        }

        // Complete the operation only when both confirmations are done
        // (portal = 'completed').
        if ($orderStatus === 'completed') {
            try {
                $assetService->confirmCrossOrgSaleCompletion($sellerOpId, 0);
                $saleCompleted++;
                echo "[" . date('Y-m-d H:i:s') . "] Auto-completed sale for operation #{$sellerOpId} (order #{$order['id']}).\n";
            } catch (\Exception $e) {
                echo "[" . date('Y-m-d H:i:s') . "] ERROR: sale auto-completion failed for operation #{$sellerOpId}: " . $e->getMessage() . "\n";
            }
        }
    }

    echo "[" . date('Y-m-d H:i:s') . "] Seller-side sync: {$saleReceiptProcessed} asset deduction(s), {$saleCompleted} sale operation(s) auto-completed.\n";

    // -----------------------------------------------------------------
    // Abandoned DRAFT cart cleanup (30 days):
    // CROSS_ORG_PURCHASE operations in DRAFT status (never submitted to the
    // portal) older than 30 days are deleted — items + operation — and the
    // buyer gets a notification. Prevents orphan draft carts accumulating
    // forever.
    // -----------------------------------------------------------------
    try {
        $expiredCarts = $assetService->cleanupDraftCarts(30);
        if ($expiredCarts > 0) {
            echo "[" . date('Y-m-d H:i:s') . "] Cleaned up {$expiredCarts} abandoned draft cart(s) (30+ days old).\n";
        }
    } catch (\Exception $e) {
        echo "[" . date('Y-m-d H:i:s') . "] ERROR: draft cart cleanup failed: " . $e->getMessage() . "\n";
    }

    echo "[" . date('Y-m-d H:i:s') . "] Trade orders sync complete.\n";
} catch (\Throwable $e) {
    echo "[" . date('Y-m-d H:i:s') . "] FATAL: " . $e->getMessage() . "\n";
    exit(1);
}