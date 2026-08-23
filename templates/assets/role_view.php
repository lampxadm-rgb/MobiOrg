<?php
/**
 * @var App\Model\User|null $user
 * @var array $assetsData
 * @var array $pendingOperations  Rows from asset_logs (PENDING) involving this role
 * @var bool $isSquadView  Whether this is a squad view (UNIT_ROLE user viewing Captain hangar)
 * @var array|null $squadCaptainInfo  Captain user data for squad view
 */
use App\Enum\SystemRole;

$isSquadView = $isSquadView ?? false;
$squadCaptainInfo = $squadCaptainInfo ?? null;

// Determine colors based on context
$roleColorMapping = [
    SystemRole::STOREKEEPER->value => 'danger',
    SystemRole::BANKER->value => 'info',
    SystemRole::CAPTAIN->value => 'warning',
    SystemRole::MERCHANT->value => 'success',
];
$color = $roleColorMapping[strtolower($assetsData['role_context'])] ?? 'primary';
$roleCtx = $assetsData['role_context'];
$_currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/assets/' . htmlspecialchars($roleCtx);
$asset_add_url = $isSquadView ? null : '/assets/add?role_context=' . htmlspecialchars($roleCtx) . '&from=' . urlencode($_currentPath);
$pendingOperations = $pendingOperations ?? [];
?>
<div class="container-fluid p-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <a href="/assets" class="btn btn-outline-secondary me-2"><i class="bi bi-arrow-left"></i> <?= trans('general.back') ?></a>
            <h2 class="text-<?= $color ?> m-0 d-inline-block align-middle"><i class="bi bi-box-seam me-2"></i><?= htmlspecialchars($assetsData['title']) ?></h2>
        </div>
    </div>

    <?php
    $linkBase = '/assets/' . htmlspecialchars($roleCtx) . '/operation';
    require __DIR__ . '/_pending_operations.php';
    ?>

    <?php // Cross-org trading: incoming orders widget (MERCHANT only) ?>
    <?php if (strtolower($roleCtx) === SystemRole::MERCHANT->value): ?>
        <div id="trade-incoming-widget"
             hx-get="/assets/trade-incoming-widget"
             hx-trigger="load, every 60s"
             hx-swap="innerHTML">
            <div class="text-center py-3">
                <span class="spinner-grow spinner-grow-sm text-success"></span>
                <span class="text-muted ms-1"><?= trans('assets.trading.loading_incoming') ?></span>
            </div>
        </div>
    <?php endif; ?>

    <!-- Role Hangar Table -->
    <?php require __DIR__ . '/_hangar_table.php'; ?>

</div>
