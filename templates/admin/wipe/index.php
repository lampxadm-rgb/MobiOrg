<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-eraser-fill me-2"></i><?= trans('wipe.dashboard_title') ?></h2>
        <div class="d-flex gap-2">
            <a href="/admin/wipe/backups" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-archive me-1"></i> <?= trans('wipe.backups.title') ?>
            </a>
            <a href="/admin" class="btn btn-secondary btn-sm">
                <i class="bi bi-arrow-left"></i> <?= trans('action.back') ?? trans('general.back') ?>
            </a>
        </div>
    </div>

    <p class="text-muted mb-4"><?= trans('wipe.dashboard_desc') ?></p>

    <!-- Annual close (highlighted) -->
    <div class="card border-danger shadow-sm mb-4">
        <div class="card-header bg-danger text-white">
            <h5 class="mb-0"><i class="bi bi-calendar-year-fill me-2"></i><?= trans('wipe.annual_close_title') ?></h5>
        </div>
        <div class="card-body">
            <p class="text-muted"><?= trans('wipe.annual_close_desc') ?></p>
            <button class="btn btn-danger"
                    hx-get="/admin/wipe/preview?op=AUEC_FINANCIAL_CLOSE&annual=1"
                    hx-target="#wipe-modal-body"
                    data-bs-toggle="modal"
                    data-bs-target="#wipeModal">
                <i class="bi bi-play-fill me-1"></i> <?= trans('wipe.annual_close_prepare') ?>
            </button>
        </div>
    </div>

    <!-- Individual operations -->
    <h5 class="mb-3"><?= trans('wipe.operations_section') ?></h5>
    <div class="row g-3 mb-4">
        <?php foreach ($operations as $op): ?>
            <?php
            $tone = match($op) {
                \App\Enum\WipeOperation::AUEC_GAME_WIPE, \App\Enum\WipeOperation::CREDITS_WIPE, \App\Enum\WipeOperation::ASSETS_GAME_WIPE, \App\Enum\WipeOperation::VEHICLES_GAME_WIPE => 'warning',
                \App\Enum\WipeOperation::ASSETS_COMMODITY_WIPE => 'info',
                \App\Enum\WipeOperation::AUEC_FINANCIAL_CLOSE, \App\Enum\WipeOperation::ASSETS_FINANCIAL_CLOSE, \App\Enum\WipeOperation::CREDITS_FINANCIAL_CLOSE, \App\Enum\WipeOperation::EVENTS_FINANCIAL_CLOSE, \App\Enum\WipeOperation::SESSIONS_LOGS_CLEANUP => 'primary',
            };
            $icon = match($op) {
                \App\Enum\WipeOperation::AUEC_GAME_WIPE, \App\Enum\WipeOperation::AUEC_FINANCIAL_CLOSE => 'bi-cash-stack',
                \App\Enum\WipeOperation::ASSETS_GAME_WIPE, \App\Enum\WipeOperation::ASSETS_COMMODITY_WIPE, \App\Enum\WipeOperation::ASSETS_FINANCIAL_CLOSE => 'bi-box-seam',
                \App\Enum\WipeOperation::CREDITS_WIPE, \App\Enum\WipeOperation::CREDITS_FINANCIAL_CLOSE => 'bi-star',
                \App\Enum\WipeOperation::VEHICLES_GAME_WIPE => 'bi-truck',
                \App\Enum\WipeOperation::EVENTS_FINANCIAL_CLOSE => 'bi-calendar-event',
                \App\Enum\WipeOperation::SESSIONS_LOGS_CLEANUP => 'bi-clipboard-x',
            };
            ?>
            <div class="col-md-6 col-lg-4">
                <div class="card shadow-sm h-100 border-<?= $tone ?>">
                    <div class="card-body">
                        <h6 class="card-title text-<?= $tone ?>">
                            <i class="bi <?= $icon ?> me-2"></i><?= htmlspecialchars($op->label()) ?>
                        </h6>
                        <p class="card-text small text-muted"><?= htmlspecialchars($op->description()) ?></p>
                        <?php if ($op->warning()): ?>
                            <div class="alert alert-warning py-2 px-2 mb-2 small">
                                <i class="bi bi-exclamation-triangle me-1"></i><?= htmlspecialchars($op->warning()) ?>
                            </div>
                        <?php endif; ?>
                        <button class="btn btn-outline-<?= $tone ?> btn-sm"
                                hx-get="/admin/wipe/preview?op=<?= $op->value ?>"
                                hx-target="#wipe-modal-body"
                                data-bs-toggle="modal"
                                data-bs-target="#wipeModal">
                            <i class="bi bi-eye me-1"></i> <?= trans('wipe.prepare_button') ?>
                        </button>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Scheduling -->
    <div class="card shadow-sm mb-4">
        <div class="card-header">
            <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i><?= trans('wipe.schedule.title') ?></h5>
        </div>
        <div class="card-body">
            <form action="/admin/wipe/schedule" method="POST">
                <?= csrf_field() ?>
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label"><?= trans('wipe.schedule.date') ?></label>
                        <input type="date" class="form-control" name="wipe_scheduled_date"
                               value="<?= htmlspecialchars($scheduledDate) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label"><?= trans('wipe.schedule.scope') ?></label>
                        <select class="form-select" name="wipe_scheduled_scope">
                            <option value="annual" <?= $scheduledScope === 'annual' ? 'selected' : '' ?>><?= trans('wipe.schedule.scope_annual') ?></option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="keep_credits" name="wipe_keep_credits" value="1" <?= $keepCredits ? 'checked' : '' ?>>
                            <label class="form-check-label" for="keep_credits"><?= trans('wipe.option.keep_credits') ?></label>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="sched_enabled" name="wipe_scheduled_enabled" value="1" <?= $scheduledEnabled ? 'checked' : '' ?>>
                            <label class="form-check-label" for="sched_enabled"><?= trans('wipe.schedule.enabled') ?></label>
                        </div>
                    </div>
                </div>
                <div class="mt-3">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-save me-1"></i> <?= trans('wipe.schedule.save') ?>
                    </button>
                    <small class="text-muted ms-3"><?= trans('wipe.schedule.help') ?></small>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Confirm modal (shared) -->
<div class="modal fade" id="wipeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-eraser me-2"></i><?= trans('wipe.confirm.title') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="wipe-modal-body">
                <div class="text-center py-4">
                    <div class="spinner-grow text-primary" role="status"></div>
                    <p class="mt-2 text-muted"><?= trans('wipe.loading') ?></p>
                </div>
            </div>
        </div>
    </div>
</div>