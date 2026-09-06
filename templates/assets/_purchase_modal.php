<?php
/**
 * @var App\Model\Asset $asset
 * @var App\Model\AssetPrice $price
 */
use App\Enum\AssetType;
use App\Enum\SystemRole;

$auec = (int)($price->auec ?? 0);
$credits = (int)($price->credits ?? 0);
$hasAuec = $auec > 0;
$hasCredits = $credits > 0;
$priceNotSet = !$hasAuec && !$hasCredits;
$step = ($asset->asset_type === AssetType::ITEM) ? '1' : '0.001';
$min = ($asset->asset_type === AssetType::ITEM) ? '1' : '0.001';
$paymentMethod = $price->payment_method ?? 'none';
$qualityMultiplier = $qualityMultiplier ?? 1.0;
$hasQualityBonus = $qualityMultiplier > 1.0;
$qualityAuec = (int)round($auec * $qualityMultiplier);
$qualityCredits = $credits * $qualityMultiplier;
?>
<div class="modal fade" id="purchaseModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-cart3 me-2"></i><?= trans('assets.purchase_title') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
            </div>
            <form hx-post="/assets/purchase" hx-target="#modal-container" id="asset-purchase-form" hx-indicator="#purchaseSubmitSpinner">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                    <input type="hidden" name="asset_id" value="<?= htmlspecialchars((string)$asset->id) ?>">
                    <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath ?? '') ?>">

                    <div class="mb-3">
                        <label class="form-label"><?= trans('assets.asset') ?></label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($asset->name ?? trans('assets.unknown')) ?>" readonly>
                        <?php if ($hasQualityBonus): ?>
                        <small class="text-muted d-block mt-1">
                            <?= trans('assets.quality_label') ?>: <?= htmlspecialchars((string)$asset->quality) ?>
                            <span class="badge bg-primary ms-1"><?= trans('assets.quality_bonus', ['multiplier' => number_format($qualityMultiplier, 2)]) ?>x</span>
                        </small>
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><?= trans('assets.quantity') ?></label>
                        <input type="number" class="form-control" name="quantity" id="purchaseQty" min="<?= $min ?>" step="<?= $step ?>" max="<?= htmlspecialchars((string)$asset->quantity) ?>" value="1" required>
                        <small class="text-muted"><?= trans('assets.available') ?>: <?= htmlspecialchars((string)$asset->quantity) ?></small>
                    </div>

                    <?php if ($priceNotSet): ?>
                    <div class="alert alert-warning" role="alert">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        <?= trans('assets.price_not_set') ?>
                    </div>
                    <?php endif; ?>

                    <?php if (!$priceNotSet): ?>
                    <div class="mb-3">
                        <label class="form-label"><?= trans('assets.purchase_method') ?></label>
                        <div class="d-flex flex-column gap-2">
                            <?php if ($paymentMethod === 'auec'): ?>
                                <?php if ($hasAuec): ?>
                                <input type="hidden" name="pay_auec" value="1">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" checked disabled>
                                    <label class="form-check-label">
                                        <?= trans('assets.pay_with_auec') ?>
                                        <small class="text-muted" id="auecCostLabel"></small>
                                    </label>
                                </div>
                                <?php endif; ?>
                            <?php elseif ($paymentMethod === 'credits'): ?>
                                <?php if ($hasCredits): ?>
                                <input type="hidden" name="pay_credits" value="1">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" checked disabled>
                                    <label class="form-check-label">
                                        <?= trans('assets.pay_with_credits') ?>
                                        <small class="text-muted" id="creditsCostLabel"></small>
                                    </label>
                                </div>
                                <?php endif; ?>
                            <?php elseif ($paymentMethod === 'both'): ?>
                                <?php if ($hasCredits): ?>
                                <input type="hidden" name="pay_credits" value="1">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" checked disabled>
                                    <label class="form-check-label">
                                        <?= trans('assets.pay_with_credits') ?>
                                        <small class="text-muted" id="creditsCostLabel"></small>
                                    </label>
                                </div>
                                <?php endif; ?>
                                <?php if ($hasAuec): ?>
                                <input type="hidden" name="pay_auec" value="1">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" checked disabled>
                                    <label class="form-check-label">
                                        <?= trans('assets.pay_with_auec') ?>
                                        <small class="text-muted" id="auecCostLabel"></small>
                                    </label>
                                </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php if ($hasCredits): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="payment_choice" id="payCredits" value="credits" checked>
                                    <label class="form-check-label" for="payCredits">
                                        <?= trans('assets.pay_with_credits') ?>
                                        <small class="text-muted" id="creditsCostLabel"></small>
                                    </label>
                                </div>
                                <?php endif; ?>
                                <?php if ($hasAuec): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="payment_choice" id="payAuec" value="auec" <?= $hasCredits ? '' : 'checked' ?>>
                                    <label class="form-check-label" for="payAuec">
                                        <?= trans('assets.pay_with_auec') ?>
                                        <small class="text-muted" id="auecCostLabel"></small>
                                    </label>
                                </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label"><?= trans('assets.request_note') ?></label>
                        <input type="text" class="form-control" name="notes" maxlength="255">
                    </div>
                </div>
            </form>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <button type="submit" form="asset-purchase-form" class="btn btn-primary d-flex align-items-center gap-2" <?= $priceNotSet ? 'disabled' : '' ?>>
                    <span class="spinner-grow spinner-grow-sm htmx-indicator" id="purchaseSubmitSpinner" role="status" aria-hidden="true"></span>
                    <?= trans('assets.purchase') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    var qtyInput = document.getElementById('purchaseQty');
    var auecUnit = <?= (int)$qualityAuec ?>;
    var creditsUnit = <?= json_encode($qualityCredits) ?>;
    var auecLabel = document.getElementById('auecCostLabel');
    var creditsLabel = document.getElementById('creditsCostLabel');

    function updateCosts() {
        var qty = parseFloat(qtyInput.value) || 0;
        if (auecLabel) auecLabel.textContent = '(' + Math.round(auecUnit * qty).toLocaleString('it-IT') + ' aUEC)';
        if (creditsLabel) creditsLabel.textContent = '(' + (creditsUnit * qty).toLocaleString('it-IT') + ' credits)';
    }
    if (qtyInput) qtyInput.addEventListener('input', updateCosts);
    updateCosts();
})();
</script>