<?php
/**
 * @var App\Model\Asset $asset
 * @var array $users
 * @var array $roles
 */
?>
<div class="modal fade" id="transferAssetModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title"><i class="bi bi-send-fill me-2"></i> Transfer Asset</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="/assets/transfer">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="asset_id" value="<?= $asset->id ?>">
                
                <div class="modal-body">
                    <p class="mb-3">
                        You are about to transfer <strong><?= htmlspecialchars($asset->name) ?></strong> 
                        (Available qty: <strong><?= $asset->quantity ?></strong>).
                    </p>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Quantity to transfer</label>
                        <?php $step = ($asset->asset_type === \App\Enum\AssetType::ITEM) ? '1' : '0.001'; ?>
                        <?php $min = ($asset->asset_type === \App\Enum\AssetType::ITEM) ? '1' : '0.001'; ?>
                        <input type="number" class="form-control" name="quantity" min="<?= $min ?>" step="<?= $step ?>" max="<?= $asset->quantity ?>" value="<?= $asset->quantity ?>" required>
                        <div class="form-text">Choose how many units to move. The stack will auto-split if needed.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Target User</label>
                        <select class="form-select" name="target_user_id" required>
                            <option value="">Select User...</option>
                            <?php foreach ($users as $u): ?>
                                <option value="<?= htmlspecialchars((string)$u['id']) ?>"><?= htmlspecialchars($u['username']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Target Role Context (Optional)</label>
                        <select class="form-select" name="target_role_context">
                            <option value="">-- Personal Hangar (No Role) --</option>
                            <?php foreach ($roles as $r): ?>
                                <?php if (!in_array($r['system_role'], ['ADMIN', 'UNIT_ROLE', ''])): ?>
                                    <option value="<?= htmlspecialchars($r['system_role']) ?>"><?= htmlspecialchars($r['discord_role_name'] ?? $r['system_role']) ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Send this to a specific division instead of their personal storage.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Sale Price (Optional)</label>
                        <div class="input-group">
                            <span class="input-group-text">aUEC</span>
                            <input type="number" class="form-control" name="sale_price" min="0" placeholder="0 = Free Transfer">
                        </div>
                        <div class="form-text">Note: This only records the sale price in semantics. Credits exchange is handled via Bank.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Notes</label>
                        <textarea class="form-control" name="notes" rows="2" placeholder="Reason for transfer..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning text-dark fw-bold"><i class="bi bi-send me-2"></i>Confirm Transfer</button>
                </div>
            </form>
        </div>
    </div>
</div>
