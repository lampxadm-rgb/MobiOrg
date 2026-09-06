<?php
/**
 * Expense modal partial (shared banker + captain). HTMX-fetched into #modal-container.
 *
 * @var string $returnPath
 * @var string $roleContext   'banker' or 'captain'
 * @var string $roleLabel
 * @var string|null $error
 * @var string|null $oldNotes
 */

$returnPath  = $returnPath ?? '';
$roleContext = $roleContext ?? '';
$roleLabel   = $roleLabel ?? '';
$error       = $error ?? null;
$oldNotes    = $oldNotes ?? '';
?>
<div class="modal fade" id="expenseModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="bi bi-cash-stack me-2"></i><?= htmlspecialchars($roleLabel) ?> — <?= trans('bank.register_expense') ?></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form hx-post="/bank/expense" hx-target="#modal-container" id="bank-expense-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>">
                    <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath, ENT_QUOTES) ?>">
                    <input type="hidden" name="role_context" value="<?= htmlspecialchars($roleContext, ENT_QUOTES) ?>">
                    <?php if (!empty($error)): ?>
                        <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label"><?= trans('bank.transaction_type') ?></label>
                        <input type="text" class="form-control" value="<?= trans('bank.outgo') ?>" disabled>
                        <small class="text-muted"><?= trans('bank.outgo_hint') ?></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= trans('bank.amount_auec') ?></label>
                        <div class="input-group">
                            <span class="input-group-text text-danger fw-bold">-</span>
                            <input type="text" inputmode="numeric" autocomplete="off" required class="form-control format-number" name="amount_visible" data-target="#amount_hidden" min="1">
                            <input type="hidden" name="amount" id="amount_hidden">
                            <span class="input-group-text">aUEC</span>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= trans('bank.notes') ?></label>
                        <input type="text" class="form-control" name="notes" value="<?= htmlspecialchars($oldNotes, ENT_QUOTES) ?>" placeholder="<?= htmlspecialchars(trans('bank.expense_notes_placeholder'), ENT_QUOTES) ?>" required>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <button type="submit" form="bank-expense-form" class="btn btn-danger fw-bold">
                    <span class="spinner-grow spinner-grow-sm d-none" role="status" aria-hidden="true"></span>
                    <?= trans('bank.submit_expense') ?>
                </button>
            </div>
        </div>
    </div>
</div>