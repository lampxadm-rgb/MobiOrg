<?php
/**
 * @var \App\Model\Operation $operation
 * @var array<int, \App\Model\AssetLog> $assetLogs
 * @var array $permissions
 * @var string $backUrl
 * @var string $currentUri
 * @var bool $canManageAsset
 * @var bool $isPendingOp
 * @var bool $isAdmin
 */

use App\Enum\AssetAction;
use App\Enum\AssetRequestType;
use App\Enum\AssetStatus;
use App\Enum\SystemRole;

$assetLogs = $assetLogs ?? [];
$canManageAsset = $canManageAsset ?? false;
$isPendingOp = $isPendingOp ?? false;
$isAdmin = $isAdmin ?? false;
$currentUserId = (int)($_SESSION['user_id'] ?? 0);

// --- Workflow state: last active log with request_type set (excludes CANCELLED) ---
$workflowLog = null;
foreach (array_reverse($assetLogs) as $log) {
    if (!empty($log->request_type) && $log->status !== AssetStatus::CANCELLED->value) {
        $workflowLog = $log;
        break;
    }
}
$workflowStatus      = $workflowLog?->status        ?? null;
$workflowType        = $workflowLog?->request_type  ?? null;
$workflowInitiatorId = (int)($workflowLog?->initiator_id ?? 0);
$workflowTargetId    = (int)($workflowLog?->target_id    ?? 0);

$isTarget    = ($currentUserId === $workflowTargetId);
$isInitiator = ($currentUserId === $workflowInitiatorId);

$targetSysRole    = SystemRole::tryFrom((string)($workflowLog?->target_role_context    ?? ''));
$initiatorSysRole = SystemRole::tryFrom((string)($workflowLog?->initiator_role_context ?? ''));
$hasTargetRole    = $targetSysRole    && user_can($targetSysRole);
$hasInitiatorRole = $initiatorSysRole && user_can($initiatorSysRole);

$hasAnyOrgRole = user_can(SystemRole::BANKER)
              || user_can(SystemRole::STOREKEEPER)
              || user_can(SystemRole::CAPTAIN)
              || user_can(SystemRole::MERCHANT);

// --- SHARED_REQUEST: first log identifies the original requester ---
$firstSharedLog      = null;
foreach ($assetLogs as $_al) {
    if (($_al->request_type ?? '') === AssetRequestType::SHARED_REQUEST->value) {
        $firstSharedLog = $_al;
        break;
    }
}
$sharedRequesterId   = (int)($firstSharedLog?->initiator_id ?? 0);
$sharedRequesterRole = SystemRole::tryFrom((string)($firstSharedLog?->initiator_role_context ?? ''));

// --- SHARED_REQUEST: is the current user the requester? ---
$isSharedRequester = ($currentUserId === $sharedRequesterId)
    || ($sharedRequesterRole && user_can($sharedRequesterRole));

// --- DONATION: first log identifies the original donor ---
$firstDonationLog = null;
foreach ($assetLogs as $_al) {
    if (($_al->request_type ?? '') === AssetRequestType::DONATION->value) {
        $firstDonationLog = $_al;
        break;
    }
}
$donorId = (int)($firstDonationLog?->initiator_id ?? 0);
$isDonor = ($currentUserId === $donorId);

// --- DONATION: claim log (CLAIM action with request_type=DONATION) ---
$claimLog = null;
foreach ($assetLogs as $_al) {
    $actVal = is_object($_al->action) ? $_al->action->value : (string)$_al->action;
    if (($actVal === AssetAction::CLAIM->value) && (($_al->request_type ?? '') === AssetRequestType::DONATION->value)) {
        $claimLog = $_al;
        break;
    }
}
$claimInitiatorId = (int)($claimLog?->initiator_id ?? 0);
$claimRoleContext = (string)($claimLog?->initiator_role_context ?? '');
$claimSysRole     = SystemRole::tryFrom($claimRoleContext);
$isClaimer        = ($currentUserId === $claimInitiatorId);
$hasClaimerRole   = $claimSysRole && user_can($claimSysRole);

// --- TRANSFER_OFFER: first log identifies the original sender ---
$firstTransferLog = null;
foreach ($assetLogs as $_al) {
    if (($_al->request_type ?? '') === AssetRequestType::TRANSFER_OFFER->value) {
        $firstTransferLog = $_al;
        break;
    }
}
$senderId = (int)($firstTransferLog?->initiator_id ?? 0);
$senderRoleContext = (string)($firstTransferLog?->initiator_role_context ?? '');
$senderSysRole     = SystemRole::tryFrom($senderRoleContext);
$isSender          = ($currentUserId === $senderId);
$hasSenderRole     = $senderSysRole && user_can($senderSysRole);

// --- PURCHASE: first log identifies the original requester and owner ---
$firstPurchaseLog = null;
foreach ($assetLogs as $_al) {
    if (($_al->request_type ?? '') === AssetRequestType::PURCHASE->value) {
        $firstPurchaseLog = $_al;
        break;
    }
}
$purchaseRequesterId = (int)($firstPurchaseLog?->initiator_id ?? 0);
$purchaseOwnerId    = (int)($firstPurchaseLog?->target_id ?? 0);
$purchaseOwnerRole  = (string)($firstPurchaseLog?->target_role_context ?? '');
$isPurchaseRequester = ($currentUserId === $purchaseRequesterId);
$isPurchaseOwner     = ($currentUserId === $purchaseOwnerId);
$purchaseOwnerSysRole = SystemRole::tryFrom($purchaseOwnerRole);
$hasPurchaseOwnerRole = $purchaseOwnerSysRole && user_can($purchaseOwnerSysRole);

// --- EVENT_USE: first log identifies the original requester and asset owner ---
$firstEventUseLog = null;
foreach ($assetLogs as $_al) {
    if (($_al->request_type ?? '') === AssetRequestType::EVENT_USE->value) {
        $firstEventUseLog = $_al;
        break;
    }
}
$eventUseRequesterId = (int)($firstEventUseLog?->initiator_id ?? 0);
$eventUseOwnerId     = (int)($firstEventUseLog?->target_id ?? 0);
$isEventUseRequester = ($currentUserId === $eventUseRequesterId);

// Extract active role context from URL
$activeRoleContext = null;
if (preg_match('#/assets/(storekeeper|banker|captain|merchant)(?:/|$)#i', $currentUri, $m) || preg_match('#/assets/(storekeeper|banker|captain|merchant)(?:/|$)#i', $backUrl, $m)) {
    $activeRoleContext = strtolower($m[1]);
}
// Admin path context
$isAdminContext = (bool)preg_match('#/assets/admin(?:/|$)#i', $currentUri) || (bool)preg_match('#/assets/admin(?:/|$)#i', $backUrl);

// Determine view context: 'personal', 'role', or 'admin'
$viewContext = 'personal';
if ($isAdminContext) {
    $viewContext = 'admin';
} elseif ($activeRoleContext !== null) {
    $viewContext = 'role';
}

// Check if user holds the active role context
$hasActiveRole = $activeRoleContext !== null
    && SystemRole::tryFrom($activeRoleContext)
    && user_can(SystemRole::from($activeRoleContext));

// --- Source asset location (for pre-selecting in confirm receipt forms) ---
$sourceAsset = null;
$sourceAssetLocationValue = null; // e.g. "CITY-5" or "STATION-12"
$sourceAssetLocationName = null;  // e.g. "Lorville" or "Port Olisar"
if ($firstTransferLog?->asset_id) {
    $sourceAsset = (new \App\Service\AssetService())->getAssetById((int)$firstTransferLog->asset_id);
} elseif ($firstDonationLog?->asset_id) {
    $sourceAsset = (new \App\Service\AssetService())->getAssetById((int)$firstDonationLog->asset_id);
} elseif ($firstSharedLog?->asset_id) {
    $sourceAsset = (new \App\Service\AssetService())->getAssetById((int)$firstSharedLog->asset_id);
} elseif ($firstPurchaseLog?->asset_id) {
    $sourceAsset = (new \App\Service\AssetService())->getAssetById((int)$firstPurchaseLog->asset_id);
} elseif ($firstEventUseLog?->asset_id) {
    $sourceAsset = (new \App\Service\AssetService())->getAssetById((int)$firstEventUseLog->asset_id);
}
if ($sourceAsset && $sourceAsset->location_type && $sourceAsset->location_id) {
    $sourceAssetLocationValue = $sourceAsset->location_type . '-' . $sourceAsset->location_id;
    $sourceAssetLocationName = (new \App\Service\UexService())->getLocationName($sourceAsset->location_type, $sourceAsset->location_id);
}

$showActionsCol = $isPendingOp && $canManageAsset;

$actionColors = [
    AssetAction::ADD->value              => 'bg-success',
    AssetAction::REMOVE->value           => 'bg-danger',
    AssetAction::TRANSFER->value         => 'bg-info text-dark',
    AssetAction::DONATE->value           => 'bg-primary',
    AssetAction::CLAIM->value            => 'bg-warning text-dark',
    'CONFIRM_TRANSFER'                   => 'bg-success',
    AssetAction::DENY->value             => 'bg-danger',
    AssetAction::EDIT->value             => 'bg-secondary',
    AssetAction::REQUEST->value          => 'bg-secondary',
    AssetAction::USE->value              => 'bg-info text-dark',
];

$statusColors = [
    AssetStatus::PENDING->value   => 'bg-warning text-dark',
    AssetStatus::CLAIMED->value   => 'bg-info text-dark',
    AssetStatus::AVAILABLE->value => 'bg-primary',
    AssetStatus::APPROVED->value  => 'bg-success',
    AssetStatus::DENIED->value    => 'bg-danger',
    AssetStatus::CANCELLED->value => 'bg-secondary',
    AssetStatus::COMPLETED->value => 'bg-success',
];
?>
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h6 class="mb-0"><i class="bi bi-box-seam me-2"></i><?= trans('assets.asset_logs') ?></h6>
    </div>
    <div class="card-body p-0">
        <?php if (empty($assetLogs)): ?>
            <div class="p-3 text-muted"><?= trans('assets.no_logs') ?></div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th><?= trans('common.date') ?></th>
                        <th><?= trans('assets.action') ?></th>
                        <th><?= trans('assets.asset') ?></th>
                        <th><?= trans('assets.initiator') ?></th>
                        <th><?= trans('assets.target') ?></th>
                        <th><?= trans('assets.quantity') ?></th>
                        <th><?= trans('common.status') ?></th>
                        <th><?= trans('common.notes') ?></th>
                        <?php if ($showActionsCol): ?>
                        <th class="text-end"><?= trans('common.actions') ?></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($assetLogs as $log): ?>
                    <tr>
                        <td class="text-nowrap">
                            <?= $log->created_at ? date('d/m/y H:i', strtotime($log->created_at)) : '—' ?>
                        </td>
                        <td>
                            <?php $actionVal = $log->action?->value ?? (string)$log->action; ?>
                            <span class="badge <?= $actionColors[$actionVal] ?? 'bg-secondary' ?>">
                                <?= htmlspecialchars($actionVal) ?>
                            </span>
                        </td>
                        <td>
                            <?php
                            $assetHistoryUrl = !empty($log->asset_id)
                                ? ($activeRoleContext
                                    ? '/assets/' . htmlspecialchars($activeRoleContext) . '/history?id=' . (int)$log->asset_id
                                    : '/assets/history?id=' . (int)$log->asset_id)
                                : '';
                            ?>
                            <?php if (!empty($log->asset_name) && $assetHistoryUrl): ?>
                                <a href="<?= $assetHistoryUrl ?>" class="fw-semibold text-decoration-none"><?= htmlspecialchars($log->asset_name) ?></a>
                                <?php if (!empty($log->asset_type)): ?>
                                    <small class="text-muted">(<?= htmlspecialchars(is_object($log->asset_type) ? $log->asset_type->value : $log->asset_type) ?>)</small>
                                <?php endif; ?>
                            <?php elseif (!empty($log->asset_name)): ?>
                                <span class="fw-semibold"><?= htmlspecialchars($log->asset_name) ?></span>
                                <?php if (!empty($log->asset_type)): ?>
                                    <small class="text-muted">(<?= htmlspecialchars(is_object($log->asset_type) ? $log->asset_type->value : $log->asset_type) ?>)</small>
                                <?php endif; ?>
                            <?php elseif (!empty($log->asset_id) && $assetHistoryUrl): ?>
                                <a href="<?= $assetHistoryUrl ?>" class="text-muted text-decoration-none">#<?= (int)$log->asset_id ?></a>
                            <?php elseif (!empty($log->asset_id)): ?>
                                <span class="text-muted">#<?= (int)$log->asset_id ?></span>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= htmlspecialchars($log->initiator_username ?? 'System') ?>
                            <?php if ($log->initiator_role_context): ?>
                                <small class="text-muted">(<?= htmlspecialchars($log->initiator_role_context) ?>)</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= htmlspecialchars($log->target_username ?? '—') ?>
                            <?php if ($log->target_role_context): ?>
                                <small class="text-muted">(<?= htmlspecialchars($log->target_role_context) ?>)</small>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars((string)($log->quantity ?? '—')) ?></td>
                        <td>
                            <?php if (!empty($log->status)): ?>
                                <span class="badge <?= $statusColors[$log->status] ?? 'bg-secondary' ?>">
                                    <?= htmlspecialchars($log->status) ?>
                                </span>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($log->notes ?? '') ?></td>
                        <?php if ($showActionsCol): ?>
                        <td class="text-end">
                            <?php
                            // ─────────────────────────────────────────────────────────────
                            // PER-ROW ACTION BUTTONS
                            // Actions appear on the specific log row they relate to,
                            // not just on the latest workflow log.
                            // ─────────────────────────────────────────────────────────────
                            $logActionVal = is_object($log->action) ? $log->action->value : (string)$log->action;
                            $logRequestType = $log->request_type ?? '';
                            $logStatus = $log->status ?? '';
                            $isWorkflowRow = !empty($logRequestType);
                            $showAction = false;

                            if ($isWorkflowRow && $isPendingOp):
                                // ─────────────────────────────────────────────────────────
                                // ADMIN — Deny button on any workflow row
                                // ─────────────────────────────────────────────────────────
                                if ($viewContext === 'admin'):
                                    // For DONATION CLAIMED: show deny on DONATE row (deny donation)
                                    //   and on CLAIM row (deny claim only)
                                    if ($workflowType === AssetRequestType::DONATION->value && $workflowStatus === AssetStatus::CLAIMED->value):
                                        if ($logActionVal === AssetAction::DONATE->value):
                                            // Deny the entire donation
                                            $showAction = true;
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_deny">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                            data-confirm="<?= trans('assets.confirm_deny') ?>" data-confirm-btn-class="btn-danger" data-confirm-btn-text="<?= trans('assets.deny') ?>" data-confirm-title="<?= trans('assets.deny') ?>">
                                            <i class="bi bi-x-lg me-1"></i><?= trans('assets.deny') ?>
                                        </button>
                                    </form>
                            <?php
                                        elseif ($logActionVal === AssetAction::CLAIM->value && $logStatus === AssetStatus::CLAIMED->value):
                                            // Deny the claim only (cancel claim, donation goes back to PENDING)
                                            $showAction = true;
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_cancel_claim">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                            data-confirm="<?= trans('assets.confirm_cancel_claim') ?>" data-confirm-btn-class="btn-danger" data-confirm-btn-text="<?= trans('assets.cancel_claim') ?>" data-confirm-title="<?= trans('assets.cancel_claim') ?>">
                                            <i class="bi bi-x-lg me-1"></i><?= trans('assets.cancel_claim') ?>
                                        </button>
                                    </form>
                            <?php
                                        endif;
                                    elseif ($workflowType === AssetRequestType::TRANSFER_OFFER->value && $workflowStatus === AssetStatus::CLAIMED->value):
                                        if ($logActionVal === AssetAction::TRANSFER_OFFER->value):
                                            // Deny the entire transfer
                                            $showAction = true;
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_deny">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                            data-confirm="<?= trans('assets.confirm_deny') ?>" data-confirm-btn-class="btn-danger" data-confirm-btn-text="<?= trans('assets.deny') ?>" data-confirm-title="<?= trans('assets.deny') ?>">
                                            <i class="bi bi-x-lg me-1"></i><?= trans('assets.deny') ?>
                                        </button>
                                    </form>
                            <?php
                                        elseif ($logActionVal === AssetAction::APPROVE->value && $logStatus === AssetStatus::CLAIMED->value):
                                            // Cancel the acceptance only (transfer goes back to PENDING)
                                            $showAction = true;
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_cancel_claim">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                            data-confirm="<?= trans('assets.confirm_cancel_claim') ?>" data-confirm-btn-class="btn-danger" data-confirm-btn-text="<?= trans('assets.cancel_claim') ?>" data-confirm-title="<?= trans('assets.cancel_claim') ?>">
                                            <i class="bi bi-x-lg me-1"></i><?= trans('assets.cancel_claim') ?>
                                        </button>
                                    </form>
                            <?php
                                        endif;
                                    else:
                                        // All other workflow types: deny button on the latest workflow log
                                        // For SHARED_REQUEST, also show cancel request button
                                        if ($log->id === $workflowLog->id):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_deny">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                            data-confirm="<?= trans('assets.confirm_deny') ?>" data-confirm-btn-class="btn-danger" data-confirm-btn-text="<?= trans('assets.deny') ?>" data-confirm-title="<?= trans('assets.deny') ?>">
                                            <i class="bi bi-x-lg me-1"></i><?= trans('assets.deny') ?>
                                        </button>
                                    </form>
                            <?php
                                            if ($workflowType === AssetRequestType::SHARED_REQUEST->value):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline ms-1">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_cancel_shared_request">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                            data-confirm="<?= trans('assets.confirm_cancel_request') ?? 'Are you sure you want to cancel this request?' ?>" data-confirm-btn-class="btn-warning" data-confirm-btn-text="<?= trans('assets.cancel_request') ?? 'Cancel Request' ?>" data-confirm-title="<?= trans('assets.cancel_request') ?? 'Cancel Request' ?>">
                                            <i class="bi bi-x-circle me-1"></i><?= trans('assets.cancel_request') ?? 'Cancel Request' ?>
                                        </button>
                                    </form>
                            <?php
                                            endif;
                                        endif;
                                    endif;

                                // ─────────────────────────────────────────────────────────
                                // DONATION — PENDING (DONATE row)
                                // ─────────────────────────────────────────────────────────
                                elseif ($workflowType === AssetRequestType::DONATION->value && $workflowStatus === AssetStatus::PENDING->value
                                    && $logActionVal === AssetAction::DONATE->value):
                                    // Personal: Cancel donation (donor only)
                                    if ($isDonor && $viewContext === 'personal'):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_cancel_donation">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                            data-confirm="<?= trans('assets.confirm_cancel_donation') ?>" data-confirm-btn-class="btn-warning" data-confirm-btn-text="<?= trans('assets.cancel_donation') ?>" data-confirm-title="<?= trans('assets.cancel_donation') ?>">
                                            <i class="bi bi-x-circle me-1"></i><?= trans('assets.cancel_donation') ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;
                                    // Role: Claim donation
                                    if ($viewContext === 'role' && $hasActiveRole && $hasAnyOrgRole):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline ms-1">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_claim_donation">
                                        <input type="hidden" name="claimer_role" value="<?= htmlspecialchars((string)$activeRoleContext) ?>">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <span class="spinner-grow spinner-grow-sm me-1 d-none" aria-hidden="true"></span>
                                            <i class="bi bi-hand-index me-1"></i><?= trans('assets.claim') ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;

                                // ─────────────────────────────────────────────────────────
                                // DONATION — CLAIMED, DONATE row → Cancel donation (donor)
                                // ─────────────────────────────────────────────────────────
                                elseif ($workflowType === AssetRequestType::DONATION->value && $workflowStatus === AssetStatus::CLAIMED->value
                                    && $logActionVal === AssetAction::DONATE->value):
                                    if ($isDonor && $viewContext === 'personal'):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_cancel_donation">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                            data-confirm="<?= trans('assets.confirm_cancel_donation') ?>" data-confirm-btn-class="btn-warning" data-confirm-btn-text="<?= trans('assets.cancel_donation') ?>" data-confirm-title="<?= trans('assets.cancel_donation') ?>">
                                            <i class="bi bi-x-circle me-1"></i><?= trans('assets.cancel_donation') ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;

                                // ─────────────────────────────────────────────────────────
                                // DONATION — CLAIMED, CLAIM row → Cancel claim + Confirm receipt
                                // ─────────────────────────────────────────────────────────
                                elseif ($workflowType === AssetRequestType::DONATION->value && $workflowStatus === AssetStatus::CLAIMED->value
                                    && $logActionVal === AssetAction::CLAIM->value && $logStatus === AssetStatus::CLAIMED->value):
                                    // Role: Cancel claim (claimer or claimer role)
                                    if ($viewContext === 'role' && $hasActiveRole && ($isClaimer || $hasClaimerRole)):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_cancel_claim">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                            data-confirm="<?= trans('assets.confirm_cancel_claim') ?>" data-confirm-btn-class="btn-warning" data-confirm-btn-text="<?= trans('assets.cancel_claim') ?>" data-confirm-title="<?= trans('assets.cancel_claim') ?>">
                                            <i class="bi bi-arrow-counterclockwise me-1"></i><?= trans('assets.cancel_claim') ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;
                                    // Role: Confirm receipt (claimer or claimer role)
                                    if ($viewContext === 'role' && $hasActiveRole && ($isClaimer || $hasClaimerRole)):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline-flex gap-2 align-items-center flex-wrap ms-1">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_confirm_transfer">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <select name="location" class="form-select form-select-sm" style="width:auto;">
                                            <?php if ($sourceAssetLocationValue): ?>
                                            <option value=""><?= trans('assets.same_as_source') ?> (<?= htmlspecialchars($sourceAssetLocationName ?? '') ?>)</option>
                                            <?php else: ?>
                                            <option value=""><?= trans('assets.select_location') ?>…</option>
                                            <?php endif; ?>
                                            <?php foreach ((new \App\Service\UexService())->getLocations() as $loc): ?>
                                                <option value="<?= htmlspecialchars($loc['type'] . '-' . $loc['id']) ?>" <?= ($sourceAssetLocationValue === $loc['type'] . '-' . $loc['id']) ? 'selected' : '' ?>>
                                                    [<?= htmlspecialchars($loc['group_label'] ?? ucfirst($loc['type'])) ?>]
                                                    <?= htmlspecialchars($loc['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-success">
                                            <span class="spinner-grow spinner-grow-sm me-1 d-none" aria-hidden="true"></span>
                                            <i class="bi bi-check2-all me-1"></i><?= trans('assets.confirm_receipt') ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;

                                // ─────────────────────────────────────────────────────────
                                // TRANSFER_OFFER — PENDING (TRANSFER_OFFER row)
                                // Sender: Cancel Transfer | Receiver: Accept / Deny
                                // ─────────────────────────────────────────────────────────
                                elseif ($workflowType === AssetRequestType::TRANSFER_OFFER->value && $workflowStatus === AssetStatus::PENDING->value
                                    && $logActionVal === AssetAction::TRANSFER_OFFER->value):
                                    // Sender role: Cancel transfer (only on sender's role page)
                                    if ($viewContext === 'role' && $hasActiveRole && $activeRoleContext !== null
                                        && strtolower($activeRoleContext) === strtolower($senderRoleContext)):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_cancel_transfer">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                            data-confirm="<?= trans('assets.confirm_cancel_transfer') ?>" data-confirm-btn-class="btn-warning" data-confirm-btn-text="<?= trans('assets.cancel_transfer') ?>" data-confirm-title="<?= trans('assets.cancel_transfer') ?>">
                                            <i class="bi bi-x-circle me-1"></i><?= trans('assets.cancel_transfer') ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;
                                    // Target role: Accept / Deny (only on target's role page)
                                    if ($viewContext === 'role' && $hasActiveRole && $activeRoleContext !== null
                                        && strtolower($activeRoleContext) === strtolower((string)($firstTransferLog->target_role_context ?? ''))):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline ms-1">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_accept_transfer">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-success">
                                            <span class="spinner-grow spinner-grow-sm me-1 d-none" aria-hidden="true"></span>
                                            <i class="bi bi-check-lg me-1"></i><?= trans('assets.accept') ?>
                                        </button>
                                    </form>
                                    <form method="post" action="/operation/manage" class="d-inline ms-1">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_deny">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                            data-confirm="<?= trans('assets.confirm_deny') ?>" data-confirm-btn-class="btn-danger" data-confirm-btn-text="<?= trans('assets.deny') ?>" data-confirm-title="<?= trans('assets.deny') ?>">
                                            <i class="bi bi-x-lg me-1"></i><?= trans('assets.deny') ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;

                                // ─────────────────────────────────────────────────────────
                                // TRANSFER_OFFER — CLAIMED, TRANSFER_OFFER row → Cancel transfer (sender)
                                // ─────────────────────────────────────────────────────────
                                elseif ($workflowType === AssetRequestType::TRANSFER_OFFER->value && $workflowStatus === AssetStatus::CLAIMED->value
                                    && $logActionVal === AssetAction::TRANSFER_OFFER->value):
                                    // Sender role: Cancel transfer (only on sender's role page)
                                    if ($viewContext === 'role' && $hasActiveRole && $activeRoleContext !== null
                                        && strtolower($activeRoleContext) === strtolower($senderRoleContext)):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_cancel_transfer">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                            data-confirm="<?= trans('assets.confirm_cancel_transfer') ?>" data-confirm-btn-class="btn-warning" data-confirm-btn-text="<?= trans('assets.cancel_transfer') ?>" data-confirm-title="<?= trans('assets.cancel_transfer') ?>">
                                            <i class="bi bi-x-circle me-1"></i><?= trans('assets.cancel_transfer') ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;

                                // ─────────────────────────────────────────────────────────
                                // TRANSFER_OFFER — CLAIMED (APPROVE row) → Confirm Receipt
                                // ─────────────────────────────────────────────────────────
                                elseif ($workflowType === AssetRequestType::TRANSFER_OFFER->value && $workflowStatus === AssetStatus::CLAIMED->value
                                    && $logActionVal === AssetAction::APPROVE->value && $logStatus === AssetStatus::CLAIMED->value
                                    && (($viewContext === 'role' && $hasActiveRole && $activeRoleContext !== null
                                        && strtolower($activeRoleContext) === strtolower((string)($firstTransferLog->target_role_context ?? '')))
                                        || ($viewContext === 'personal' && $isTarget))):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline-flex gap-2 align-items-center flex-wrap">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_confirm_transfer">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <select name="location" class="form-select form-select-sm" style="width:auto;">
                                            <?php if ($sourceAssetLocationValue): ?>
                                            <option value=""><?= trans('assets.same_as_source') ?> (<?= htmlspecialchars($sourceAssetLocationName ?? '') ?>)</option>
                                            <?php else: ?>
                                            <option value=""><?= trans('assets.select_location') ?>…</option>
                                            <?php endif; ?>
                                            <?php foreach ((new \App\Service\UexService())->getLocations() as $loc): ?>
                                                <option value="<?= htmlspecialchars($loc['type'] . '-' . $loc['id']) ?>" <?= ($sourceAssetLocationValue === $loc['type'] . '-' . $loc['id']) ? 'selected' : '' ?>>
                                                    [<?= htmlspecialchars($loc['group_label'] ?? ucfirst($loc['type'])) ?>]
                                                    <?= htmlspecialchars($loc['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-success">
                                            <span class="spinner-grow spinner-grow-sm me-1 d-none" aria-hidden="true"></span>
                                            <i class="bi bi-check2-all me-1"></i><?= trans('assets.confirm_receipt') ?>
                                        </button>
                                    </form>
                            <?php
                                // ─────────────────────────────────────────────────────────
                                // SHARED_REQUEST — PENDING (REQUEST row)
                                // ─────────────────────────────────────────────────────────
                                elseif ($workflowType === AssetRequestType::SHARED_REQUEST->value && $workflowStatus === AssetStatus::PENDING->value
                                    && $logActionVal === AssetAction::REQUEST->value):
                                    // Requester: Cancel Request (personal or role context)
                                    if ($isSharedRequester):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_cancel_shared_request">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                            data-confirm="<?= trans('assets.confirm_cancel_request') ?? 'Are you sure you want to cancel this request?' ?>" data-confirm-btn-class="btn-warning" data-confirm-btn-text="<?= trans('assets.cancel_request') ?? 'Cancel Request' ?>" data-confirm-title="<?= trans('assets.cancel_request') ?? 'Cancel Request' ?>">
                                            <i class="bi bi-x-circle me-1"></i><?= trans('assets.cancel_request') ?? 'Cancel Request' ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;
                                    // Owner: Confirm Available (with optional quantity) + Deny
                                    // Owner can be in role context (role hangar) or personal context (shared personal asset)
                                    $isOwnerOfSharedAsset = ($viewContext === 'personal' && $currentUserId === $workflowTargetId)
                                        || ($viewContext === 'role' && $hasActiveRole && ($isTarget || $hasTargetRole))
                                        || ($viewContext === 'admin');
                                    if ($isOwnerOfSharedAsset):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline-flex gap-2 align-items-center flex-wrap">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_confirm_availability">
                                        <input type="hidden" name="role_context" value="<?= htmlspecialchars((string)($workflowLog->target_role_context ?? $activeRoleContext ?? '')) ?>">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <?php
                                            // Get the asset for max quantity
                                            $sharedAsset = null;
                                            if ($firstSharedLog) {
                                                $sharedAsset = (new \App\Service\AssetService())->getAssetById((int)$firstSharedLog->asset_id);
                                            }
                                            $maxQty = $sharedAsset ? (float)$sharedAsset->quantity : 999;
                                            $stepQty = ($sharedAsset && $sharedAsset->asset_type === \App\Enum\AssetType::ITEM) ? '1' : '0.001';
                                        ?>
                                        <input type="number" name="confirmed_quantity" class="form-control form-control-sm" style="width:5rem;" min="<?= $stepQty === '1' ? '1' : '0.001' ?>" step="<?= $stepQty ?>" max="<?= htmlspecialchars((string)$maxQty) ?>" value="<?= htmlspecialchars((string)($firstSharedLog->quantity ?? 1)) ?>" title="<?= trans('assets.confirm_quantity') ?? 'Confirm quantity or leave empty' ?>">
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <span class="spinner-grow spinner-grow-sm me-1 d-none" aria-hidden="true"></span>
                                            <i class="bi bi-check-lg me-1"></i><?= trans('assets.confirm_available') ?>
                                        </button>
                                    </form>
                                    <form method="post" action="/operation/manage" class="d-inline ms-1">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_deny">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                            data-confirm="<?= trans('assets.confirm_deny') ?>" data-confirm-btn-class="btn-danger" data-confirm-btn-text="<?= trans('assets.deny') ?>" data-confirm-title="<?= trans('assets.deny') ?>">
                                            <i class="bi bi-x-lg me-1"></i><?= trans('assets.deny') ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;
                                // ─────────────────────────────────────────────────────────
                                // SHARED_REQUEST — AVAILABLE (APPROVE row) → Confirm Receipt
                                // ─────────────────────────────────────────────────────────
                                elseif ($workflowType === AssetRequestType::SHARED_REQUEST->value && $workflowStatus === AssetStatus::AVAILABLE->value
                                    && $logActionVal === AssetAction::APPROVE->value
                                    && (($viewContext === 'personal' && $currentUserId === $sharedRequesterId)
                                        || ($viewContext === 'role' && $hasActiveRole && $sharedRequesterRole && user_can($sharedRequesterRole))
                                        || ($viewContext === 'admin'))):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline-flex gap-2 align-items-center flex-wrap" id="shared-receipt-form-<?= (int)$operation->id ?>">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_confirm_receipt_shared">
                                        <input type="hidden" name="role_context" value="<?= htmlspecialchars((string)($sharedRequesterRole?->value ?? $activeRoleContext ?? '')) ?>">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <input type="hidden" name="use_immediately" id="use_immediately_<?= (int)$operation->id ?>" value="0">

                                        <div class="form-check form-switch me-2">
                                            <input class="form-check-input" type="checkbox" role="switch" id="use_immediately_switch_<?= (int)$operation->id ?>" onchange="var locSelect = document.getElementById('location_select_<?= (int)$operation->id ?>'); document.getElementById('use_immediately_<?= (int)$operation->id ?>').value = this.checked ? '1' : '0'; locSelect.closest('.location-group').style.display = this.checked ? 'none' : '';">
                                            <label class="form-check-label small" for="use_immediately_switch_<?= (int)$operation->id ?>"><?= trans('assets.use_immediately') ?? 'Use Immediately' ?></label>
                                        </div>

                                        <div class="location-group">
                                            <select name="location" id="location_select_<?= (int)$operation->id ?>" class="form-select form-select-sm" style="width:auto;">
                                                <?php if ($sourceAssetLocationValue): ?>
                                                <option value=""><?= trans('assets.same_as_source') ?> (<?= htmlspecialchars($sourceAssetLocationName ?? '') ?>)</option>
                                                <?php else: ?>
                                                <option value=""><?= trans('assets.select_location') ?>…</option>
                                                <?php endif; ?>
                                                <?php foreach ((new \App\Service\UexService())->getLocations() as $loc): ?>
                                                    <option value="<?= htmlspecialchars($loc['type'] . '-' . $loc['id']) ?>" <?= ($sourceAssetLocationValue === $loc['type'] . '-' . $loc['id']) ? 'selected' : '' ?>>
                                                        [<?= htmlspecialchars($loc['group_label'] ?? ucfirst($loc['type'])) ?>]
                                                        <?= htmlspecialchars($loc['name']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-sm btn-success" id="shared-receipt-btn-<?= (int)$operation->id ?>">
                                            <span class="spinner-grow spinner-grow-sm me-1 d-none" aria-hidden="true"></span>
                                            <i class="bi bi-check2-all me-1"></i><?= trans('assets.confirm_receipt') ?>
                                        </button>
                                    </form>
                            <?php
                                    // Requester: Cancel Request (also available in AVAILABLE phase)
                                    if ($isSharedRequester):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline ms-1">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_cancel_shared_request">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                            data-confirm="<?= trans('assets.confirm_cancel_request') ?? 'Are you sure you want to cancel this request?' ?>" data-confirm-btn-class="btn-warning" data-confirm-btn-text="<?= trans('assets.cancel_request') ?? 'Cancel Request' ?>" data-confirm-title="<?= trans('assets.cancel_request') ?? 'Cancel Request' ?>">
                                            <i class="bi bi-x-circle me-1"></i><?= trans('assets.cancel_request') ?? 'Cancel Request' ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;
                                // ─────────────────────────────────────────────────────────
                                // PURCHASE — PENDING (BUY row) → Owner confirms availability + price
                                // ─────────────────────────────────────────────────────────
                                elseif ($workflowType === AssetRequestType::PURCHASE->value && $workflowStatus === AssetStatus::PENDING->value
                                    && $logActionVal === AssetAction::BUY->value):
                                    // Requester: Cancel
                                    if ($isPurchaseRequester):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_cancel_purchase">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                            data-confirm="<?= trans('assets.confirm_cancel_request') ?? 'Are you sure?' ?>" data-confirm-btn-class="btn-warning" data-confirm-btn-text="<?= trans('assets.cancel_request') ?? 'Cancel' ?>" data-confirm-title="<?= trans('assets.cancel_request') ?? 'Cancel' ?>">
                                            <i class="bi bi-x-circle me-1"></i><?= trans('assets.cancel_request') ?? 'Cancel Request' ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;
                                    // Owner (BANKER): Confirm availability + set/edit price
                                    $isPurchaseOwnerOfAsset = ($viewContext === 'personal' && $isPurchaseOwner)
                                        || ($viewContext === 'role' && $hasPurchaseOwnerRole)
                                        || ($viewContext === 'admin');
                                    if ($isPurchaseOwnerOfAsset):
                                        // Fetch current asset price
                                        $purchaseAsset = $firstPurchaseLog ? (new \App\Service\AssetService())->getAssetById((int)$firstPurchaseLog->asset_id) : null;
                                        $purchasePrice = null;
                                        if ($purchaseAsset) {
                                            $purchasePrice = (new \App\Service\AssetService())->getAssetPriceForAsset($purchaseAsset->asset_type, $purchaseAsset->reference_id);
                                        }
                                        $curAuec = $purchasePrice ? (int)($purchasePrice->auec ?? 0) : 0;
                                        $curCredits = $purchasePrice ? (int)($purchasePrice->credits ?? 0) : 0;
                                        $maxQty = $purchaseAsset ? (float)$purchaseAsset->quantity : 999;
                                        $stepQty = ($purchaseAsset && $purchaseAsset->asset_type === \App\Enum\AssetType::ITEM) ? '1' : '0.001';
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline-flex gap-2 align-items-center flex-wrap">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_approve_purchase">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">

                                        <input type="number" name="confirmed_quantity" class="form-control form-control-sm" style="width:5rem;" min="<?= $stepQty === '1' ? '1' : '0.001' ?>" step="<?= $stepQty ?>" max="<?= htmlspecialchars((string)$maxQty) ?>" value="<?= htmlspecialchars((string)($firstPurchaseLog->quantity ?? 1)) ?>" title="<?= trans('assets.confirm_quantity') ?? 'Confirm quantity' ?>">

                                        <div class="input-group input-group-sm" style="width:auto;">
                                            <span class="input-group-text">aUEC</span>
                                            <input type="number" name="auec_price" class="form-control" style="width:6rem;" min="0" value="<?= $curAuec > 0 ? (string)$curAuec : '' ?>" placeholder="0">
                                        </div>
                                        <div class="input-group input-group-sm" style="width:auto;">
                                            <span class="input-group-text"><?= trans('assets.price_credits') ?></span>
                                            <input type="number" name="credits_price" class="form-control" style="width:6rem;" min="0" value="<?= $curCredits > 0 ? (string)$curCredits : '' ?>" placeholder="0">
                                        </div>

                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <span class="spinner-grow spinner-grow-sm me-1 d-none" aria-hidden="true"></span>
                                            <i class="bi bi-check-lg me-1"></i><?= trans('assets.confirm_available') ?? 'Confirm' ?>
                                        </button>
                                    </form>
                                    <form method="post" action="/operation/manage" class="d-inline ms-1">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_cancel_purchase">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                            data-confirm="<?= trans('assets.confirm_deny') ?? 'Deny?' ?>" data-confirm-btn-class="btn-danger" data-confirm-btn-text="<?= trans('assets.deny') ?? 'Deny' ?>" data-confirm-title="<?= trans('assets.deny') ?? 'Deny' ?>">
                                            <i class="bi bi-x-lg me-1"></i><?= trans('assets.deny') ?? 'Deny' ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;
                                // ─────────────────────────────────────────────────────────
                                // PURCHASE — AVAILABLE (APPROVE row) → Requester confirms receipt
                                // ─────────────────────────────────────────────────────────
                                elseif ($workflowType === AssetRequestType::PURCHASE->value && $workflowStatus === AssetStatus::AVAILABLE->value
                                    && $logActionVal === AssetAction::APPROVE->value
                                    && (($viewContext === 'personal' && $isPurchaseRequester)
                                        || ($viewContext === 'admin'))):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline-flex gap-2 align-items-center flex-wrap" id="purchase-receipt-form-<?= (int)$operation->id ?>">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_confirm_receipt_purchase">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <input type="hidden" name="use_immediately" id="purchase_use_immediately_<?= (int)$operation->id ?>" value="0">

                                        <div class="form-check form-switch me-2">
                                            <input class="form-check-input" type="checkbox" role="switch" id="purchase_use_immediately_switch_<?= (int)$operation->id ?>" onchange="var locSelect = document.getElementById('purchase_location_select_<?= (int)$operation->id ?>'); document.getElementById('purchase_use_immediately_<?= (int)$operation->id ?>').value = this.checked ? '1' : '0'; locSelect.closest('.purchase-location-group').style.display = this.checked ? 'none' : '';">
                                            <label class="form-check-label small" for="purchase_use_immediately_switch_<?= (int)$operation->id ?>"><?= trans('assets.use_immediately') ?? 'Use Immediately' ?></label>
                                        </div>

                                        <div class="purchase-location-group">
                                            <select name="location" id="purchase_location_select_<?= (int)$operation->id ?>" class="form-select form-select-sm" style="width:auto;">
                                                <?php if ($sourceAssetLocationValue): ?>
                                                <option value=""><?= trans('assets.same_as_source') ?? 'Same as source' ?> (<?= htmlspecialchars($sourceAssetLocationName ?? '') ?>)</option>
                                                <?php else: ?>
                                                <option value=""><?= trans('assets.select_location') ?? 'Select location' ?>…</option>
                                                <?php endif; ?>
                                                <?php foreach ((new \App\Service\UexService())->getLocations() as $loc): ?>
                                                    <option value="<?= htmlspecialchars($loc['type'] . '-' . $loc['id']) ?>" <?= ($sourceAssetLocationValue === $loc['type'] . '-' . $loc['id']) ? 'selected' : '' ?>>
                                                        [<?= htmlspecialchars($loc['group_label'] ?? ucfirst($loc['type'])) ?>]
                                                        <?= htmlspecialchars($loc['name']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-sm btn-success">
                                            <span class="spinner-grow spinner-grow-sm me-1 d-none" aria-hidden="true"></span>
                                            <i class="bi bi-check2-all me-1"></i><?= trans('assets.confirm_receipt') ?? 'Confirm Receipt' ?>
                                        </button>
                                    </form>
                                    <form method="post" action="/operation/manage" class="d-inline ms-1">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="action" value="asset_cancel_purchase">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                            data-confirm="<?= trans('assets.confirm_cancel_request') ?? 'Are you sure?' ?>" data-confirm-btn-class="btn-warning" data-confirm-btn-text="<?= trans('assets.cancel_request') ?? 'Cancel' ?>" data-confirm-title="<?= trans('assets.cancel_request') ?? 'Cancel' ?>">
                                            <i class="bi bi-x-circle me-1"></i><?= trans('assets.cancel_request') ?? 'Cancel' ?>
                                        </button>
                                    </form>
                            <?php
                                    // No endif here — PURCHASE AVAILABLE has no inner if.
                                    // The chain continues with EVENT_USE elseif below.

                                // ─────────────────────────────────────────────────────────
                                // EVENT_USE — PENDING (USE row) → Manager confirms or denies
                                // Uses per-row status ($logStatus) instead of global $workflowStatus,
                                // because EVENT operations can have multiple independent EVENT_USE logs
                                // ─────────────────────────────────────────────────────────
                                elseif ($logRequestType === AssetRequestType::EVENT_USE->value && $logStatus === AssetStatus::PENDING->value
                                    && $logActionVal === AssetAction::USE->value):
                                    // Requester: Cancel (only in personal context) — per-row check
                                    if ($currentUserId === (int)$log->initiator_id && $viewContext === 'personal'):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="asset_log_id" value="<?= (int)$log->id ?>">
                                        <input type="hidden" name="action" value="asset_cancel_event_use">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                            data-confirm="<?= trans('assets.confirm_cancel_request') ?? 'Are you sure?' ?>" data-confirm-btn-class="btn-warning" data-confirm-btn-text="<?= trans('assets.cancel_request') ?? 'Cancel' ?>" data-confirm-title="<?= trans('assets.cancel_request') ?? 'Cancel' ?>">
                                            <i class="bi bi-x-circle me-1"></i><?= trans('assets.cancel_request') ?? 'Cancel' ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;
                                    // Manager (can_manage): Confirm + Deny
                                    // Only the operation manager can confirm/deny, not asset initiators
                                    if ($canManage):
                            ?>
                                    <form method="post" action="/operation/manage" class="d-inline ms-1">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="asset_log_id" value="<?= (int)$log->id ?>">
                                        <input type="hidden" name="action" value="asset_confirm_event_use">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-success">
                                            <span class="spinner-grow spinner-grow-sm me-1 d-none" aria-hidden="true"></span>
                                            <i class="bi bi-check-lg me-1"></i><?= trans('assets.confirm_event_use') ?>
                                        </button>
                                    </form>
                                    <form method="post" action="/operation/manage" class="d-inline ms-1">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                        <input type="hidden" name="asset_log_id" value="<?= (int)$log->id ?>">
                                        <input type="hidden" name="action" value="asset_deny_event_use">
                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                            data-confirm="<?= trans('assets.confirm_deny') ?>" data-confirm-btn-class="btn-danger" data-confirm-btn-text="<?= trans('assets.deny_event_use') ?>" data-confirm-title="<?= trans('assets.deny_event_use') ?>">
                                            <i class="bi bi-x-lg me-1"></i><?= trans('assets.deny_event_use') ?>
                                        </button>
                                    </form>
                            <?php
                                    endif;
                                endif;
                            else:
                                // Not a workflow row or operation not pending
                            ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>