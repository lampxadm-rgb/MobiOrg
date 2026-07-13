<div class="row justify-content-center mt-5">
    <div class="col-md-5">
        <div class="card shadow">
            <div class="card-header text-center">
                <h4><?= trans('general.login') ?></h4>
            </div>
            <div class="card-body p-4">
                
                <!-- Discord Login -->
                <?php $ssoEnabled = !empty($_ENV['PORTAL_URL']); ?>
                <div class="d-grid gap-2 mb-4">
                    <a href="<?= $ssoEnabled ? '/sso/login' : '/login/oauth' ?>" class="btn btn-primary btn-lg">
                        <i class="bi bi-discord"></i> <?= trans('general.login_with_discord') ?>
                    </a>
                </div>

                <div class="position-relative my-4">
                    <hr>
                    <span class="position-absolute top-50 start-50 translate-middle px-3 text-muted"><?= trans('login.or_divider') ?></span>
                </div>

                <!-- Classic Form -->
                <form action="/login/password" method="POST">
    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="username" class="form-label" for="username"><?= trans('login.username') ?></label>
                        <input type="text" class="form-control" id="username" name="username" required>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label" for="password"><?= trans('login.password') ?></label>
                        <input type="password" class="form-control" id="password" name="password" required>
                    </div>
                    <div class="mb-3 form-check">
                        <input type="checkbox" class="form-check-input" id="remember" name="remember">
                        <label class="form-check-label" for="remember"><?= trans('login.remember_me') ?></label>
                    </div>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary"><?= trans('general.login') ?></button>
                    </div>
                </form>

            </div>
        </div>
    </div>
</div>
