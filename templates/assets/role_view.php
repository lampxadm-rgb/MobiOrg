<?php
/**
 * @var App\Model\User|null $user
 * @var array $assetsData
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
$asset_add_url = '/assets/add?role_context=' . htmlspecialchars($assetsData['role_context']);
?>
<div class="container-fluid p-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <a href="/assets" class="btn btn-outline-secondary me-2"><i class="bi bi-arrow-left"></i> Back</a>
            <h2 class="text-<?= $color ?> m-0 d-inline-block align-middle"><i class="bi bi-box-seam me-2"></i><?= htmlspecialchars($assetsData['title']) ?></h2>
        </div>
        <div>
            <!-- <a href="/assets/requests" class="btn btn-outline-info me-2">
                <i class="bi bi-bell me-1"></i> Requests
            </a> -->
            <a href="/assets/<?= htmlspecialchars($assetsData['role_context']) ?>/operations" class="btn btn-outline-secondary me-2">
                <i class="bi bi-clock-history me-1"></i> <?= trans('assets.operations_title') ?>
            </a>
            <?php /* ?>
            <button class="btn btn-primary" hx-get="/assets/add?role_context=<?= htmlspecialchars($assetsData['role_context']) ?>" hx-target="#modal-container">
                <i class="bi bi-plus-lg me-1"></i> Add Asset
            </button>
            <?php */ ?>
        </div>
    </div>

    <?php /* ?>
    <!-- Hangar Links -->
    <div class="row g-4 justify-content-center mb-4">
        <!-- Personal Hangar -->
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-person-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1">Personal</h6>
                </div>
            </a>
        </div>

        <?php if (user_can(SystemRole::STOREKEEPER)): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/storekeeper" class="card h-100 text-decoration-none text-dark shadow-sm admin-card <?= strtolower($assetsData['role_context']) === 'storekeeper' ? 'border-danger' : '' ?>">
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
            <a href="/assets/banker" class="card h-100 text-decoration-none text-dark shadow-sm admin-card <?= strtolower($assetsData['role_context']) === 'banker' ? 'border-info' : '' ?>">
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
            <a href="/assets/captain" class="card h-100 text-decoration-none text-dark shadow-sm admin-card <?= strtolower($assetsData['role_context']) === 'captain' ? 'border-warning' : '' ?>">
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
            <a href="/assets/merchant" class="card h-100 text-decoration-none text-dark shadow-sm admin-card <?= strtolower($assetsData['role_context']) === 'merchant' ? 'border-success' : '' ?>">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-success">
                        <i class="bi bi-cart-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-success fw-bold mb-lg-2 mb-sm-1">Merchant</h6>
                </div>
            </a>
        </div>
        <?php endif; ?>
    </div> <?php */ ?>

    <!-- Role Hangar Table -->
    <?php require __DIR__ . '/_hangar_table.php'; ?>

</div>

<!-- <div id="modal-container"></div> -->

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
