<?php
/**
 * @var \App\Model\Operation $operation
 * @var \App\Model\AssetLog[] $assetLogs
 * @var array $permissions  [can_manage_asset, is_admin, is_pending_op, is_asset_op]
 */

use App\Enum\OperationType;
use App\Enum\OperationStatus;

$assetLogs = $assetLogs ?? [];

// --- Workflow state: last log with request_type set ---
$workflowLog = null;
foreach (array_reverse($assetLogs) as $log) {
    if (!empty($log->request_type)) {
        $workflowLog = $log;
        break;
    }
}
$workflowStatus      = $workflowLog?->status        ?? null;
$workflowType        = $workflowLog?->request_type  ?? null;
$workflowInitiatorId = (int)($workflowLog?->initiator_id ?? 0);
$workflowTargetId    = (int)($workflowLog?->target_id    ?? 0);
$currentUserId       = (int)($_SESSION['user_id'] ?? 0);
$canAct              = $permissions['can_manage_asset'] ?? false;
$isPending           = ($operation->status === 'PENDING');

// --- Actions column visibility ---
$showActionsCol = $isPending && $canAct;

// --- Per-actor role checks (only relevant when $workflowLog exists) ---
$isTarget         = ($currentUserId === (int)($workflowLog?->target_id    ?? 0));
$isInitiator      = ($currentUserId === (int)($workflowLog?->initiator_id ?? 0));
$targetSysRole    = \App\Enum\SystemRole::tryFrom((string)($workflowLog?->target_role_context    ?? ''));
$initiatorSysRole = \App\Enum\SystemRole::tryFrom((string)($workflowLog?->initiator_role_context ?? ''));
$hasTargetRole    = $targetSysRole    && user_can($targetSysRole);
$hasInitiatorRole = $initiatorSysRole && user_can($initiatorSysRole);
$isAdminUser      = $permissions['is_admin'] ?? false;

// Per le donazioni globali (target_role_context IS NULL), qualsiasi ruolo org può reclamare
$hasAnyOrgRole = user_can(\App\Enum\SystemRole::BANKER)
              || user_can(\App\Enum\SystemRole::STOREKEEPER)
              || user_can(\App\Enum\SystemRole::CAPTAIN)
              || user_can(\App\Enum\SystemRole::MERCHANT);

// --- SHARED_REQUEST: first log identifies the original requester ---
$firstSharedLog      = null;
foreach ($assetLogs as $_al) {
    if (($_al->request_type ?? '') === 'SHARED_REQUEST') {
        $firstSharedLog = $_al;
        break;
    }
}
$sharedRequesterId   = (int)($firstSharedLog?->initiator_id ?? 0);
$sharedRequesterRole = \App\Enum\SystemRole::tryFrom((string)($firstSharedLog?->initiator_role_context ?? ''));

// Back URL
$backUrl = '/assets';
if (!empty($_GET['return_to']) && str_starts_with((string)$_GET['return_to'], '/')) {
    $backUrl = (string)$_GET['return_to'];
}
$currentUri = $_SERVER['REQUEST_URI'];

// Extract active role context from URL if present
$activeRoleContext = null;
if (preg_match('#/assets/(STOREKEEPER|BANKER|CAPTAIN|MERCHANT)(?:/|$)#i', $currentUri, $m) || preg_match('#/assets/(STOREKEEPER|BANKER|CAPTAIN|MERCHANT)(?:/|$)#i', $backUrl, $m)) {
    $activeRoleContext = strtolower($m[1]);
}

// Action badge colors
$actionColors = [
    'ADD'              => 'bg-success',
    'REMOVE'           => 'bg-danger',
    'TRANSFER'         => 'bg-info text-dark',
    'DONATE'           => 'bg-primary',
    'CLAIM'            => 'bg-warning text-dark',
    'CONFIRM_TRANSFER' => 'bg-success',
    'DENY'             => 'bg-danger',
    'EDIT'             => 'bg-secondary',
    'REQUEST'          => 'bg-secondary',
];

// Workflow status badge colors
$statusColors = [
    'PENDING'   => 'bg-warning text-dark',
    'CLAIMED'   => 'bg-info text-dark',
    'AVAILABLE' => 'bg-primary',
    'APPROVED'  => 'bg-success',
    'DENIED'    => 'bg-danger',
    'CANCELLED' => 'bg-secondary',
    'COMPLETED' => 'bg-success',
];
?>
<div class="container-fluid p-0">
    <!-- Header Card -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="bi bi-box-seam me-2"></i>
                <?= trans('assets.operation_detail') ?> #<?= (int)$operation->id ?>
            </h5>
            <div class="d-flex align-items-center gap-2">
                <span class="badge <?= $statusColors[$operation->status] ?? 'bg-secondary' ?>">
                    <?= htmlspecialchars(OperationStatus::from($operation->status)->label()) ?>
                </span>
                <a href="<?= htmlspecialchars($backUrl) ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i><?= trans('common.back') ?>
                </a>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <small class="text-muted d-block"><?= trans('common.type') ?></small>
                    <span class="fw-semibold"><?= htmlspecialchars(OperationType::from($operation->type)->label()) ?></span>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block"><?= trans('common.status') ?></small>
                    <span class="badge <?= $statusColors[$operation->status] ?? 'bg-secondary' ?>">
                        <?= htmlspecialchars(OperationStatus::from($operation->status)->label()) ?>
                    </span>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block"><?= trans('common.created_by') ?></small>
                    <span><?= htmlspecialchars($operation->created_by_username ?? (string)($operation->created_by ?? '-')) ?></span>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block"><?= trans('common.date') ?></small>
                    <span><?= date('Y-m-d H:i', strtotime($operation->created_at)) ?></span>
                </div>
                <?php if (!empty($operation->description)): ?>
                <div class="col-12 mt-2">
                    <small class="text-muted d-block"><?= trans('common.description') ?></small>
                    <span><?= nl2br(htmlspecialchars($operation->description)) ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Asset Logs Table -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header">
            <h6 class="mb-0"><i class="bi bi-journal-text me-2"></i><?= trans('assets.log_history') ?></h6>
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
                            <th><?= trans('assets.initiator') ?></th>
                            <th><?= trans('assets.target') ?></th>
                            <th><?= trans('assets.quantity') ?></th>
                            <th><?= trans('common.notes') ?></th>
                            <th><?= trans('common.status') ?></th>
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
                            <td><?= htmlspecialchars($log->notes ?? '') ?></td>
                            <td>
                                <?php if (!empty($log->request_type)): ?>
                                    <span class="badge <?= $statusColors[$log->status] ?? 'bg-secondary' ?>">
                                        <?= htmlspecialchars($log->status) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <?php if ($showActionsCol): ?>
                            <td class="text-end">
                                <?php if ($workflowLog && $log->id === $workflowLog->id): ?>
                                    <?php
                                    // ============================================================
                                    // TRANSFER_OFFER — PENDING → Accept / Deny
                                    // Actor: target user → target role → admin
                                    // ============================================================
                                    if ($workflowType === 'TRANSFER_OFFER' && $workflowStatus === 'PENDING'
                                        && ($isTarget || $hasTargetRole || $isAdminUser)):
                                    ?>
                                        <form method="post" action="/operation/manage" class="d-inline">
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
                                                onclick="return confirm('<?= trans('assets.confirm_deny') ?>')">
                                                <i class="bi bi-x-lg me-1"></i><?= trans('assets.deny') ?>
                                            </button>
                                        </form>

                                    <?php
                                    // ============================================================
                                    // TRANSFER_OFFER — CLAIMED → Confirm Receipt + location
                                    // Actor: target user → target role → admin
                                    // ============================================================
                                    elseif ($workflowType === 'TRANSFER_OFFER' && $workflowStatus === 'CLAIMED'
                                        && ($isTarget || $hasTargetRole || $isAdminUser)):
                                    ?>
                                        <form method="post" action="/operation/manage" class="d-inline-flex gap-2 align-items-center flex-wrap">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                            <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                            <input type="hidden" name="action" value="asset_confirm_transfer">
                                            <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                            <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                            <select name="location" class="form-select form-select-sm" style="width:auto;" required>
                                                <option value=""><?= trans('assets.select_location') ?>…</option>
                                                <?php foreach ((new \App\Service\UexService())->getLocations() as $loc): ?>
                                                    <option value="<?= htmlspecialchars($loc['type'] . '-' . $loc['id']) ?>">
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
                                    // ============================================================
                                    // DONATION — PENDING → Claim
                                    // Actor: any user with target role (not the original initiator) → admin
                                    // ============================================================
                                    elseif ($workflowType === 'DONATION' && $workflowStatus === 'PENDING'
                                        && !$isInitiator && ($hasTargetRole || $hasAnyOrgRole || $isAdminUser)):
                                    ?>
                                        <form method="post" action="/operation/manage" class="d-inline">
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
                                    // ============================================================
                                    // DONATION — CLAIMED → Confirm Receipt + location
                                    // Actor: claimer (initiator of CLAIMED log) → initiator role → admin
                                    // ============================================================
                                    elseif ($workflowType === 'DONATION' && $workflowStatus === 'CLAIMED'
                                        && ($isInitiator || $hasInitiatorRole || $isAdminUser)):
                                    ?>
                                        <form method="post" action="/operation/manage" class="d-inline-flex gap-2 align-items-center flex-wrap">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                            <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                            <input type="hidden" name="action" value="asset_confirm_transfer">
                                            <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                            <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                            <select name="location" class="form-select form-select-sm" style="width:auto;" required>
                                                <option value=""><?= trans('assets.select_location') ?>…</option>
                                                <?php foreach ((new \App\Service\UexService())->getLocations() as $loc): ?>
                                                    <option value="<?= htmlspecialchars($loc['type'] . '-' . $loc['id']) ?>">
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
                                    // ============================================================
                                    // SHARED_REQUEST — PENDING → Confirm Available / Deny
                                    // Actor: target (asset owner) → target role → admin
                                    // ============================================================
                                    elseif ($workflowType === 'SHARED_REQUEST' && $workflowStatus === 'PENDING'
                                        && ($isTarget || $hasTargetRole || $isAdminUser)):
                                    ?>
                                        <form method="post" action="/operation/manage" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                            <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                            <input type="hidden" name="action" value="asset_confirm_availability">
                                            <input type="hidden" name="role_context" value="<?= htmlspecialchars((string)$activeRoleContext) ?>">
                                            <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                            <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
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
                                                onclick="return confirm('<?= trans('assets.confirm_deny') ?>')">
                                                <i class="bi bi-x-lg me-1"></i><?= trans('assets.deny') ?>
                                            </button>
                                        </form>

                                    <?php
                                    // ============================================================
                                    // SHARED_REQUEST — AVAILABLE → Confirm Receipt + location
                                    // Actor: original requester (first SHARED_REQUEST log initiator) → requester role → admin
                                    // ============================================================
                                    elseif ($workflowType === 'SHARED_REQUEST' && $workflowStatus === 'AVAILABLE'
                                        && ($currentUserId === $sharedRequesterId
                                            || ($sharedRequesterRole && user_can($sharedRequesterRole))
                                            || $isAdminUser)):
                                    ?>
                                        <form method="post" action="/operation/manage" class="d-inline-flex gap-2 align-items-center flex-wrap">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                            <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                            <input type="hidden" name="action" value="asset_confirm_receipt_shared">
                                            <input type="hidden" name="role_context" value="<?= htmlspecialchars((string)$activeRoleContext) ?>">
                                            <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                            <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                            <select name="location" class="form-select form-select-sm" style="width:auto;" required>
                                                <option value=""><?= trans('assets.select_location') ?>…</option>
                                                <?php foreach ((new \App\Service\UexService())->getLocations() as $loc): ?>
                                                    <option value="<?= htmlspecialchars($loc['type'] . '-' . $loc['id']) ?>">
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

                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                <?php else: ?>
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

</div>
