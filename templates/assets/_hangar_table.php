<?php
/**
 * @var array $assetsData
 */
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
    <div class="card-body">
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
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($assetsData['assets'] as $asset): ?>
                            <tr class="<?= ($asset->status ?? '') === 'EMPTY' ? 'table-secondary opacity-75' : '' ?>">
                                <td class="fw-bold">
                                    <?= htmlspecialchars($asset->name) ?>
                                    <?php if (($asset->status ?? '') === 'EMPTY'): ?>
                                        <span class="badge bg-secondary ms-1">Empty</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge bg-primary text-white"><?= htmlspecialchars($asset->asset_type->value ?? $asset->asset_type) ?></span></td>
                                <td><?= htmlspecialchars((string)$asset->quantity) ?></td>
                                <td><?= htmlspecialchars($asset->quality ?? 'Unknown') ?></td>
                                <td>
                                    <?= htmlspecialchars($asset->location_name ?? 'Unknown') ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($assetsData['role_context'] === null): ?>
                                        <div class="d-inline-flex gap-2 align-items-center">
                                            <div id="share-toggle-<?= $asset->id ?>">
                                                <?php if ($asset->is_shared): ?>
                                                    <span class="badge bg-success" style="cursor:pointer;" hx-post="/assets/share" hx-vals='{"asset_id": <?= $asset->id ?>, "is_shared": 0}' hx-target="#share-toggle-<?= $asset->id ?>"><i class="bi bi-people-fill me-1"></i> Shared</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary" style="cursor:pointer;" hx-post="/assets/share" hx-vals='{"asset_id": <?= $asset->id ?>, "is_shared": 1}' hx-target="#share-toggle-<?= $asset->id ?>"><i class="bi bi-lock-fill me-1"></i> Private</span>
                                                <?php endif; ?>
                                            </div>
                                    <?php endif; ?>
                                    
                                    <button class="btn btn-sm btn-outline-warning text-dark mx-1" hx-get="/assets/transfer?id=<?= $asset->id ?>" hx-target="#modal-container" title="Transfer">
                                        <i class="bi bi-send"></i>
                                    </button>
                                    <a href="/assets/history?id=<?= $asset->id ?>" class="btn btn-sm btn-outline-info text-dark mx-1" title="History">
                                        <i class="bi bi-clock-history"></i>
                                    </a>
                                    
                                    <?php if ($assetsData['role_context'] === null): ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<div id="modal-container"></div>
