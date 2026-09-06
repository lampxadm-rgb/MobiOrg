<?php
/**
 * Transfer modal partial (shared banker + merchant). HTMX-fetched into #modal-container.
 *
 * @var string $returnPath
 * @var string $cardTheme      'info' (banker) or 'success' (merchant)
 * @var string $pageTitle
 * @var float  $taxPercentage
 * @var array  $transferOptions
 * @var array  $userLists
 * @var bool   $hasConvertButton
 * @var string|null $error
 * @var string|null $oldNotes
 * @var string|null $oldTransferType
 * @var int|null    $oldTargetUserId
 */

$returnPath       = $returnPath ?? '/bank';
$cardTheme        = $cardTheme ?? 'info';
$pageTitle        = $pageTitle ?? '';
$taxPercentage    = $taxPercentage ?? 0;
$transferOptions  = $transferOptions ?? [];
$userLists        = $userLists ?? [];
$hasConvertButton = $hasConvertButton ?? false;
$error            = $error ?? null;
$oldNotes         = $oldNotes ?? '';
$oldTransferType  = $oldTransferType ?? '';
$oldTargetUserId  = $oldTargetUserId ?? 0;
$textWhite        = $cardTheme === 'info' ? 'text-white' : '';
?>
<div class="modal fade" id="transferModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow border-<?= htmlspecialchars($cardTheme) ?>">
            <div class="modal-header bg-<?= htmlspecialchars($cardTheme) ?> <?= $textWhite ?>">
                <h5 class="modal-title"><i class="bi bi-arrow-left-right me-2"></i><?= htmlspecialchars($pageTitle) ?></h5>
                <button type="button" class="btn-close <?= $textWhite ? 'btn-close-white' : '' ?>" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form hx-post="/bank/transfer" hx-target="#modal-container" id="bank-transfer-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>">
                    <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath, ENT_QUOTES) ?>">
                    <?php if (!empty($error)): ?>
                        <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label"><?= trans('bank.transfer_type') ?></label>
                        <select name="transfer_type" class="form-select" id="transfer_type_select">
                            <option value="" disabled <?= $oldTransferType === '' ? 'selected' : '' ?>><?= trans('bank.select_transfer_type') ?></option>
                            <?php foreach ($transferOptions as $val => $label): ?>
                                <option value="<?= htmlspecialchars($val) ?>" <?= $oldTransferType === $val ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= trans('bank.target_user') ?></label>
                        <select name="target_user_id" class="form-select" id="target_user_select" required <?= $oldTransferType === '' ? 'disabled' : '' ?>>
                            <?php if ($oldTargetUserId > 0): ?>
                                <?php
                                $oldUserName = '';
                                foreach ($userLists as $list) {
                                    foreach ($list as $u) {
                                        if ((int)($u->id ?? $u['id'] ?? 0) === (int)$oldTargetUserId) {
                                            $oldUserName = $u->username ?? $u['username'] ?? '';
                                            break 2;
                                        }
                                    }
                                }
                                ?>
                                <option value="<?= (int)$oldTargetUserId ?>" selected><?= htmlspecialchars($oldUserName) ?></option>
                            <?php else: ?>
                                <option value=""><?= trans('bank.select_transfer_type_first') ?></option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= trans('bank.amount_auec') ?> <small class="text-muted" id="tax_hint">- <?= trans('bank.tax') ?>: <?= number_format($taxPercentage ?? 0, 1) ?>%</small></label>
                        <div class="input-group">
                            <?php if ($hasConvertButton): ?>
                                <input type="text" inputmode="numeric" autocomplete="off" required class="form-control format-number" id="visible_amount" name="amount_visible" data-target="#hidden_amount" min="1">
                                <button type="button" class="btn btn-warning fw-bold" id="btn_convert"><?= trans('bank.convert') ?></button>
                            <?php else: ?>
                                <input type="text" inputmode="numeric" autocomplete="off" required class="form-control format-number" name="amount_visible" data-target="#hidden_amount" min="1">
                            <?php endif; ?>
                            <span class="input-group-text">aUEC</span>
                        </div>
                        <input type="hidden" name="amount" id="hidden_amount">
                        <?php if ($hasConvertButton): ?>
                            <input type="hidden" name="action_type" value="convert">
                        <?php endif; ?>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= trans('bank.notes_optional') ?></label>
                        <input type="text" class="form-control" name="notes" value="<?= htmlspecialchars($oldNotes, ENT_QUOTES) ?>" placeholder="<?= htmlspecialchars(trans('bank.transfer_notes_placeholder'), ENT_QUOTES) ?>">
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <button type="submit" form="bank-transfer-form" class="btn btn-<?= htmlspecialchars($cardTheme) ?> <?= $textWhite ?> fw-bold" id="btn_transfer" <?= $hasConvertButton ? 'disabled' : '' ?>>
                    <span class="spinner-grow spinner-grow-sm d-none" role="status" aria-hidden="true"></span>
                    <?= trans('bank.transfer_btn') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const taxPercentage = <?= json_encode((float)($taxPercentage ?? 0)) ?>;
    const hasConvertButton = <?= $hasConvertButton ? 'true' : 'false' ?>;

    <?php if ($hasConvertButton): ?>
    document.getElementById('btn_convert')?.addEventListener('click', function() {
        const visibleAmountInput = document.getElementById('visible_amount');
        const hiddenAmountInput = document.getElementById('hidden_amount');
        const transferBtn = document.getElementById('btn_transfer');

        const rawValue = visibleAmountInput.value.replace(/[^0-9]/g, '');
        const gross = parseInt(rawValue, 10);
        if (isNaN(gross) || gross <= 0) {
            alert('<?= htmlspecialchars(trans('bank.errors.invalid_amount'), ENT_QUOTES) ?>');
            return;
        }

        const taxAmount = Math.round(gross * (taxPercentage / 100));
        const net = gross - taxAmount;

        hiddenAmountInput.value = gross;
        visibleAmountInput.value = String(net).replace(/\B(?=(\d{3})+(?!\d))/g, ".");
        visibleAmountInput.readOnly = true;
        this.disabled = true;
        transferBtn.disabled = false;
    });
    <?php endif; ?>

    const userLists = <?= json_encode($userLists ?? []) ?>;

    function updateTargetUsers() {
        const typeSelect = document.getElementById('transfer_type_select').value;
        const targetSelect = document.getElementById('target_user_select');

        targetSelect.innerHTML = '<option value=""><?= htmlspecialchars(trans('bank.select_target_user'), ENT_QUOTES) ?></option>';
        targetSelect.disabled = false;

        let list = userLists[typeSelect] || [];

        if (list.length === 0) {
            targetSelect.innerHTML = '<option value=""><?= htmlspecialchars(trans('bank.no_eligible_users'), ENT_QUOTES) ?></option>';
            targetSelect.disabled = true;
            return;
        }

        list.forEach(user => {
            const option = document.createElement('option');
            option.value = user.id;
            option.textContent = user.username;
            targetSelect.appendChild(option);
        });
    }

    // Wire up handler via addEventListener (scoped inside IIFE, no inline onchange)
    document.getElementById('transfer_type_select').addEventListener('change', updateTargetUsers);

    // Restore target users dropdown if a transfer type was already selected (error re-render)
    if (document.getElementById('transfer_type_select').value) {
        updateTargetUsers();
        <?php if ($oldTargetUserId > 0): ?>
        document.getElementById('target_user_select').value = '<?= (int)$oldTargetUserId ?>';
        <?php endif; ?>
    }
})();
</script>