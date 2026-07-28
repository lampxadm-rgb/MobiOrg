<?php
/** @var string $pageTitle */
/** @var array<int, array{id: int, endpoint: string, created_at: string}> $subscriptions */
/** @var bool $isAdmin */
/** @var int $totalAll */
?>
<div class="container mt-4">
    <div class="row mb-4">
        <div class="col-12">
            <h1 class="mb-0">
                <i class="bi bi-bell me-2"></i>
                <?= trans('profile.notifications.title') ?>
            </h1>
            <p class="text-muted mt-2"><?= trans('profile.notifications.subtitle') ?></p>
        </div>
    </div>

    <div class="row g-4">
        <!-- Push subscriptions -->
        <div class="col-12 col-lg-8">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">
                        <i class="bi bi-phone-vibrate me-2"></i>
                        <?= trans('profile.notifications.push_title') ?>
                    </h5>
                    <?php if (count($subscriptions) > 0): ?>
                        <span class="badge bg-primary">
                            <?= count($subscriptions) ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if (empty($subscriptions)): ?>
                        <div class="text-center text-muted py-4">
                            <i class="bi bi-bell-slash fs-1 d-block mb-2 opacity-50"></i>
                            <p class="mb-0"><?= trans('profile.notifications.no_subscriptions') ?></p>
                            <small class="text-muted">
                                <?= trans('profile.notifications.enable_hint') ?>
                            </small>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th><?= trans('profile.notifications.col_device') ?></th>
                                        <th><?= trans('profile.notifications.col_created') ?></th>
                                        <th class="text-end"><?= trans('app.delete') ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($subscriptions as $i => $sub): ?>
                                        <?php
                                            // Derive a friendly device label from the endpoint URL
                                            $endpoint = $sub['endpoint'] ?? '';
                                            $label = parse_url($endpoint, PHP_URL_HOST) ?: $endpoint;
                                            if (strlen($label) > 40) {
                                                $label = substr($label, 0, 37) . '...';
                                            }
                                        ?>
                                        <tr>
                                            <td class="text-muted"><?= $i + 1 ?></td>
                                            <td>
                                                <i class="bi bi-phone me-1 text-primary"></i>
                                                <?= htmlspecialchars($label) ?>
                                            </td>
                                            <td class="text-muted small">
                                                <?= htmlspecialchars($sub['created_at'] ?? '') ?>
                                            </td>
                                            <td class="text-end">
                                                <form method="post" class="d-inline"
                                                      onsubmit="return confirm('<?= trans('profile.notifications.confirm_delete') ?>');">
                                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                                    <input type="hidden" name="action" value="delete_own">
                                                    <input type="hidden" name="subscription_id" value="<?= (int)$sub['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <hr>
                        <form method="post"
                              onsubmit="return confirm('<?= trans('profile.notifications.confirm_clear_all') ?>');">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="action" value="clear_all_own">
                            <button type="submit" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-x-circle me-1"></i>
                                <?= trans('profile.notifications.clear_all_own') ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Placeholder for future notification preferences -->
            <div class="card mt-3">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="bi bi-sliders me-2"></i>
                        <?= trans('profile.notifications.preferences_title') ?>
                    </h5>
                </div>
                <div class="card-body text-muted">
                    <p class="mb-0 fst-italic">
                        <i class="bi bi-info-circle me-1"></i>
                        <?= trans('profile.notifications.preferences_future') ?>
                    </p>
                </div>
            </div>
        </div>

        <!-- Admin panel -->
        <?php if ($isAdmin): ?>
            <div class="col-12 col-lg-4">
                <div class="card border-warning">
                    <div class="card-header bg-warning-subtle">
                        <h5 class="mb-0">
                            <i class="bi bi-shield-exclamation me-2"></i>
                            <?= trans('profile.notifications.admin_section') ?>
                        </h5>
                    </div>
                    <div class="card-body">
                        <p class="text-muted small">
                            <?= trans('profile.notifications.admin_clear_desc') ?>
                        </p>
                        <div class="alert alert-info py-2">
                            <i class="bi bi-info-circle me-1"></i>
                            <?= trans('profile.notifications.admin_total', ['count' => $totalAll]) ?>
                        </div>
                        <form method="post" action="/admin/notifications/clear-subscriptions"
                              onsubmit="return confirm('<?= trans('profile.notifications.admin_confirm') ?>');">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <button type="submit" class="btn btn-danger w-100">
                                <i class="bi bi-trash3 me-1"></i>
                                <?= trans('profile.notifications.admin_clear_all') ?>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="mt-4">
        <a href="/profile" class="btn btn-secondary">
            <i class="bi bi-arrow-left me-1"></i>
            <?= trans('general.back') ?>
        </a>
    </div>
</div>