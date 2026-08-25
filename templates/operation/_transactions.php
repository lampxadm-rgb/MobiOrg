<?php
/**
 * @var \App\Model\Operation $operation
 * @var array<int, \App\Model\Transaction> $transactions
 * @var array $permissions
 * @var string $backUrl
 * @var string $currentUri
 * @var bool $canManage
 * @var bool $canDelete
 * @var bool $isAdmin
 * @var bool $isEventOp
 * @var string $managerRole
 * @var int $currentUserId
 * @var float $taxPercentage
 * @var string|null $viewContext  Role context from URL path (null=personal, 'admin'|'banker'|'captain'|'merchant')
 */

use App\Enum\TransactionType;
use App\Enum\TransactionStatus;
use App\Enum\SystemRole;

$currentUserId = (int)($_SESSION['user_id'] ?? 0);
$canManage = $canManage ?? false;
$canDelete = $canDelete ?? false;
$isAdmin = $isAdmin ?? false;
$viewContext = $viewContext ?? null;

// Determine which actions are visible based on view context:
// - admin context: delete operations/transactions only (no approve — that's the role manager's job)
// - role context (banker/captain/merchant): approve + delete for operations they manage
// - personal context (null): approve + delete only for UNIT_ROLE/Personal operations managed by this user;
//   role-managed operations (BANKER, CAPTAIN, etc.) require the correct role context to show actions
$managerRoleLower = strtolower($permissions['manager_role'] ?? 'personal');
$isPersonalManaged = in_array($managerRoleLower, ['', 'personal', SystemRole::UNIT_ROLE->value], true);
$showAdminActions = ($viewContext === SystemRole::ADMIN->value);
$showRoleManageActions = $canManage && (
    ($viewContext === null && $isPersonalManaged) // personal view — only for UNIT_ROLE/Personal operations
    || $viewContext === $managerRoleLower // role view matches operation manager — show manage
);
// Delete: admin can always delete; role managers can delete in their own context;
// personal managers can delete only for UNIT_ROLE/Personal operations they manage
$showDeleteActions = $canDelete && (
    $viewContext === SystemRole::ADMIN->value                     // admin context — always
    || $viewContext === $managerRoleLower                       // role context matches manager — always
    || ($viewContext === null && $isPersonalManaged && $canManage) // personal context — only UNIT_ROLE/Personal ops
);
// Personal view: show cancel for own pending transactions (in addition to manage/delete if user is manager)
$showPersonalCancelOnly = ($viewContext === null);
// Banker-targeted transaction actions: BANKER can approve/delete PENDING transactions targeted at BANKER role
// even when not the operation manager (e.g., org tax transactions in EVENT_PAYMENT managed by CAPTAIN).
// Only visible in banker context (/bank/banker/operation) — not in admin or other role contexts.
$canManageAsTargetBanker = $canManageAsTargetBanker ?? false;
$canDeleteAsTargetBanker = $canDeleteAsTargetBanker ?? false;
// Cross-org operations (CROSS_ORG_PURCHASE / CROSS_ORG_SALE) manage their lifecycle
// via the header "Cancel Purchase" button and the asset-logs "Confirm Receipt" button.
// Individual transaction approve/cancel/delete must NOT be shown — the transaction is
// an integral part of the cross-org workflow and is confirmed/cancelled atomically
// with the operation, not piecemeal.
$isCrossOrgOp = in_array($operation->type, [
    \App\Enum\OperationType::CROSS_ORG_PURCHASE->value,
    \App\Enum\OperationType::CROSS_ORG_SALE->value,
], true);
// Cross-org operations: suppress standard approve/cancel/delete actions.
// BUT for CROSS_ORG_SALE with portal order status 'receipt_confirmed', we need
// the actions column to show the seller's "Confirm aUEC Receipt" button on the
// PENDING CROSS_ORG_SALE transaction row (originally this button was on the
// transaction row, not in the operation header).
$crossOrgSaleCanConfirm = $isCrossOrgSale
    && $isPendingOp
    && $canManageAsset
    && $portalOrder !== null
    && in_array($crossOrgOrderStatus, ['approved', 'receipt_confirmed'], true);
if ($isCrossOrgOp) {
    $showRoleManageActions = false;
    $showDeleteActions = false;
    $showPersonalCancelOnly = false;
    $showBankerTargetActions = false;
}
$showActionsColumn = $showRoleManageActions || $showDeleteActions || $showPersonalCancelOnly || $showBankerTargetActions || $crossOrgSaleCanConfirm;

$taxPercentage = (new \App\Service\TransactionService())->getTaxPercentage();
?>
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header">
        <h6 class="mb-0"><i class="bi bi-cash-coin me-2"></i><?= trans('operations.transactions') ?></h6>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-striped align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th><?= trans('common.date') ?></th>
                        <th><?= trans('operations.type') ?></th>
                        <th><?= trans('operations.initiator') ?></th>
                        <th><?= trans('operations.target') ?></th>
                        <th><?= trans('common.status') ?></th>
                        <th><?= trans('operations.amount') ?></th>
                        <th><?= trans('common.notes') ?></th>
                        <?php if ($showActionsColumn): ?>
                            <th class="text-end"><?= trans('common.actions') ?></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($transactions)): ?>
                        <tr>
                            <td colspan="<?= $showActionsColumn ? '8' : '7' ?>" class="text-center py-3"><?= trans('operations.no_transactions') ?></td>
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
                                        —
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
                                <?php if ($showActionsColumn): ?>
                                    <td class="text-end">
                                        <?php
                                        $isCreatorPending = ((int)($tx->initiator_user_id ?? 0) === $currentUserId) && ($tx->status === TransactionStatus::PENDING->value);
                                        $isPayoutTransaction = in_array($tx->transaction_type, [TransactionType::EVENT_PAYOUT->value, TransactionType::EVENT_WITHHOLDING->value, TransactionType::SALARY_PAYOUT->value], true);
                                        // Banker-targeted transaction: PENDING with target_role_context=BANKER and no target_user_id yet
                                        $isBankerTargetTx = ($tx->status === TransactionStatus::PENDING->value
                                            && (string)($tx->target_role_context ?? '') === SystemRole::BANKER->value
                                            && ($tx->target_user_id === null || $tx->target_user_id === 0));
                                        ?>
                                        <?php if ($showRoleManageActions && $tx->status === TransactionStatus::PENDING->value): ?>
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
                                                    title="<?= trans('operations.approve_transaction') ?>"
                                                >
                                                    <i class="bi bi-check"></i>
                                                </button>
                                            <?php elseif (!$isPayoutTransaction): ?>
                                                <form method="post" action="/operation/manage" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                                    <input type="hidden" name="action" value="approve_transaction">
                                                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                                    <input type="hidden" name="transaction_id" value="<?= (int)$tx->id ?>">
                                                    <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                                    <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                                    <button type="submit" class="btn btn-sm btn-success px-2 py-0" title="<?= trans('operations.approve_transaction') ?>">
                                                        <i class="bi bi-check"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <?php if ($showRoleManageActions && $isPayoutTransaction && $tx->status === TransactionStatus::PENDING->value && $tx->sign === '+' && !$isBankerTargetTx): ?>
                                            <form method="POST" action="/operation/manage" class="d-inline ms-1">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="confirm_payout">
                                                <input type="hidden" name="transaction_id" value="<?= (int)$tx->id ?>">
                                                <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                                <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                                <button type="submit" class="btn btn-sm btn-success" title="<?= trans('operations.confirm_payout') ?>">
                                                    <i class="bi bi-check-circle me-1"></i> <?= trans('operations.confirm_payout') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if (!$isPayoutTransaction && $isCreatorPending && !$showRoleManageActions && $showPersonalCancelOnly): ?>
                                            <form method="post" action="/bank/transaction/manage" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="transaction_id" value="<?= (int)$tx->id ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-warning"><?= trans('operations.cancel') ?></button>
                                            </form>
                                        <?php elseif (!$isPayoutTransaction && $isCreatorPending && $showRoleManageActions): ?>
                                            <form method="post" action="/bank/transaction/manage" class="d-inline ms-1">
                                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="transaction_id" value="<?= (int)$tx->id ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-warning"><?= trans('operations.cancel') ?></button>
                                            </form>
                                        <?php endif; ?>

                                        <?php
                                        $canDeleteTx = $showDeleteActions && !$isPayoutTransaction && (
                                            $showAdminActions
                                            || $tx->status === TransactionStatus::PENDING->value
                                        );
                                        ?>
                                        <?php if ($canDeleteTx): ?>
                                            <button
                                                type="button"
                                                class="btn btn-sm <?= $showAdminActions && !$showRoleManageActions ? 'btn-outline-danger' : 'btn-danger px-2 py-0 ms-1' ?>"
                                                data-bs-toggle="modal"
                                                data-bs-target="#deleteTransactionModal"
                                                data-transaction-id="<?= (int)$tx->id ?>"
                                                title="<?= trans('operations.delete_transaction') ?>"
                                            >
                                                <?= $showAdminActions && !$showRoleManageActions ? trans('operations.delete') : '<i class="bi bi-x"></i>' ?>
                                            </button>
                                        <?php endif; ?>

                                        <?php if ($showBankerTargetActions && $isBankerTargetTx && !$showRoleManageActions): ?>
                                            <?php if ($isPayoutTransaction && $tx->sign === '+'): ?>
                                                <form method="POST" action="/operation/manage" class="d-inline ms-1">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="confirm_payout">
                                                    <input type="hidden" name="transaction_id" value="<?= (int)$tx->id ?>">
                                                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                                    <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                                    <button type="submit" class="btn btn-sm btn-success" title="<?= trans('operations.confirm_payout') ?>">
                                                        <i class="bi bi-check-circle me-1"></i> <?= trans('operations.confirm_payout') ?>
                                                    </button>
                                                </form>
                                            <?php elseif (!$isPayoutTransaction): ?>
                                                <form method="post" action="/operation/manage" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                                    <input type="hidden" name="action" value="approve_transaction">
                                                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                                    <input type="hidden" name="transaction_id" value="<?= (int)$tx->id ?>">
                                                    <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                                    <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                                    <button type="submit" class="btn btn-sm btn-success px-2 py-0" title="<?= trans('operations.approve_transaction') ?>">
                                                        <i class="bi bi-check"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if (!$isPayoutTransaction): ?>
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-danger px-2 py-0 ms-1"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#deleteTransactionModal"
                                                    data-transaction-id="<?= (int)$tx->id ?>"
                                                    title="<?= trans('operations.delete_transaction') ?>"
                                                >
                                                    <i class="bi bi-x"></i>
                                                </button>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <?php if ($crossOrgSaleCanConfirm
                                            && $tx->status === TransactionStatus::PENDING->value
                                            && $tx->transaction_type === TransactionType::CROSS_ORG_SALE->value): ?>
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-success"
                                                data-bs-toggle="modal"
                                                data-bs-target="#confirmCrossOrgSaleModal"
                                                title="<?= trans('operations.cross_org_confirm_sale') ?>"
                                            >
                                                <i class="bi bi-check-circle me-1"></i> <?= trans('operations.cross_org_confirm_sale') ?>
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