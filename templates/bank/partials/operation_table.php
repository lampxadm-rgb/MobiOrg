<?php
/**
 * @var array $operations
 * @var array $pendingOperations (optional, default [])
 * @var bool $showRoles (optional, default true)
 * @var bool $isBanker (optional, default false)
 */
use App\Enum\TransactionType;
use App\Enum\TransactionStatus;
use App\Enum\OperationType;
use App\Enum\OperationStatus;
use App\Enum\SystemRole;

$showRoles = $showRoles ?? true; // rimuovere se non vogliamo più mostrare le colonne dei ruoli
$pendingOperations = $pendingOperations ?? [];
$isBanker = $isBanker ?? false;
$linkBase = $linkBase ?? '/bank/operation';

// Merge regular and pending operations
$allOperations = array_merge($pendingOperations, $operations);
$dedupedOperations = [];
foreach ($allOperations as $operation) {
    $operationId = (int)($operation->id ?? 0);
    if ($operationId > 0 && !isset($dedupedOperations[$operationId])) {
        $dedupedOperations[$operationId] = $operation;
    }
}
$allOperations = array_values($dedupedOperations);
?>
<div class="table-responsive">
    <table class="table table-hover table-striped mb-0 align-middle">
        <thead class="table-light">
            <tr>
                <th>Date</th>
                <th>Operation</th>
                <?php /*if ($showRoles): ?>
                    <th>Initiator</th>
                    <th>Target</th>
                <?php endif;*/ ?>
                <th>Status</th>
                <th>Amount</th>
                <th>Notes</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($allOperations)): ?>
                <tr>
                    <td colspan="<?= $showRoles ? '8' : '6' ?>" class="text-center py-3">No operations found.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($allOperations as $op): ?>
                    <!-- <tr <?php // if ($op->status === 'PENDING'): ?>class="table-warning"<?php // endif; ?>> COLORE SFONDO -->
                    <tr>
                        <td class="small text-muted"><?= date('y-m-d H:i', strtotime($op->created_at)) ?></td>
                        <td>
                            <span class="fw-semibold"><?= htmlspecialchars(OperationType::from($op->type)->label()) ?></span><br>
                            <small class="text-muted">#<?= (int)$op->id ?></small>
                            <?php if ($op->status === OperationStatus::PENDING->value): ?>
                                <br><span class="badge bg-warning text-dark ms-1"><?= htmlspecialchars(OperationStatus::from($op->status)->label()) ?></span>
                            <?php endif; ?>
                        </td>

                        <?php /*if ($showRoles): ?>
                            <td>
                                <?php if (!empty($op->display_initiator_user_id)): ?>
                                    <small class="text-muted"><?= htmlspecialchars($op->display_initiator_username ?? (string)$op->display_initiator_user_id) ?></small><br>
                                <?php endif; ?>
                                <?php
                                $initRole = SystemRole::tryFrom((string)$op->display_initiator_role_context);
                                $initColor = $initRole ? $initRole->color() : 'secondary';
                                ?>
                                <span class="badge bg-<?= $initColor ?>"><?= htmlspecialchars($op->display_initiator_role_context ?? 'Personal') ?></span>
                            </td>
                            <td>
                                <?php if (!empty($op->display_target_user_id)): ?>
                                    <small class="text-muted"><?= htmlspecialchars($op->display_target_username ?? (string)$op->display_target_user_id) ?></small><br>
                                <?php endif; ?>
                                <?php if (!empty($op->display_target_role_context) || !empty($op->display_target_user_id) || $op->status !== OperationStatus::PENDING->value): ?>
                                    <?php
                                    $targetRole = SystemRole::tryFrom((string)$op->display_target_role_context);
                                    $targetColor = $targetRole ? $targetRole->color() : 'secondary';
                                    ?>
                                    <span class="badge bg-<?= $targetColor ?>"><?= htmlspecialchars($op->display_target_role_context ?? 'Personal') ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                        <?php endif;*/ ?>

                        <td>
                            <?php
                            $statusClass = match (TransactionStatus::tryFrom((string)$op->display_transaction_status)) {
                                TransactionStatus::PENDING => 'bg-warning text-dark',
                                TransactionStatus::CONFIRMED, TransactionStatus::COMPLETED => 'bg-success',
                                TransactionStatus::REJECTED => 'bg-danger',
                                default => 'bg-secondary'
                            };
                            ?>
                            <span class="badge <?= $statusClass ?>">
                                <?= htmlspecialchars(TransactionStatus::tryFrom((string)$op->display_transaction_status)?->label() ?? (string)$op->display_transaction_status) ?>
                            </span>
                        </td>
                        <td class="fw-bold <?= ($op->display_transaction_sign ?? '+') === '+' ? 'text-success' : 'text-danger' ?>">
                            <?= htmlspecialchars((string)($op->display_transaction_sign ?? '+')) ?><?= number_format(abs((int)($op->display_transaction_amount ?? 0)), 0, ',', '.') ?>
                        </td>
                        <td class="small"><?= htmlspecialchars($op->display_transaction_notes ?? $op->description ?? '') ?></td>
                        <td class="text-end">
                            <a href="<?= htmlspecialchars($linkBase) ?>?id=<?= (int)$op->id ?>" class="btn btn-sm btn-outline-primary">Details</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>
