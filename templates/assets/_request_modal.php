<div class="modal fade" id="requestModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= $isSquadRequest ? (trans('assets.ask_transfer') ?? 'Ask Transfer') : (trans('assets.request_transfer') ?? 'Request Transfer') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?? 'Close' ?>"></button>
            </div>
            <form hx-post="/assets/request" hx-target="#modal-container" id="asset-request-form" hx-indicator="#requestSubmitSpinner">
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
                                        echo '<option value="' . htmlspecialchars($role->value) . '">' . htmlspecialchars($role->label()) . '</option>';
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

                    <div class="mb-3">
                        <label class="form-label"><?= trans('assets.request_note') ?? 'Request Note (Optional)' ?></label>
                        <input type="text" class="form-control" name="note" maxlength="255">
                    </div>
                </div>
            </form>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?? 'Cancel' ?></button>
                <button type="submit" form="asset-request-form" class="btn btn-primary d-flex align-items-center gap-2">
                    <span class="spinner-grow spinner-grow-sm htmx-indicator" id="requestSubmitSpinner" role="status" aria-hidden="true"></span>
                    <?= trans('assets.send_request') ?? 'Send Request' ?>
                </button>
            </div>
        </div>
    </div>
</div>

