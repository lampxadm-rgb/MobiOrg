<?php
/**
 * @var \App\Model\Asset[] $sharedAssets
 */
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0"><i class="bi bi-people-fill me-2"></i>Shared Assets</h1>
    <a href="/assets" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Back</a>
</div>

<div id="modal-container"></div>

<?php if (empty($sharedAssets)): ?>
    <div class="alert alert-secondary">No shared assets found.</div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($sharedAssets as $asset): ?>
            <div class="col-md-4 col-sm-6">
                <div class="card h-100 shadow-sm">
                    <div class="card-body">
                        <h6 class="card-title fw-bold mb-1"><?= htmlspecialchars($asset->name ?? '—') ?></h6>
                        <p class="card-text mb-1 small text-muted">Shared by: <strong><?= htmlspecialchars($asset->owner_username ?? '—') ?></strong></p>
                        <p class="card-text mb-1">
                            <small class="text-muted">Type:</small>
                            <span class="badge bg-secondary"><?= htmlspecialchars($asset->asset_type->value ?? $asset->asset_type) ?></span>
                        </p>
                        <p class="card-text mb-1">
                            <small class="text-muted">Qty:</small> <?= htmlspecialchars((string)$asset->quantity) ?>
                        </p>
                        <p class="card-text mb-1">
                            <small class="text-muted">Quality:</small> <?= htmlspecialchars((string)($asset->quality ?? '—')) ?>
                        </p>
                        <p class="card-text mb-2">
                            <small class="text-muted">Location:</small>
                            <?= htmlspecialchars($asset->location_name ?? '—') ?>
                        </p>
                        <div class="text-end">
                            <button class="btn btn-sm btn-outline-primary"
                                    hx-get="/assets/request?id=<?= $asset->id ?>"
                                    hx-target="#modal-container">
                                <i class="bi bi-send me-1"></i>Ask Transfer
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
