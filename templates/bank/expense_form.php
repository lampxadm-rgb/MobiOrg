<?php
/**
 * @var array $user
 * @var string $backUrl
 * @var string $submitUrl
 * @var string $roleContext
 * @var string $roleLabel
 */
?>
<div class="container-fluid p-0">
    <div class="row g-4 justify-content-center">
        <div class="col-md-6">
            <div class="card shadow-sm border-0 border-danger">
                <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="bi bi-cash-stack me-2"></i>Expense Form</h5>
                    <?php if (!empty($backUrl)): ?>
                        <a href="<?= htmlspecialchars($backUrl) ?>" class="btn btn-sm btn-light">Back</a>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <form method="post" action="<?= htmlspecialchars($submitUrl) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="role_context" value="<?= htmlspecialchars($roleContext ?? '') ?>">
                        <div class="mb-3">
                            <label class="form-label">Transaction Type</label>
                            <input type="text" class="form-control" value="OUTGO" disabled>
                            <small class="text-muted">Registering an outgo clears immediately.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Amount (aUEC)</label>
                            <div class="input-group">
                                <span class="input-group-text text-danger fw-bold">-</span>
                                <input type="text" inputmode="numeric" autocomplete="off" required class="form-control format-number" name="amount_visible" data-target="#amount_hidden" min="1">
                                <input type="hidden" name="amount" id="amount_hidden">
                                <span class="input-group-text">aUEC</span>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Notes</label>
                            <input type="text" class="form-control" name="notes" placeholder="e.g. Purchased ship components" required>
                        </div>
                        <div class="d-grid">
                            <button type="submit" class="btn btn-danger fw-bold">Submit Expense</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
