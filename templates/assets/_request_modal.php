<div class="modal fade" id="requestModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Request Transfer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form hx-post="/assets/request" hx-target="body">
                <div class="modal-body">
                    <input type="hidden" name="asset_id" value="<?= htmlspecialchars((string)$asset->id) ?>">
                    
                    <div class="mb-3">
                        <label class="form-label">Asset</label>
                        <input type="text" class="form-control" value="<?= htmlspecialchars($asset->reference_item?->name ?? $asset->reference_commodity?->name ?? 'Unknown') ?>" readonly>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Quantity</label>
                        <?php $step = ($asset->asset_type === \App\Enum\AssetType::ITEM) ? '1' : '0.001'; ?>
                        <?php $min = ($asset->asset_type === \App\Enum\AssetType::ITEM) ? '1' : '0.001'; ?>
                        <input type="number" class="form-control" name="quantity" min="<?= $min ?>" step="<?= $step ?>" max="<?= htmlspecialchars((string)$asset->quantity) ?>" value="1" required>
                        <small class="text-muted">Available: <?= htmlspecialchars((string)$asset->quantity) ?></small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Request Note (Optional)</label>
                        <input type="text" class="form-control" name="note" maxlength="255">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary d-flex align-items-center gap-2">
                        <span class="htmx-indicator spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span>
                        Send Request
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
