<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Operation Detail #<?= htmlspecialchars((string)$operation->id) ?></h2>
        <button onclick="window.history.back()" class="btn btn-secondary">Back</button>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Operation Info</h5>
        </div>
        <div class="card-body">
            <ul>
                <li><strong>Type:</strong> <?= htmlspecialchars($operation->type->value ?? $operation->type) ?></li>
                <li><strong>Status:</strong> <?= htmlspecialchars($operation->status->value ?? $operation->status) ?></li>
                <li><strong>Created At:</strong> <?= date('Y-m-d H:i:s', strtotime($operation->created_at)) ?></li>
                <li><strong>Created By:</strong> <?= htmlspecialchars($operation->created_by_username ?? 'System') ?></li>
                <li><strong>Role Context:</strong> <?= htmlspecialchars($operation->role_context ?? 'Personal') ?></li>
                <li><strong>Notes:</strong> <?= nl2br(htmlspecialchars($operation->notes ?? '')) ?></li>
            </ul>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">Asset Logs</h5>
        </div>
        <div class="card-body p-0">
            <?php if (empty($logs)): ?>
                <div class="p-3 text-muted">No asset logs associated with this operation.</div>
            <?php else: ?>
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Asset ID</th>
                            <th>Action</th>
                            <th>Initiator</th>
                            <th>Target</th>
                            <th>Quantity</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td>
                                    <a href="/assets/history?id=<?= $log->asset_id ?>">#<?= $log->asset_id ?></a>
                                </td>
                                <td><span class="badge bg-info text-dark"><?= htmlspecialchars($log->action->value ?? $log->action) ?></span></td>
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
