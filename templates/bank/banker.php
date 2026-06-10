<?php
/**
 * @var array $roleFunds
 * @var array $detailedFunds
 * @var array $operations
 * @var array $pendingOperations
 */
use App\Enum\TransactionType;
use App\Enum\TransactionStatus;
use App\Enum\SystemRole;
?>
<div class="container-fluid p-0">
    <div class="row g-4 justify-content-center mb-4">
        <!-- Register Expense Card -->
        <div class="col-6 col-md-4 col-lg-3">
            <a href="/bank/banker/expense" class="card h-100 text-decoration-none text-dark shadow-sm admin-card border-danger">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-danger">
                        <i class="bi bi-cash-stack" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-danger fw-bold mb-lg-2 mb-sm-1">Register Expense</h5>
                    <p class="card-text small text-muted">Log OUTGO operations</p>
                </div>
            </a>
        </div>

        <!-- Transfer Funds Card -->
        <div class="col-6 col-md-4 col-lg-3">
            <a href="/bank/banker/transfer" class="card h-100 text-decoration-none text-dark shadow-sm admin-card border-info">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-info">
                        <i class="bi bi-arrow-left-right" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-info fw-bold mb-lg-2 mb-sm-1">Transfer Funds</h5>
                    <p class="card-text small text-muted">Role & Org Transfers</p>
                </div>
            </a>
        </div>

        <!-- Salary Payment Card -->
        <div class="col-6 col-md-4 col-lg-3">
            <a href="/bank/banker/salary-payment" class="card h-100 text-decoration-none text-dark shadow-sm admin-card border-warning">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-warning">
                        <i class="bi bi-cash-coin" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-warning fw-bold mb-lg-2 mb-sm-1"><?= trans('bank.salary_payment') ?></h5>
                    <p class="card-text small text-muted"><?= trans('bank.salary_eligible_users') ?></p>
                </div>
            </a>
        </div>

    </div>

    <!-- Banker Role Operations History -->
    <div class="card shadow-sm border-0 border-info">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>Banker Role Operations</h5>
        </div>
        <div class="card-body p-0">
            <?php
            $showRoles = true;
            $pendingOperations = $pendingOperations ?? [];
            $linkBase = '/bank/banker/operation';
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
