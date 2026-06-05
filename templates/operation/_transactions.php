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
 */

use App\Enum\TransactionType;
use App\Enum\TransactionStatus;
use App\Enum\SystemRole;

$currentUserId = (int)($_SESSION['user_id'] ?? 0);
$canManage = $canManage ?? false;
$canDelete = $canDelete ?? false;
$isAdmin = $isAdmin ?? false;
$showActionsColumn = $canManage || $canDelete;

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
                                                    title="<?= trans('operations.approve_transaction') ?>"
                                                >
                                                    <i class="bi bi-check"></i>
                                                </button>
                                            <?php else: ?>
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

                                        <?php $isCreatorPending = ((int)($tx->initiator_user_id ?? 0) === $currentUserId) && ($tx->status === TransactionStatus::PENDING->value); ?>
                                        <?php if ($isCreatorPending): ?>
                                            <form method="post" action="/bank/transaction/manage" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="transaction_id" value="<?= (int)$tx->id ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-warning <?= $canManage || $isAdmin ? 'ms-1' : '' ?>"><?= trans('operations.cancel') ?></button>
                                            </form>
                                        <?php elseif ($isAdmin || ($canManage && $tx->status === TransactionStatus::PENDING->value)): ?>
                                            <button
                                                type="button"
                                                class="btn btn-sm <?= $isAdmin && !$canManage ? 'btn-outline-danger' : 'btn-danger px-2 py-0 ms-1' ?>"
                                                data-bs-toggle="modal"
                                                data-bs-target="#deleteTransactionModal"
                                                data-transaction-id="<?= (int)$tx->id ?>"
                                                title="<?= trans('operations.delete_transaction') ?>"
                                            >
                                                <?= $isAdmin && !$canManage ? trans('operations.delete') : '<i class="bi bi-x"></i>' ?>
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