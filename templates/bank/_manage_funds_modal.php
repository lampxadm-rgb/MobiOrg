<?php
/**
 * Manage Funds modal partial (HTMX-fetched into #modal-container). Admin-only.
 *
 * @var string $returnPath
 * @var array $eligibleUsers
 * @var string|null $error
 * @var string|null $oldSign
 * @var int|null $oldTargetUserId
 * @var string|null $oldTargetRole
 */

$returnPath      = $returnPath ?? '';
$error           = $error ?? null;
$oldSign         = $oldSign ?? '+';
$oldTargetUserId = $oldTargetUserId ?? 0;
$oldTargetRole   = $oldTargetRole ?? '';
$eligibleUsers   = $eligibleUsers ?? [];
?>
<div class="modal fade" id="manageFundsModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-success text-white" id="card_header_ui">
                <h5 class="modal-title"><i class="bi bi-cash-stack me-2"></i><?= trans('bank.manage_funds') ?></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form hx-post="/bank/admin/manage-funds/submit" hx-target="#modal-container" id="bank-manage-funds-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>">
                    <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath, ENT_QUOTES) ?>">
                    <?php if (!empty($error)): ?>
                        <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><?= trans('bank.transaction_type') ?></label>
                            <input type="text" class="form-control" value="<?= trans('bank.adjustment') ?>" disabled>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><?= trans('bank.action') ?></label>
                            <select name="sign" class="form-select" id="action_sign">
                                <option value="+" <?= $oldSign === '+' ? 'selected' : '' ?>><?= trans('bank.add_funds') ?></option>
                                <option value="-" <?= $oldSign === '-' ? 'selected' : '' ?>><?= trans('bank.remove_funds') ?></option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= trans('bank.target_user') ?></label>
                        <select name="target_user_id" class="form-select" id="target_user" required>
                            <option value="" disabled <?= $oldTargetUserId <= 0 ? 'selected' : '' ?>><?= trans('bank.select_user') ?></option>
                            <?php foreach ($eligibleUsers as $eu): ?>
                                <option value="<?= $eu['id'] ?>" data-roles='<?= json_encode($eu['roles']) ?>' <?= (int)$oldTargetUserId === (int)$eu['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($eu['username']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= trans('bank.target_role') ?></label>
                        <select name="target_role" class="form-select" id="target_role" required <?= $oldTargetUserId <= 0 ? 'disabled' : '' ?>>
                            <?php if ($oldTargetRole !== ''): ?>
                                <option value="<?= htmlspecialchars($oldTargetRole, ENT_QUOTES) ?>" selected><?= htmlspecialchars(ucfirst($oldTargetRole)) ?></option>
                            <?php else: ?>
                                <option value=""><?= trans('bank.select_user_first') ?></option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= trans('bank.amount_auec') ?></label>
                        <div class="input-group">
                            <span class="input-group-text text-success fw-bold" id="sign_display"><?= $oldSign === '-' ? '-' : '+' ?></span>
                            <input type="text" inputmode="numeric" autocomplete="off" required class="form-control format-number" name="amount_visible" data-target="#amount_hidden" min="1">
                            <input type="hidden" name="amount" id="amount_hidden">
                            <span class="input-group-text">aUEC</span>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <button type="submit" form="bank-manage-funds-form" class="btn btn-success fw-bold" id="submit_btn">
                    <span class="spinner-grow spinner-grow-sm d-none" role="status" aria-hidden="true"></span>
                    <?= trans('bank.confirm_adjustment') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    function updateSignUI() {
        const sign = document.getElementById('action_sign').value;
        const signDisplay = document.getElementById('sign_display');
        const header = document.getElementById('card_header_ui');
        const card = header.closest('.modal-content');
        const btn = document.getElementById('submit_btn');

        if (sign === '+') {
            signDisplay.textContent = '+';
            signDisplay.className = 'input-group-text text-success fw-bold';
            header.className = 'modal-header bg-success text-white';
            card.className = 'modal-content border-0 shadow border-success';
            btn.className = 'btn btn-success fw-bold';
        } else {
            signDisplay.textContent = '-';
            signDisplay.className = 'input-group-text text-danger fw-bold';
            header.className = 'modal-header bg-danger text-white';
            card.className = 'modal-content border-0 shadow border-danger';
            btn.className = 'btn btn-danger fw-bold';
        }
    }

    function updateRoles() {
        const selectUser = document.getElementById('target_user');
        const selectRole = document.getElementById('target_role');
        const selectedOption = selectUser.options[selectUser.selectedIndex];

        if (!selectedOption.value) {
            selectRole.innerHTML = '<option value=""><?= htmlspecialchars(trans('bank.select_user_first'), ENT_QUOTES) ?></option>';
            selectRole.disabled = true;
            return;
        }

        const roles = JSON.parse(selectedOption.getAttribute('data-roles'));
        selectRole.innerHTML = '';

        if (roles.length > 0) {
            roles.forEach(role => {
                const opt = document.createElement('option');
                opt.value = role;
                opt.textContent = role.charAt(0).toUpperCase() + role.slice(1);
                selectRole.appendChild(opt);
            });
            selectRole.disabled = false;
        } else {
            selectRole.innerHTML = '<option value=""><?= htmlspecialchars(trans('bank.no_eligible_roles'), ENT_QUOTES) ?></option>';
            selectRole.disabled = true;
        }
    }

    // Wire up handlers via addEventListener (scoped inside IIFE, no inline onchange)
    document.getElementById('action_sign').addEventListener('change', updateSignUI);
    document.getElementById('target_user').addEventListener('change', updateRoles);

    // Restore sign UI if the form was re-rendered with an error
    updateSignUI();
    // Restore roles dropdown if a user was already selected
    if (document.getElementById('target_user').value) {
        updateRoles();
    }
})();
</script>