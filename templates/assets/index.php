<?php
/**
 * @var App\Model\User|null $user
 * @var array $assetsData
 * @var array $sharedAssets
 */
use App\Enum\SystemRole;

$_currentPath   = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/assets';
$asset_add_url  = '/assets/add?from=' . urlencode($_currentPath);
?>
<div class="container-fluid p-0">
    <!-- Assets Header -->
    <!-- Hangar Links -->
    <div class="row g-4 justify-content-center mb-4">

        <!-- Shared Assets (Current) -->
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/shared" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-people-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('assets.shared') ?></h6>
                </div>
            </a>
        </div>

        <!-- Org Warehouse (All authenticated users) -->
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/org" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-shop" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('assets.org_warehouse') ?></h6>
                </div>
            </a>
        </div>

        <?php
        // Trading card — visible to UNIT_ROLE+ users (any role beyond ACCESS)
        $roleServiceNav = new \App\Service\RoleService();
        $showTradingCard = $roleServiceNav->hasUnitRole($user) || $roleServiceNav->hasAdministrationRole($user);
        ?>
        <?php if ($showTradingCard): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/trading" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-arrow-left-right" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('assets.trading.title') ?></h6>
                </div>
            </a>
        </div>
        <?php endif; ?>

        <?php if (user_can(SystemRole::ADMIN)): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/admin" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-globe-americas" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('assets.all_assets') ?></h6>
                </div>
            </a>
        </div>
        <?php endif; ?>

        <?php if (user_can(SystemRole::STOREKEEPER)): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/storekeeper" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-box2-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('roles.storekeeper') ?></h6>
                </div>
            </a>
        </div>
        <?php endif; ?>

        <?php if (user_can(SystemRole::BANKER)): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/banker" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-briefcase-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('roles.banker') ?></h6>
                </div>
            </a>
        </div>
        <?php endif; ?>

        <?php if (user_can(SystemRole::CAPTAIN)): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/captain" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-star-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('roles.captain') ?></h6>
                </div>
            </a>
        </div>
        <?php elseif (user_can(SystemRole::UNIT_ROLE)): ?>
        <?php
            $roleService = new \App\Service\RoleService();
            $squadCaptain = $roleService->getCaptainForUserUnitRole($user->id);
        ?>
        <?php if ($squadCaptain): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/captain" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-shield-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('assets.squad_hangar') ?></h6>
                </div>
            </a>
        </div>
        <?php endif; ?>
        <?php endif; ?>

        <?php if (user_can(SystemRole::MERCHANT)): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <a href="/assets/merchant" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-cart-fill" style="font-size: 2.5rem;"></i>
                    </div>
                    <h6 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('roles.merchant') ?></h6>
                </div>
            </a>
        </div>
        <?php endif; ?>
    </div>

    <!-- Pending Operations -->
    <?php
    $pendingOperations = $pendingOperations ?? [];
    $linkBase = '/assets/operation';
    require __DIR__ . '/_pending_operations.php';
    ?>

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
