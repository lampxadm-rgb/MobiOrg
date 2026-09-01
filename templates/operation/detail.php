<?php
/**
 * @var \App\Model\Operation $operation
 * @var array<int, \App\Model\Transaction> $transactions
 * @var array<int, \App\Model\AssetLog> $assetLogs
 * @var array $relatedEvents
 * @var array $sellGroupEvents
 * @var array $unassignedEvents
 * @var array $permissions  [can_manage, can_delete, is_admin, is_banker, is_pending_op, is_event_op, is_asset_op, can_manage_asset, manager_role, manager_user_id, manager_username]
 */

use App\Enum\OperationType;
use App\Enum\OperationStatus;
use App\Enum\SystemRole;

$assetLogs = $assetLogs ?? [];
$transactions = $transactions ?? [];
$creditMovements = $creditMovements ?? [];
$relatedEvents = $relatedEvents ?? [];
$sellGroupEvents = $sellGroupEvents ?? [];
$unassignedEvents = $unassignedEvents ?? [];

$canManage = $permissions['can_manage'] ?? false;
$canDelete = $permissions['can_delete'] ?? false;
$canManageAsset = $permissions['can_manage_asset'] ?? false;
$isAdmin = $permissions['is_admin'] ?? false;
$isPendingOp = $permissions['is_pending_op'] ?? false;
$isEventOp = $permissions['is_event_op'] ?? false;
$isAssetOp = $permissions['is_asset_op'] ?? false;
$canManageAsTargetBanker = $permissions['can_manage_as_target_banker'] ?? false;
$canDeleteAsTargetBanker = $permissions['can_delete_as_target_banker'] ?? false;
$canChangeManager = $permissions['can_change_manager'] ?? false;
$canCompleteEvent = $permissions['can_complete_event'] ?? false;
$isEventPaymentOp = ($operation->type ?? '') === \App\Enum\OperationType::EVENT_PAYMENT->value;
$isSalaryPaymentOp = ($operation->type ?? '') === \App\Enum\OperationType::SALARY_PAYMENT->value;

// Cross-Org trading: portal order data (fetched by OperationController::show for CROSS_ORG_PURCHASE ops)
$portalOrder = $portalOrder ?? null;
// Asset snapshot extracted from the portal order — used by _asset_logs.php
// to display the asset name + quality for cross-org logs with no local asset_id.
$crossOrgAssetName    = $crossOrgAssetName ?? null;
$crossOrgAssetQuality = $crossOrgAssetQuality ?? null;
$crossOrgAssetType    = $crossOrgAssetType ?? null;
$isCrossOrgPurchase = ($operation->type ?? '') === \App\Enum\OperationType::CROSS_ORG_PURCHASE->value;
$isCrossOrgSale = ($operation->type ?? '') === \App\Enum\OperationType::CROSS_ORG_SALE->value;
$crossOrgOrderStatus = $portalOrder ? trim((string)($portalOrder['status'] ?? '')) : '';
// DRAFT cart (buyer, not yet submitted to the portal): the detail page shows
// the editable cart table + submit button instead of the workflow buttons.
$isDraftCart = $isDraftCart ?? false;
$cartItems = $cartItems ?? [];
$isDraftCartOwner = $isDraftCart && ((int)($operation->created_by ?? 0) === (int)($_SESSION['user_id'] ?? 0));
$canCrossOrgCancel = $isCrossOrgPurchase && $isPendingOp && $canManageAsset && !$isDraftCart
    && $portalOrder !== null && in_array($crossOrgOrderStatus, ['pending', 'approved'], true);
$canCrossOrgCancelSale = $isCrossOrgSale && $isPendingOp && $canManageAsset
    && $portalOrder !== null && in_array($crossOrgOrderStatus, ['pending', 'approved'], true);
$canCrossOrgConfirmSale = $isCrossOrgSale && $isPendingOp && $canManageAsset
    && $portalOrder !== null && in_array($crossOrgOrderStatus, ['approved', 'receipt_confirmed'], true);
$managerRole = strtoupper($permissions['manager_role'] ?? 'PERSONAL');
if ($managerRole === strtoupper(SystemRole::UNIT_ROLE->value)) $managerRole = 'PERSONAL';

// Back URL and operation path — derive from current path to preserve role context.
// The controller may pass a `backUrl` (from the `return_to`/`from` query param,
// e.g. when arriving from an event show page or the trading outgoing-orders
// tab). When absent, the back URL is derived from the current request path.
//
// IMPORTANT: $viewContext (the role context used to gate workflow action
// buttons, payment/complete-event buttons, etc.) is ALWAYS derived from the
// current request path — it is NEVER influenced by the return-path/back URL.
// Previously, when a `from` param set $backUrl to a non-null value, the entire
// path-derivation block was skipped and $viewContext stayed null, causing
// role-gated buttons to render inconsistently depending on the referrer
// (e.g. a buyer CROSS_ORG_PURCHASE op viewed from /assets/trading showed the
// wrong buttons). The two concerns (back URL vs view context) are now
// decoupled.
$backUrl = $backUrl ?? null;
$operationPath = '/bank/operation'; // default for /operation?id=X URLs
$viewContext = null; // Role context derived from URL path (null = personal, 'admin'|'banker'|'captain'|'merchant' = role-specific)
$currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Always derive view context from the current path, regardless of backUrl.
if (preg_match('#^/assets/(admin|banker|captain|merchant|storekeeper)/#', $currentPath, $assetMatch)) {
    $viewContext = $assetMatch[1];
} elseif (preg_match('#^/bank/(admin|banker|captain|merchant)/operation#', $currentPath, $roleMatch)) {
    $viewContext = $roleMatch[1];
}

// Derive a fallback back URL + operation path from the current path. This is
// used only when the controller did not pass an explicit $backUrl.
$pathDerivedBackUrl = null;
$pathDerivedOperationPath = '/bank/operation';
if (str_starts_with($currentPath, '/assets')) {
    // Asset operation: back goes to the parent path (e.g. /assets/captain/operation → /assets/captain)
    $trimmedPath = rtrim($currentPath, '/');
    if (str_ends_with($trimmedPath, '/operation')) {
        $pathDerivedBackUrl = substr($trimmedPath, 0, -strlen('/operation'));
    } else {
        $pathDerivedBackUrl = '/assets';
    }
} elseif (preg_match('#^/bank/(admin|banker|captain|merchant)/operation#', $currentPath, $roleMatch)) {
    // Bank role-specific operation: back goes to the role dashboard (e.g. /bank/banker/operation → /bank/banker)
    $pathDerivedBackUrl = '/bank/' . $roleMatch[1];
    $pathDerivedOperationPath = '/bank/' . $roleMatch[1] . '/operation';
} elseif (str_starts_with($currentPath, '/bank/')) {
    // Other bank sub-pages: derive back URL from path
    $trimmedPath = rtrim($currentPath, '/');
    if (str_ends_with($trimmedPath, '/operation')) {
        $pathDerivedBackUrl = substr($trimmedPath, 0, -strlen('/operation'));
    }
} else {
    // /operation?id=X with no return path — default back to /bank
    $pathDerivedBackUrl = '/bank';
}

// Use the controller-provided backUrl when valid; otherwise fall back to the
// path-derived value (which also sets the role-specific operationPath).
if ($backUrl === null) {
    $backUrl = $pathDerivedBackUrl;
    $operationPath = $pathDerivedOperationPath;
}
$currentUri = $_SERVER['REQUEST_URI'];

$hasTransactions = !empty($transactions);
$hasAssetLogs = !empty($assetLogs);
$hasEvents = !empty($relatedEvents) || !empty($sellGroupEvents);

$hasCompletedTransactions = false;
foreach ($transactions as $_tx) {
    if (in_array((string)($_tx->status ?? ''), [\App\Enum\TransactionStatus::COMPLETED->value, \App\Enum\TransactionStatus::CONFIRMED->value], true)) {
        $hasCompletedTransactions = true;
        break;
    }
}
unset($_tx);

// Payment button visibility: only in the correct view context matching the operation's manager role
$managerRoleLower = strtolower($permissions['manager_role'] ?? 'personal');
$isPersonalManaged = in_array($managerRoleLower, ['', 'personal', SystemRole::UNIT_ROLE->value], true);
$showPaymentButton = $canManage && (
    ($viewContext === null && $isPersonalManaged)
    || $viewContext === $managerRoleLower
);

// Complete-event button visibility: same view-context matching as payment button,
// but gated by can_complete_event (which already checks can_manage + no pending movements + no pending payment op)
$showCompleteButton = $canCompleteEvent && (
    ($viewContext === null && $isPersonalManaged)
    || $viewContext === $managerRoleLower
);

// Check if a payment operation already exists for this EVENT operation
// Fetched for ALL users with access, so anyone can see the "view payment" button if it exists
$existingPaymentOperationId = null;
if ($isEventOp && $hasCompletedTransactions) {
    $paymentService = new \App\Service\PaymentService();
    $existingPaymentOperationId = $paymentService->getExistingPaymentOperationId($operation->id);
}
?>
<div class="container-fluid p-0">
    <?php include __DIR__ . '/_header.php'; ?>
    
    <?php if ($canChangeManager): ?>
        <?php include __DIR__ . '/_change_manager.php'; ?>
    <?php endif; ?>
    
    <?php if ($isEventOp): ?>
        <?php include __DIR__ . '/_events.php'; ?>
    <?php endif; ?>
    
    <?php if ($isEventOp && ($canManage || ($currentUserPendingTransfer ?? null))): ?>
        <?php include __DIR__ . '/_event_summary.php'; ?>
    <?php endif; ?>
    
    <?php if ($isEventOp && $hasCompletedTransactions && $existingPaymentOperationId !== null): ?>
    <div class="mb-4">
        <a href="<?= htmlspecialchars($operationPath) ?>?id=<?= $existingPaymentOperationId ?>" class="btn btn-success">
            <i class="bi bi-eye me-1"></i> <?= trans('operations.view_payment') ?>
        </a>
    </div>
    <?php endif; ?>
    
    <?php if ($isEventOp && $showPaymentButton && $hasCompletedTransactions && $existingPaymentOperationId === null): ?>
    <div class="mb-4">
        <button class="btn btn-primary" 
                hx-get="/bank/calculate-event-payment?operation_id=<?= $operation->id ?>" 
                hx-target="#payment-calculation"
                hx-indicator="#payment-calculation .spinner-grow">
            <i class="bi bi-calculator me-1"></i> <?= trans('operations.calculate_payments') ?>
        </button>
        <div id="payment-calculation" class="mt-3">
            <div class="spinner-grow spinner-grow-sm text-primary d-none" role="status"></div>
        </div>
    </div>
    <?php endif; ?>
    
    <?php if ($isEventOp && $showCompleteButton): ?>
    <div class="mb-4">
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#completeEventModal">
            <i class="bi bi-check-circle me-1"></i> <?= trans('operations.complete_event') ?>
        </button>
    </div>
    <?php endif; ?>
    
    <?php if ($canCrossOrgCancel): ?>
    <div class="mb-4">
        <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelCrossOrgModal">
            <i class="bi bi-x-circle me-1"></i> <?= trans('operations.cross_org_cancel') ?>
        </button>
    </div>
    <?php endif; ?>
    
    <?php if ($canCrossOrgCancelSale): ?>
    <div class="mb-4">
        <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelCrossOrgSaleModal">
            <i class="bi bi-x-circle me-1"></i> <?= trans('operations.cross_org_cancel_sale') ?>
        </button>
    </div>
    <?php endif; ?>

    <?php if ($isDraftCart): ?>
    <div class="mb-4">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-cart3 me-1"></i><?= trans('assets.trading.cart_title') ?>
                    <span class="badge bg-secondary ms-1"><?= trans('operations.status.draft') ?></span>
                </span>
                <?php if (!empty($cartItems)): ?>
                    <span class="text-muted small">
                        <?php
                        $cartSellerOrg = $cartItems[0]['item_data']['seller_org_name'] ?? '';
                        if ($cartSellerOrg !== '') {
                            echo '<span class="badge bg-success me-1">' . htmlspecialchars($cartSellerOrg) . '</span>';
                        }
                        $cartTotal = 0;
                        foreach ($cartItems as $ci) {
                            $cartTotal += (int)round((int)($ci['item_data']['unit_price'] ?? 0) * (float)$ci['quantity']);
                        }
                        echo number_format($cartTotal, 0, ',', '.') . ' aUEC';
                        ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="card-body p-0">
                <?php if (empty($cartItems)): ?>
                    <div class="p-3 text-muted"><?= trans('assets.trading.cart_empty') ?></div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th><?= trans('assets.name') ?></th>
                                    <th><?= trans('assets.qty') ?></th>
                                    <th><?= trans('assets.trading.unit_price') ?></th>
                                    <th class="text-end"><?= trans('assets.trading.subtotal') ?></th>
                                    <?php if ($isDraftCartOwner): ?>
                                        <th class="text-end"><?= trans('common.actions') ?></th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($cartItems as $ci): ?>
                                    <?php
                                    $ciData = $ci['item_data'];
                                    $ciQty = (float)$ci['quantity'];
                                    $ciUnit = (int)($ciData['unit_price'] ?? 0);
                                    $ciSub = (int)round($ciUnit * $ciQty);
                                    $ciIsItem = strtolower($ciData['asset_type'] ?? 'item') === 'item';
                                    $ciStep = $ciIsItem ? '1' : '0.001';
                                    $ciMin = $ciIsItem ? '1' : '0.001';
                                    ?>
                                    <tr>
                                        <td>
                                            <?= htmlspecialchars($ciData['name'] ?? '?') ?>
                                            <span class="badge bg-secondary ms-1"><?= strtoupper($ciData['asset_type'] ?? 'ITEM') ?></span>
                                        </td>
                                        <td>
                                            <?php if ($isDraftCartOwner): ?>
                                                <form method="post" action="/operation/manage" class="d-flex align-items-center gap-1"
                                                      id="cartQtyForm-<?= (int)$ci['id'] ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                                    <input type="hidden" name="action" value="cross_org_cart_update_qty">
                                                    <input type="hidden" name="log_id" value="<?= (int)$ci['id'] ?>">
                                                    <input type="number" class="form-control form-control-sm" style="width: 100px;"
                                                           name="quantity" min="<?= $ciMin ?>" step="<?= $ciStep ?>"
                                                           value="<?= htmlspecialchars((string)$ciQty) ?>" required>
                                                    <button type="submit" class="btn btn-sm btn-outline-primary" title="<?= trans('general.save') ?>">
                                                        <i class="bi bi-check2"></i>
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <?= htmlspecialchars((string)$ciQty) ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= number_format($ciUnit, 0, ',', '.') ?> aUEC</td>
                                        <td class="text-end"><strong><?= number_format($ciSub, 0, ',', '.') ?></strong> aUEC</td>
                                        <?php if ($isDraftCartOwner): ?>
                                            <td class="text-end">
                                                <form method="post" action="/operation/manage"
                                                      onsubmit="return confirm('<?= htmlspecialchars(trans('assets.trading.cart_remove_confirm')) ?>')">
                                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                                    <input type="hidden" name="action" value="cross_org_cart_remove">
                                                    <input type="hidden" name="log_id" value="<?= (int)$ci['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
            <?php if ($isDraftCartOwner && !empty($cartItems)): ?>
                <div class="card-footer d-flex justify-content-end">
                    <button class="btn btn-success"
                            hx-get="/assets/trading/cart-review?operation_id=<?= (int)$operation->id ?>"
                            hx-target="#trade-modal-container"
                            hx-swap="innerHTML">
                        <i class="bi bi-send me-1"></i><?= trans('assets.trading.send_order') ?>
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($hasTransactions): ?>
        <?php include __DIR__ . '/_transactions.php'; ?>
    <?php endif; ?>
    
    <?php if ($hasAssetLogs): ?>
        <?php include __DIR__ . '/_asset_logs.php'; ?>
    <?php endif; ?>
    
    <?php if (!empty($creditMovements)): ?>
        <?php include __DIR__ . '/_credit_movements.php'; ?>
    <?php endif; ?>
    
    <?php if ($canManage || $canDelete || $canManageAsTargetBanker || $canDeleteAsTargetBanker || $canCrossOrgCancel || $canCrossOrgCancelSale || $canCrossOrgConfirmSale): ?>
        <?php include __DIR__ . '/_modals.php'; ?>
    <?php endif; ?>
</div>

<!-- Modal container for HTMX-loaded cart review modal (DRAFT carts) -->
<div id="trade-modal-container"></div>