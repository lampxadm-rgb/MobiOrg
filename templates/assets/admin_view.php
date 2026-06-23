<?php
/**
 * @var array<string, \App\Model\Asset[]> $grouped  keys: personal, storekeeper, banker, captain, merchant
 * @var bool $includeEmpty
 * @var array $pendingOperations
 */

use App\Enum\AssetStatus;
use App\Enum\SystemRole;

$sections = [
    'personal'    => ['label' => trans('assets.personal'),       'icon' => 'bi-person-fill',    'color' => 'primary'],
    SystemRole::STOREKEEPER->value => ['label' => trans('roles.storekeeper'),  'icon' => 'bi-box2-fill',      'color' => 'danger'],
    SystemRole::BANKER->value      => ['label' => trans('roles.banker'),        'icon' => 'bi-briefcase-fill', 'color' => 'info'],
    SystemRole::CAPTAIN->value     => ['label' => trans('roles.captain'),       'icon' => 'bi-star-fill',      'color' => 'warning'],
    SystemRole::MERCHANT->value    => ['label' => trans('roles.merchant'),      'icon' => 'bi-cart-fill',      'color' => 'success'],
];

$pendingOperations = $pendingOperations ?? [];
$linkBase = '/assets/admin/operation';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 mb-0"><i class="bi bi-globe-americas me-2"></i<?= trans('assets.all_assets_admin') ?></h1>
    <div class="d-flex gap-2">
        <?php if ($includeEmpty): ?>
            <a href="/assets/admin" class="btn btn-outline-secondary btn-sm"><?= trans('assets.hide_empty') ?></a>
        <?php else: ?>
            <a href="/assets/admin?include_empty=1" class="btn btn-outline-secondary btn-sm"><?= trans('assets.show_empty') ?></a>
        <?php endif; ?>
        <a href="/assets" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> <?= trans('general.back') ?></a>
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
                            <th><?= trans('assets.owner') ?></th>
                            <th><?= trans('assets.asset_label') ?></th>
                            <th><?= trans('common.type') ?></th>
                            <th><?= trans('assets.qty') ?></th>
                            <th><?= trans('assets.location') ?></th>
                            <th><?= trans('assets.status') ?></th>
                            <th><?= trans('assets.shared_label') ?></th>
                            <th class="text-end"><?= trans('common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($grouped[$key])): ?>
                        <tr><td colspan="9" class="text-center py-3 text-muted"><?= trans('assets.no_assets') ?></td></tr>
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
                                    <i class="bi bi-people-fill text-success" title="<?= trans('assets.shared_label') ?>"></i>
                                <?php else: ?>
                                    <i class="bi bi-lock-fill text-muted" title="<?= trans('assets.private_label') ?>"></i>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a href="/assets/admin/history?id=<?= $asset->id ?>" class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-eye me-1"></i><?= trans('assets.details') ?>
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
