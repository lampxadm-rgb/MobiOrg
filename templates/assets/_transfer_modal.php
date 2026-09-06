<?php
/**
 * @var App\Model\Asset $asset
 * @var array $users
 */

use App\Enum\SystemRole;
?>
<div class="modal fade" id="transferAssetModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title"><i class="bi bi-send-fill me-2"></i> <?= trans('assets.transfer_asset') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
            </div>
            <form method="POST" action="/assets/transfer" id="transfer-asset-form">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="asset_id" value="<?= $asset->id ?>">
                <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath ?? '') ?>">

                <div class="modal-body">
                    <p class="mb-3">
                        <?= trans('assets.transfer_intro') ?> <strong><?= htmlspecialchars($asset->name) ?></strong>
                        (<?= trans('assets.available_qty') ?>: <strong><?= $asset->quantity ?></strong>).
                    </p>

                    <div class="mb-3">
                        <label class="form-label fw-bold"><?= trans('assets.quantity_to_transfer') ?></label>
                        <?php $step = ($asset->asset_type === \App\Enum\AssetType::ITEM) ? '1' : '0.001'; ?>
                        <?php $min = ($asset->asset_type === \App\Enum\AssetType::ITEM) ? '1' : '0.001'; ?>
                        <input type="number" class="form-control" name="quantity" min="<?= $min ?>" step="<?= $step ?>" max="<?= $asset->quantity ?>" value="<?= $asset->quantity ?>" required>
                        <div class="form-text"><?= trans('assets.auto_split_hint') ?></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold"><?= trans('assets.target_user') ?></label>
                        <select class="form-select" name="target_user_id" required
                                hx-get="/assets/transfer-roles"
                                hx-trigger="change"
                                hx-target="#target-role-select"
                                hx-swap="innerHTML"
                                hx-include="this">
                            <option value=""><?= trans('assets.select_user') ?></option>
                            <?php foreach ($users as $u): ?>
                                <option value="<?= htmlspecialchars((string)$u->id) ?>"><?= htmlspecialchars($u->username) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold"><?= trans('assets.target_role_optional') ?></label>
                        <select class="form-select" name="target_role_context" id="target-role-select">
                            <option value=""><?= trans('assets.personal_hangar_no_role') ?></option>
                        </select>
                        <div class="form-text"><?= trans('assets.target_role_hint') ?></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold"><?= trans('assets.notes') ?></label>
                        <textarea class="form-control" name="notes" rows="2" placeholder="<?= trans('assets.reason_transfer') ?>"></textarea>
                    </div>
                </div>
            </form>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <button type="submit" form="transfer-asset-form" class="btn btn-warning text-dark fw-bold"><i class="bi bi-send me-2"></i><?= trans('assets.confirm_transfer') ?></button>
            </div>
        </div>
    </div>
</div>
