<?php
/**
 * @var array $roleFunds
 * @var array $detailedFunds
 * @var array $operations
 */
use App\Enum\SystemRole;
?>
<div class="container-fluid p-0">
    <div class="row g-4 justify-content-center mb-4">
        <!-- Sell Card Placeholder -->
        <div class="col-6 col-md-4 col-lg-3">
            <a href="#" class="card h-100 text-decoration-none text-dark shadow-sm admin-card border-success" onclick="alert('Module in construction'); return false;">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-success">
                        <i class="bi bi-cart-plus" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-success fw-bold mb-lg-2 mb-sm-1">Sell</h5>
                    <p class="card-text small text-muted">Coming soon</p>
                </div>
            </a>
        </div>

        <!-- Buy Card Placeholder -->
        <div class="col-6 col-md-4 col-lg-3">
            <a href="#" class="card h-100 text-decoration-none text-dark shadow-sm admin-card border-danger" onclick="alert('Module in construction'); return false;">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-danger">
                        <i class="bi bi-cart-dash" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-danger fw-bold mb-lg-2 mb-sm-1">Buy</h5>
                    <p class="card-text small text-muted">Coming soon</p>
                </div>
            </a>
        </div>

        <!-- Transfer Funds Card -->
        <div class="col-6 col-md-4 col-lg-3">
            <button type="button" class="card h-100 text-decoration-none text-dark shadow-sm admin-card border-info" hx-get="/bank/merchant/transfer?from=<?= urlencode($_SERVER['REQUEST_URI']) ?>" hx-target="#modal-container">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-info">
                        <i class="bi bi-arrow-left-right" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-info fw-bold mb-lg-2 mb-sm-1"><?= trans('bank.transfer_btn') ?></h5>
                    <p class="card-text small text-muted"><?= trans('bank.transfer.merchant_to_banker') ?></p>
                </div>
            </button>
        </div>
    </div>
    <div id="modal-container"></div>

    <!-- Merchant Role Operations History -->
    <div class="card shadow-sm border-0 border-success">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>Merchant Role Operations</h5>
        </div>
        <div class="card-body p-0">
            <?php
            $showRoles = true;
            $linkBase = '/bank/merchant/operation';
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
