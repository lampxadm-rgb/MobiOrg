<?php
/**
 * Salary payment preview partial (HTMX).
 *
 * @var array|null $calculation  Distribution array from PaymentService::calculateSalaryPayment(), or null (no amount), or ['error' => ...]
 * @var array    $excludeIds     Currently excluded user IDs (int[])
 * @var string   $excludeString  Comma-joined exclude string for hidden fields / URLs
 * @var float    $bankerBalance  Available banker funds (when calculation is present)
 * @var bool     $insufficientBalance  True when amount > banker balance
 */
$excludeIds = $excludeIds ?? [];
$excludeString = $excludeString ?? '';
$bankerBalance = $bankerBalance ?? 0;
$insufficientBalance = $insufficientBalance ?? false;
$previewUrlBase = '/bank/banker/salary-payment/preview';
?>

<div id="salary-preview-content">
    <?php if ($calculation === null): ?>
        <!-- No amount entered yet -->
        <div class="text-muted small">
            <i class="bi bi-info-circle me-1"></i><?= trans('bank.salary_preview_hint') ?>
        </div>
        <?php return; ?>
    <?php endif; ?>

    <?php if (isset($calculation['error'])): ?>
        <!-- Calculation error -->
        <div class="alert alert-danger mb-0">
            <i class="bi bi-exclamation-triangle me-1"></i>
            <?= htmlspecialchars($calculation['error']) ?>
        </div>
        <?php return; ?>
    <?php endif; ?>

    <?php
    $users = $calculation['eligible_users'];
    $perUser = $calculation['per_user'];
    $remainder = $calculation['remainder'];
    $taxRate = $calculation['tax_rate'];
    $totalAmount = $calculation['total_amount'];
    $netDistributable = $calculation['net_distributable'];
    $totalTax = 0;
    $totalOutgoing = 0;
    foreach ($users as $u) {
        $totalTax += $u['tax'];
        $totalOutgoing += $u['amount'] + $u['tax'];
    }
    $canCreate = !empty($users) && !$insufficientBalance;
    ?>

    <!-- Excluded users notice + reset button -->
    <?php if (!empty($excludeIds)): ?>
        <div class="alert alert-warning py-2 mb-3 d-flex justify-content-between align-items-center">
            <span>
                <i class="bi bi-person-x me-1"></i>
                <?= str_replace('{n}', (string)count($excludeIds), trans('bank.salary_excluded_count')) ?>
            </span>
            <button class="btn btn-sm btn-outline-warning"
                    hx-get="<?= $previewUrlBase ?>?amount=<?= (int)$totalAmount ?>"
                    hx-target="#salary-preview"
                    hx-indicator="#salary-preview-spinner">
                <i class="bi bi-arrow-counterclockwise me-1"></i><?= trans('bank.salary_reset') ?>
            </button>
        </div>
    <?php endif; ?>

    <!-- Insufficient balance warning -->
    <?php if ($insufficientBalance): ?>
        <div class="alert alert-danger mb-3">
            <i class="bi bi-exclamation-octagon me-1"></i>
            <?= trans('operations.insufficient_balance') ?>
            (<?= number_format($totalAmount, 0, ',', '.') ?> > <?= number_format($bankerBalance, 0, ',', '.') ?> aUEC)
        </div>
    <?php endif; ?>

    <!-- Summary cards -->
    <div class="row g-3 mb-3">
        <div class="col-md-3">
            <div class="card text-center h-100">
                <div class="card-body">
                    <h6 class="text-muted mb-1"><?= trans('bank.salary_amount') ?></h6>
                    <h5 class="text-primary mb-0"><?= number_format($totalAmount, 0, ',', '.') ?></h5>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center h-100">
                <div class="card-body">
                    <h6 class="text-muted mb-1"><?= trans('bank.salary_per_user') ?></h6>
                    <h5 class="text-success mb-0"><?= number_format($perUser, 0, ',', '.') ?></h5>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center h-100">
                <div class="card-body">
                    <h6 class="text-muted mb-1"><?= trans('operations.transfer_tax') ?></h6>
                    <h5 class="text-warning mb-0"><?= number_format($totalTax, 0, ',', '.') ?></h5>
                    <small class="text-muted"><?= number_format($taxRate * 100, 1, ',', '.') ?>%</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-center h-100">
                <div class="card-body">
                    <h6 class="text-muted mb-1"><?= trans('operations.remainder') ?></h6>
                    <h5 class="text-info mb-0"><?= number_format($remainder, 0, ',', '.') ?></h5>
                    <small class="text-muted"><?= trans('bank.salary_remainder_help') ?></small>
                </div>
            </div>
        </div>
    </div>

    <!-- Distribution table -->
    <div class="table-responsive mb-3">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th><?= trans('common.user') ?></th>
                    <th class="text-end"><?= trans('operations.net_amount') ?></th>
                    <th class="text-end"><?= trans('operations.transfer_tax') ?></th>
                    <th class="text-end"><?= trans('bank.salary_outgoing') ?></th>
                    <th class="text-center" style="width: 80px;"><?= trans('bank.salary_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-3">
                            <i class="bi bi-people d-block fs-2 mb-1"></i>
                            <?= trans('bank.salary_no_users') ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $u): ?>
                        <?php
                        // Build the new exclude string with this user added
                        $newExcluded = array_unique(array_merge($excludeIds, [(int)$u['user_id']]));
                        sort($newExcluded);
                        $newExcludeString = implode(',', $newExcluded);
                        $removeUrl = $previewUrlBase . '?amount=' . (int)$totalAmount . '&exclude=' . $newExcludeString;
                        ?>
                        <tr class="<?= $u['is_self'] ? 'table-info' : '' ?>">
                            <td>
                                <i class="bi bi-person-fill me-1"></i>
                                <?= htmlspecialchars($u['username']) ?>
                                <?php if ($u['is_self']): ?>
                                    <span class="badge bg-info ms-1"><?= trans('bank.salary_self') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><?= number_format($u['amount'], 0, ',', '.') ?></td>
                            <td class="text-end">
                                <?php if ($u['tax'] > 0): ?>
                                    <?= number_format($u['tax'], 0, ',', '.') ?>
                                <?php else: ?>
                                    <span class="text-muted">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end fw-bold"><?= number_format($u['amount'] + $u['tax'], 0, ',', '.') ?></td>
                            <td class="text-center">
                                <button class="btn btn-sm btn-outline-danger py-0 px-1"
                                        title="<?= trans('bank.salary_remove_user') ?>"
                                        hx-get="<?= htmlspecialchars($removeUrl) ?>"
                                        hx-target="#salary-preview"
                                        hx-indicator="#salary-preview-spinner">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($users)): ?>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td><?= trans('operations.total_distributed') ?> (<?= count($users) ?>)</td>
                        <td class="text-end"><?= number_format($perUser * count($users), 0, ',', '.') ?></td>
                        <td class="text-end"><?= number_format($totalTax, 0, ',', '.') ?></td>
                        <td class="text-end"><?= number_format($totalOutgoing, 0, ',', '.') ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>

    <!-- Create salary payment form -->
    <?php if (!empty($users)): ?>
        <form method="post" action="/bank/banker/salary-payment/create">
            <?= csrf_field() ?>
            <input type="hidden" name="amount" value="<?= (int)$totalAmount ?>">
            <input type="hidden" name="exclude" value="<?= htmlspecialchars($excludeString) ?>">
            <div class="d-grid">
                <button type="submit" class="btn btn-primary fw-bold"
                        <?= $canCreate ? '' : 'disabled' ?>>
                    <i class="bi bi-check-circle me-2"></i><?= trans('operations.create_salary_payment') ?>
                </button>
            </div>
            <?php if (!$canCreate && $insufficientBalance): ?>
                <small class="text-danger d-block mt-1 text-center">
                    <?= trans('operations.insufficient_balance') ?>
                </small>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</div>