<?php
/**
 * @var \App\Model\Operation $operation
 * @var array<int, \App\Model\UserCredit> $creditMovements
 * @var array $permissions
 * @var string $backUrl
 * @var string $currentUri
 * @var bool $isAdmin
 */

use App\Enum\CreditSourceType;
use App\Enum\CreditStatus;
use App\Enum\SystemRole;

$creditMovements = $creditMovements ?? [];
$isAdmin = $isAdmin ?? false;

// Derive view context from URL (null = personal, 'admin' = admin, etc.)
$viewContext = null;
$currentPath = $_SERVER['REQUEST_URI'] ?? '';
if (preg_match('#^/bank/(admin|banker|captain|merchant)/operation#', $currentPath, $roleMatch)) {
    $viewContext = $roleMatch[1];
} elseif (preg_match('#^/assets/(admin|banker|captain|merchant|storekeeper)/#', $currentPath, $assetMatch)) {
    $viewContext = $assetMatch[1];
}

$showAdminDeleteCol = ($viewContext === SystemRole::ADMIN->value) && $isAdmin;
?>
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header">
        <h6 class="mb-0"><i class="bi bi-coin me-2"></i><?= trans('operations.credit_movements') ?></h6>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-striped align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th><?= trans('common.date') ?></th>
                        <th><?= trans('operations.credit_user') ?></th>
                        <th><?= trans('operations.credit_type') ?></th>
                        <th><?= trans('operations.credit_credits') ?></th>
                        <th><?= trans('common.status') ?></th>
                        <th><?= trans('common.notes') ?></th>
                        <?php if ($showAdminDeleteCol): ?>
                            <th class="text-end"><?= trans('common.actions') ?></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($creditMovements)): ?>
                        <tr>
                            <td colspan="<?= $showAdminDeleteCol ? '7' : '6' ?>" class="text-center py-3"><?= trans('credits.no_history') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($creditMovements as $credit): ?>
                            <tr>
                                <td class="small text-muted"><?= $credit->created_at ? date('Y-m-d H:i', strtotime($credit->created_at)) : '—' ?></td>
                                <td><?= htmlspecialchars($credit->username ?? (string)$credit->user_id) ?></td>
                                <td>
                                    <?php
                                    $sourceEnum = CreditSourceType::tryFrom($credit->source_type);
                                    ?>
                                    <span class="badge bg-secondary">
                                        <?= $sourceEnum ? $sourceEnum->label() : htmlspecialchars($credit->source_type) ?>
                                    </span>
                                </td>
                                <td class="fw-bold <?= $credit->amount >= 0 ? 'text-success' : 'text-danger' ?>">
                                    <?php if ($credit->amount < 0): ?>−<?php endif; ?>
                                    <?= number_format(abs((float)$credit->amount), 2, ',', '.') ?>
                                </td>
                                <td>
                                    <?php
                                    $statusEnum = CreditStatus::tryFrom($credit->status);
                                    $statusClass = match ($statusEnum) {
                                        CreditStatus::PENDING => 'bg-warning text-dark',
                                        CreditStatus::CONFIRMED => 'bg-success',
                                        default => 'bg-secondary',
                                    };
                                    ?>
                                    <span class="badge <?= $statusClass ?>">
                                        <?= $statusEnum ? $statusEnum->label() : htmlspecialchars($credit->status) ?>
                                    </span>
                                </td>
                                <td class="small"><?= htmlspecialchars($credit->note ?? '') ?></td>
                                <?php if ($showAdminDeleteCol): ?>
                                    <td class="text-end">
                                        <form method="post" action="/operation/manage" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                            <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                            <input type="hidden" name="credit_id" value="<?= (int)$credit->id ?>">
                                            <input type="hidden" name="action" value="delete_credit">
                                            <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                                            <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                                data-confirm="<?= trans('operations.delete_record_warning') ?>" data-confirm-btn-class="btn-danger" data-confirm-btn-text="<?= trans('operations.delete_record') ?>" data-confirm-title="<?= trans('operations.confirm_delete_record') ?>">
                                                <i class="bi bi-trash me-1"></i><?= trans('operations.delete_record') ?>
                                            </button>
                                        </form>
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