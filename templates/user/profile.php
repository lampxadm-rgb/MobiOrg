<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card mt-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h4 class="mb-0"><?= trans('general.home') ?> / <?= htmlspecialchars($user->display_name) ?></h4>
                <a href="/logout" class="btn btn-sm btn-danger"><?= trans('general.logout') ?></a>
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
                                </tr>                                <tr>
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
                                </tr>                                <tr>
                                    <th scope="row"><?= trans('profile.registered_on') ?></th>
                                    <td><?= htmlspecialchars($user->init_date) ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="card-footer text-muted text-end">
                <?= trans('profile.last_login') ?> <?= htmlspecialchars($user->last_date) ?>
            </div>
        </div>

        <!-- Credits Widget (HTMX lazy loaded) -->
        <div id="credits-widget-container"
             hx-get="/profile/credits-widget"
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
