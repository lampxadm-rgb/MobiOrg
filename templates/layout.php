<?php $branding = get_site_branding(); ?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="<?= get_user_theme() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token()) ?>">
    <title><?= $pageTitle ??  config('app.default_page_title', 'Project') ?></title> <!-- config('app.logo', 'DSC') .' '. $pageTitle ??  config('app.default_page_title', 'Project') -->
    
    <link rel="manifest" href="/manifest.php">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <script src="/js/theme-switcher.js"></script>
    
    <!-- HTMX -->
    <script src="https://unpkg.com/htmx.org@2.0.4"></script>

    <!-- Custom CSS -->
    <style>
        :root {
            /* Base Colors */
            --site-base-color: <?= htmlspecialchars($branding['site_base_color'] ?? '#343a40') ?>;
            --site-text-color: <?= htmlspecialchars($branding['site_text_color'] ?? '#ffffff') ?>;
            
            /* Derived Opacities - Using CSS color-mix for opacity variants */
            --site-base-80: color-mix(in srgb, var(--site-base-color), transparent 20%);
            --site-base-50: color-mix(in srgb, var(--site-base-color), transparent 50%);

            --site-text-color-80: color-mix(in srgb, var(--site-text-color), transparent 20%);
            --site-text-color-50: color-mix(in srgb, var(--site-text-color), transparent 50%);
        }

        /* Branding Application */
        
        /* 1. Navbar */
        .navbar {
            background-color: var(--site-base-color);
        }
        .navbar .navbar-brand, 
        .navbar .nav-link, 
        .navbar .navbar-text, 
        .navbar .btn {
            color: var(--site-text-color);
        }
        .navbar .nav-link:hover, 
        .navbar .nav-link:focus {
             color: var(--site-text-color);
             opacity: 0.8;
        }
        /* Admin Link Special Case */
        .text-warning { color: #ffc107 !important; }

        /* 2. Generic Links (Body context) */
        a { 
            /* color: var(--site-base-color); */
            text-decoration: none;
        }
        a:hover {
            color: var(--site-base-80); /* Same color, different opacity */
            text-decoration: none;
        }

        /* 3. Cards */
        .card {
            border-color: var(--site-base-color);
        }
        .card-header {
            background-color: var(--site-base-color);
            color: var(--site-text-color);
            border-bottom: 1px solid var(--site-base-color);
        }
        /* Admin card specific if needed overrides 
        .admin-card { border-color: var(--site-base-color); }*/

        /* Modals */
        .modal {
            border-color: var(--site-base-color);
        }
        .modal-header {
            background-color: var(--site-base-color);
            color: var(--site-text-color);
            border-bottom: 1px solid var(--site-base-color);
        }

        /* Modal viewport-fit safety net (small screens) */
        .modal-dialog {
            margin: 0.5rem auto; /* tighter margin than BS default 0.5rem on mobile */
        }
        @media (min-width: 576px) {
            .modal-dialog { margin: 1.75rem auto; } /* restore BS default above sm breakpoint */
        }
        /* Cap dialog height to the viewport so long content scrolls instead of overflowing */
        .modal-dialog-scrollable {
            height: calc(100% - 1rem);
            max-height: calc(100vh - 1rem);
        }
        @media (min-width: 576px) {
            /* Restore the BS 5 default scrollable height above sm (2 × 1.75rem
               dialog margin) — the xs rule above would otherwise push the dialog
               0.75rem past the bottom fold on sm+ viewports */
            .modal-dialog-scrollable { height: calc(100% - 3.5rem); }
        }
        /* When a legacy template still has a <form> wrapping body+footer (breaks
           Bootstrap's flex layout), force the form to behave as a transparent
           flex column so scrollable modals still work: dialog → content → form
           → body (scrolls) + footer (visible). The child combinator (>) means
           only forms that are DIRECT children of .modal-content are affected —
           inline footer forms (<div class="modal-footer"><form class="d-inline">)
           are children of .modal-footer, NOT of .modal-content, so they are
           unaffected. */
        .modal-content > form {
            display: flex;
            flex-direction: column;
            min-height: 0;
            flex: 1 1 auto;
            max-height: 100%;
            margin: 0;
        }
        .modal-content > form .modal-body {
            overflow-y: auto;
        }

        /* Custom autocomplete dropdown (replaces native <datalist> inside modals) */
        .autocomplete-dropdown {
            display: none;
            position: absolute;
            top: 100%;
            left: 0;
            z-index: 1060;
            border-radius: 0.375rem;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
        }
        .autocomplete-dropdown.show {
            display: block;
        }
        .autocomplete-dropdown .autocomplete-option:hover,
        .autocomplete-dropdown .autocomplete-option.active {
            background-color: var(--site-base-80);
            color: var(--site-text-color);
        }

        /* HTMX Indicator */
        .htmx-indicator {
            display: none;
            pointer-events: none; /* Avoid clicking while hidden if overlaid */
        }
        .htmx-request .htmx-indicator,
        .htmx-request.htmx-indicator {
            display: inline-block;
            pointer-events: auto;
        }

        /* 4. Buttons (Primary/Generic) */
        .btn-primary { 
            background-color: var(--site-base-color); 
            border-color: var(--site-base-color);
            color: var(--site-text-color);
        }
        
        .btn-primary:hover, .btn-primary:focus, .btn-primary:active {
            background-color: var(--site-base-80); /* Same color, lower opacity */
            border-color: var(--site-base-80);
            color: var(--site-text-color);
        }
        
        .btn-outline-primary {
            color: var(--site-text-color);
            border-color: var(--site-text-color);
        }
        .btn-outline-primary:hover, .btn-outline-primary:focus, .btn-outline-primary:active {
            color: var(--site-text-color);
            border-color: var(--site-text-color-80);
            background-color: var(--site-base-80);
        }

        .text-primary { color: var(--site-base-color) !important; }

        /* Spinner overlay wrapper for heavy content areas */
        .loading-overlay {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 200px;
        }
        
        /* HTMX Indicator Support */
        .htmx-indicator {
            display: none;
        }
        .htmx-request .htmx-indicator,
        .htmx-request.htmx-indicator {
            display: inline-block;
        }

        /* Flash Messages - Fixed Bottom Overlay */
        #flash-messages-container {
            position: fixed;
            bottom: 20px;
            left: 50%;
            display: flex; /* Allow flexibility if we have multiple */
            flex-direction: column;
            gap: 10px;
            transform: translateX(-50%);
            z-index: 1060; /* Higher than modal (1055) */
            width: 90%;
            max-width: 600px;
            pointer-events: none; /* Let clicks pass through empty areas */
        }
        
        #flash-messages-container .alert {
            pointer-events: auto; /* Re-enable clicks on the alert itself */
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            margin-bottom: 0;
        }
        
    </style>
</head>
<body>

    <!-- Header / Navbar -->
    <nav class="navbar navbar-expand-lg mb-0">
        <div class="container-fluid">
            <div class="d-flex align-items-center">
                <a class="navbar-brand me-2" href="/">
                    <?php if (config('app.logo')): ?>
                        <img src="<?= htmlspecialchars(config('app.logo')) ?>" alt="Logo" height="30" class="d-inline-block align-text-top rounded">
                    <?php else: ?>
                        <?= htmlspecialchars(config('app.tag', 'DSC')) ?>
                    <?php endif; ?>
                </a>

                <?php
                    $currentUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
                    $uriSegments = explode('/', trim($currentUri, '/'));
                    $baseSection = $uriSegments[0] ?? '';
                ?>
                <div class="navbar-text py-0 border-start border-opacity-25 px-2">
                    <?php if (empty($baseSection) || $baseSection === 'home' || $baseSection === 'dashboard'): ?>
                        <span class="fw-bold"><?= htmlspecialchars(config('app.name', 'System')) ?></span>
                    <?php else: ?>
                        <a href="/" class="text-decoration-none opacity-75" style="color: inherit;"><?= strtoupper(htmlspecialchars(config('app.tag', 'DSC'))) ?></a>
                        <?php 
                        $accumulatedPath = '';
                        foreach ($uriSegments as $index => $segment): 
                            if ($segment === '') continue;
                            $accumulatedPath .= '/' . $segment;
                            $isLast = ($index === count($uriSegments) - 1);
                        ?>
                            <i class="bi bi-chevron-right mx-1 small" style="font-size: 0.8em;"></i>
                            <?php if ($isLast): ?>
                                <span class="fw-bold" style="color: var(--site-text-color);">
                                    <?= htmlspecialchars(ucwords(str_replace(['-', '_'], ' ', $segment))) ?>
                                </span>
                            <?php else: ?>
                                <a href="<?= htmlspecialchars($accumulatedPath) ?>" class="text-decoration-none opacity-75" style="color: inherit;">
                                    <?= htmlspecialchars(ucwords(str_replace(['-', '_'], ' ', $segment))) ?>
                                </a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarMain">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarMain">
                <ul class="navbar-nav ms-auto">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <?php if (user_can(\App\Enum\SystemRole::ADMIN)): ?>
                            <li class="nav-item">
                                <a class="nav-link fw-bold" href="/admin"><?= trans('admin.title') ?></a>
                            </li>
                        <?php endif; ?>

                        <!-- Notifications -->
                        <li class="nav-item dropdown notification-dropdown-container">
                            <a class="nav-link dropdown-toggle position-relative" href="#" id="notificationDropdownBtn" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-bell"></i>
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger notification-badge" style="display:none">
                                    0
                                    <span class="visually-hidden"><?= trans('layout.unread_messages') ?></span>
                                </span>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end p-0" style="min-width: 300px; max-height: 400px; overflow-y: auto;">
                                <li>
                                    <div class="d-flex justify-content-between align-items-center p-2 border-bottom notification-header">
                                        <h6 class="mb-0"><?= trans('layout.notifications') ?></h6>
                                        <button id="markAllReadBtn" class="btn btn-sm btn-link text-decoration-none p-0"><?= trans('layout.mark_all_read') ?></button>
                                    </div>
                                </li>
                                <div class="notification-list">
                                    <!-- Items via JS -->
                                    <li class="dropdown-item text-center text-muted small py-3"><?= trans('general.loading') ?></li>
                                </div>
                            </ul>
                        </li>

                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown">
                                <?= htmlspecialchars($_SESSION['user_username'] ?? trans('layout.user')) ?>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="/profile"><?= trans('layout.profile') ?></a></li>
                                <li><a class="dropdown-item" href="/profile/notifications"><i class="bi bi-bell me-1"></i> <?= trans('profile.notifications.title') ?></a></li>
                                <li><a class="dropdown-item" href="/profile/credits"><i class="bi bi-coin me-1"></i> <?= trans('credits.title') ?></a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="/logout"><?= trans('general.logout') ?></a></li>
                            </ul>
                        </li>
                        
                        
                    <?php else: ?>
                        <li class="nav-item"><a class="nav-link" href="/login"><?= trans('general.login') ?></a></li>
                    <?php endif; ?>
                    
                    <!-- Language Selector -->
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="langDropdown" role="button" data-bs-toggle="dropdown">
                            <?= strtoupper(\App\Core\Translator::getLocale()) ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="?lang=it"><?= trans('layout.lang_italian') ?></a></li>
                            <li><a class="dropdown-item" href="?lang=en"><?= trans('layout.lang_english') ?></a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container-fluid pt-4" id="app-content">
        <!-- Content Injection Point -->
        <?= $content ?? '' ?>
        
        <!-- Example of heavy content placeholder -->
        <!-- 
        <div id="async-content-container">
            <div class="loading-overlay">
                <div class="spinner-grow text-primary" role="status">
                    <span class="visually-hidden"><?= trans('general.loading') ?></span>
                </div>
            </div>
        </div> 
        -->
    </div>

    <!-- Flash Messages Overlay -->
    <div id="flash-messages-container">
        <?php if (isset($flash)): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>
    </div>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Main JS -->
    <script src="/js/main.js"></script>

    <?php if (isset($_SESSION['user_id'])): ?>
    <script>
        window.VAPID_PUBLIC_KEY = "<?= $_ENV['VAPID_PUBLIC_KEY'] ?? '' ?>";
    </script>
    <script src="/js/notifications.js?v=<?= filemtime(__DIR__ . '/../public/js/notifications.js') ?>"></script>
    <?php endif; ?>

    <!-- Global App Logic -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            
            // Helper: Init Auto-Dismiss
            const initAutoDismiss = (alert) => {
                setTimeout(() => {
                    if (document.body.contains(alert)) {
                        const bsAlert = new bootstrap.Alert(alert);
                        bsAlert.close();
                    }
                }, 6000); // 6 seconds
            };

            // 1. Auto-dismiss existing flash messages
            const flashAlerts = document.querySelectorAll('#flash-messages-container .alert');
            flashAlerts.forEach(initAutoDismiss);

            // 2. Prevent Double Submission globally (Skip HTMX forms)
            const forms = document.querySelectorAll('form');
            forms.forEach(form => {
                form.addEventListener('submit', function(e) {
                    // Skip HTMX managed forms
                    if (this.hasAttribute('hx-post') || this.hasAttribute('hx-get') || 
                        this.hasAttribute('hx-put') || this.hasAttribute('hx-delete') ||
                        this.classList.contains('no-global-spinner')) {
                        return;
                    }

                    // Check if form is valid (if using Bootstrap validation)
                    if (!this.checkValidity()) return;

                    const submitBtn = this.querySelector('[type="submit"]');
                    if (submitBtn) {
                        // Prevent click but allow form submission to proceed
                        const originalText = submitBtn.innerHTML;
                        submitBtn.disabled = true;
                        submitBtn.innerHTML = `
                            <span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span>
                            <?= trans('general.loading') ?>
                        `;
                        
                        // Optional fallback: re-enable after 10s if backend hangs (prevent permalock)
                        setTimeout(() => {
                            submitBtn.disabled = false;
                            submitBtn.innerHTML = originalText;
                        }, 10000);
                    }
                });
            });

            // 3. Centralized Flash Message Handler (HX-Trigger from backend)
            // Backend sends: header('HX-Trigger: {"showMessage": {"type":"success", "message":"Saved"}}');
            document.body.addEventListener('showMessage', function(evt) {
                const data = evt.detail; // {type: '...', message: '...'}
                if (!data || !data.message) return;

                const alertHtml = `
                    <div class="alert alert-${data.type} alert-dismissible fade show" role="alert">
                        ${data.message}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                `;
                
                const container = document.getElementById('flash-messages-container');
                if (container) {
                    container.insertAdjacentHTML('beforeend', alertHtml);
                    // Initialize auto-dismiss for the newly added alert
                    const newAlert = container.lastElementChild;
                    initAutoDismiss(newAlert);
                }
            });

            // 4. Iniezione Automatica CSRF Token per le chiamate HTMX
            document.body.addEventListener('htmx:configRequest', function(evt) {
                const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                if (token) {
                    evt.detail.headers['HTTP_X_CSRF_TOKEN'] = token;
                    evt.detail.headers['X-CSRF-Token'] = token; // Aggiunge anche l'header classico standard (sarà parsato come HTTP_X_CSRF_TOKEN / HTTP_X_CSRF_TOKEN su php)
                }
            });

            // 5. Apertura Modali da HTMX
            // Global modal cleanup: remove orphaned backdrops and dispose stale instances
            function cleanupModalBackdrops() {
                const openModals = document.querySelectorAll('.modal.show');
                if (openModals.length === 0) {
                    document.querySelectorAll('.modal-backdrop').forEach(backdrop => {
                        backdrop.remove();
                    });
                    document.body.classList.remove('modal-open');
                    document.body.style.removeProperty('overflow');
                    document.body.style.removeProperty('padding-right');
                }
            }

            // Dispose any existing Bootstrap Modal instance on an element
            function disposeModalInstance(el) {
                const existingInstance = bootstrap.Modal.getInstance(el);
                if (existingInstance) {
                    existingInstance.dispose();
                }
            }

            document.body.addEventListener('htmx:afterSwap', function(evt) {
                if (evt.detail.target.id === 'modal-container') {
                    const modalEl = evt.detail.target.querySelector('.modal');
                    if (modalEl) {
                        // Dispose any previous modal instance on this element
                        disposeModalInstance(modalEl);
                        // Clean up any orphaned backdrops from previous modals
                        cleanupModalBackdrops();
                        // Create modal with static backdrop (no close on outside click)
                        const backdropSetting = modalEl.dataset.bsBackdrop === 'false' ? false : 'static';
                        const modal = new bootstrap.Modal(modalEl, {
                            backdrop: backdropSetting,
                            keyboard: true
                        });
                        // Clean up when modal is hidden
                        modalEl.addEventListener('hidden.bs.modal', function() {
                            disposeModalInstance(modalEl);
                            // Clear the modal container content
                            evt.detail.target.innerHTML = '';
                            // Ensure no orphaned backdrops remain
                            cleanupModalBackdrops();
                        }, { once: true });
                        modal.show();
                    }
                }
            });

            // 6. Reusable Confirm Modal
            // Usage: <button data-confirm="message" data-confirm-btn-class="btn-danger" data-confirm-title="Title">
            // Any element with data-confirm will trigger the modal instead of browser confirm()
            const confirmModal = document.getElementById('confirmActionModal');
            if (confirmModal) {
                const confirmModalInstance = new bootstrap.Modal(confirmModal);
                const confirmModalBody = document.getElementById('confirmActionModalBody');
                const confirmModalTitle = document.getElementById('confirmActionModalTitle');
                const confirmModalBtn = document.getElementById('confirmActionModalBtn');
                let pendingForm = null;
                let pendingButton = null;

                // Intercept clicks on elements with data-confirm
                document.addEventListener('click', function(e) {
                    const trigger = e.target.closest('[data-confirm]');
                    if (!trigger) return;

                    e.preventDefault();
                    e.stopPropagation();

                    pendingForm = trigger.closest('form');
                    pendingButton = trigger;

                    const msg = trigger.getAttribute('data-confirm') || trans('common.confirm');
                    const title = trigger.getAttribute('data-confirm-title') || trans('common.confirm');
                    const btnClass = trigger.getAttribute('data-confirm-btn-class') || 'btn-primary';
                    const btnText = trigger.getAttribute('data-confirm-btn-text') || trans('common.confirm');

                    confirmModalBody.textContent = msg;
                    confirmModalTitle.textContent = title;
                    confirmModalBtn.className = 'btn btn-sm ' + btnClass;
                    confirmModalBtn.textContent = btnText;

                    confirmModalInstance.show();
                }, true); // capture phase to intercept before submit

                confirmModalBtn.addEventListener('click', function() {
                    confirmModalInstance.hide();
                    if (pendingButton) {
                        // Temporarily remove data-confirm to avoid re-interception,
                        // then click the button to trigger normal form submission
                        // (this works for both regular and HTMX forms)
                        const confirmAttr = pendingButton.getAttribute('data-confirm');
                        pendingButton.removeAttribute('data-confirm');
                        pendingButton.click();
                        // Restore data-confirm after a tick
                        if (confirmAttr) {
                            requestAnimationFrame(() => pendingButton.setAttribute('data-confirm', confirmAttr));
                        }
                    }
                    pendingForm = null;
                    pendingButton = null;
                });
            }
        });
    </script>

    <?php 
    // Cookie Consent: Display only if NOT logged in (per user requirements)
    if (!isset($_SESSION['user_id'])) {
        require_once __DIR__ . '/partials/cookie_consent.php';
    }
    ?>

    <!-- Reusable Confirm Modal -->
    <div class="modal fade" id="confirmActionModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title" id="confirmActionModalTitle"><?= trans('common.confirm') ?></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
                </div>
                <div class="modal-body" id="confirmActionModalBody"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                    <button type="button" class="btn btn-sm" id="confirmActionModalBtn"><?= trans('common.confirm') ?></button>
                </div>
            </div>
        </div>
    </div>

</body>
</html>
