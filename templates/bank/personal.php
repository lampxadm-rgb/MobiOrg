<?php
/**
 * @var array $user
 */
?>
<div class="container-fluid p-0">
    <div class="row g-4 justify-content-center">
        <!-- New Transaction Card -->
        <div class="col-6 col-md-4 col-lg-3">
            <a href="/bank/personal/create" class="card h-100 text-decoration-none text-dark shadow-sm admin-card border-primary">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-primary">
                        <i class="bi bi-plus-circle" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1">New Transaction</h5>
                    <p class="card-text small text-muted">Donations & Event Profits</p>
                </div>
            </a>
        </div>

        <!-- Transaction History Card -->
        <div class="col-6 col-md-4 col-lg-3">
            <a href="/bank/personal/history" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
                <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                    <div class="mb-lg-3 mb-sm-2 text-secondary">
                        <i class="bi bi-clock-history" style="font-size: 3rem;"></i>
                    </div>
                    <h5 class="card-title text-secondary fw-bold mb-lg-2 mb-sm-1">My History</h5>
                    <p class="card-text small text-muted">View past transactions</p>
                </div>
            </a>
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
