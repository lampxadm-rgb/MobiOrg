<?php
/**
 * @var \App\Model\Operation $operation
 * @var array<int, \App\Model\Transaction> $transactions
 * @var array $permissions
 * @var string $managerRole
 * @var int $currentUserId
 * @var float $taxPercentage
 * @var bool $canManage
 */

use App\Enum\TransactionType;
use App\Enum\TransactionStatus;

$currentUserId = (int)($_SESSION['user_id'] ?? 0);
$taxPercentage = (new \App\Service\TransactionService())->getTaxPercentage();
$canManage = $canManage ?? false;

$operationCashNet = 0;
$pendingNetByUser = [];
foreach ($transactions as $txPreview) {
    if (in_array((string)($txPreview->status ?? ''), [TransactionStatus::COMPLETED->value, TransactionStatus::CONFIRMED->value], true)) {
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
?>
<?php if ($canManage): ?>
<div class="row g-3 mb-4">
    <div class="col-lg-4">
        <div class="border rounded p-3 h-100">
            <small class="text-muted d-block"><?= trans('operations.cash_completed') ?></small>
            <span class="fw-bold <?= $operationCashNet >= 0 ? 'text-success' : 'text-danger' ?>">
                <?= $operationCashNet >= 0 ? '+' : '-' ?><?= number_format(abs($operationCashNet), 0, ',', '.') ?>
            </span>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="border rounded p-3 h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <small class="text-muted"><?= trans('operations.pending_transfers_to') ?> <?= htmlspecialchars($managerRole) ?></small>
                <small class="text-muted"><?= trans('operations.tax_label') ?>: <?= number_format($taxPercentage, 2, ',', '.') ?>%</small>
            </div>
            <?php if (empty($pendingTransfersByUser)): ?>
                <small class="text-muted"><?= trans('operations.no_pending_transfers') ?></small>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead>
                            <tr>
                                <th><?= trans('common.user') ?></th>
                                <th class="text-end"><?= trans('operations.pending_net') ?></th>
                                <th><?= trans('operations.direction') ?></th>
                                <th class="text-end"><?= trans('operations.tax') ?></th>
                                <th class="text-end"><?= trans('operations.transfer_amount') ?></th>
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
                                            <span class="badge bg-success"><?= trans('operations.user_to') ?> <?= htmlspecialchars($managerRole) ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark"><?= htmlspecialchars($managerRole) ?> → <?= trans('operations.to_user') ?></span>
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
<?php elseif ($currentUserPendingTransfer !== null): ?>
<div class="row g-3 mb-4">
    <div class="col-12">
        <div class="alert alert-info mb-0 d-flex justify-content-between align-items-center">
            <div>
                <strong><?= trans('operations.pending_transfer_to') ?> <?= htmlspecialchars($managerRole) ?></strong><br>
                <small><?= trans('operations.pending_transfer_desc') ?></small>
            </div>
            <div class="fs-5 fw-bold text-primary">
                <?= number_format((int)$currentUserPendingTransfer, 0, ',', '.') ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>