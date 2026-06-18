<?php
/**
 * @var array<string, \App\Model\Asset[]> $grouped  keys: personal, storekeeper, banker, captain, merchant
 * @var bool $includeEmpty
 * @var array $pendingOperations
 */

use App\Enum\AssetStatus;
use App\Enum\SystemRole;

$sections = [
    'personal'    => ['label' => 'Personal',     'icon' => 'bi-person-fill',    'color' => 'primary'],
    SystemRole::STOREKEEPER->value => ['label' => 'Storekeeper',  'icon' => 'bi-box2-fill',      'color' => 'danger'],
    SystemRole::BANKER->value      => ['label' => 'Banker',        'icon' => 'bi-briefcase-fill', 'color' => 'info'],
    SystemRole::CAPTAIN->value     => ['label' => 'Captain',       'icon' => 'bi-star-fill',      'color' => 'warning'],
    SystemRole::MERCHANT->value    => ['label' => 'Merchant',      'icon' => 'bi-cart-fill',      'color' => 'success'],
];

$pendingOperations = $pendingOperations ?? [];
$linkBase = '/assets/admin/operation';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0"><i class="bi bi-globe-americas me-2"></i>All Assets — Admin View</h1>
    <div class="d-flex gap-2">
        <?php if ($includeEmpty): ?>
            <a href="/assets/admin" class="btn btn-outline-secondary btn-sm">Hide Empty</a>
        <?php else: ?>
            <a href="/assets/admin?include_empty=1" class="btn btn-outline-secondary btn-sm">Show Empty</a>
        <?php endif; ?>
        <a href="/assets" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Back</a>
    </div>
</div>

    <?php require __DIR__ . '/_pending_operations.php'; ?>

<!-- Tab nav -->
<ul class="nav nav-tabs mb-3" role="tablist">
    <?php $first = true; foreach ($sections as $key => $sec): ?>
    <li class="nav-item">
        <button class="nav-link <?= $first ? 'active' : '' ?>"
                data-bs-toggle="tab" data-bs-target="#tab-<?= $key ?>">
            <i class="bi <?= $sec['icon'] ?> me-1 text-<?= $sec['color'] ?>"></i>
            <?= $sec['label'] ?>
            <?php if (!empty($grouped[$key])): ?>
                <span class="badge bg-secondary ms-1"><?= count($grouped[$key]) ?></span>
            <?php endif; ?>
        </button>
    </li>
    <?php $first = false; endforeach; ?>
</ul>

<div class="tab-content">
<?php $first = true; foreach ($sections as $key => $sec): ?>
<div class="tab-pane fade <?= $first ? 'show active' : '' ?>" id="tab-<?= $key ?>">
    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Owner</th>
                            <th>Asset</th>
                            <th>Type</th>
                            <th>Qty</th>
                            <th>Location</th>
                            <th>Status</th>
                            <th>Shared</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($grouped[$key])): ?>
                        <tr><td colspan="9" class="text-center py-3 text-muted">No assets.</td></tr>
                    <?php else: ?>
                        <?php foreach ($grouped[$key] as $asset): ?>
                        <tr>
                            <td class="text-muted"><?= $asset->id ?></td>
                            <td><?= htmlspecialchars($asset->owner_username ?? '—') ?></td>
                            <td class="fw-semibold"><?= htmlspecialchars($asset->name ?? '—') ?></td>
                            <td><span class="badge bg-secondary"><?= htmlspecialchars($asset->asset_type->value ?? '—') ?></span></td>
                            <td><?= htmlspecialchars((string)$asset->quantity) ?></td>
                            <td class="text-muted"><?= htmlspecialchars($asset->location_name ?? '—') ?></td>
                            <td>
                                <?php
                                $statusVal = is_object($asset->status) ? $asset->status->value : (string)$asset->status;
                                $statusColor = match($statusVal) {
                                    AssetStatus::STOCKED->value => 'success',
                                    AssetStatus::EMPTY->value   => 'warning text-dark',
                                    AssetStatus::REMOVED->value => 'danger',
                                    default   => 'secondary',
                                };
                                ?>
                                <span class="badge bg-<?= $statusColor ?>"><?= htmlspecialchars($statusVal) ?></span>
                            </td>
                            <td>
                                <?php if ($asset->is_shared): ?>
                                    <i class="bi bi-people-fill text-success" title="Shared"></i>
                                <?php else: ?>
                                    <i class="bi bi-lock-fill text-muted" title="Private"></i>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a href="/assets/admin/history?id=<?= $asset->id ?>" class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-eye me-1"></i>Details
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php $first = false; endforeach; ?>
</div>
