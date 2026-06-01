<?php
/**
 * @var \App\Model\AssetRequest[] $incomingRequests
 * @var \App\Model\AssetRequest[] $outgoingRequests
 * @var \App\Model\AssetRequest[] $pendingDonations
 * @var bool $hasSystemRole
 * @var \App\Enum\SystemRole[] $userSystemRoles
 * @var \App\Model\User $user
 */

use App\Enum\RequestStatus;

$statusBadge = function (?RequestStatus $s): string {
    return match ($s) {
        RequestStatus::PENDING   => 'warning text-dark',
        RequestStatus::CLAIMED   => 'info text-dark',
        RequestStatus::AVAILABLE => 'primary',
        RequestStatus::APPROVED  => 'success',
        RequestStatus::DENIED    => 'danger',
        RequestStatus::CANCELLED => 'secondary',
        default                  => 'secondary',
    };
};

$assetName = fn ($req) => $req->asset?->reference_item?->name
    ?? $req->asset?->reference_commodity?->name
    ?? 'Unknown';

$requestTypeLabel = [
    'TRANSFER_OFFER' => ['Offer',    'bg-info text-dark'],
    'DONATION'       => ['Donation', 'bg-success'],
    'SHARED_REQUEST' => ['Request',  'bg-secondary'],
];
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0"><i class="bi bi-bell me-2"></i>Asset Requests</h1>
    <a href="/assets" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Back</a>
</div>

<!-- Tabs -->
<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item">
        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-incoming">
            Incoming <?php if ($incomingRequests): ?><span class="badge bg-danger ms-1"><?= count($incomingRequests) ?></span><?php endif; ?>
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-outgoing">
            Outgoing <?php if ($outgoingRequests): ?><span class="badge bg-secondary ms-1"><?= count($outgoingRequests) ?></span><?php endif; ?>
        </button>
    </li>
    <?php if ($hasSystemRole || user_can(\App\Enum\SystemRole::ADMIN)): ?>
    <li class="nav-item">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-donations">
            Donations Pool <?php if ($pendingDonations): ?><span class="badge bg-success ms-1"><?= count($pendingDonations) ?></span><?php endif; ?>
        </button>
    </li>
    <?php endif; ?>
</ul>

<div class="tab-content">

<!-- INCOMING -->
<div class="tab-pane fade show active" id="tab-incoming">
<div class="card shadow-sm">
    <div class="card-body p-0">
    <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
            <tr><th>#</th><th>Type</th><th>Asset</th><th>From</th><th>Qty</th><th>Status</th><th>Date</th><th class="text-end">Actions</th></tr>
        </thead>
        <tbody>
        <?php if (empty($incomingRequests)): ?>
            <tr><td colspan="8" class="text-center py-3 text-muted">No incoming requests.</td></tr>
        <?php else: ?>
            <?php foreach ($incomingRequests as $req):
                [$typeLabel, $typeCls] = $requestTypeLabel[$req->request_type] ?? ['?', 'bg-secondary'];
            ?>
            <tr>
                <td>#<?= $req->id ?></td>
                <td><span class="badge <?= $typeCls ?>"><?= $typeLabel ?></span></td>
                <td><?= htmlspecialchars($assetName($req)) ?></td>
                <td>
                    <?= htmlspecialchars($req->requester_username ?? '—') ?>
                    <?php if ($req->requester_role_context): ?>
                        <small class="text-muted">(<?= htmlspecialchars($req->requester_role_context) ?>)</small>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars((string)$req->quantity) ?></td>
                <td><span class="badge bg-<?= $statusBadge($req->status) ?>"><?= htmlspecialchars($req->status?->value ?? '—') ?></span></td>
                <td><?= $req->created_at ? date('d/m/y H:i', strtotime($req->created_at)) : '—' ?></td>
                <td class="text-end">
                <div class="d-inline-flex gap-1 flex-wrap justify-content-end">

                <?php if ($req->request_type === 'TRANSFER_OFFER' && $req->status === RequestStatus::PENDING): ?>
                    <?php if ($req->operation_id): ?>
                    <form method="post" action="/operation/manage">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                        <input type="hidden" name="operation_id" value="<?= $req->operation_id ?>">
                        <input type="hidden" name="return_url" value="/assets/requests">
                        <input type="hidden" name="current_url" value="/assets/requests">
                        <input type="hidden" name="action" value="asset_accept_transfer">
                        <button class="btn btn-sm btn-success">Accept</button>
                    </form>
                    <form method="post" action="/operation/manage">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                        <input type="hidden" name="operation_id" value="<?= $req->operation_id ?>">
                        <input type="hidden" name="return_url" value="/assets/requests">
                        <input type="hidden" name="current_url" value="/assets/requests">
                        <input type="hidden" name="action" value="asset_deny">
                        <button class="btn btn-sm btn-outline-danger">Deny</button>
                    </form>
                    <a href="/operation?id=<?= $req->operation_id ?>&return_to=/assets/requests" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a>
                    <?php else: ?>
                    <span class="text-muted small">—</span>
                    <?php endif; ?>

                <?php elseif ($req->request_type === 'TRANSFER_OFFER' && $req->status === RequestStatus::CLAIMED): ?>
                    <?php if ($req->operation_id): ?>
                    <form method="post" action="/operation/manage" class="d-inline-flex gap-1 align-items-center">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                        <input type="hidden" name="operation_id" value="<?= $req->operation_id ?>">
                        <input type="hidden" name="return_url" value="/assets/requests">
                        <input type="hidden" name="current_url" value="/assets/requests">
                        <input type="hidden" name="action" value="asset_confirm_transfer">
                        <select name="location" class="form-select form-select-sm" style="width:auto;" required>
                            <option value="">Location…</option>
                            <?php foreach ((new \App\Service\UexService())->getLocations() as $loc): ?>
                                <option value="<?= htmlspecialchars($loc['type'] . '-' . $loc['id']) ?>">[<?= htmlspecialchars($loc['group_label'] ?? ucfirst($loc['type'])) ?>] <?= htmlspecialchars($loc['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-sm btn-success">Confirm Receipt</button>
                    </form>
                    <a href="/operation?id=<?= $req->operation_id ?>&return_to=/assets/requests" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a>
                    <?php else: ?>
                    <span class="text-muted small">—</span>
                    <?php endif; ?>

                <?php elseif ($req->request_type === 'SHARED_REQUEST' && $req->status === RequestStatus::PENDING): ?>
                    <?php if ($req->operation_id): ?>
                    <form method="post" action="/operation/manage">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                        <input type="hidden" name="operation_id" value="<?= $req->operation_id ?>">
                        <input type="hidden" name="return_url" value="/assets/requests">
                        <input type="hidden" name="current_url" value="/assets/requests">
                        <input type="hidden" name="action" value="asset_confirm_availability">
                        <button class="btn btn-sm btn-primary">Confirm Available</button>
                    </form>
                    <form method="post" action="/operation/manage">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                        <input type="hidden" name="operation_id" value="<?= $req->operation_id ?>">
                        <input type="hidden" name="return_url" value="/assets/requests">
                        <input type="hidden" name="current_url" value="/assets/requests">
                        <input type="hidden" name="action" value="asset_deny">
                        <button class="btn btn-sm btn-outline-danger">Deny</button>
                    </form>
                    <a href="/operation?id=<?= $req->operation_id ?>&return_to=/assets/requests" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a>
                    <?php else: ?>
                    <span class="text-muted small">—</span>
                    <?php endif; ?>

                <?php elseif ($req->request_type === 'DONATION' && $req->status === RequestStatus::CLAIMED): ?>
                    <?php if ($req->operation_id): ?>
                    <form method="post" action="/operation/manage" class="d-inline-flex gap-1 align-items-center">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                        <input type="hidden" name="operation_id" value="<?= $req->operation_id ?>">
                        <input type="hidden" name="return_url" value="/assets/requests">
                        <input type="hidden" name="current_url" value="/assets/requests">
                        <input type="hidden" name="action" value="asset_confirm_transfer">
                        <select name="location" class="form-select form-select-sm" style="width:auto;" required>
                            <option value="">Location…</option>
                            <?php foreach ((new \App\Service\UexService())->getLocations() as $loc): ?>
                                <option value="<?= htmlspecialchars($loc['type'] . '-' . $loc['id']) ?>">[<?= htmlspecialchars($loc['group_label'] ?? ucfirst($loc['type'])) ?>] <?= htmlspecialchars($loc['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-sm btn-success">Confirm Receipt</button>
                    </form>
                    <a href="/operation?id=<?= $req->operation_id ?>&return_to=/assets/requests" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a>
                    <?php else: ?>
                    <span class="text-muted small">—</span>
                    <?php endif; ?>
                <?php endif; ?>

                </div>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
    </div>
</div>
</div><!-- /tab-incoming -->

<!-- OUTGOING -->
<div class="tab-pane fade" id="tab-outgoing">
<div class="card shadow-sm">
    <div class="card-body p-0">
    <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
            <tr><th>#</th><th>Type</th><th>Asset</th><th>Qty</th><th>Status</th><th>Date</th><th class="text-end">Actions</th></tr>
        </thead>
        <tbody>
        <?php if (empty($outgoingRequests)): ?>
            <tr><td colspan="7" class="text-center py-3 text-muted">No outgoing requests.</td></tr>
        <?php else: ?>
            <?php foreach ($outgoingRequests as $req):
                [$typeLabel, $typeCls] = $requestTypeLabel[$req->request_type] ?? ['?', 'bg-secondary'];
            ?>
            <tr>
                <td>#<?= $req->id ?></td>
                <td><span class="badge <?= $typeCls ?>"><?= $typeLabel ?></span></td>
                <td><?= htmlspecialchars($assetName($req)) ?></td>
                <td><?= htmlspecialchars((string)$req->quantity) ?></td>
                <td><span class="badge bg-<?= $statusBadge($req->status) ?>"><?= htmlspecialchars($req->status?->value ?? '—') ?></span></td>
                <td><?= $req->created_at ? date('d/m/y H:i', strtotime($req->created_at)) : '—' ?></td>
                <td class="text-end">
                    <?php if ($req->request_type === 'SHARED_REQUEST' && $req->status === RequestStatus::AVAILABLE): ?>
                        <?php if ($req->operation_id): ?>
                        <form method="post" action="/operation/manage" class="d-inline-flex gap-1 align-items-center">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                            <input type="hidden" name="operation_id" value="<?= $req->operation_id ?>">
                            <input type="hidden" name="return_url" value="/assets/requests">
                            <input type="hidden" name="current_url" value="/assets/requests">
                            <input type="hidden" name="action" value="asset_confirm_receipt_shared">
                            <select name="location" class="form-select form-select-sm" style="width:auto;" required>
                                <option value="">Location…</option>
                                <?php foreach ((new \App\Service\UexService())->getLocations() as $loc): ?>
                                    <option value="<?= htmlspecialchars($loc['type'] . '-' . $loc['id']) ?>">[<?= htmlspecialchars($loc['group_label'] ?? ucfirst($loc['type'])) ?>] <?= htmlspecialchars($loc['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn btn-sm btn-success">Confirm Receipt</button>
                        </form>
                        <a href="/operation?id=<?= $req->operation_id ?>&return_to=/assets/requests" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye"></i></a>
                        <?php else: ?>
                        <span class="text-muted small">—</span>
                        <?php endif; ?>
                    <?php elseif ($req->request_type === 'DONATION' && in_array($req->status, [RequestStatus::PENDING, RequestStatus::CLAIMED])): ?>
                        <?php if ($req->operation_id): ?>
                        <form method="post" action="/operation/manage">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                            <input type="hidden" name="operation_id" value="<?= $req->operation_id ?>">
                            <input type="hidden" name="return_url" value="/assets/requests">
                            <input type="hidden" name="current_url" value="/assets/requests">
                            <input type="hidden" name="action" value="asset_deny">
                            <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Cancel donation? Items will be returned to your hangar.')">Cancel</button>
                        </form>
                        <?php else: ?>
                        <span class="text-muted small">—</span>
                        <?php endif; ?>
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
</div><!-- /tab-outgoing -->

<!-- DONATIONS POOL -->
<?php if ($hasSystemRole || user_can(\App\Enum\SystemRole::ADMIN)): ?>
<div class="tab-pane fade" id="tab-donations">
<div class="card shadow-sm">
    <div class="card-header">
        <h5 class="mb-0"><i class="bi bi-gift me-2"></i>Unclaimed Donations</h5>
        <small class="text-muted">Items donated by Personal members — claim to add to your role hangar (you will then confirm physical receipt).</small>
    </div>
    <div class="card-body p-0">
    <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
            <tr><th>#</th><th>Asset</th><th>Donor</th><th>Qty</th><th>Notes</th><th>Date</th><th class="text-end">Claim</th></tr>
        </thead>
        <tbody>
        <?php if (empty($pendingDonations)): ?>
            <tr><td colspan="7" class="text-center py-3 text-muted">No pending donations.</td></tr>
        <?php else: ?>
            <?php foreach ($pendingDonations as $req): ?>
            <tr>
                <td>#<?= $req->id ?></td>
                <td><?= htmlspecialchars($assetName($req)) ?></td>
                <td><?= htmlspecialchars($req->requester_username ?? '—') ?></td>
                <td><?= htmlspecialchars((string)$req->quantity) ?></td>
                <td><?= htmlspecialchars($req->notes ?: '—') ?></td>
                <td><?= $req->created_at ? date('d/m/y H:i', strtotime($req->created_at)) : '—' ?></td>
                <td class="text-end">
                    <?php if (!user_can(\App\Enum\SystemRole::ADMIN)): ?>
                        <?php if ($req->operation_id): ?>
                        <form method="post" action="/operation/manage" class="d-flex flex-column gap-1 align-items-end">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                            <input type="hidden" name="operation_id" value="<?= $req->operation_id ?>">
                            <input type="hidden" name="return_url" value="/assets/requests">
                            <input type="hidden" name="current_url" value="/assets/requests">
                            <input type="hidden" name="action" value="asset_claim_donation">
                            <?php if (count($userSystemRoles) > 1): ?>
                            <select name="claimer_role" class="form-select form-select-sm" style="width:auto;" required>
                                <option value="">Claim as…</option>
                                <?php foreach ($userSystemRoles as $sysRole): ?>
                                    <option value="<?= htmlspecialchars($sysRole->value) ?>"><?= htmlspecialchars(ucfirst($sysRole->value)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php else: ?>
                            <input type="hidden" name="claimer_role" value="<?= htmlspecialchars($userSystemRoles[0]->value ?? '') ?>">
                            <?php endif; ?>
                            <button class="btn btn-sm btn-success">Claim</button>
                        </form>
                        <?php else: ?>
                        <span class="text-muted small">—</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="text-muted small">Admin view only</span>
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
</div><!-- /tab-donations -->
<?php endif; ?>

</div><!-- /tab-content -->