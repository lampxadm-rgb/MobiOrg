<?php
/** @var float $balance */
/** @var float $pending */
?>
<div class="card h-100 shadow-sm">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="bi bi-cash-stack me-1"></i> <?= trans('credits.widget_title') ?></h5>
    </div>
    <div class="card-body text-center">
        <div class="display-4 fw-bold text-success">
            <?= number_format($balance, 2, ',', '.') ?>
        </div>
        <?php if ($pending > 0): ?>
            <div class="mt-2">
                <span class="badge text-bg-warning">
                    <?= trans('credits.pending') ?>: <?= number_format($pending, 2, ',', '.') ?>
                </span>
            </div>
        <?php endif; ?>
    </div>
    <div class="card-footer text-center">
        <a href="/profile/credits<?= !empty($viewUserId) ? '?user_id=' . (int)$viewUserId : '' ?>" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-clock-history me-1"></i> <?= trans('credits.view_history') ?>
        </a>
    </div>
</div>