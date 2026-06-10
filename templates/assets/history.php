<?php
/** @var string|null $roleContext */
$roleContext  = $roleContext ?? null;
$backUrl      = $roleContext ? '/assets/' . htmlspecialchars($roleContext) : '/assets';
$opBasePath   = $roleContext
    ? '/assets/' . htmlspecialchars($roleContext) . '/operation'
    : '/assets/operation';
?>
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Asset Details: <?= htmlspecialchars($asset->name) ?></h2>
        <a href="<?= $backUrl ?>" class="btn btn-secondary"><?= trans('general.back') ?></a>
    </div>

    <!-- Action Bar -->
    <?php if ($canModify || $canTransfer || $canShare || $canDonate): ?>
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body py-2 d-flex gap-2 flex-wrap align-items-center">
            <strong class="me-2">Actions:</strong>
            <?php if ($canShare && $roleContext !== 'admin'): ?>
                <div id="share-toggle-<?= $asset->id ?>">
                    <?php if ($asset->is_shared): ?>
                        <button class="btn btn-sm btn-success" hx-post="/assets/share" hx-vals='{"asset_id": <?= $asset->id ?>, "is_shared": 0}' hx-target="#share-toggle-<?= $asset->id ?>"><i class="bi bi-people-fill me-1"></i> Shared (Make Private)</button>
                    <?php else: ?>
                        <button class="btn btn-sm btn-secondary" hx-post="/assets/share" hx-vals='{"asset_id": <?= $asset->id ?>, "is_shared": 1}' hx-target="#share-toggle-<?= $asset->id ?>"><i class="bi bi-lock-fill me-1"></i> Private (Make Shared)</button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($canDonate && $roleContext !== 'admin'): ?>
                <button class="btn btn-sm btn-outline-success" hx-get="/assets/donate?id=<?= $asset->id ?>" hx-target="#modal-container" title="Donate to Org">
                    <i class="bi bi-gift me-1"></i> Donate
                </button>
            <?php endif; ?>
            <?php if ($canTransfer): ?>
            <button class="btn btn-sm btn-warning text-dark" hx-get="/assets/transfer?id=<?= $asset->id ?>" hx-target="#modal-container" title="Transfer">
                <i class="bi bi-send me-1"></i> Transfer
            </button>
            <?php endif; ?>
            <?php if ($canModify): ?>
            <button class="btn btn-sm btn-primary" hx-get="/assets/edit?id=<?= $asset->id ?>" hx-target="#modal-container" title="Edit">
                <i class="bi bi-pencil me-1"></i> Edit
            </button>
            <?php endif; ?>
            <?php if ($canDelete ?? false): ?>
            <button class="btn btn-sm btn-danger ms-auto" hx-get="/assets/delete?id=<?= $asset->id ?>" hx-target="#modal-container" title="Delete">
                <i class="bi bi-trash me-1"></i> Delete
            </button>
            <?php endif; ?>
        </div>
    </div>
    <div id="modal-container"></div>
    <?php endif; ?>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Asset Details</h5>
        </div>
        <div class="card-body">
            <ul>
                <li><strong>Type:</strong> <?= htmlspecialchars($asset->asset_type->value ?? $asset->asset_type) ?></li>
                <li><strong>Current Quantity:</strong> <?= htmlspecialchars((string)$asset->quantity) ?></li>
                <li><strong>Status:</strong> <?= htmlspecialchars($asset->status) ?></li>
                <li><strong>Owner:</strong> <?= htmlspecialchars($asset->owner_username ?? $asset->owner_id) ?> (<?= htmlspecialchars($asset->role_context ?? 'Personal') ?>)</li>
                <li><strong>Quality:</strong> <?= htmlspecialchars($asset->quality ?? 'Unknown') ?></li>
                <li><strong>Location:</strong> <?= htmlspecialchars($asset->location_name ?? '—') ?></li>
            </ul>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Logs</h5>
        </div>
        <div class="card-body p-0">
            <?php if (empty($logs)): ?>
                <div class="p-3 text-muted">No history logs available for this asset.</div>
            <?php else: ?>
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Action</th>
                            <th>Operation</th>
                            <th>Initiator</th>
                            <th>Target</th>
                            <th>Quantity</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?= date('Y-m-d H:i:s', strtotime($log->created_at)) ?></td>
                                <td><span class="badge bg-info text-dark"><?= htmlspecialchars($log->action->value ?? $log->action) ?></span></td>
                                <td>
                                    <?php if ($log->operation_id): ?>
                                        <a href="<?= $opBasePath ?>?id=<?= $log->operation_id ?>">#<?= $log->operation_id ?></a>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= htmlspecialchars($log->initiator_username ?? 'System') ?>
                                    <?php if ($log->initiator_role_context): ?>
                                        <small class="text-muted">(<?= htmlspecialchars($log->initiator_role_context) ?>)</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= htmlspecialchars($log->target_username ?? '-') ?>
                                    <?php if ($log->target_role_context): ?>
                                        <small class="text-muted">(<?= htmlspecialchars($log->target_role_context) ?>)</small>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars((string)$log->quantity) ?></td>
                                <td><?= htmlspecialchars($log->notes ?? '') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>
