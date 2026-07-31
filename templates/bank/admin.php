<?php
/**
 * Admin tools sub-dashboard
 * @var array $operations
 */
?>
<div class="container-fluid p-0">
    <div class="row g-4 justify-content-center mb-4">
        <!-- Manage Funds Card -->
        <div class="col-6 col-md-4 col-lg-3">
            <button type="button" class="card h-100 text-decoration-none text-dark shadow-sm admin-card border-success" hx-get="/bank/admin/manage-funds?from=<?= urlencode($_SERVER['REQUEST_URI']) ?>" hx-target="#modal-container">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-success">
                        <i class="bi bi-cash-stack" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-success fw-bold mb-lg-2 mb-sm-1"><?= trans('bank.manage_funds') ?></h5>
                    <p class="card-text small text-muted"><?= trans('bank.manage_funds_desc') ?></p>
                </div>
            </button>
        </div>

        <!-- Bank Settings Card -->
        <div class="col-6 col-md-4 col-lg-3">
            <a href="/admin/bank" class="card h-100 text-decoration-none text-dark shadow-sm admin-card border-primary">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-gear-fill" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1">Settings</h5>
                    <p class="card-text small text-muted">Global properties</p>
                </div>
            </a>
        </div>
    </div>
    <div id="modal-container"></div>

    <!-- Global Operation History -->
    <div class="card shadow-sm border-0 border-secondary">
        <div class="card-header bg-secondary text-white">
            <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>Global Operation Log</h5>
        </div>
        <div class="card-body p-0">
            <?php
            $showRoles = true;
            $linkBase = '/bank/admin/operation';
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
