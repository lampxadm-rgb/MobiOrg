<?php
/**
 * Donate modal partial (HTMX-fetched into #modal-container).
 *
 * @var string $returnPath
 * @var string|null $error
 * @var string|null $oldNotes
 */
use App\Enum\TransactionType;

$returnPath = $returnPath ?? '';
$error      = $error ?? null;
$oldNotes   = $oldNotes ?? '';
?>
<div class="modal fade" id="donateModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="bi bi-plus-circle me-2"></i><?= trans('bank.donation_card') ?></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form hx-post="/bank/donate/submit" hx-target="#modal-container" id="bank-donate-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>">
                    <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath, ENT_QUOTES) ?>">
                    <input type="hidden" name="type" value="<?= TransactionType::DONATION->value ?>">
                    <?php if (!empty($error)): ?>
                        <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label"><?= trans('bank.amount_auec') ?></label>
                        <div class="input-group">
                            <input type="text" inputmode="numeric" autocomplete="off" required class="form-control format-number" name="amount_visible" data-target="#amount_hidden" min="1">
                            <input type="hidden" name="amount" id="amount_hidden">
                            <span class="input-group-text">aUEC</span>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= trans('bank.notes_optional') ?></label>
                        <input type="text" class="form-control" name="notes" value="<?= htmlspecialchars($oldNotes, ENT_QUOTES) ?>" placeholder="<?= htmlspecialchars(trans('bank.donation_notes_placeholder'), ENT_QUOTES) ?>">
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <button type="submit" form="bank-donate-form" class="btn btn-primary fw-bold">
                    <span class="spinner-grow spinner-grow-sm d-none" role="status" aria-hidden="true"></span>
                    <?= trans('bank.submit_transaction') ?>
                </button>
            </div>
        </div>
    </div>
</div>