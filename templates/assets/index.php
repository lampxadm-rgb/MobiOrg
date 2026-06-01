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

        <!-- Requests -->
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/requests" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-info">
                        <i class="bi bi-bell-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-info fw-bold mb-lg-2 mb-sm-1">Requests</h6>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/operations" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-secondary">
                        <i class="bi bi-clock-history" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-secondary fw-bold mb-lg-2 mb-sm-1"><?= trans('assets.operations_title') ?></h6>
                </div>
            </a>
        </div>
        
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
