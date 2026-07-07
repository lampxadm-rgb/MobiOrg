<?php
/** @var \App\Service\WipePreview $preview */
/** @var \App\Enum\WipeOperation $op */
/** @var array $options */
/** @var string $confirmKey */
use App\Enum\WipeOperation;

$isAnnual = ($op === WipeOperation::AUEC_FINANCIAL_CLOSE) && ($options['annual'] ?? false);
$showKeepCredits = $isAnnual || ($op === WipeOperation::CREDITS_FINANCIAL_CLOSE);
?>
<div class="alert alert-info">
    <strong><i class="bi bi-info-circle me-1"></i><?= trans('wipe.preview.title') ?>:</strong>
    <?= $isAnnual ? trans('wipe.annual_close_title') : htmlspecialchars($preview->operation->label()) ?>
</div>

<?php if ($preview->notes): ?>
    <p class="text-muted"><i class="bi bi-info-circle me-1"></i><?= htmlspecialchars($preview->notes) ?></p>
<?php endif; ?>

<!-- Summary counts -->
<div class="table-responsive mb-3">
    <table class="table table-sm table-bordered">
        <thead class="table-light">
            <tr><th><?= trans('wipe.preview.table') ?></th><th class="text-end"><?= trans('wipe.preview.rows') ?></th></tr>
        </thead>
        <tbody>
            <?php foreach ($preview->summaries as $label => $count): ?>
                <tr>
                    <td><?= htmlspecialchars($label) ?></td>
                    <td class="text-end"><?= number_format((int)$count) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<!-- Affected accounts/balances (if any) -->
<?php if (!empty($preview->affectedAccounts)): ?>
    <h6 class="mt-3"><?= trans('wipe.preview.affected_accounts') ?></h6>
    <div class="table-responsive mb-3" style="max-height: 280px; overflow-y: auto;">
        <table class="table table-sm table-bordered">
            <thead class="table-light sticky-top">
                <tr>
                    <th><?= trans('wipe.preview.user_id') ?></th>
                    <th><?= trans('wipe.preview.role_context') ?></th>
                    <th class="text-end"><?= trans('wipe.preview.balance') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($preview->affectedAccounts as $acct): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($acct['user_id'] ?? $acct['target_user_id'] ?? '')) ?></td>
                        <td><?= htmlspecialchars($acct['target_role_context'] ?? ($acct['role_context'] ?? '—')) ?></td>
                        <td class="text-end"><?= htmlspecialchars((string)($acct['balance'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<!-- Options -->
<?php if ($showKeepCredits): ?>
    <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" id="keep_credits_chk" value="1" <?= !empty($options['keep_credits']) ? 'checked' : '' ?>>
        <label class="form-check-label" for="keep_credits_chk"><?= trans('wipe.option.keep_credits') ?></label>
        <div class="form-text"><?= trans('wipe.option.keep_credits_help') ?></div>
    </div>
<?php endif; ?>

<!-- Confirmation form -->
<div class="alert alert-danger">
    <strong><i class="bi bi-exclamation-triangle-fill me-1"></i><?= trans('wipe.confirm.danger') ?></strong>
    <p class="mb-0 small"><?= trans('wipe.confirm.danger_desc') ?></p>
</div>

<form id="wipe-confirm-form" action="/admin/wipe/execute" method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="op" value="<?= htmlspecialchars($op->value) ?>">
    <?php if ($isAnnual): ?>
        <input type="hidden" name="annual" value="1">
    <?php endif; ?>
    <?php if ($showKeepCredits): ?>
        <input type="hidden" name="keep_credits" id="keep_credits_hidden" value="<?= !empty($options['keep_credits']) ? '1' : '0' ?>">
    <?php endif; ?>

    <div class="mb-3">
        <label class="form-label fw-bold"><?= trans('wipe.confirm.type_wipe_label') ?></label>
        <input type="text" class="form-control text-uppercase" name="confirm_text"
               id="confirm_text" autocomplete="off"
               placeholder="<?= trans('wipe.confirm.type_wipe_placeholder') ?>"
               oninput="document.getElementById('wipe-submit').disabled = (this.value.trim().toUpperCase() !== 'WIPE')<?php if ($showKeepCredits): ?>; document.getElementById('keep_credits_hidden').value = document.getElementById('keep_credits_chk').checked ? '1' : '0'<?php endif; ?>">
    </div>

    <div class="d-flex justify-content-end gap-2">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('wipe.cancel') ?></button>
        <button type="submit" class="btn btn-danger" id="wipe-submit" disabled>
            <i class="bi bi-eraser-fill me-1"></i>
            <?= $isAnnual ? trans('wipe.confirm.execute_annual') : trans('wipe.confirm.execute') ?>
        </button>
    </div>
</form>