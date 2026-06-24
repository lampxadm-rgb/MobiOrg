<div class="modal fade" id="requestModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= $isSquadRequest ? (trans('assets.ask_transfer') ?? 'Ask Transfer') : (trans('assets.request_transfer') ?? 'Request Transfer') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?? 'Close' ?>"></button>
            </div>
            <form hx-post="/assets/request" hx-target="#modal-container">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                    <input type="hidden" name="asset_id" value="<?= htmlspecialchars((string)$asset->id) ?>">
                    <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath ?? '') ?>">
                    <?php if (!empty($isSquadRequest)): ?>
                    <input type="hidden" name="squad" value="1">
                    <?php endif; ?>
                    
                    <?php if (empty($isSquadRequest)): ?>
                    <div class="mb-3">
                        <label class="form-label"><?= trans('assets.request_as') ?? 'Request As' ?></label>
                        <select name="role_context" class="form-select">
                            <option value=""><?= trans('assets.personal') ?? 'Personal' ?></option>
                            <?php
                            $currentUser = (new \App\Service\AuthService())->getCurrentUser();
                            if ($currentUser) {
                                foreach (\App\Enum\SystemRole::cases() as $role) {
                                    if (user_can($role) && in_array($role, [\App\Enum\SystemRole::BANKER, \App\Enum\SystemRole::STOREKEEPER, \App\Enum\SystemRole::CAPTAIN, \App\Enum\SystemRole::MERCHANT])) {
                                        echo '<option value="' . htmlspecialchars($role->value) . '">' . htmlspecialchars($role->value) . '</option>';
                                    }
                                }
                            }
                            ?>
                        </select>
                    </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label"><?= trans('assets.asset') ?? 'Asset' ?></label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($asset->reference_item?->name ?? $asset->reference_commodity?->name ?? 'Unknown') ?>" readonly>
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><?= trans('assets.quantity') ?? 'Quantity' ?></label>
                        <?php $step = ($asset->asset_type === \App\Enum\AssetType::ITEM) ? '1' : '0.001'; ?>
                        <?php $min = ($asset->asset_type === \App\Enum\AssetType::ITEM) ? '1' : '0.001'; ?>
                        <input type="number" class="form-control" name="quantity" id="requestQty" min="<?= $min ?>" step="<?= $step ?>" max="<?= htmlspecialchars((string)$asset->quantity) ?>" value="1" required>
                        <small class="text-muted"><?= trans('assets.available') ?? 'Available' ?>: <?= htmlspecialchars((string)$asset->quantity) ?></small>
                    </div>

                    <?php if (isset($creditCost) && $creditCost > 0): ?>
                    <?php
                        $qualityMultiplier = $this->assetService->calculateQualityMultiplier($asset->quality);
                        $hasQualityBonus = $qualityMultiplier > 1.0;
                    ?>
                    <div class="mb-3">
                        <label class="form-label"><?= trans('assets.estimated_cost') ?? 'Estimated Cost' ?></label>
                        <div class="form-control bg-transparent">
                            <span id="requestCostLabel"><?= htmlspecialchars(number_format($creditCost, 2)) ?> <?= trans('assets.credits') ?? 'credits' ?></span>
                            <?php if ($hasQualityBonus): ?>
                            <span class="badge bg-primary ms-1"><?= trans('assets.quality_bonus', ['multiplier' => number_format($qualityMultiplier, 2)]) ?>x</span>
                            <?php endif; ?>
                        </div>
                        <small class="text-muted"><?= trans('assets.quality_label') ?? 'Quality' ?>: <?= htmlspecialchars((string)$asset->quality) ?></small>
                    </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label"><?= trans('assets.request_note') ?? 'Request Note (Optional)' ?></label>
                        <input type="text" class="form-control" name="note" maxlength="255">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?? 'Cancel' ?></button>
                    <button type="submit" class="btn btn-primary d-flex align-items-center gap-2">
                        <span class="spinner-grow spinner-grow-sm htmx-indicator" role="status" aria-hidden="true"></span>
                        <?= trans('assets.send_request') ?? 'Send Request' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (isset($creditCost) && $creditCost > 0): ?>
<script>
(function() {
    var qtyInput = document.getElementById('requestQty');
    var costLabel = document.getElementById('requestCostLabel');
    var unitCost = <?= json_encode($creditCost) ?>;
    var creditsLabel = '<?= trans('assets.credits') ?? 'credits' ?>';
    if (qtyInput && costLabel) {
        qtyInput.addEventListener('input', function() {
            var qty = parseFloat(qtyInput.value) || 0;
            costLabel.textContent = (unitCost * qty).toLocaleString('it-IT', {minimumFractionDigits: 2}) + ' ' + creditsLabel;
        });
    }
})();
</script>
<?php endif; ?>
