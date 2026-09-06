<?php
/**
 * @var App\Model\Asset $asset
 * @var App\Model\MerchantPrice|null $currentPrice
 */
use App\Enum\AssetType;

$currentPrice = $currentPrice ?? null;
$auecVal = ($currentPrice && $currentPrice->auec) ? $currentPrice->auec : '';
?>
<div class="modal fade" id="priceAssetModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="bi bi-tag-fill me-2"></i> <?= trans('assets.configure_price') ?></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form hx-post="/assets/merchant-price" hx-target="#modal-container" id="merchant-price-form">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="id" value="<?= $asset->id ?>">
                <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath ?? '') ?>">

                <div class="modal-body">
                    <p class="mb-3">
                        <strong><?= htmlspecialchars($asset->name ?? trans('assets.unknown')) ?></strong>
                        <span class="badge bg-primary text-white ms-1"><?= htmlspecialchars($asset->asset_type->value ?? '') ?></span>
                    </p>

                    <div class="mb-3">
                        <label class="form-label fw-bold"><?= trans('assets.price_auec') ?></label>
                        <div class="input-group">
                            <input type="text" inputmode="numeric" autocomplete="off" class="form-control format-number" name="auec_visible" data-target="#auec_hidden" placeholder="0" value="<?= $auecVal !== '' ? htmlspecialchars(number_format((int)$auecVal, 0, ',', '.')) : '' ?>">
                            <input type="hidden" name="auec" id="auec_hidden" value="<?= htmlspecialchars((string)$auecVal) ?>">
                            <span class="input-group-text">aUEC</span>
                        </div>
                    </div>

                    <div class="form-text">
                        <i class="bi bi-info-circle me-1"></i> <?= trans('assets.merchant_price_hint') ?>
                    </div>
                </div>
            </form>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <button type="submit" form="merchant-price-form" class="btn btn-primary">
                    <span class="spinner-grow spinner-grow-sm d-none" role="status" aria-hidden="true"></span>
                    <?= trans('common.confirm') ?>
                </button>
            </div>
        </div>
    </div>
</div>