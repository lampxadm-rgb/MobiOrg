<?php
/**
 * @var array $pendingOperations  Rows from asset_logs (PENDING/CLAIMED) with asset details
 * @var string $linkBase          URL base for operation detail links (e.g. '/assets/operation' or '/assets/banker/operation')
 */
use App\Enum\OperationType;
use App\Enum\AssetType;

$pendingOperations = $pendingOperations ?? [];
$linkBase = $linkBase ?? '/assets/operation';
?>
<?php if (!empty($pendingOperations)): ?>
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header d-flex align-items-center gap-2">
        <h5 class="mb-0">
            <i class="bi bi-hourglass-split me-2 text-warning"></i><?= trans('assets.pending_operations') ?>
        </h5>
        <span class="badge bg-warning text-dark"><?= count($pendingOperations) ?></span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th><?= trans('assets.name') ?></th>
                        <th><?= trans('common.type') ?></th>
                        <th><?= trans('assets.quantity') ?></th>
                        <th><?= trans('assets.quality') ?></th>
                        <th><?= trans('assets.location') ?></th>
                        <th><?= trans('assets.manager') ?></th>
                        <th><?= trans('assets.status') ?></th>
                        <th class="text-end"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingOperations as $pending): ?>
                    <?php
                        $opType = $pending['operation_type'] ?? $pending['request_type'] ?? '—';
                        try {
                            $opTypeLabel = OperationType::from($opType)->label();
                        } catch (\ValueError $e) {
                            $opTypeLabel = htmlspecialchars($opType);
                        }
                        $opLink = $linkBase . '?id=' . (int)$pending['operation_id'];
                        $statusValue = $pending['status'] ?? \App\Enum\AssetStatus::PENDING->value;
                        $statusClass = $statusValue === \App\Enum\AssetStatus::CLAIMED->value ? 'bg-info text-dark' : 'bg-warning text-dark';
                        $assetName = $pending['asset_name'] ?? '—';
                        $assetType = $pending['asset_type'] ?? null;
                        $rawQty = (float)($pending['quantity'] ?? 0);
                        $displayQty = ($assetType === 'ITEM') ? (string)(int)$rawQty : (rtrim(rtrim(number_format($rawQty, 3, '.', ''), '0'), '.'));
                        $managerRole = $pending['manager_role'] ?? null;
                        $managerLabel = strtoupper($managerRole ?? 'Personal');
                        if ($managerLabel === strtoupper(\App\Enum\SystemRole::UNIT_ROLE->value)) $managerLabel = 'PERSONAL';
                        $managerUsername = $pending['manager_username'] ?? null;
                    ?>
                    <tr>
                        <td class="fw-bold">
                            <?= htmlspecialchars($assetName) ?>
                            <br><small class="text-muted"><?= htmlspecialchars($pending['request_type'] ?? '') ?></small>
                        </td>
                        <td><span class="badge bg-primary text-white"><?= htmlspecialchars($opTypeLabel) ?></span></td>
                        <td><?= htmlspecialchars($displayQty) ?></td>
                        <td><?= htmlspecialchars((string)($pending['quality'] ?? '—')) ?></td>
                        <td>
                            <?= htmlspecialchars($pending['location_name'] ?? '—') ?>
                        </td>
                        <td>
                            <span class="badge bg-secondary"><?= htmlspecialchars($managerLabel) ?><?php if ($managerUsername): ?> · <?= htmlspecialchars($managerUsername) ?><?php endif; ?></span>
                        </td>
                        <td><span class="badge <?= $statusClass ?>"><?= htmlspecialchars($statusValue) ?></span></td>
                        <td class="text-end">
                            <a href="<?= $opLink ?>" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-eye me-1"></i><?= trans('general.view') ?>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>