<?php
/**
 * @var App\Model\Asset $asset
 * @var array $locations
 */
$step = ($asset->asset_type === \App\Enum\AssetType::ITEM) ? '1' : '0.001';
?>
<div class="modal fade" id="editAssetModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="bi bi-pencil me-2"></i> <?= trans('assets.edit_asset') ?></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
            </div>
            <form method="POST" action="/assets/edit">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="id" value="<?= $asset->id ?>">
                <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath ?? '') ?>">
                <input type="hidden" name="notes" value="">

                <div class="modal-body">
                    <p><?= trans('assets.editing') ?> <strong><?= htmlspecialchars($asset->name) ?></strong></p>

                    <div class="mb-3">
                        <label class="form-label fw-bold"><?= trans('assets.quantity') ?></label>
                        <input type="number" class="form-control" name="quantity" min="0" step="<?= $step ?>" value="<?= $asset->quantity ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold"><?= trans('assets.location') ?></label>
                        <select class="form-select" name="location">
                            <option value=""><?= trans('assets.no_location_option') ?></option>
                            <?php foreach ($locations as $loc): ?>
                                <?php $locVal = $loc['type'] . '-' . $loc['id']; ?>
                                <option value="<?= htmlspecialchars($locVal) ?>" <?= ($asset->location_type === $loc['type'] && (int)$asset->location_id === (int)$loc['id']) ? 'selected' : '' ?>>
                                    [<?= htmlspecialchars($loc['group_label'] ?? ucfirst($loc['type'])) ?>] <?= htmlspecialchars($loc['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                    <button type="submit" class="btn btn-primary">
                        <span class="spinner-grow spinner-grow-sm d-none" role="status" aria-hidden="true"></span>
                        <?= trans('assets.save_changes') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
