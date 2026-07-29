<?php
/**
 * @var array $calculation
 * @var int   $operationId
 * @var string $operationPath  Role-aware operation path (e.g. /bank/banker/operation)
 */
$operationPath = $operationPath ?? '/bank/operation';
$hasPendingTransactions = $hasPendingTransactions ?? false;
$hasPendingAssetLogs = $hasPendingAssetLogs ?? false;
$hasAnyPending = $hasPendingTransactions || $hasPendingAssetLogs;
?>
<div class="container-fluid p-0">
    <div class="card shadow-sm border-0 border-primary">
        <div class="card-header text-white">
            <h5 class="mb-0"><i class="bi bi-calculator me-2"></i><?= trans('operations.payment_preview') ?></h5>
        </div>
        <div class="card-body">
            <!-- Summary -->
            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <div class="card text-center h-100">
                        <div class="card-body">
                            <h6 class="text-muted"><?= trans('operations.operation_total') ?></h6>
                            <h4 class="text-primary"><?= number_format($calculation['operation_total'], 0, ',', '.') ?> aUEC</h4>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card text-center h-100">
                        <div class="card-body">
                            <h6 class="text-muted"><?= trans('operations.org_tax') ?> (<?= number_format($calculation['org_tax_rate'], 0, ',', '.') ?>%)</h6>
                            <h4 class="text-warning"><?= number_format($calculation['org_tax'], 0, ',', '.') ?> aUEC</h4>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card text-center h-100">
                        <div class="card-body">
                            <h6 class="text-muted"><?= trans('operations.distributable') ?></h6>
                            <h4 class="text-success"><?= number_format($calculation['distributable'], 0, ',', '.') ?> aUEC</h4>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Calculation mode -->
            <p class="text-muted mb-3">
                <i class="bi bi-info-circle me-1"></i>
                <?= $calculation['calculation_mode'] === 'time'
                    ? trans('operations.mode_time')
                    : trans('operations.mode_equal') ?>
                &mdash;
                <?= trans('operations.transfer_tax') ?>: <?= number_format($calculation['tax_rate'] * 100, 1, ',', '.') ?>%
            </p>

            <!-- Distribution table -->
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle">
                    <thead>
                        <tr>
                            <th><?= trans('common.user') ?></th>
                            <th><?= trans('operations.shares') ?> (<?= $calculation['calculation_mode'] === 'time' ? trans('operations.minutes') : '#' ?>)</th>
                            <th><?= trans('operations.amount') ?></th>
                            <th><?= trans('operations.transfer_tax') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($calculation['distributions'] as $dist): ?>
                        <tr>
                            <td><?= htmlspecialchars($dist['username']) ?></td>
                            <td><?= number_format($dist['shares'], 0, ',', '.') ?></td>
                            <td><?= number_format($dist['amount'], 0, ',', '.') ?> aUEC</td>
                            <td><?= number_format($dist['tax'], 0, ',', '.') ?> aUEC</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="fw-bold">
                        <tr>
                            <td colspan="2"><?= trans('operations.total_distributed') ?></td>
                            <td><?= number_format($calculation['total_distributed'], 0, ',', '.') ?> aUEC</td>
                            <td><?= number_format($calculation['total_tax'] ?? 0, 0, ',', '.') ?> aUEC</td>
                        </tr>
                        <tr>
                            <td colspan="2"><?= trans('operations.distributable') ?></td>
                            <td colspan="2"><?= number_format($calculation['total_outgoing'] ?? $calculation['distributable'], 0, ',', '.') ?> aUEC</td>
                        </tr>
                        <?php if (($calculation['org_tax_fee'] ?? 0) > 0): ?>
                        <tr>
                            <td colspan="2"><?= trans('operations.org_tax_transfer') ?></td>
                            <td class="text-success"><?= number_format($calculation['net_org_tax'], 0, ',', '.') ?> aUEC</td>
                            <td class="text-danger"><?= number_format($calculation['org_tax_fee'], 0, ',', '.') ?> aUEC</td>
                        </tr>
                        <?php endif; ?>
                        <?php if ($calculation['remainder'] > 0): ?>
                        <tr>
                            <td colspan="2"><?= trans('operations.remainder') ?> (→ manager)</td>
                            <td><?= number_format($calculation['remainder'], 0, ',', '.') ?> aUEC</td>
                            <td></td>
                        </tr>
                        <?php endif; ?>
                    </tfoot>
                </table>
            </div>

            <!-- Create payment form -->
            <?php if ($hasPendingTransactions): ?>
                <div class="alert alert-warning d-flex align-items-center" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                    <div><?= trans('operations.payment_pending_transactions') ?></div>
                </div>
            <?php endif; ?>
            <?php if ($hasPendingAssetLogs): ?>
                <div class="alert alert-warning d-flex align-items-center" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                    <div><?= trans('operations.payment_pending_asset_logs') ?></div>
                </div>
            <?php endif; ?>
            <form method="post" action="/bank/create-event-payment">
                <?= csrf_field() ?>
                <input type="hidden" name="operation_id" value="<?= $operationId ?>">
                <input type="hidden" name="operation_path" value="<?= htmlspecialchars($operationPath) ?>">
                <div class="d-grid mt-3">
                    <button type="submit" class="btn <?= $hasAnyPending ? 'btn-secondary' : 'btn-primary' ?> fw-bold" <?= $hasAnyPending ? 'disabled' : '' ?>>
                        <i class="bi bi-check-circle me-2"></i><?= trans('operations.create_payment') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>