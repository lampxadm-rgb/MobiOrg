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
$managerRole = strtoupper($permissions['manager_role'] ?? 'PERSONAL');
if ($managerRole === strtoupper(SystemRole::UNIT_ROLE->value)) $managerRole = 'PERSONAL';

// Back URL and operation path — derive from current path to preserve role context.
// If the controller passed a `backUrl` (from the `from` query param, e.g. when
// arriving from an event show page), use it directly; otherwise derive from
// the current request path (for /assets/{role}/operation and /bank/{role}/operation).
$backUrl = $backUrl ?? null;
$operationPath = '/bank/operation'; // default for /operation?id=X URLs
$viewContext = null; // Role context derived from URL path (null = personal, 'admin'|'banker'|'captain'|'merchant' = role-specific)
$currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($backUrl === null) {
    if (str_starts_with($currentPath, '/assets')) {
        // Asset operation: back goes to the parent path (e.g. /assets/captain/operation → /assets/captain)
        $trimmedPath = rtrim($currentPath, '/');
        if (str_ends_with($trimmedPath, '/operation')) {
            $backUrl = substr($trimmedPath, 0, -strlen('/operation'));
        } else {
            $backUrl = '/assets';
        }
        // Derive view context from assets path
        if (preg_match('#^/assets/(admin|banker|captain|merchant|storekeeper)/#', $currentPath, $assetMatch)) {
            $viewContext = $assetMatch[1];
        }
    } elseif (preg_match('#^/bank/(admin|banker|captain|merchant)/operation#', $currentPath, $roleMatch)) {
        // Bank role-specific operation: back goes to the role dashboard (e.g. /bank/banker/operation → /bank/banker)
        $backUrl = '/bank/' . $roleMatch[1];
        $operationPath = '/bank/' . $roleMatch[1] . '/operation';
        $viewContext = $roleMatch[1];
    } elseif (str_starts_with($currentPath, '/bank/')) {
        // Other bank sub-pages: derive back URL from path
        $trimmedPath = rtrim($currentPath, '/');
        if (str_ends_with($trimmedPath, '/operation')) {
            $backUrl = substr($trimmedPath, 0, -strlen('/operation'));
        }
    } else {
        // /operation?id=X with no `from` param — default back to /bank
        $backUrl = '/bank';
    }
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
    
    <?php if ($hasTransactions): ?>
        <?php include __DIR__ . '/_transactions.php'; ?>
    <?php endif; ?>
    
    <?php if ($hasAssetLogs): ?>
        <?php include __DIR__ . '/_asset_logs.php'; ?>
    <?php endif; ?>
    
    <?php if (!empty($creditMovements)): ?>
        <?php include __DIR__ . '/_credit_movements.php'; ?>
    <?php endif; ?>
    
    <?php if ($canManage || $canDelete || $canManageAsTargetBanker || $canDeleteAsTargetBanker): ?>
        <?php include __DIR__ . '/_modals.php'; ?>
    <?php endif; ?>
</div>