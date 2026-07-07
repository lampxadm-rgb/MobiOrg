<?php
/**
 * @var array $transactions
 * @var bool $showRoles (optional, default true)
 */
use App\Enum\TransactionType;
use App\Enum\TransactionStatus;

$showRoles = $showRoles ?? true;
?>
<div class="table-responsive">
    <table class="table table-hover table-striped mb-0 align-middle">
        <thead class="table-light">
            <tr>
                <th>Date</th>
                <th>Type</th>
                <?php if ($showRoles): ?>
                    <th>Initiator</th>
                    <th>Target</th>
                <?php endif; ?>
                <th>Status</th>
                <th>Amount</th>
                <th>Notes</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($transactions)): ?>
                <tr>
                    <td colspan="<?= $showRoles ? '7' : '5' ?>" class="text-center py-3">No transactions found.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($transactions as $tx): ?>
                    <tr>
                        <td class="small text-muted"><?= date('y-m-d H:i', strtotime($tx->created_at)) ?></td>
                        <td><?= TransactionType::tryFrom($tx->transaction_type)?->label() ?? htmlspecialchars($tx->transaction_type) ?></td>
                        
                        <?php if ($showRoles): ?>
                            <td>
                                <?php if ($tx->initiator_user_id): ?>
                                    <small class="text-muted"><?= htmlspecialchars($tx->initiator_username ?? $tx->initiator_user_id) ?></small><br>
                                <?php endif; ?>
                                <span class="badge bg-secondary"><?= htmlspecialchars($tx->initiator_role_context ?? 'Personal') ?></span>
                            </td>
                            <td>
                                <?php if ($tx->target_user_id): ?>
                                    <small class="text-muted"><?= htmlspecialchars($tx->target_username ?? $tx->target_user_id) ?></small><br>
                                <?php endif; ?>
                                <?php if ($tx->target_role_context): ?>
                                    <span class="badge bg-info text-dark"><?= htmlspecialchars($tx->target_role_context) ?></span>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>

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
                            <?= $tx->sign ?><?= number_format($tx->amount, 0, ',', '.') ?>
                        </td>
                        <td class="small"><?= htmlspecialchars($tx->notes ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>
