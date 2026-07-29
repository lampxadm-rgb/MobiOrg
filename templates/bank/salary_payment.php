<?php
/**
 * @var float $bankerBalance
 * @var string $salaryRolesString
 */
?>
<div class="container-fluid p-0">
    <div class="row g-4 justify-content-center">
        <div class="col-md-8">
            <div class="card shadow-sm border-0 border-primary">
                <div class="card-header text-white">
                    <h5 class="mb-0"><i class="bi bi-cash-coin me-2"></i><?= trans('bank.salary_payment') ?></h5>
                </div>
                <div class="card-body">
                    <!-- Banker balance info -->
                    <div class="alert mb-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-wallet2 me-1"></i><?= trans('bank.salary_balance') ?>:</span>
                            <strong class="text-primary"><?= number_format($bankerBalance, 0, ',', '.') ?> aUEC</strong>
                        </div>
                    </div>

                    <!-- Eligible roles info -->
                    <div class="mb-3">
                        <label class="form-label text-muted"><?= trans('bank.salary_eligible_roles') ?></label>
                        <p class="form-control-plaintext"><?= htmlspecialchars($salaryRolesString) ?></p>
                    </div>

                    <!-- Amount input — triggers HTMX preview (debounced 500ms) -->
                    <div class="mb-3">
                        <label class="form-label"><?= trans('bank.salary_amount') ?> (aUEC)</label>
                        <div class="input-group">
                            <input type="text" inputmode="numeric" autocomplete="off"
                                   class="form-control format-number" name="amount_visible"
                                   data-target="#amount_hidden"
                                   hx-get="/bank/banker/salary-payment/preview"
                                   hx-trigger="input changed delay:500ms"
                                   hx-include="#amount_hidden"
                                   hx-target="#salary-preview"
                                   hx-indicator="#salary-preview-spinner"
                                   min="1"
                                   max="<?= (int)$bankerBalance ?>">
                            <input type="hidden" name="amount" id="amount_hidden">
                            <span class="input-group-text">aUEC</span>
                        </div>
                        <small class="text-muted"><?= trans('bank.salary_amount_help') ?></small>
                    </div>

                    <!-- Preview area — populated by HTMX -->
                    <div id="salary-preview-spinner" class="spinner-grow spinner-grow-sm text-primary d-none mb-2" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <div id="salary-preview" class="mt-2">
                        <div class="text-muted small">
                            <i class="bi bi-info-circle me-1"></i><?= trans('bank.salary_preview_hint') ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>