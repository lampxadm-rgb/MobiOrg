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
use App\Enum\SystemRole;

$assetLogs = $assetLogs ?? [];
$canManageAsset = $canManageAsset ?? false;
$isPendingOp = $isPendingOp ?? false;
$isAdmin = $isAdmin ?? false;
$currentUserId = (int)($_SESSION['user_id'] ?? 0);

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
    if (($_al->request_type ?? '') === 'SHARED_REQUEST') {
        $firstSharedLog = $_al;
        break;
    }
}
$sharedRequesterId   = (int)($firstSharedLog?->initiator_id ?? 0);
$sharedRequesterRole = SystemRole::tryFrom((string)($firstSharedLog?->initiator_role_context ?? ''));

// Extract active role context from URL
$activeRoleContext = null;
if (preg_match('#/assets/(storekeeper|banker|captain|merchant)(?:/|$)#i', $currentUri, $m) || preg_match('#/assets/(storekeeper|banker|captain|merchant)(?:/|$)#i', $backUrl, $m)) {
    $activeRoleContext = strtolower($m[1]);
}

$showActionsCol = $isPendingOp && $canManageAsset;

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
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h6 class="mb-0"><i class="bi bi-box-seam me-2"></i><?= trans('assets.asset_logs') ?></h6>
        <?php if ($workflowLog !== null): ?>
            <span class="badge <?= $statusColors[$workflowLog->status] ?? 'bg-secondary' ?>">
                <?= htmlspecialchars($workflowLog->status) ?>
            </span>
        <?php endif; ?>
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
                            <?php if ($workflowLog && $log->id === $workflowLog->id): ?>
                                <?php
                                // TRANSFER_OFFER — PENDING → Accept / Deny
                                if ($workflowType === 'TRANSFER_OFFER' && $workflowStatus === 'PENDING'
                                    && ($isTarget || $hasTargetRole || $isAdmin)):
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
                                // TRANSFER_OFFER — CLAIMED → Confirm Receipt + location
                                elseif ($workflowType === 'TRANSFER_OFFER' && $workflowStatus === 'CLAIMED'
                                    && ($isTarget || $hasTargetRole || $isAdmin)):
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
                                // DONATION — PENDING → Claim
                                elseif ($workflowType === 'DONATION' && $workflowStatus === 'PENDING'
                                    && ($activeRoleContext !== null || !$isInitiator) && ($hasAnyOrgRole || $isAdmin)):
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
                                // DONATION — CLAIMED → Confirm Receipt + location
                                elseif ($workflowType === 'DONATION' && $workflowStatus === 'CLAIMED'
                                    && ($isInitiator || $hasInitiatorRole || $isAdmin)):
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
                                // SHARED_REQUEST — PENDING → Confirm Available / Deny
                                elseif ($workflowType === 'SHARED_REQUEST' && $workflowStatus === 'PENDING'
                                    && ($isTarget || $hasTargetRole || $isAdmin)):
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
                                // SHARED_REQUEST — AVAILABLE → Confirm Receipt + location
                                elseif ($workflowType === 'SHARED_REQUEST' && $workflowStatus === 'AVAILABLE'
                                    && ($currentUserId === $sharedRequesterId
                                        || ($sharedRequesterRole && user_can($sharedRequesterRole))
                                        || $isAdmin)):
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