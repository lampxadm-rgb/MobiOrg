<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card mt-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h4 class="mb-0">
                    <?= trans('general.home') ?> / <?= htmlspecialchars($user->display_name) ?>
                    <?php if (!empty($isAdminView)): ?>
                        <span class="badge text-bg-primary ms-2"><?= trans('profile.viewing_as_admin') ?></span>
                    <?php endif; ?>
                </h4>
                <?php if (!empty($isAdminView)): ?>
                    <a href="/members" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i> <?= trans('profile.back_to_members') ?>
                    </a>
                <?php else: ?>
                    <a href="/logout" class="btn btn-sm btn-danger"><?= trans('general.logout') ?></a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4 text-center mb-3">
                        <!-- Placeholder for Avatar if we had one -->
                        <div class="rounded-circle bg-secondary d-flex align-items-center justify-content-center mx-auto" style="width: 100px; height: 100px; color: white; font-size: 2rem;">
                            <?= strtoupper(substr($user->username, 0, 1)) ?>
                        </div>
                        <h5 class="mt-2"><?= htmlspecialchars($user->discord_name) ?></h5>
                        <p class="text-muted"><small><?= trans('profile.discord_id') ?> <?= htmlspecialchars($user->discord_id) ?></small></p>
                    </div>
                    <div class="col-md-8">
                        <table class="table table-borderless">
                            <tbody>
                                <tr>
                                    <th scope="row"><?= trans('profile.username') ?></th>
                                    <td><?= htmlspecialchars($user->username) ?></td>
                                </tr>
                                <tr>
                                    <th scope="row"><?= trans('profile.display_name') ?></th>
                                    <td><?= htmlspecialchars($user->display_name ?? '-') ?></td>
                                </tr>
                                <tr>
                                    <th scope="row"><?= trans('profile.discord_nick') ?></th>
                                    <td><?= htmlspecialchars($user->discord_nick ?? '-') ?></td>
                                </tr>
                                <tr>
                                    <th scope="row"><?= trans('profile.status') ?></th>
                                    <td>
                                        <?php if($user->locked): ?>
                                            <span class="badge bg-danger"><?= trans('profile.locked') ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-success"><?= trans('profile.active') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><?= trans('profile.roles') ?></th>
                                    <td>
                                        <?php if(empty($roleLabels)): ?>
                                            <em class="text-muted"><?= trans('profile.no_roles') ?></em>
                                        <?php else: ?>
                                            <?= implode(' ', $roleLabels) ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>                                <?php if (empty($isAdminView)): ?>
                                <tr>
                                    <th scope="row"><?= trans('profile.theme') ?></th>
                                    <td>
                                        <div class="btn-group btn-group-sm" role="group" aria-label="Theme toggle">
                                            <?php $current = $user->theme_mode ?? 'auto'; ?>
                                            <button type="button" class="btn btn-outline-secondary <?= $current === 'light' ? 'active' : '' ?>" 
                                                data-bs-theme-value="light"
                                                hx-post="/profile/theme" hx-vals='{"theme_mode": "light"}' hx-swap="innerHTML" hx-target="#theme-status">
                                                <i class="bi bi-sun-fill"></i> <?= trans('profile.theme_light') ?>
                                            </button>
                                            <button type="button" class="btn btn-outline-secondary <?= $current === 'dark' ? 'active' : '' ?>" 
                                                data-bs-theme-value="dark"
                                                hx-post="/profile/theme" hx-vals='{"theme_mode": "dark"}' hx-swap="innerHTML" hx-target="#theme-status">
                                                <i class="bi bi-moon-stars-fill"></i> <?= trans('profile.theme_dark') ?>
                                            </button>
                                            <button type="button" class="btn btn-outline-secondary <?= $current === 'auto' ? 'active' : '' ?>" 
                                                data-bs-theme-value="auto"
                                                hx-post="/profile/theme" hx-vals='{"theme_mode": "auto"}' hx-swap="innerHTML" hx-target="#theme-status">
                                                <i class="bi bi-circle-half"></i> <?= trans('profile.theme_auto') ?>
                                            </button>
                                        </div>
                                        <span id="theme-status" class="ms-2"></span>
                                    </td>
                                </tr><?php endif; ?>                                <tr>
                                    <th scope="row"><?= trans('profile.registered_on') ?></th>
                                    <td><?= htmlspecialchars($user->init_date) ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Star Citizen Handle Section -->
                <hr class="my-4">
                <div class="row">
                    <div class="col-12">
                        <h5 class="mb-3">
                            <i class="bi bi-controller text-primary"></i>
                            <?= trans('profile.sc_handle') ?>
                        </h5>

                        <?php if (empty($isAdminView)): ?>
                        <!-- Handle input + save + refresh (own profile) -->
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <form action="/profile/sc-handle" method="POST" class="flex-grow-1" id="sc-handle-form">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                <div class="input-group">
                                    <input type="text" class="form-control" id="sc-handle-input"
                                        name="sc_handle"
                                        list="sc-handles-datalist"
                                        value="<?= htmlspecialchars($user->sc_handle ?? '') ?>"
                                        placeholder="<?= htmlspecialchars(trans('profile.sc_handle_placeholder')) ?>"
                                        pattern="[a-zA-Z0-9_]{1,64}"
                                        title="<?= htmlspecialchars(trans('profile.sc_handle_help')) ?>"
                                        autocomplete="off">
                                    <datalist id="sc-handles-datalist">
                                        <?php foreach (($allHandles ?? []) as $h): ?>
                                            <option value="<?= htmlspecialchars($h) ?>">
                                        <?php endforeach; ?>
                                    </datalist>
                                    <button type="submit" class="btn btn-primary" id="sc-handle-save-btn">
                                        <i class="bi bi-check-lg"></i>
                                        <?= trans('app.save') ?>
                                    </button>
                                </div>
                            </form>
                            <?php if (!empty($user->sc_handle)): ?>
                            <form action="/profile/sc-handle/refresh" method="POST" id="sc-handle-refresh-form">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                <button type="submit" class="btn btn-outline-secondary btn-sm"
                                    title="<?= htmlspecialchars(trans('profile.sc_handle_refresh')) ?>">
                                    <i class="bi bi-arrow-clockwise"></i>
                                    <?= trans('profile.sc_handle_refresh') ?>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php else: ?>
                        <!-- Handle input + save + refresh (admin editing another user's profile) -->
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <form action="/profile/sc-handle?user_id=<?= (int)($targetUserId ?? $user->id) ?>" method="POST" class="flex-grow-1" id="sc-handle-form">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                <input type="hidden" name="user_id" value="<?= (int)($targetUserId ?? $user->id) ?>">
                                <div class="input-group">
                                    <input type="text" class="form-control" id="sc-handle-input"
                                        name="sc_handle"
                                        list="sc-handles-datalist"
                                        value="<?= htmlspecialchars($user->sc_handle ?? '') ?>"
                                        placeholder="<?= htmlspecialchars(trans('profile.sc_handle_placeholder')) ?>"
                                        pattern="[a-zA-Z0-9_]{1,64}"
                                        title="<?= htmlspecialchars(trans('profile.sc_handle_help')) ?>"
                                        autocomplete="off">
                                    <datalist id="sc-handles-datalist">
                                        <?php foreach (($allHandles ?? []) as $h): ?>
                                            <option value="<?= htmlspecialchars($h) ?>">
                                        <?php endforeach; ?>
                                    </datalist>
                                    <button type="submit" class="btn btn-primary" id="sc-handle-save-btn">
                                        <i class="bi bi-check-lg"></i>
                                        <?= trans('app.save') ?>
                                    </button>
                                </div>
                            </form>
                            <?php if (!empty($user->sc_handle)): ?>
                            <form action="/profile/sc-handle/refresh?user_id=<?= (int)($targetUserId ?? $user->id) ?>" method="POST" id="sc-handle-refresh-form">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                <button type="submit" class="btn btn-outline-secondary btn-sm"
                                    title="<?= htmlspecialchars(trans('profile.sc_handle_refresh')) ?>">
                                    <i class="bi bi-arrow-clockwise"></i>
                                    <?= trans('profile.sc_handle_refresh') ?>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <div class="form-text"><?= trans('profile.sc_handle_help') ?></div>
                        <div id="sc-handle-status" class="form-text mt-1" role="status" aria-live="polite"></div>

                        <!-- Member info card (if linked) -->
                        <?php if (!empty($scMember)): ?>
                            <?php
                            $scRoles = is_string($scMember['roles'] ?? null) ? (json_decode($scMember['roles'], true) ?: []) : ($scMember['roles'] ?? []);
                            ?>
                            <div class="card mt-3 border-primary">
                                <div class="card-header">
                                    <i class="bi bi-people-fill text-primary"></i>
                                    <?= trans('profile.sc_member_info') ?>
                                </div>
                                <div class="card-body">
                                    <div class="d-flex align-items-center gap-3">
                                        <?php if (!empty($scMember['image'])): ?>
                                            <img src="<?= htmlspecialchars($scMember['image']) ?>"
                                                alt="<?= htmlspecialchars($scMember['handle']) ?>"
                                                class="rounded-circle" style="width: 64px; height: 64px; object-fit: cover;">
                                        <?php endif; ?>
                                        <div>
                                            <h6 class="mb-1"><?= htmlspecialchars($scMember['display'] ?? $scMember['handle']) ?></h6>
                                            <p class="text-muted mb-1"><small><?= htmlspecialchars($scMember['handle']) ?></small></p>
                                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                                <?php if (!empty($scMember['rank'])): ?>
                                                    <span class="badge text-bg-info">
                                                        <?= trans('profile.sc_rank') ?>: <?= htmlspecialchars($scMember['rank']) ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if (!empty($scRoles)): ?>
                                                    <?php foreach ($scRoles as $role): ?>
                                                        <span class="badge text-bg-primary"><?= htmlspecialchars($role) ?></span>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                                <?php if ((int)($scMember['stars'] ?? 0) > 0): ?>
                                                    <span class="text-warning">
                                                        <?= str_repeat('★', (int)$scMember['stars']) ?>
                                                        <small class="text-muted"><?= trans('profile.sc_stars') ?>: <?= (int)$scMember['stars'] ?></small>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php elseif (!empty($user->sc_handle)): ?>
                            <div class="alert alert-warning py-2 mt-2 mb-0" role="alert">
                                <i class="bi bi-exclamation-triangle"></i>
                                <?= trans('profile.sc_not_in_roster') ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <!-- end Star Citizen Handle Section -->
            </div>
            <div class="card-footer text-muted text-end">
                <?= trans('profile.last_login') ?> <?= htmlspecialchars($user->last_date) ?>
            </div>
        </div>

        <!-- Driving Licences Section -->
        <div class="card shadow-sm mt-4">
            <div class="card-header d-flex align-items-center">
                <i class="bi bi-patch-check text-primary me-2"></i>
                <?= trans('profile.licences_title') ?>
            </div>
            <div class="card-body">
                <?php if (empty($userLicences)): ?>
                    <p class="text-muted mb-0 fst-italic"><?= trans('profile.licences_none') ?></p>
                <?php else: ?>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($userLicences as $licence): ?>
                            <span class="badge text-bg-light border d-inline-flex align-items-center gap-1 py-2 px-2"
                                  data-bs-toggle="tooltip" data-bs-placement="top"
                                  title="<?= htmlspecialchars($licence['code'] . ' — ' . $licence['name']) ?>">
                                <i class="bi <?= htmlspecialchars($licence['icon']) ?> text-primary"></i>
                                <span><?= htmlspecialchars($licence['code']) ?></span>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Credits Widget (HTMX lazy loaded) -->
        <div id="credits-widget-container"
             hx-get="/profile/credits-widget<?= !empty($isAdminView) ? '?user_id=' . (int)($targetUserId ?? $user->id) : '' ?>"
             hx-trigger="load"
             hx-swap="innerHTML"
             class="mt-4">
            <div class="card shadow-sm">
                <div class="card-body text-center py-4">
                    <div class="spinner-grow text-primary" role="status">
                        <span class="visually-hidden"><?= trans('general.loading') ?></span>
                    </div>
                    <p class="mt-2 text-muted mb-0"><?= trans('credits.widget_title') ?></p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if (empty($isAdminView)): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var handleInput = document.getElementById('sc-handle-input');
    var handleStatus = document.getElementById('sc-handle-status');
    if (!handleInput || !handleStatus) return;

    var checkTimer = null;
    var lastChecked = '';

    var checkHandle = function() {
        var handle = handleInput.value.trim();
        if (handle === lastChecked) return;
        if (handle.length < 1 || !/^[a-zA-Z0-9_]{1,64}$/.test(handle)) {
            handleStatus.innerHTML = '';
            lastChecked = '';
            return;
        }
        lastChecked = handle;

        handleStatus.innerHTML = '<span class="spinner-grow spinner-grow-sm text-primary me-1" role="status" aria-hidden="true"></span>' +
            <?= json_encode(trans('profile.sc_handle_checking')) ?>;

        fetch('/api/sc/check-handle?handle=' + encodeURIComponent(handle), {
            headers: { 'Accept': 'application/json' }
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.found && data.member) {
                var roles = data.member.roles || [];
                var rolesStr = roles.length > 0 ? ' — ' + roles.join(', ') : '';
                handleStatus.innerHTML = '<span class="text-success"><i class="bi bi-check-circle"></i> ' +
                    <?= json_encode(trans('profile.sc_handle_found')) ?> + rolesStr + '</span>';
            } else {
                handleStatus.innerHTML = '<span class="text-warning"><i class="bi bi-exclamation-triangle"></i> ' +
                    <?= json_encode(trans('profile.sc_handle_not_found')) ?> + '</span>';
            }
        })
        .catch(function() {
            handleStatus.innerHTML = '<span class="text-muted">' +
                <?= json_encode(trans('profile.sc_handle_checking')) ?> + '</span>';
        });
    };

    handleInput.addEventListener('blur', checkHandle);
    handleInput.addEventListener('mouseout', function() {
        if (handleInput.value.trim() !== lastChecked) {
            checkHandle();
        }
    });
});
</script>
<?php endif; ?>

<script>
// Licence badges tooltips (profile partial is loaded via HTMX — plain
// title fallback + Bootstrap tooltip when available after the swap).
(function() {
    var badges = document.querySelectorAll('[data-bs-toggle="tooltip"]');
    badges.forEach(function(el) {
        if (typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
            new bootstrap.Tooltip(el);
        }
    });
})();
</script>
