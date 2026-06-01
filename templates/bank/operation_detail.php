<?php
/**
 * @var \App\Model\Operation $operation
 * @var array<int, \App\Model\Transaction> $transactions
 * @var array<int, \App\Model\AssetLog> $assetLogs
 * @var array $relatedEvents
 * @var array $sellGroupEvents
 */
use App\Enum\TransactionType;
use App\Enum\TransactionStatus;
USE App\Enum\OperationType;
use App\Enum\OperationStatus;
use App\Enum\SystemRole;
use App\Enum\AssetAction;
use App\Service\TransactionService;

$relatedEvents   = $relatedEvents   ?? [];
$sellGroupEvents = $sellGroupEvents ?? [];
$permissions     = $permissions     ?? [];
$assetLogs       = $assetLogs       ?? [];

$canManage = $permissions['can_manage'] ?? false;
$canDelete = $permissions['can_delete'] ?? false;
$isAdmin = $permissions['is_admin'] ?? false;
$managerRole = strtoupper($permissions['manager_role'] ?? 'BANKER');

$isPendingOperation = ($operation->status === 'PENDING');
$isEventOperation = ((string)($operation->type ?? '') === 'EVENT');
$currentUserId = (int)($_SESSION['user_id'] ?? 0);
$taxPercentage = (new TransactionService())->getTaxPercentage();
$canCreatorCancelAny = false;
$operationCashNet = 0;
$pendingNetByUser = [];
foreach ($transactions as $txPreview) {
    if ((int)($txPreview->initiator_user_id ?? 0) === $currentUserId && $txPreview->status === TransactionStatus::PENDING->value) {
        $canCreatorCancelAny = true;
    }

    if (in_array((string)$txPreview->status, [TransactionStatus::COMPLETED->value, TransactionStatus::CONFIRMED->value], true)) {
        $operationCashNet += ((string)($txPreview->sign ?? '+') === '-')
            ? -(int)($txPreview->amount ?? 0)
            : (int)($txPreview->amount ?? 0);
    }

    $isEventType = in_array(
        (string)($txPreview->transaction_type ?? ''),
        [TransactionType::EVENT_OUTGO->value, TransactionType::EVENT_PROFIT->value],
        true
    );
    if ($isEventType && (string)$txPreview->status === TransactionStatus::PENDING->value) {
        $initiatorUserId = (int)($txPreview->initiator_user_id ?? 0);
        if ($initiatorUserId > 0) {
            $key = (string)$initiatorUserId;
            if (!isset($pendingNetByUser[$key])) {
                $pendingNetByUser[$key] = [
                    'user_id' => $initiatorUserId,
                    'username' => (string)($txPreview->initiator_username ?? (string)$initiatorUserId),
                    'raw_net' => 0,
                ];
            }
            $pendingNetByUser[$key]['raw_net'] += ((string)($txPreview->sign ?? '+') === '-')
                ? -(int)($txPreview->amount ?? 0)
                : (int)($txPreview->amount ?? 0);
        }
    }
}
$pendingTransfersByUser = [];
foreach ($pendingNetByUser as $row) {
    $rawNet = (int)($row['raw_net'] ?? 0);
    if ($rawNet !== 0) {
        $taxAmount = 0;
        if ((int)$row['user_id'] !== (int)$operation->manager_user_id) {
            $taxAmount = (int)round(abs($rawNet) * $taxPercentage / 100);
        }
        
        $transferAmount = $rawNet > 0
            ? max(0, $rawNet - $taxAmount)
            : abs($rawNet) + $taxAmount;

        $pendingTransfersByUser[] = [
            'user_id' => (int)$row['user_id'],
            'username' => (string)$row['username'],
            'raw_net' => $rawNet,
            'tax_amount' => $taxAmount,
            'transfer_amount' => $transferAmount,
            'direction' => $rawNet > 0 ? 'user_to_banker' : 'banker_to_user',
        ];
    }
}
$currentUserPendingTransfer = null;
if (isset($pendingNetByUser[(string)$currentUserId])) {
    $currentUserRawNet = (int)($pendingNetByUser[(string)$currentUserId]['raw_net'] ?? 0);
    if ($currentUserRawNet > 0) {
        $currentUserTax = 0;
        if ($currentUserId !== (int)$operation->manager_user_id) {
            $currentUserTax = (int)round($currentUserRawNet * $taxPercentage / 100);
        }
        $currentUserPendingTransfer = max(0, $currentUserRawNet - $currentUserTax);
    }
}
$showActionsColumn = $canManage || $canDelete || $canCreatorCancelAny;

$currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$backUrl = str_replace('/operation', '', $currentPath);
if (empty($backUrl) || $backUrl === '/') {
    $backUrl = '/bank';
}
if (!empty($_GET['return_to']) && str_starts_with((string)$_GET['return_to'], '/')) {
    $backUrl = (string)$_GET['return_to'];
}
$currentUri = $_SERVER['REQUEST_URI'];
?>
<div class="container-fluid p-0">
    <div class="card shadow-sm border-0 mb-4 <?= $isPendingOperation ? 'border-warning' : 'border-secondary' ?>">
        <div class="card-header <?= $isPendingOperation ? 'bg-warning text-dark' : 'bg-secondary text-white' ?> d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Operation #<?= (int)$operation->id ?></h5>
            <div class="d-flex align-items-center gap-2">
                <?php if ($canDelete): ?>
                    <button
                        type="button"
                        class="btn btn-sm btn-danger"
                        data-bs-toggle="modal"
                        data-bs-target="#deleteOperationModal"
                    >
                        Delete Operation
                    </button>
                <?php endif; ?>
                <a href="<?= htmlspecialchars($backUrl) ?>" class="btn btn-sm btn-light">Back</a>
            </div>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-3">
                <div class="col-md-3">
                    <small class="text-muted d-block">Type</small>
                    <span class="fw-semibold"><?= htmlspecialchars(OperationType::from($operation->type)->label()) ?></span>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block">Status</small>
                    <span class="badge <?= $isPendingOperation ? 'bg-warning text-dark' : 'bg-secondary' ?>"><?= htmlspecialchars(OperationStatus::from($operation->status)->label()) ?></span>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block">Created By</small>
                    <span><?= htmlspecialchars($operation->created_by_username ?? (string)($operation->created_by ?? '-')) ?></span>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block">Created At</small>
                    <span><?= date('Y-m-d H:i', strtotime($operation->created_at)) ?></span>
                </div>
                <div class="col-md-12 mt-3">
                    <small class="text-muted d-block">Manager</small>
                    <span class="badge bg-primary">
                        <?= htmlspecialchars(strtoupper($operation->manager_role ?? '-')) ?>
                        <?php if (!empty($operation->manager_username)): ?>
                            - <?= htmlspecialchars($operation->manager_username) ?>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="col-12 mt-3">
                    <small class="text-muted d-block">Description</small>
                    <span><?= htmlspecialchars($operation->description ?? '-') ?></span>
                </div>
            </div>

            <?php if ($isEventOperation): ?>
                <div class="row g-3 mb-3">
                    <div class="col-12">
                        <div class="border rounded p-3 h-100">
                            <small class="text-muted d-block fw-bold mb-2"><i class="bi bi-calendar-event"></i> Linked Event(s)</small>
                            <?php if (!empty($relatedEvents)): ?>
                                <ul class="list-unstyled mb-0">
                                    <?php foreach ($relatedEvents as $ev): ?>
                                        <li class="mb-1 d-flex align-items-center">
                                            <div>
                                                <i class="bi bi-arrow-right-short text-primary"></i> 
                                                <strong><?= htmlspecialchars($ev['name']) ?></strong> [<?= htmlspecialchars($ev['category_name']) ?>]
                                                <span class="text-muted small ms-2">(<?= date('Y-m-d', strtotime($ev['start_time'])) ?>)</span>
                                            </div>
                                            <?php if ($canManage): ?>
                                                <form method="post" action="/operation/manage" class="d-inline ms-2">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="unlink_event">
                                                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                                    <input type="hidden" name="event_id" value="<?= (int)$ev['id'] ?>">
                                                    <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-1" title="Unlink Event"><i class="bi bi-x"></i></button>
                                                </form>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php elseif (!empty($sellGroupEvents)): ?>
                                <ul class="list-unstyled mb-0">
                                    <?php foreach ($sellGroupEvents as $ev): ?>
                                        <li class="mb-1">
                                            <i class="bi bi-arrow-right-short text-primary"></i> 
                                            <strong><?= htmlspecialchars($ev['name']) ?></strong> [<?= htmlspecialchars($ev['category_name']) ?>]
                                            <span class="text-muted small ms-2">(<?= date('Y-m-d', strtotime($ev['start_time'])) ?>)</span>
                                            <span class="ms-1 badge bg-secondary"><i class="bi bi-building"></i> Org</span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <span><i class="bi bi-building"></i> Org</span>
                            <?php endif; ?>

                            <?php if ($canManage): ?>
                                <?php 
                                    $linkableEvents = [];
                                    if (!empty($unassignedEvents)) {
                                        foreach ($unassignedEvents as $ue) {
                                            $linkableEvents[$ue['id']] = $ue;
                                        }
                                    }
                                    if (empty($relatedEvents) && !empty($sellGroupEvents)) {
                                        foreach ($sellGroupEvents as $se) {
                                            $linkableEvents[$se['id']] = $se;
                                        }
                                    }
                                ?>
                                <?php if (!empty($linkableEvents)): ?>
                                    <div class="mt-3 pt-3 border-top">
                                        <form method="post" action="/operation/manage" class="d-flex align-items-center gap-2">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="link_event">
                                            <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                            <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                            
                                            <select name="event_id" class="form-select form-select-sm" required style="max-width: 300px;">
                                                <option value="" disabled selected>Add an event...</option>
                                                <?php foreach ($linkableEvents as $le): ?>
                                                    <option value="<?= (int)$le['id'] ?>">
                                                        <?= htmlspecialchars($le['name']) ?> [<?= htmlspecialchars($le['category_name']) ?>] (<?= date('Y-m-d', strtotime($le['start_time'])) ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            
                                            <button type="submit" class="btn btn-sm btn-primary">Link</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($isEventOperation && $canManage): ?>
                <div class="row g-3 mb-3">
                    <div class="col-lg-4">
                        <div class="border rounded p-3 h-100">
                            <small class="text-muted d-block">Operation Cash (Completed/Confirmed)</small>
                            <span class="fw-bold <?= $operationCashNet >= 0 ? 'text-success' : 'text-danger' ?>">
                                <?= $operationCashNet >= 0 ? '+' : '-' ?><?= number_format(abs($operationCashNet), 0, ',', '.') ?>
                            </span>
                        </div>
                    </div>
                    <div class="col-lg-8">
                        <div class="border rounded p-3 h-100">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <small class="text-muted">Pending EVENT Transfer to <?= htmlspecialchars($managerRole) ?> (per user)</small>
                                <small class="text-muted">Tax: <?= number_format($taxPercentage, 2, ',', '.') ?>%</small>
                            </div>
                            <?php if (empty($pendingTransfersByUser)): ?>
                                <small class="text-muted">No pending EVENT net amount to transfer.</small>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-sm mb-0 align-middle">
                                        <thead>
                                            <tr>
                                                <th>User</th>
                                                <th class="text-end">Pending Net</th>
                                                <th>Direction</th>
                                                <th class="text-end">Tax</th>
                                                <th class="text-end">Transfer Amount</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($pendingTransfersByUser as $row): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($row['username']) ?></td>
                                                    <td class="text-end <?= (int)$row['raw_net'] >= 0 ? 'text-success' : 'text-danger' ?>">
                                                        <?= (int)$row['raw_net'] >= 0 ? '+' : '-' ?><?= number_format(abs((int)$row['raw_net']), 0, ',', '.') ?>
                                                    </td>
                                                    <td>
                                                        <?php if ($row['direction'] === 'user_to_banker'): ?>
                                                            <span class="badge bg-success">User -> <?= htmlspecialchars($managerRole) ?></span>
                                                        <?php else: ?>
                                                            <span class="badge bg-warning text-dark"><?= htmlspecialchars($managerRole) ?> -> User</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-end text-danger">-<?= number_format((int)$row['tax_amount'], 0, ',', '.') ?></td>
                                                    <td class="text-end fw-semibold <?= $row['direction'] === 'user_to_banker' ? 'text-success' : 'text-warning' ?>">
                                                        <?= number_format((int)$row['transfer_amount'], 0, ',', '.') ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($isEventOperation && !$canManage && $currentUserPendingTransfer !== null): ?>
                <div class="row g-3 mb-3">
                    <div class="col-12">
                        <div class="alert alert-info mb-0 d-flex justify-content-between align-items-center">
                            <div>
                                <strong>Pending Transfer to <?= htmlspecialchars($managerRole) ?></strong><br>
                                <small>Calculated from your positive pending EVENT net amount (tax applied).</small>
                            </div>
                            <div class="fs-5 fw-bold text-primary">
                                <?= number_format((int)$currentUserPendingTransfer, 0, ',', '.') ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Initiator</th>
                            <th>Target</th>
                            <th>Status</th>
                            <th>Amount</th>
                            <th>Notes</th>
                            <?php if ($showActionsColumn): ?>
                                <th class="text-end">Actions</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($transactions)): ?>
                            <tr>
                                <td colspan="<?= $showActionsColumn ? '8' : '7' ?>" class="text-center py-3">No transactions linked to this operation.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($transactions as $tx): ?>
                                <tr>
                                    <td class="small text-muted"><?= date('Y-m-d H:i', strtotime($tx->created_at)) ?></td>
                                    <td><?= TransactionType::tryFrom($tx->transaction_type)?->label() ?? htmlspecialchars($tx->transaction_type) ?></td>
                                    <td>
                                        <?php if ($tx->initiator_user_id): ?>
                                            <small class="text-muted"><?= htmlspecialchars($tx->initiator_username ?? (string)$tx->initiator_user_id) ?></small><br>
                                        <?php endif; ?>
                                        <?php
                                        $initRole = SystemRole::tryFrom((string)$tx->initiator_role_context);
                                        $initColor = $initRole ? $initRole->color() : 'secondary';
                                        ?>
                                        <span class="badge bg-<?= $initColor ?>"><?= htmlspecialchars($tx->initiator_role_context ?? 'Personal') ?></span>
                                    </td>
                                    <td>
                                        <?php if ($tx->target_user_id): ?>
                                            <small class="text-muted"><?= htmlspecialchars($tx->target_username ?? (string)$tx->target_user_id) ?></small><br>
                                        <?php endif; ?>
                                        <?php if ($tx->target_role_context || $tx->target_user_id || $tx->status !== TransactionStatus::PENDING->value): ?>
                                            <?php
                                            $targetRole = SystemRole::tryFrom((string)$tx->target_role_context);
                                            $targetColor = $targetRole ? $targetRole->color() : 'secondary';
                                            ?>
                                            <span class="badge bg-<?= $targetColor ?>"><?= htmlspecialchars($tx->target_role_context ?? 'Personal') ?></span>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $statusClass = match (TransactionStatus::tryFrom($tx->status)) {
                                            TransactionStatus::PENDING => 'bg-warning text-dark',
                                            TransactionStatus::CONFIRMED, TransactionStatus::COMPLETED => 'bg-success',
                                            TransactionStatus::REJECTED => 'bg-danger',
                                            default => 'bg-secondary'
                                        };
                                        ?>
                                        <span class="badge <?= $statusClass ?>">
                                            <?= htmlspecialchars(TransactionStatus::tryFrom($tx->status)?->label() ?? $tx->status) ?>
                                        </span>
                                    </td>
                                    <td class="fw-bold <?= $tx->sign === '+' ? 'text-success' : 'text-danger' ?>">
                                        <?= htmlspecialchars($tx->sign) ?><?= number_format($tx->amount, 0, ',', '.') ?>
                                    </td>
                                    <td class="small"><?= htmlspecialchars($tx->notes ?? '') ?></td>
                                    <?php $isCreatorPending = ((int)($tx->initiator_user_id ?? 0) === $currentUserId) && ($tx->status === TransactionStatus::PENDING->value); ?>
                                    <?php if ($showActionsColumn): ?>
                                        <td class="text-end">
                                            <?php if ($canManage && $tx->status === TransactionStatus::PENDING->value): ?>
                                                <?php 
                                                    $isEventTransaction = in_array(
                                                        $tx->transaction_type, 
                                                        [TransactionType::EVENT_OUTGO->value, TransactionType::EVENT_PROFIT->value],
                                                        true
                                                    );
                                                ?>
                                                <?php if ($isEventTransaction): ?>
                                                    <button 
                                                        type="button"
                                                        class="btn btn-sm btn-success px-2 py-0" 
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#approveEventModal"
                                                        data-event-approve="1"
                                                        data-transaction-id="<?= (int)$tx->id ?>"
                                                        data-operation-id="<?= (int)$operation->id ?>"
                                                        data-transaction-type="<?= htmlspecialchars($tx->transaction_type) ?>"
                                                        data-transaction-sign="<?= htmlspecialchars((string)$tx->sign) ?>"
                                                        data-transaction-amount="<?= (int)$tx->amount ?>"
                                                        data-initiator-user-id="<?= (int)($tx->initiator_user_id ?? 0) ?>"
                                                        data-initiator-username="<?= htmlspecialchars($tx->initiator_username ?? (string)($tx->initiator_user_id ?? '-')) ?>"
                                                        data-return-url="<?= htmlspecialchars($backUrl) ?>"
                                                        title="Approve transaction"
                                                    >
                                                        <i class="bi bi-check"></i>
                                                    </button>
                                                <?php else: ?>
                                                    <form method="post" action="/operation/manage" class="d-inline">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="approve_transaction">
                                                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                                        <input type="hidden" name="transaction_id" value="<?= (int)$tx->id ?>">
                                                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                                        <button type="submit" class="btn btn-sm btn-success px-2 py-0" title="Approve transaction">
                                                            <i class="bi bi-check"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            <?php endif; ?>

                                            <?php if ($isCreatorPending): ?>
                                                <form method="post" action="/bank/transaction/manage" class="d-inline">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="transaction_id" value="<?= (int)$tx->id ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-warning <?= $canManage || $isAdmin ? 'ms-1' : '' ?>">Annulla</button>
                                                </form>
                                            <?php elseif ($isAdmin || ($canManage && $tx->status === TransactionStatus::PENDING->value)): ?>
                                                <button
                                                    type="button"
                                                    class="btn btn-sm <?= $isAdmin && !$canManage ? 'btn-outline-danger' : 'btn-danger px-2 py-0 ms-1' ?>"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#deleteTransactionModal"
                                                    data-transaction-id="<?= (int)$tx->id ?>"
                                                    title="Delete transaction"
                                                >
                                                    <?= $isAdmin && !$canManage ? 'Delete' : '<i class="bi bi-x"></i>' ?>
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if (!empty($assetLogs)): ?>
<?php
    // Determine asset-log workflow status badge class
    $assetStatusBadge = static function(string $s): string {
        return match ($s) {
            'PENDING'   => 'bg-warning text-dark',
            'CLAIMED'   => 'bg-info text-dark',
            'AVAILABLE' => 'bg-primary',
            'APPROVED'  => 'bg-success',
            'DENIED'    => 'bg-danger',
            'CANCELLED' => 'bg-secondary',
            default     => 'bg-success',
        };
    };

    $isAssetOp    = $permissions['is_asset_op']    ?? false;
    $canManageAsset = $permissions['can_manage_asset'] ?? false;
    // Latest non-audit workflow log (determines pending action buttons)
    $workflowLogs = array_values(array_filter(
        $assetLogs,
        static fn(\App\Model\AssetLog $l) => $l->request_type !== null
    ));
    // Current state = last workflow log
    $currentWorkflow = !empty($workflowLogs) ? end($workflowLogs) : null;
?>
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h6 class="mb-0"><i class="bi bi-box-seam me-2"></i><?= trans('assets.asset_logs') ?></h6>
        <?php if ($currentWorkflow !== null): ?>
            <span class="badge <?= $assetStatusBadge($currentWorkflow->status) ?>">
                <?= htmlspecialchars($currentWorkflow->status) ?>
            </span>
        <?php endif; ?>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-hover table-striped align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th><?= trans('assets.date') ?></th>
                        <th><?= trans('assets.action') ?></th>
                        <th><?= trans('assets.initiator') ?></th>
                        <th><?= trans('assets.target') ?></th>
                        <th><?= trans('assets.quantity') ?></th>
                        <th><?= trans('operations.status') ?></th>
                        <th><?= trans('assets.notes') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($assetLogs as $al): ?>
                        <tr>
                            <td class="small text-muted">
                                <?= date('y-m-d H:i', strtotime((string)($al->created_at ?? ''))) ?>
                            </td>
                            <td>
                                <?php $alAction = AssetAction::tryFrom((string)($al->action?->value ?? $al->action ?? '')); ?>
                                <span class="badge bg-secondary">
                                    <?= htmlspecialchars($alAction ? ucfirst(strtolower($alAction->value)) : (string)($al->action?->value ?? '-')) ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($al->initiator_username)): ?>
                                    <small><?= htmlspecialchars($al->initiator_username) ?></small><br>
                                <?php endif; ?>
                                <?php if (!empty($al->initiator_role_context)): ?>
                                    <span class="badge bg-secondary"><?= htmlspecialchars($al->initiator_role_context) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($al->target_username)): ?>
                                    <small><?= htmlspecialchars($al->target_username) ?></small><br>
                                <?php endif; ?>
                                <?php if (!empty($al->target_role_context)): ?>
                                    <span class="badge bg-secondary"><?= htmlspecialchars($al->target_role_context) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="fw-semibold">
                                <?= number_format($al->quantity, $al->quantity == (int)$al->quantity ? 0 : 2, ',', '.') ?>
                            </td>
                            <td>
                                <?php if ($al->request_type !== null): ?>
                                    <span class="badge <?= $assetStatusBadge($al->status) ?>">
                                        <?= htmlspecialchars($al->status) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= htmlspecialchars($al->notes ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($canManageAsset && $currentWorkflow !== null && $isPendingOperation): ?>
            <div class="p-3 border-top d-flex flex-wrap gap-2">
                <?php $wfType = $currentWorkflow->request_type; $wfStatus = $currentWorkflow->status; ?>

                <?php if ($wfType === 'TRANSFER_OFFER' && $wfStatus === 'PENDING'): ?>
                    <form method="post" action="/operation/manage" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="asset_accept_transfer">
                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                        <button class="btn btn-sm btn-success"><?= trans('assets.accept_transfer') ?></button>
                    </form>
                    <form method="post" action="/operation/manage" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="asset_deny">
                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                        <button class="btn btn-sm btn-danger"><?= trans('assets.deny') ?></button>
                    </form>
                <?php elseif ($wfType === 'TRANSFER_OFFER' && $wfStatus === 'CLAIMED'): ?>
                    <form method="post" action="/operation/manage" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="asset_confirm_transfer">
                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                        <button class="btn btn-sm btn-success"><?= trans('assets.confirm_transfer') ?></button>
                    </form>
                <?php elseif ($wfType === 'DONATION' && $wfStatus === 'PENDING'): ?>
                    <form method="post" action="/operation/manage" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="asset_claim_donation">
                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                        <button class="btn btn-sm btn-primary"><?= trans('assets.claim_donation') ?></button>
                    </form>
                    <form method="post" action="/operation/manage" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="asset_deny">
                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                        <button class="btn btn-sm btn-danger"><?= trans('assets.cancel') ?></button>
                    </form>
                <?php elseif ($wfType === 'DONATION' && $wfStatus === 'CLAIMED'): ?>
                    <form method="post" action="/operation/manage" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="asset_confirm_transfer">
                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                        <button class="btn btn-sm btn-success"><?= trans('assets.confirm_donation') ?></button>
                    </form>
                <?php elseif ($wfType === 'SHARED_REQUEST' && $wfStatus === 'PENDING'): ?>
                    <form method="post" action="/operation/manage" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="asset_confirm_availability">
                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                        <button class="btn btn-sm btn-primary"><?= trans('assets.confirm_availability') ?></button>
                    </form>
                    <form method="post" action="/operation/manage" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="asset_deny">
                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                        <button class="btn btn-sm btn-danger"><?= trans('assets.deny') ?></button>
                    </form>
                <?php elseif ($wfType === 'SHARED_REQUEST' && $wfStatus === 'AVAILABLE'): ?>
                    <form method="post" action="/operation/manage" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="asset_confirm_receipt_shared">
                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                        <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                        <button class="btn btn-sm btn-success"><?= trans('assets.confirm_receipt') ?></button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($canDelete): ?>
<div class="modal fade" id="deleteOperationModal" tabindex="-1" aria-labelledby="deleteOperationModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteOperationModalLabel">Confirm operation deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                This will remove the entire operation and all linked transactions.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="post" action="/operation/manage" class="d-inline" id="deleteOperationForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_operation">
                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                    <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                    <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                    <button type="submit" class="btn btn-danger" id="btnConfirmDeleteOperation">Delete Operation</button>
                </form>
            </div>
        </div>
    </div>
</div>



<div class="modal fade" id="approveEventModal" tabindex="-1" aria-labelledby="approveEventModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-info text-dark">
                <h5 class="modal-title" id="approveEventModalLabel">Confirm Event Transaction Approval</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info mb-3">
                    <small class="d-block"><strong>Initiator:</strong> <span id="approveEventInitiator">-</span></small>
                    <small class="d-block"><strong>Transactions Included:</strong> <span id="approveEventTxCount">1</span></small>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <small class="text-muted d-block">Net Pending Amount</small>
                        <span class="fw-bold"><span id="approveEventOriginalAmount">0</span></span>
                    </div>
                    <div class="col-6">
                        <small class="text-muted d-block">Tax (<span id="approveEventTaxPercent">0</span>%)</small>
                        <span class="fw-bold"><span id="approveEventTaxAmount">0</span></span>
                    </div>
                </div>
                <div class="alert alert-warning">
                    <small class="text-muted d-block">Actual Amount to Transfer (in-game)</small>
                    <h6 class="mb-0" id="approveEventNetAmount">0</h6>
                </div>
                <div class="alert alert-secondary">
                    <small class="text-muted"><strong>Note:</strong></small><br>
                    <small id="approveEventNote">-</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="post" action="/operation/manage" id="approveEventForm" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="approve_transaction">
                    <input type="hidden" name="operation_id" id="approveEventOperationId" value="0">
                    <input type="hidden" name="transaction_id" id="approveEventTransactionId" value="0">
                    <input type="hidden" name="batch_transaction_ids" id="approveEventBatchTransactionIds" value="">
                    <input type="hidden" name="calculated_amount" id="approveEventCalculatedAmount" value="0">
                    <input type="hidden" name="return_url" id="approveEventReturnUrl" value="">
                    <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                    <button type="submit" class="btn btn-success" id="btnApproveEvent">
                        <span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true" style="display:none;" id="approveEventSpinner"></span>
                        <span id="approveEventBtnText">Confirm Approval</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="deleteTransactionModal" tabindex="-1" aria-labelledby="deleteTransactionModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteTransactionModalLabel">Confirm transaction deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                This will remove the selected transaction from the operation.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="post" action="/operation/manage" class="d-inline" id="deleteTransactionForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_transaction">
                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                    <input type="hidden" name="transaction_id" id="deleteTransactionId" value="0">
                    <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                    <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                    <button type="submit" class="btn btn-danger" id="btnConfirmDeleteTransaction">Delete Transaction</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Approve event modal
    const approveEventModal = document.getElementById('approveEventModal');
    const transactionServiceTaxPercentage = <?= json_encode($taxPercentage) ?>;

    if (approveEventModal) {
        approveEventModal.addEventListener('show.bs.modal', function(event) {
            const triggerButton = event.relatedTarget;
            const transactionId = triggerButton?.getAttribute('data-transaction-id') || '0';
            const operationId = triggerButton?.getAttribute('data-operation-id') || '0';
            const initiatorUserId = triggerButton?.getAttribute('data-initiator-user-id') || '0';
            const initiatorUsername = triggerButton?.getAttribute('data-initiator-username') || '-';
            const returnUrl = triggerButton?.getAttribute('data-return-url') || '/';

            const relatedButtons = Array.from(document.querySelectorAll(
                '[data-event-approve="1"][data-operation-id="' + operationId + '"][data-initiator-user-id="' + initiatorUserId + '"]'
            ));

            const txIds = [];
            let rawNetAmount = 0;
            relatedButtons.forEach(function(btn) {
                const txId = btn.getAttribute('data-transaction-id') || '0';
                const sign = btn.getAttribute('data-transaction-sign') || '+';
                const amount = parseInt(btn.getAttribute('data-transaction-amount') || '0', 10);
                if (txId !== '0') {
                    txIds.push(txId);
                }
                rawNetAmount += sign === '-' ? -amount : amount;
            });

            if (txIds.length === 0) {
                txIds.push(transactionId);
            }

            // Calculate tax amount
            const operationManagerId = '<?= (int)($operation->manager_user_id ?? 0) ?>';
            let taxAmount = 0;
            if (initiatorUserId !== operationManagerId) {
                taxAmount = Math.round(Math.abs(rawNetAmount) * transactionServiceTaxPercentage / 100);
            }
            let netAmount = rawNetAmount;
            let noteText = '';

            if (rawNetAmount < 0) {
                // Outgo net: banker transfers abs(net) + tax
                netAmount = rawNetAmount - taxAmount;
                noteText = 'Banker will transfer this net amount to the user (including tax once on net).';
            } else if (rawNetAmount > 0) {
                // Profit net: user transfers net - tax
                netAmount = rawNetAmount - taxAmount;
                noteText = 'User will transfer this net amount to banker (tax applied once on net).';
            } else {
                netAmount = 0;
                noteText = 'Net pending amount is zero. No in-game transfer is required.';
            }

            // Update modal fields
            document.getElementById('approveEventTransactionId').value = transactionId;
            document.getElementById('approveEventOperationId').value = operationId;
            document.getElementById('approveEventBatchTransactionIds').value = txIds.join(',');
            document.getElementById('approveEventCalculatedAmount').value = Math.abs(netAmount);
            document.getElementById('approveEventReturnUrl').value = returnUrl;

            // Display values
            document.getElementById('approveEventInitiator').textContent = initiatorUsername;
            document.getElementById('approveEventTxCount').textContent = txIds.length.toString();
            document.getElementById('approveEventOriginalAmount').textContent = rawNetAmount.toLocaleString('it-IT');
            document.getElementById('approveEventTaxPercent').textContent = transactionServiceTaxPercentage.toFixed(1);
            document.getElementById('approveEventTaxAmount').textContent = taxAmount.toLocaleString('it-IT');
            document.getElementById('approveEventNetAmount').textContent = netAmount.toLocaleString('it-IT');
            document.getElementById('approveEventNote').textContent = noteText;
        });
    }

    // Delete transaction modal
    const deleteTransactionModal = document.getElementById('deleteTransactionModal');
    const deleteTransactionIdInput = document.getElementById('deleteTransactionId');

    if (deleteTransactionModal && deleteTransactionIdInput) {
        deleteTransactionModal.addEventListener('show.bs.modal', function(event) {
            const triggerButton = event.relatedTarget;
            const transactionId = triggerButton?.getAttribute('data-transaction-id') || '0';
            deleteTransactionIdInput.value = transactionId;
        });
    }

    const deleteOperationForm = document.getElementById('deleteOperationForm');
    if (deleteOperationForm) {
        deleteOperationForm.addEventListener('submit', function() {
            const btn = document.getElementById('btnConfirmDeleteOperation');
            if (btn) {
                btn.innerHTML = '<span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span> Deleting...';
                btn.disabled = true;
            }
        });
    }

    const deleteTransactionForm = document.getElementById('deleteTransactionForm');
    if (deleteTransactionForm) {
        deleteTransactionForm.addEventListener('submit', function() {
            const btn = document.getElementById('btnConfirmDeleteTransaction');
            if (btn) {
                btn.innerHTML = '<span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span> Deleting...';
                btn.disabled = true;
            }
        });
    }

    const approveEventForm = document.getElementById('approveEventForm');
    if (approveEventForm) {
        approveEventForm.addEventListener('submit', function() {
            const btn = document.getElementById('btnApproveEvent');
            const spinner = document.getElementById('approveEventSpinner');
            const btnText = document.getElementById('approveEventBtnText');
            if (btn && spinner && btnText) {
                spinner.style.display = 'inline-block';
                btnText.textContent = 'Approving...';
                btn.disabled = true;
            }
        });
    }
});
</script>
<?php endif; ?>
