<?php
/** @var App\Model\User|null $user */
$username = $user ? htmlspecialchars($user->username) : 'User';
?>

<div class="row g-4 justify-content-center">
    <!-- User Vehicles Configuration Card -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/vehicles" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-rocket" viewBox="0 0 16 16">
                      <path d="M8 8c.828 0 1.5-.895 1.5-2S8.828 4 8 4s-1.5.895-1.5 2S7.172 8 8 8Z"/>
                      <path d="M11.953 8.81c-.195-3.388-.968-5.507-2.777-6.81C8.428 1.442 7.747 1 7.5 1h-1c-.247.442-.928.882-1.676 1.002-1.81.13-2.582 2.25-2.777 5.636L1.87 9.141A1.5 1.5 0 0 0 1 10.5v1A1.5 1.5 0 0 0 2.5 13h11a1.5 1.5 0 0 0 1.5-1.5v-1a1.5 1.5 0 0 0-.87-1.359l-2.177-1.332ZM9 14.5a.5.5 0 0 1-.5.5h-1a.5.5 0 0 1-.5-.5v-1h2v1Zm2.625-7.142A1 1 0 0 1 11.026 7H4.974a1 1 0 0 1-.599-.358L3 5.48V4.5a1.5 1.5 0 0 1 1.5-1.5h7A1.5 1.5 0 0 1 13 4.5v.98l-1.375 1.162Z"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('dashboard.vehicles_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('dashboard.vehicles_desc') ?></p>
            </div>
        </a>
    </div>

    <!-- User FPS Loadouts Card -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/loadouts" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-shield-shaded" viewBox="0 0 16 16">
                      <path fill-rule="evenodd" d="M8 14.933a.615.615 0 0 0 .1-.025c.076-.023.174-.061.294-.118.24-.113.547-.29.893-.533a10.726 10.726 0 0 0 2.287-2.233c1.527-1.997 2.807-5.031 2.253-9.188a.48.48 0 0 0-.328-.39c-.651-.213-1.75-.56-2.837-.855C9.552 1.29 8.531 1.067 8 1.067v13.866zM5.072.56C6.157.265 7.31 0 8 0s1.843.265 2.928.56c1.11.3 2.229.655 2.887.87a1.54 1.54 0 0 1 1.044 1.262c.596 4.477-.787 7.795-2.465 9.99a11.775 11.775 0 0 1-2.517 2.453 7.159 7.159 0 0 1-1.048.625c-.28.132-.581.24-.829.24s-.548-.108-.829-.24a7.158 7.158 0 0 1-1.048-.625 11.777 11.777 0 0 1-2.517-2.453C1.928 10.487.545 7.169 1.141 2.692A1.54 1.54 0 0 1 2.185 1.43 62.456 62.456 0 0 1 5.072.56z"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('dashboard.loadouts_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('dashboard.loadouts_desc') ?></p>
            </div>
        </a>
    </div>
    <!-- Events Card -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/events" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-calendar-event" viewBox="0 0 16 16">
                      <path d="M11 6.5a.5.5 0 0 1 .5-.5h1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-1a.5.5 0 0 1-.5-.5v-1z"/>
                      <path d="M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5zM1 4v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V4H1z"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('dashboard.events_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('dashboard.events_desc') ?></p>
            </div>
        </a>
    </div>

    <!-- Bank Card -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/bank" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-bank" viewBox="0 0 16 16">
                      <path d="M8 .95 14.61 4h.89a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-.5.5H15v7a.5.5 0 0 1 .485.38l.5 2a.498.498 0 0 1-.485.62H.5a.498.498 0 0 1-.485-.62l.5-2A.5.5 0 0 1 1 14V7H.5a.5.5 0 0 1-.5-.5v-2A.5.5 0 0 1 .5 4h.89L8 .95zM3.776 4h8.447L8 2.05 3.776 4zM2 7v7h1V7H2zm2 0v7h2.5V7H4zm3.5 0v7h1V7h-1zm2 0v7H12V7H9.5zM13 7v7h1V7h-1zm2-1V5H1v1h14zm-.39 9H1.39l-.25 1h13.72l-.25-1z"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('admin_dashboard.bank_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('admin_dashboard.bank_desc') ?></p>
            </div>
        </a>
    </div>

    <div class="col-6 col-md-4 col-lg-3">
        <a href="/assets" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-bank" viewBox="0 0 16 16">
                      <path d="M8 .95 14.61 4h.89a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-.5.5H15v7a.5.5 0 0 1 .485.38l.5 2a.498.498 0 0 1-.485.62H.5a.498.498 0 0 1-.485-.62l.5-2A.5.5 0 0 1 1 14V7H.5a.5.5 0 0 1-.5-.5v-2A.5.5 0 0 1 .5 4h.89L8 .95zM3.776 4h8.447L8 2.05 3.776 4zM2 7v7h1V7H2zm2 0v7h2.5V7H4zm3.5 0v7h1V7h-1zm2 0v7H12V7H9.5zM13 7v7h1V7h-1zm2-1V5H1v1h14zm-.39 9H1.39l-.25 1h13.72l-.25-1z"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('admin_dashboard.assets_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('admin_dashboard.assets_desc') ?></p>
            </div>
        </a>
    </div>

    <!-- Members Card -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/members" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-people-fill" viewBox="0 0 16 16">
                      <path d="M7 14s-1 0-1-1 1-4 5-4 5 3 5 4-1 1-1 1H7Zm4-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm-5.784 6A2.238 2.238 0 0 1 5 13c0-1.355.68-2.75 1.936-3.72A6.325 6.325 0 0 0 5 9c-4 0-5 3-5 4s1 1 1 1h4.216ZM4.5 8a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('members.dashboard_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('members.dashboard_desc') ?></p>
            </div>
        </a>
    </div>

    <!-- Licences Card -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/licences" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-people-fill" viewBox="0 0 16 16">
                      <path d="M7 14s-1 0-1-1 1-4 5-4 5 3 5 4-1 1-1 1H7Zm4-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm-5.784 6A2.238 2.238 0 0 1 5 13c0-1.355.68-2.75 1.936-3.72A6.325 6.325 0 0 0 5 9c-4 0-5 3-5 4s1 1 1 1h4.216ZM4.5 8a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('licences.dashboard_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('licences.dashboard_desc') ?></p>
            </div>
        </a>
    </div>
</div>

<style>
    .admin-card {
        transition: transform 0.2s, box-shadow 0.2s;
        border-width: 5px;
        aspect-ratio: 1/1;
        max-width: 220px;
    }
    .admin-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 .5rem 1rem rgba(0,0,0,.15)!important;
    }
</style>
