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

$assetLogs = $assetLogs ?? [];
$transactions = $transactions ?? [];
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
$managerRole = strtoupper($permissions['manager_role'] ?? 'BANKER');

// Back URL — derive from current path by removing /operation suffix (for asset routes)
// or default to /bank (for bank routes)
$backUrl = '/bank';
$currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($currentPath, '/assets')) {
    // Asset operation: back goes to the parent path (e.g. /assets/captain/operation → /assets/captain)
    $trimmedPath = rtrim($currentPath, '/');
    if (str_ends_with($trimmedPath, '/operation')) {
        $backUrl = substr($trimmedPath, 0, -strlen('/operation'));
    } else {
        $backUrl = '/assets';
    }
}
$currentUri = $_SERVER['REQUEST_URI'];

$hasTransactions = !empty($transactions);
$hasAssetLogs = !empty($assetLogs);
$hasEvents = !empty($relatedEvents) || !empty($sellGroupEvents);
?>
<div class="container-fluid p-0">
    <?php include __DIR__ . '/_header.php'; ?>
    
    <?php if ($isEventOp): ?>
        <?php include __DIR__ . '/_events.php'; ?>
    <?php endif; ?>
    
    <?php if ($isEventOp && ($canManage || ($currentUserPendingTransfer ?? null))): ?>
        <?php include __DIR__ . '/_event_summary.php'; ?>
    <?php endif; ?>
    
    <?php if ($hasTransactions): ?>
        <?php include __DIR__ . '/_transactions.php'; ?>
    <?php endif; ?>
    
    <?php if ($hasAssetLogs): ?>
        <?php include __DIR__ . '/_asset_logs.php'; ?>
    <?php endif; ?>
    
    <?php if ($canDelete): ?>
        <?php include __DIR__ . '/_modals.php'; ?>
    <?php endif; ?>
</div>