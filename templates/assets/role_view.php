<?php
/**
 * @var App\Model\User|null $user
 * @var array $assetsData
 * @var array $pendingOperations  Rows from asset_logs (PENDING) involving this role
 */
use App\Enum\SystemRole;

// Determine colors based on context
$roleColorMapping = [
    'storekeeper' => 'danger',
    'banker' => 'info',
    'captain' => 'warning',
    'merchant' => 'success',
];
$color = $roleColorMapping[strtolower($assetsData['role_context'])] ?? 'primary';
$roleCtx = $assetsData['role_context'];
$asset_add_url = '/assets/add?role_context=' . htmlspecialchars($roleCtx);
$pendingOperations = $pendingOperations ?? [];
?>
<div class="container-fluid p-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <a href="/assets" class="btn btn-outline-secondary me-2"><i class="bi bi-arrow-left"></i> <?= trans('general.back') ?></a>
            <h2 class="text-<?= $color ?> m-0 d-inline-block align-middle"><i class="bi bi-box-seam me-2"></i><?= htmlspecialchars($assetsData['title']) ?></h2>
        </div>
    </div>

    <?php if (!empty($pendingOperations)): ?>
    <!-- Pending Operations -->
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
                            <th><?= trans('assets.date') ?></th>
                            <th><?= trans('operations.type') ?></th>
                            <th><?= trans('assets.initiator') ?></th>
                            <th><?= trans('assets.target') ?></th>
                            <th><?= trans('assets.quantity') ?></th>
                            <th><?= trans('assets.status') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingOperations as $pending): ?>
                        <?php
                            $opType = $pending['operation_type'] ?? $pending['request_type'] ?? '—';
                            try {
                                $opTypeLabel = \App\Enum\OperationType::from($opType)->label();
                            } catch (\ValueError $e) {
                                $opTypeLabel = htmlspecialchars($opType);
                            }
                            $opLink = '/assets/' . htmlspecialchars($roleCtx) . '/history/operation'
                                    . '?id=' . (int)$pending['operation_id']
                                    . '&asset_id=' . (int)($pending['asset_id'] ?? 0);
                        ?>
                        <tr>
                            <td class="small text-muted text-nowrap">
                                <?= $pending['created_at'] ? date('d/m/y H:i', strtotime($pending['created_at'])) : '—' ?>
                            </td>
                            <td>
                                <span class="fw-semibold"><?= $opTypeLabel ?></span><br>
                                <small class="text-muted"><?= htmlspecialchars($pending['request_type'] ?? '') ?></small>
                            </td>
                            <td>
                                <?= htmlspecialchars($pending['initiator_username'] ?? '—') ?>
                                <?php if (!empty($pending['initiator_role_context'])): ?>
                                    <br><span class="badge bg-secondary"><?= htmlspecialchars($pending['initiator_role_context']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($pending['target_username'] ?? '—') ?>
                                <?php if (!empty($pending['target_role_context'])): ?>
                                    <br><span class="badge bg-secondary"><?= htmlspecialchars($pending['target_role_context']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars((string)($pending['quantity'] ?? '—')) ?></td>
                            <td><span class="badge bg-warning text-dark"><?= htmlspecialchars($pending['status'] ?? 'PENDING') ?></span></td>
                            <td>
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

    <!-- Role Hangar Table -->
    <?php require __DIR__ . '/_hangar_table.php'; ?>

</div>
