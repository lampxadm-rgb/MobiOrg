<?php
/** @var App\Model\User $targetUser */
/** @var float $balance */
?>
<div class="container mt-4">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow-sm">
                <div class="card-header">
                    <h4 class="mb-0">
                        <i class="bi bi-pencil-square me-1"></i>
                        <?= trans('credits.admin_adjust_title') ?>
                    </h4>
                </div>
                <div class="card-body">
                    <div class="alert alert-info">
                        <strong><?= trans('credits.user') ?>:</strong> <?= htmlspecialchars($targetUser->username) ?><br>
                        <strong><?= trans('credits.balance') ?>:</strong>
                        <span class="text-success fw-bold"><?= number_format($balance, 2, ',', '.') ?></span>
                    </div>
                    <p class="text-muted"><?= trans('credits.admin_adjust_desc') ?></p>

                    <form action="/admin/credits/adjust?user_id=<?= $targetUser->id ?>" method="post" id="adjust-form">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">

                        <div class="mb-3">
                            <label for="amount" class="form-label"><?= trans('credits.adjust_amount') ?></label>
                            <input type="number" step="0.01" class="form-control" id="amount" name="amount"
                                   placeholder="0.00" required>
                        </div>

                        <div class="mb-3">
                            <label for="note" class="form-label"><?= trans('credits.adjust_note') ?></label>
                            <input type="text" class="form-control" id="note" name="note"
                                   maxlength="255" required>
                        </div>

                        <div class="d-flex justify-content-between">
                            <a href="/profile/credits?user_id=<?= $targetUser->id ?>" class="btn btn-outline-secondary">
                                <i class="bi bi-arrow-left me-1"></i> <?= trans('credits.back_to_members') ?>
                            </a>
                            <button type="submit" class="btn btn-primary" id="adjust-submit-btn">
                                <span class="spinner-grow spinner-grow-sm d-none" id="adjust-spinner"></span>
                                <?= trans('credits.adjust_submit') ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('adjust-form')?.addEventListener('submit', function() {
    document.getElementById('adjust-spinner')?.classList.remove('d-none');
    document.getElementById('adjust-submit-btn')?.setAttribute('disabled', 'disabled');
});
</script>