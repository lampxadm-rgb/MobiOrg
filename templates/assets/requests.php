<?php $title = 'Asset Requests'; include __DIR__ . '/../layout.php'; ?>

<?php ob_start(); ?>
<div class="row align-items-center mb-4">
    <div class="col">
        <h1 class="h3 mb-0">Asset Requests</h1>
    </div>
    <div class="col-auto">
        <a href="/assets" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Back to Assets
        </a>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header border-bottom-0">
        <h5 class="card-title mb-0">Incoming Requests</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-striped align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>Asset</th>
                        <th>Requester</th>
                        <th>Quantity</th>
                        <th>Note</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($incomingRequests)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-3 text-muted">No incoming requests.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($incomingRequests as $req): ?>
                            <tr>
                                <td>#<?= htmlspecialchars((string)$req->id) ?></td>
                                <td><?= htmlspecialchars($req->asset->reference_item?->name ?? $req->asset->reference_commodity?->name ?? 'Unknown') ?></td>
                                <td>
                                    <?= htmlspecialchars($req->requester_username ?? 'Unknown') ?>
                                    <?php if ($req->requester_role_context): ?>
                                        <span class="badge bg-secondary"><?= htmlspecialchars((string)$req->requester_role_context) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars((string)$req->quantity) ?></td>
                                <td><?= htmlspecialchars($req->notes ?: '-') ?></td>
                                <td>
                                    <span class="badge bg-<?= $req->status->value === 'PENDING' ? 'warning' : ($req->status->value === 'APPROVED' ? 'success' : 'danger') ?>">
                                        <?= htmlspecialchars($req->status->value) ?>
                                    </span>
                                </td>
                                <td><?= htmlspecialchars($req->created_at ? date('Y-m-d H:i', strtotime($req->created_at)) : '-') ?></td>
                                <td class="text-end">
                                    <?php if ($req->status->value === 'PENDING'): ?>
                                        <form method="post" action="/assets/resolve" class="d-inline-block">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                            <input type="hidden" name="request_id" value="<?= $req->id ?>">
                                            <input type="hidden" name="action" value="approve">
                                            <button type="submit" class="btn btn-sm btn-success">Approve</button>
                                        </form>
                                        <form method="post" action="/assets/resolve" class="d-inline-block">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                            <input type="hidden" name="request_id" value="<?= $req->id ?>">
                                            <input type="hidden" name="action" value="reject">
                                            <button type="submit" class="btn btn-sm btn-danger">Reject</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header border-bottom-0">
        <h5 class="card-title mb-0">Outgoing Requests</h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-striped align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>Asset</th>
                        <th>Quantity</th>
                        <th>Note</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($outgoingRequests)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-3 text-muted">No outgoing requests.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($outgoingRequests as $req): ?>
                            <tr>
                                <td>#<?= htmlspecialchars((string)$req->id) ?></td>
                                <td><?= htmlspecialchars($req->asset->reference_item?->name ?? $req->asset->reference_commodity?->name ?? 'Unknown') ?></td>
                                <td><?= htmlspecialchars((string)$req->quantity) ?></td>
                                <td><?= htmlspecialchars($req->notes ?: '-') ?></td>
                                <td>
                                    <span class="badge bg-<?= $req->status->value === 'PENDING' ? 'warning' : ($req->status->value === 'APPROVED' ? 'success' : 'danger') ?>">
                                        <?= htmlspecialchars($req->status->value) ?>
                                    </span>
                                </td>
                                <td><?= htmlspecialchars($req->created_at ? date('Y-m-d H:i', strtotime($req->created_at)) : '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php $content = ob_get_clean(); ?>