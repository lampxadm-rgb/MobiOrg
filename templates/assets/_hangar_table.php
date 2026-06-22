<?php
/**
 * @var array $assetsData
 */
use App\Enum\SystemRole;

$_hangarRoleCtx = $assetsData['role_context'] ?? null;
$_historyBase   = $_hangarRoleCtx
    ? '/assets/' . $_hangarRoleCtx . '/history'
    : '/assets/history';
?>
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0 text-primary fw-bold"><?= htmlspecialchars($assetsData['title']) ?></h5>
        <div>
            <?php
                $isIncludeEmpty = $assetsData['include_empty'] ?? false;
                $toggleUrl = '?include_empty=' . ($isIncludeEmpty ? '0' : '1');
            ?>
            <a href="<?= $toggleUrl ?>" class="btn <?= $isIncludeEmpty ? 'btn-info' : 'btn-outline-info' ?> me-2">
                <i class="bi bi-eye<?= $isIncludeEmpty ? '' : '-slash' ?> me-1"></i> Empty Assets
            </a>
            <?php if (isset($asset_add_url)): ?>
                <button class="btn btn-primary" hx-get="<?= $asset_add_url ?>" hx-target="#modal-container">
                    <i class="bi bi-plus-lg me-1"></i> Add Asset
                </button>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body p-0">
        <?php if (empty($assetsData['assets'])): ?>
            <p class="text-muted mb-0">No assets found in this hangar.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Type</th>
                            <th>Quantity</th>
                            <th>Quality</th>
                            <th>Location</th>
                            <?php if (empty($isSquadView)): ?>
                            <th class="text-end">Actions</th>
                            <?php elseif (!empty($isSquadView)): ?>
                            <th class="text-end"><?= trans('assets.ask_transfer') ?? 'Ask Transfer' ?></th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($assetsData['assets'] as $asset): ?>
                            <tr class="<?= ($asset->status ?? '') === \App\Enum\AssetStatus::EMPTY->value ? 'table-secondary opacity-75' : '' ?>">
                                <td class="fw-bold">
                                    <?= htmlspecialchars($asset->name) ?>
                                    <?php if (($asset->status ?? '') === \App\Enum\AssetStatus::EMPTY->value): ?>
                                        <span class="badge bg-secondary ms-1">Empty</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge bg-primary text-white"><?= htmlspecialchars($asset->asset_type->value ?? $asset->asset_type) ?></span></td>
                                <td><?= htmlspecialchars((string)$asset->quantity) ?></td>
                                <td><?= htmlspecialchars($asset->quality ?? 'Unknown') ?></td>
                                <td>
                                    <?= htmlspecialchars($asset->location_name ?? 'Unknown') ?>
                                </td>
                                <?php if (empty($isSquadView)): ?>
                                <td class="text-end">
                                    <a href="<?= $_historyBase ?>?id=<?= $asset->id ?>" class="btn btn-sm btn-outline-info text-dark" title="Dettagli / Gestisci">
                                        <i class="bi bi-gear-fill me-1"></i> Dettagli
                                    </a>
                                    <?php if ($_hangarRoleCtx === SystemRole::BANKER->value): ?>
                                    <button class="btn btn-sm btn-outline-warning ms-1" hx-get="/assets/price?id=<?= $asset->id ?>" hx-target="#modal-container" title="<?= trans('assets.configure_price') ?>">
                                        <i class="bi bi-tag-fill me-1"></i> <?= trans('assets.configure_price') ?>
                                    </button>
                                    <?php endif; ?>
                                </td>
                                <?php elseif (!empty($isSquadView) && ($asset->status ?? '') !== 'EMPTY'): ?>
                                <td class="text-end">
                                    <button class="btn btn-sm btn-outline-primary" hx-get="/assets/request?id=<?= $asset->id ?>&squad=1" hx-target="#modal-container">
                                        <i class="bi bi-send me-1"></i> <?= trans('assets.ask_transfer') ?? 'Ask Transfer' ?>
                                    </button>
                                </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<div id="modal-container"></div>
