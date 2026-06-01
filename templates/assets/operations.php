<?php
/**
 * @var array<int, \App\Model\Operation> $operations
 * @var string|null $roleCtx  Role context if accessed from /assets/{role}/operations
 */
use App\Enum\OperationType;
use App\Enum\OperationStatus;
use App\Enum\AssetAction;

$roleCtx = $roleCtx ?? null;
$backUrl  = $roleCtx ? '/assets/' . $roleCtx : '/assets';

/** Map workflow status strings to Bootstrap badge classes */
function assetStatusBadge(string $status): string
{
    return match ($status) {
        'PENDING'   => 'bg-warning text-dark',
        'CLAIMED'   => 'bg-info text-dark',
        'AVAILABLE' => 'bg-primary',
        'APPROVED'  => 'bg-success',
        'DENIED'    => 'bg-danger',
        'CANCELLED' => 'bg-secondary',
        'COMPLETED' => 'bg-success',
        default     => 'bg-secondary',
    };
}
?>
<div class="container-fluid p-0">
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="bi bi-box-seam me-2"></i><?= trans('assets.operations_title') ?>
                <?php if ($roleCtx): ?>
                    <span class="badge bg-primary ms-2"><?= htmlspecialchars(strtoupper($roleCtx)) ?></span>
                <?php endif; ?>
            </h5>
            <a href="<?= htmlspecialchars($backUrl) ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i><?= trans('general.back') ?>
            </a>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-striped mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th><?= trans('operations.created_at') ?></th>
                            <th><?= trans('operations.type') ?></th>
                            <th><?= trans('assets.initiator') ?></th>
                            <th><?= trans('assets.target') ?></th>
                            <th><?= trans('operations.status') ?></th>
                            <th><?= trans('assets.quantity') ?></th>
                            <th><?= trans('assets.notes') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($operations)): ?>
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">
                                    <i class="bi bi-inbox me-2"></i><?= trans('operations.no_operations') ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($operations as $op): ?>
                                <?php
                                $rawStatus = (string)($op->display_transaction_status ?? $op->status ?? 'COMPLETED');
                                $returnTo  = $roleCtx
                                    ? '/assets/' . $roleCtx . '/operations'
                                    : '/assets/operations';
                                $detailUrl = '/operation?id=' . (int)$op->id
                                           . '&return_to=' . urlencode($returnTo);
                                ?>
                                <tr>
                                    <td class="small text-muted">
                                        <?= date('y-m-d H:i', strtotime((string)$op->created_at)) ?>
                                    </td>
                                    <td>
                                        <span class="fw-semibold">
                                            <?= htmlspecialchars(OperationType::from($op->type)->label()) ?>
                                        </span><br>
                                        <small class="text-muted">#<?= (int)$op->id ?></small>
                                    </td>
                                    <td>
                                        <?php if (!empty($op->display_initiator_username)): ?>
                                            <small><?= htmlspecialchars($op->display_initiator_username) ?></small><br>
                                        <?php endif; ?>
                                        <?php if (!empty($op->display_initiator_role_context)): ?>
                                            <span class="badge bg-secondary">
                                                <?= htmlspecialchars($op->display_initiator_role_context) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($op->display_target_username)): ?>
                                            <small><?= htmlspecialchars($op->display_target_username) ?></small><br>
                                        <?php endif; ?>
                                        <?php if (!empty($op->display_target_role_context)): ?>
                                            <span class="badge bg-secondary">
                                                <?= htmlspecialchars($op->display_target_role_context) ?>
                                            </span>
                                        <?php elseif (empty($op->display_target_username)): ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= assetStatusBadge($rawStatus) ?>">
                                            <?= htmlspecialchars($rawStatus) ?>
                                        </span>
                                    </td>
                                    <td class="fw-semibold">
                                        <?php
                                        $qty    = (float)($op->display_transaction_amount ?? 0);
                                        $action = AssetAction::tryFrom((string)($op->display_transaction_type ?? ''));
                                        $label  = $action ? ucfirst(strtolower(str_replace('_', ' ', $action->value))) : (string)($op->display_transaction_type ?? '');
                                        ?>
                                        <?= number_format($qty, $qty == (int)$qty ? 0 : 2, ',', '.') ?>
                                        <small class="text-muted"><?= htmlspecialchars($label) ?></small>
                                    </td>
                                    <td class="small text-muted">
                                        <?= htmlspecialchars($op->display_transaction_notes ?? $op->description ?? '') ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="<?= htmlspecialchars($detailUrl) ?>"
                                           class="btn btn-sm btn-outline-primary">
                                            <?= trans('operations.details') ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
