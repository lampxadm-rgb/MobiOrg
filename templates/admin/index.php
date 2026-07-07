<div class="row g-4">
    <!-- Roles Configuration Card -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/admin/roles" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <!-- Icon: People/Gear -->
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-person-gear" viewBox="0 0 16 16">
                        <path d="M11 5a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM8 7a2 2 0 1 0 0-4 2 2 0 0 0 0 4Zm.256 7a4.474 4.474 0 0 1-.229-1.004H3c.001-.246.154-.986.832-1.664C4.484 10.68 5.36 10 8 10c.009 0 .017.001.026.001.051-.654.232-1.274.516-1.849C6.804 8.168 5.602 9 3 9c-5 0-6 3-6 4s1 1 1 1h5.256Zm3.63-4.54c.18-.613 1.048-.613 1.229 0l.043.148a.64.64 0 0 0 .921.382l.136-.074c.561-.306 1.175.308.87.869l-.075.136a.64.64 0 0 0 .382.92l.149.045c.612.18.612 1.048 0 1.229l-.15.043a.64.64 0 0 0-.38.921l.074.136c.305.561-.309 1.175-.87.87l-.136-.075a.64.64 0 0 0-.92.382l-.045.149c-.18.612-1.048.612-1.229 0l-.043-.15a.64.64 0 0 0-.921-.38l-.136.074c-.561.305-1.175-.309-.87-.87l.075-.136a.64.64 0 0 0-.382-.92l-.148-.045c-.613-.18-.613-1.048 0-1.229l.148-.043a.64.64 0 0 0 .382-.921l-.074-.136c-.306-.561.308-1.175.869-.87l.136.075a.64.64 0 0 0 .92-.382l.045-.148ZM14 12.5a1.5 1.5 0 1 0-3 0 1.5 1.5 0 0 0 3 0Z"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('admin_dashboard.roles_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('admin_dashboard.roles_desc') ?></p>
            </div>
        </a>
    </div>

    <!-- Site Theme Config -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/admin/theme" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-palette" viewBox="0 0 16 16">
                        <path d="M8 5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3m4 3a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3M5.5 7a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0m.5 6a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3"/>
                        <path d="M16 8c0 3.15-1.866 2.585-3.567 2.07C11.42 9.763 10.465 9.473 10 10c-.603.683-.475 1.819-.351 2.92C9.826 14.495 9.996 16 8 16a8 8 0 1 1 8-8m-8 7c.611 0 .654-.171.655-.176.078-.146.124-.464.07-1.119-.014-.168-.037-.37-.061-.591-.052-.464-.112-1.005-.118-1.462-.01-.707.083-1.61.704-2.314.369-.417.845-.578 1.272-.618.404-.038.812.026 1.16.104.343.077.702.163 1.091.191.92.068 1.736.014 2.156-.091.252-.063.439-.142.564-.196.117-.05.166-.089.166-.089.043-.119.06-.248.051-.377a1.47 1.47 0 0 0-.292-.72C15.42 2.64 13.91 1 8 1a7 7 0 0 0 0 14"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('admin_dashboard.theme_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('admin_dashboard.theme_desc') ?></p>
            </div>
        </a>
    </div>

    <!-- Website Homepage Config -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/admin/homepage" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <!-- Icon: Newspaper/Globe -->
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-newspaper" viewBox="0 0 16 16">
                        <path d="M0 2.5A1.5 1.5 0 0 1 1.5 1h11A1.5 1.5 0 0 1 14 2.5v10.528c0 .3-.05.654-.238.972h.738a.5.5 0 0 0 .5-.5v-9a.5.5 0 0 1 1 0v9a1.5 1.5 0 0 1-1.5 1.5H1.497A1.497 1.497 0 0 1 0 13.5v-11zM12 14c.37 0 .654-.211.853-.441.092-.106.147-.279.147-.531V2.5a.5.5 0 0 0-.5-.5h-11a.5.5 0 0 0-.5.5v11c0 .278.223.5.497.5H12z"/>
                        <path d="M2 3h10v2H2V3zm0 3h4v3H2V6zm0 4h4v1H2v-1zm0 2h4v1H2v-1zm5-6h2v1H7V6zm3 0h2v1h-2V6zM7 8h2v1H7V8zm3 0h2v1h-2V8zm-3 2h2v1H7v-1zm3 0h2v1h-2v-1zm-3 2h2v1H7v-1zm3 0h2v1h-2v-1z"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('admin_dashboard.homepage_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('admin_dashboard.homepage_desc') ?></p>
            </div>
        </a>
    </div>

    <!-- Bank Settings Card -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/admin/bank" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-bank" viewBox="0 0 16 16">
                      <path d="M8 .95 14.61 4h.89a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-.5.5H15v7a.5.5 0 0 1 .485.38l.5 2a.498.498 0 0 1-.485.62H.5a.498.498 0 0 1-.485-.62l.5-2A.5.5 0 0 1 1 14V7H.5a.5.5 0 0 1-.5-.5v-2A.5.5 0 0 1 .5 4h.89L8 .95zM3.776 4h8.447L8 2.05 3.776 4zM2 7v7h1V7H2zm2 0v7h2.5V7H4zm3.5 0v7h1V7h-1zm2 0v7H12V7H9.5zM13 7v7h1V7h-1zm2-1V5H1v1h14zm-.39 9H1.39l-.25 1h13.72l-.25-1z"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold fs-5 fs-sm-6 mb-1"><?= trans('admin_dashboard.bank_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('admin_dashboard.bank_desc') ?></p>
            </div>
        </a>
    </div>

    <!-- System Settings Card -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/admin/settings" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-gear" viewBox="0 0 16 16">
                      <path d="M8 4.754a3.246 3.246 0 1 0 0 6.492 3.246 3.246 0 0 0 0-6.492zM5.754 8a2.246 2.246 0 1 1 4.492 0 2.246 2.246 0 0 1-4.492 0z"/>
                      <path d="M9.796 1.343c-.527-1.79-3.065-1.79-3.592 0l-.094.319a.873.873 0 0 1-1.255.52l-.292-.16c-1.64-.892-3.433.902-2.54 2.541l.159.292a.873.873 0 0 1-.52 1.255l-.319.094c-1.79.527-1.79 3.065 0 3.592l.319.094a.873.873 0 0 1 .52 1.255l-.16.292c-.892 1.64.901 3.434 2.541 2.54l.292-.159a.873.873 0 0 1 1.255.52l.094.319c.527 1.79 3.065 1.79 3.592 0l.094-.319a.873.873 0 0 1 1.255-.52l.292.16c1.64.893 3.434-.902 2.54-2.541l-.159-.292a.873.873 0 0 1 .52-1.255l.319-.094c1.79-.527 1.79-3.065 0-3.592l-.319-.094a.873.873 0 0 1-.52-1.255l.16-.292c.893-1.64-.902-3.433-2.541-2.54l-.292.159a.873.873 0 0 1-1.255-.52l-.094-.319zm-2.633.283c.246-.835 1.428-.835 1.674 0l.094.319a1.873 1.873 0 0 0 2.693 1.115l.291-.16c.764-.415 1.6.42 1.184 1.185l-.159.292a1.873 1.873 0 0 0 1.116 2.692l.318.094c.835.246.835 1.428 0 1.674l-.319.094a1.873 1.873 0 0 0-1.115 2.693l.16.291c.415.764-.42 1.6-1.185 1.184l-.291-.159a1.873 1.873 0 0 0-2.693 1.116l-.094.318c-.246.835-1.428.835-1.674 0l-.094-.319a1.873 1.873 0 0 0-2.692-1.115l-.292.16c-.764.415-1.6-.42-1.184-1.185l.159-.291A1.873 1.873 0 0 0 1.945 8.93l-.319-.094c-.835-.246-.835-1.428 0-1.674l.319-.094A1.873 1.873 0 0 0 3.06 4.377l-.16-.292c-.415-.764.42-1.6 1.185-1.184l.292.159a1.873 1.873 0 0 0 2.692-1.115l.094-.319z"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('admin_dashboard.settings_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('admin_dashboard.settings_desc') ?></p>
            </div>
        </a>
    </div>

    <!-- System Logs Card -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/admin/logs" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-journal-text" viewBox="0 0 16 16">
                        <path d="M5 10.5a.5.5 0 0 1 .5-.5h2a.5.5 0 0 1 0 1h-2a.5.5 0 0 1-.5-.5zm0-2a.5.5 0 0 1 .5-.5h5a.5.5 0 0 1 0 1h-5a.5.5 0 0 1-.5-.5zm0-2a.5.5 0 0 1 .5-.5h5a.5.5 0 0 1 0 1h-5a.5.5 0 0 1-.5-.5z"/>
                        <path d="M3 0h10a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2v-1h1v1a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1H3a1 1 0 0 0-1 1v1H1V2a2 2 0 0 1 2-2z"/>
                        <path d="M1 5v-.5a.5.5 0 0 1 1 0V5h.5a.5.5 0 0 1 0 1h-2a.5.5 0 0 1 0-1H1zm0 3v-.5a.5.5 0 0 1 1 0V8h.5a.5.5 0 0 1 0 1h-2a.5.5 0 0 1 0-1H1zm0 3v-.5a.5.5 0 0 1 1 0v.5h.5a.5.5 0 0 1 0 1h-2a.5.5 0 0 1 0-1H1z"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('admin_dashboard.logs_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('admin_dashboard.logs_desc') ?></p>
            </div>
        </a>
    </div>

    <!-- UEX API Config -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/admin/uex" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-cloud-arrow-down" viewBox="0 0 16 16">
                      <path fill-rule="evenodd" d="M7.646 10.854a.5.5 0 0 0 .708 0l2-2a.5.5 0 0 0-.708-.708L8.5 9.293V5.5a.5.5 0 0 0-1 0v3.793L6.354 8.146a.5.5 0 1 0-.708.708z"/>
                      <path d="M4.406 3.342A5.53 5.53 0 0 1 8 2c2.69 0 4.923 2 5.166 4.579C14.758 6.804 16 8.137 16 9.773 16 11.569 14.502 13 12.687 13H3.781C1.708 13 0 11.366 0 9.318c0-1.763 1.266-3.223 2.942-3.593.143-.863.698-1.723 1.464-2.383m.653.757c-.757.653-1.153 1.44-1.153 2.056v.448l-.445.049C2.064 6.805 1 7.952 1 9.318 1 10.785 2.23 12 3.781 12h8.906C13.98 12 15 10.988 15 9.773c0-1.216-1.02-2.228-2.313-2.228h-.5v-.5C12.188 4.825 10.328 3 8 3a4.53 4.53 0 0 0-2.941 1.1z"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('admin_dashboard.uex_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('admin_dashboard.uex_desc') ?></p>
            </div>
        </a>
    </div>

    <!-- Discord Events Config -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/admin/events" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-calendar-event" viewBox="0 0 16 16">
                      <path d="M11 6.5a.5.5 0 0 1 .5-.5h1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-1a.5.5 0 0 1-.5-.5z"/>
                      <path d="M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5M1 4v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V4z"/>
                    </svg>
                </div>
                <h5 class="card-title text-primary fw-bold mb-lg-2 mb-sm-1"><?= trans('admin_dashboard.events_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('admin_dashboard.events_desc') ?></p>
            </div>
        </a>
    </div>

    <!-- Future Cards can be added here -->

    <!-- Wipe & Periodic Close Card -->
    <div class="col-6 col-md-4 col-lg-3">
        <a href="/admin/wipe" class="card h-100 text-decoration-none text-dark shadow-sm admin-card">
            <div class="card-body text-center d-flex flex-column align-items-center justify-content-center py-lg-4 py-sm-2 p-1">
                <div class="mb-lg-3 mb-sm-2 text-danger">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="bi bi-eraser-fill" viewBox="0 0 16 16">
                        <path d="M8.086 2.207a2 2 0 0 1 2.828 0l3.879 3.879a2 2 0 0 1 0 2.828l-5.006 5.006H7.5a.5.5 0 0 1-.354-.146L1.793 8.621a2 2 0 0 1 0-2.828z"/>
                        <path d="M9.207 1.793a3 3 0 0 0-4.243 0L.5 6.257v4.243L5.5 15.5h7l3.5-3.5a3 3 0 0 0 0-4.243z" opacity=".4"/>
                    </svg>
                </div>
                <h5 class="card-title text-danger fw-bold mb-lg-2 mb-sm-1"><?= trans('admin_dashboard.wipe_title') ?></h5>
                <p class="card-text small text-muted"><?= trans('admin_dashboard.wipe_desc') ?></p>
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
        /* border-color: var(--bs-primary); */
    }
</style>