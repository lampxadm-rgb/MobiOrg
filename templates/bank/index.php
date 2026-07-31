<?php
/**
 * @var App\Model\User|null $user
 * @var array $operations
 */
use App\Enum\SystemRole;
?>
<div class="container-fluid p-0">
    <div class="row g-4 justify-content-center mb-4">
        <!-- Donation Card -->
        <div class="col-6 col-md-4 col-lg-3">
            <button type="button" class="card h-100 text-decoration-none text-dark shadow-sm admin-card" hx-get="/bank/donate?from=<?= urlencode($_SERVER['REQUEST_URI']) ?>" hx-target="#modal-container">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-plus-circle" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('bank.donation_card') ?></h5>
                    <p class="card-text small text-muted"><?= trans('bank.donation_card_desc', ['name' => config("app.name")]) ?></p>
                </div>
            </button>
        </div>

        <!-- Events Card -->
        <div class="col-6 col-md-4 col-lg-3">
            <button type="button" class="card h-100 text-decoration-none text-dark shadow-sm admin-card" hx-get="/bank/events?from=<?= urlencode($_SERVER['REQUEST_URI']) ?>" hx-target="#modal-container">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-calendar-event" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('bank.events_card') ?></h5>
                    <p class="card-text small text-muted"><?= trans('bank.events_card_desc') ?></p>
                </div>
            </button>
        </div>

        <?php if (user_can(SystemRole::ADMIN)): ?>
        <!-- Admin Tools Card -->
        <div class="col-6 col-md-4 col-lg-3">
            <a href="/bank/admin" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-shield-lock-fill" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('bank.admin_tools') ?></h5>
                    <p class="card-text small text-muted"><?= trans('bank.admin_tools_desc') ?></p>
                </div>
            </a>
        </div>
        <?php endif; ?>

        <?php if (user_can(SystemRole::BANKER)): ?>
        <!-- Banker Tools Card -->
        <div class="col-6 col-md-4 col-lg-3">
            <a href="/bank/banker" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-briefcase-fill" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('bank.banker_tools') ?></h5>
                    <p class="card-text small text-muted"><?= trans('bank.banker_tools_desc') ?></p>
                </div>
            </a>
        </div>
        <?php endif; ?>

        <?php if (user_can(SystemRole::CAPTAIN)): ?>
        <!-- Captain Tools Card -->
        <div class="col-6 col-md-4 col-lg-3">
            <a href="/bank/captain" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-star-fill" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('bank.captain_tools') ?></h5>
                    <p class="card-text small text-muted"><?= trans('bank.captain_tools_desc') ?></p>
                </div>
            </a>
        </div>
        <?php endif; ?>

        <?php if (user_can(SystemRole::MERCHANT)): ?>
        <!-- Merchant Tools Card -->
        <div class="col-6 col-md-4 col-lg-3">
            <a href="/bank/merchant" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-cart-fill" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('bank.merchant_tools') ?></h5>
                    <p class="card-text small text-muted"><?= trans('bank.merchant_tools_desc') ?></p>
                </div>
            </a>
        </div>
        <?php endif; ?>
    </div>
    <div id="modal-container"></div>

    <!-- Personal Transaction History -->
    <div class="card shadow-sm border-0 border-secondary">
        <div class="card-header bg-secondary text-white">
            <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i><?= trans('bank.personal_history') ?></h5>
        </div>
        <div class="card-body p-0">
            <?php
            $showRoles = false;
            $linkBase = '/bank/operation';
            include __DIR__ . '/partials/operation_table.php';
            ?>
        </div>
    </div>
</div>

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
