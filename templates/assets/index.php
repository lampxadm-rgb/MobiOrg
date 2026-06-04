<?php
/**
 * @var App\Model\User|null $user
 * @var array $assetsData
 * @var array $sharedAssets
 */
use App\Enum\SystemRole;

$asset_add_url = '/assets/add';
?>
<div class="container-fluid p-0">
    <!-- <div class="d-flex justify-content-between align-items-center mb-4">
        <?php /* ?> <h2 class="text-primary m-0"><i class="bi bi-box-seam me-2"></i><?= trans('assets.title') ?? 'Assets Management' ?></h2> <?php */ ?>
        <div>
            <a href="/assets/requests" class="btn btn-outline-info me-2">
                <i class="bi bi-bell me-1"></i> Requests
            </a>
            <?php /* ?>
            <button class="btn btn-primary" hx-get="/assets/add" hx-target="#modal-container">
                <i class="bi bi-plus-lg me-1"></i> Add Asset
            </button>
            <?php */ ?>
        </div>
    </div> -->

    <!-- Hangar Links -->
    <div class="row g-4 justify-content-center mb-4">
        <!-- Personal Hangar (Current) 
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets" class="card h-100 text-decoration-none text-dark shadow-sm admin-card border-primary">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-person-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1">Personal</h6>
                </div>
            </a>
        </div> -->

        <!-- Shared Assets (Current) -->
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/shared" class="card h-100 text-decoration-none text-dark shadow-sm admin-card border-primary">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-people-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1">Shared</h6>
                </div>
            </a>
        </div>

        <!-- Requests 
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/requests" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-info">
                        <i class="bi bi-bell-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-info fw-bold mb-lg-2 mb-sm-1">Requests</h6>
                </div>
            </a>
        </div> -->

        
        <?php if (user_can(SystemRole::ADMIN)): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/admin" class="card h-100 text-decoration-none text-dark shadow-sm admin-card border-primary">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-globe-americas" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1">All Assets</h6>
                </div>
            </a>
        </div>
        <?php endif; ?>

        <?php if (user_can(SystemRole::STOREKEEPER)): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/storekeeper" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-danger">
                        <i class="bi bi-box2-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-danger fw-bold mb-lg-2 mb-sm-1">Storekeeper</h6>
                </div>
            </a>
        </div>
        <?php endif; ?>

        <?php if (user_can(SystemRole::BANKER)): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/banker" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-info">
                        <i class="bi bi-briefcase-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-info fw-bold mb-lg-2 mb-sm-1">Banker</h6>
                </div>
            </a>
        </div>
        <?php endif; ?>

        <?php if (user_can(SystemRole::CAPTAIN)): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/captain" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-warning">
                        <i class="bi bi-star-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-warning fw-bold mb-lg-2 mb-sm-1">Captain</h6>
                </div>
            </a>
        </div>
        <?php endif; ?>

        <?php if (user_can(SystemRole::MERCHANT)): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/merchant" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-success">
                        <i class="bi bi-cart-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-success fw-bold mb-lg-2 mb-sm-1">Merchant</h6>
                </div>
            </a>
        </div>
        <?php endif; ?>
    </div>

    <!-- Personal Hangar Table -->
    <?php
    $pendingOutgoing = $pendingOutgoing ?? [];
    if (!empty($pendingOutgoing)):
    ?>
    <!-- Pending Operations -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header d-flex align-items-center gap-2">
            <h5 class="mb-0">
                <i class="bi bi-hourglass-split me-2 text-warning"></i><?= trans('assets.pending_operations') ?>
            </h5>
            <span class="badge bg-warning text-dark"><?= count($pendingOutgoing) ?></span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th><?= trans('assets.date') ?></th>
                            <th><?= trans('operations.type') ?></th>
                            <th><?= trans('assets.asset') ?></th>
                            <th><?= trans('assets.quantity') ?></th>
                            <th><?= trans('assets.status') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingOutgoing as $pending): ?>
                        <?php
                            try {
                                $opTypeLabel = \App\Enum\OperationType::from($pending['request_type'] ?? '')->label();
                            } catch (\ValueError $e) {
                                $opTypeLabel = htmlspecialchars($pending['request_type'] ?? '—');
                            }
                            $assetName = ($pending['asset'] ? ($pending['asset']->name ?? '—') : '—');
                            $opLink = '/assets/history/operation'
                                    . '?id=' . (int)$pending['operation_id']
                                    . '&asset_id=' . (int)$pending['asset_id'];
                        ?>
                        <tr>
                            <td class="small text-muted text-nowrap">
                                <?= $pending['created_at'] ? date('d/m/y H:i', strtotime($pending['created_at'])) : '—' ?>
                            </td>
                            <td><span class="fw-semibold"><?= $opTypeLabel ?></span></td>
                            <td><?= htmlspecialchars($assetName) ?></td>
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

    <?php require __DIR__ . '/_hangar_table.php'; ?>



<style>
    .admin-card {
        transition: transform 0.2s, box-shadow 0.2s;
        border-width: 5px !important;
        aspect-ratio: 1/1;
        max-width: 220px;
    }
    .admin-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 .5rem 1rem rgba(0,0,0,.15)!important;
    }
</style>
