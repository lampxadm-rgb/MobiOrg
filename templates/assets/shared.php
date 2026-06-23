<?php
/**
 * @var \App\Model\Asset[] $sharedAssets
 */
$_currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/assets/shared';
$_fromParam   = urlencode($_currentPath);
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0"><i class="bi bi-people-fill me-2"></i><?= trans('assets.shared') ?></h1>
    <a href="/assets" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> <?= trans('general.back') ?></a>
</div>

<div id="modal-container"></div>

<?php if (empty($sharedAssets)): ?>
    <div class="alert alert-secondary"><?= trans('assets.no_shared_assets') ?></div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($sharedAssets as $asset): ?>
            <div class="col-md-4 col-sm-6">
                <div class="card h-100 shadow-sm">
                    <div class="card-body">
                        <h6 class="card-title fw-bold mb-1"><?= htmlspecialchars($asset->name ?? '—') ?></h6>
                        <p class="card-text mb-1 small text-muted"><?= trans('assets.shared_by') ?> <strong><?= htmlspecialchars($asset->owner_username ?? '—') ?></strong></p>
                        <p class="card-text mb-1">
                            <small class="text-muted"><?= trans('common.type') ?>:</small>
                            <span class="badge bg-secondary"><?= htmlspecialchars($asset->asset_type->value ?? $asset->asset_type) ?></span>
                        </p>
                        <p class="card-text mb-1">
                            <small class="text-muted"><?= trans('assets.qty') ?>:</small> <?= htmlspecialchars((string)$asset->quantity) ?>
                        </p>
                        <p class="card-text mb-1">
                            <small class="text-muted"><?= trans('assets.quality') ?>:</small> <?= htmlspecialchars((string)($asset->quality ?? '—')) ?>
                        </p>
                        <p class="card-text mb-2">
                            <small class="text-muted"><?= trans('assets.location') ?>:</small>
                            <?= htmlspecialchars($asset->location_name ?? '—') ?>
                        </p>
                        <div class="text-end">
                            <button class="btn btn-sm btn-outline-primary"
                                    hx-get="/assets/request?id=<?= $asset->id ?>&from=<?= $_fromParam ?>"
                                    hx-target="#modal-container">
                                <i class="bi bi-send me-1"></i><?= trans('assets.ask_transfer') ?>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
