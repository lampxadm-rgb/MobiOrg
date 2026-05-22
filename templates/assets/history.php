<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>History for <?= htmlspecialchars($asset->name) ?></h2>
        <a href="/assets" class="btn btn-secondary">Back to Assets</a>
    </div>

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
                                        <a href="/assets/operation?id=<?= $log->operation_id ?>">#<?= $log->operation_id ?></a>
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
