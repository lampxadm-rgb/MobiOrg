<div class="row">
    <div class="col-12">
        <div class="card shadow-sm admin-card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-clock"></i> <?= trans('admin_settings.timezone_title') ?></h5>
            </div>
            <div class="card-body">
                <form hx-post="/admin/settings/update" hx-swap="none" hx-indicator="#settings-spinner-tz">
                    <input type="hidden" name="setting_type" value="timezone">
                    <div class="mb-4">
                        <label for="timezone" class="form-label fw-bold"><?= trans('admin_settings.timezone_field') ?></label>
                        <select class="form-select" id="timezone" name="timezone" required>
                            <?php
                                $timezones = DateTimeZone::listIdentifiers();
                                foreach ($timezones as $tz):
                            ?>
                                <option value="<?= htmlspecialchars($tz) ?>" <?= (isset($timezone) && $timezone === $tz) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($tz) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">
                            <?= trans('admin_settings.timezone_desc') ?>
                            <br><strong><?= trans('admin_settings.current_server_time') ?></strong> <?= date('Y-m-d H:i:s') ?>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary d-flex align-items-center gap-2">
                        <span id="settings-spinner-tz" class="spinner-grow spinner-grow-sm htmx-indicator" style="display:none;" role="status" aria-hidden="true"></span>
                        <span><i class="bi bi-save"></i> <?= trans('admin_settings.timezone_save') ?></span>
                    </button>
                </form>
            </div>
        </div>

        <div class="card shadow-sm admin-card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-robot"></i> <?= trans('admin_settings.api_config_title') ?></h5>
            </div>
            <div class="card-body">
                <form hx-post="/admin/settings/update" hx-swap="none" hx-indicator="#settings-spinner-api">
                    <input type="hidden" name="setting_type" value="api">
                    <div class="mb-3">
                        <label for="handle" class="form-label"><?= trans('admin_settings.api_handle') ?></label>
                        <input type="text" class="form-control" id="handle" name="handle" value="<?= htmlspecialchars($handle ?? '') ?>" required>
                        <div class="form-text"><?= trans('admin_settings.api_handle_help') ?></div>
                    </div>
                    <div class="mb-3">
                        <label for="api_id" class="form-label"><?= trans('admin_settings.api_id_label') ?? 'API ID' ?></label>
                        <input type="password" class="form-control" id="api_id" name="api_id" value="<?= htmlspecialchars($api_id ?? '') ?>" required>
                        <div class="form-text"><?= trans('admin_settings.api_id_help') ?></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label"><?= trans('admin_settings.org_sid_label') ?? 'Organization SID' ?></label>
                        <div id="org_sid" class="fw-bold text-success fs-5">
                            <?= htmlspecialchars($org_sid ?: trans('admin_settings.org_sid_placeholder')) ?>
                        </div>
                        <div class="form-text"><?= trans('admin_settings.org_sid_help') ?></div>
                    </div>
                    <button type="submit" class="btn btn-primary d-flex align-items-center gap-2">
                        <span id="settings-spinner-api" class="spinner-grow spinner-grow-sm htmx-indicator" style="display:none;" role="status" aria-hidden="true"></span>
                        <span><i class="bi bi-save"></i> <?= trans('admin_settings.api_save') ?></span>
                    </button>
                </form>
                <hr class="mt-4 mb-3 border-primary">
                <form hx-post="/admin/settings/update" hx-swap="none" hx-indicator="#settings-spinner-tag">
                    <input type="hidden" name="setting_type" value="tag">
                    <div class="mb-4">
                        <label for="org_tag" class="form-label"><?= trans('admin_settings.org_tag_label') ?></label>
                        <input type="text" class="form-control" id="org_tag" name="org_tag" value="<?= htmlspecialchars($org_tag ?? '') ?>" placeholder="<?= trans('admin_settings.org_tag_placeholder') ?>">
                        <div class="form-text"><?= trans('admin_settings.org_tag_help') ?></div>
                    </div>

                    <button type="submit" class="btn btn-primary d-flex align-items-center gap-2">
                        <span id="settings-spinner-tag" class="spinner-grow spinner-grow-sm htmx-indicator" style="display:none;" role="status" aria-hidden="true"></span>
                        <span><i class="bi bi-save"></i> <?= trans('admin_settings.org_tag_save') ?></span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<style>
    .htmx-indicator {
        display: none;
    }
    .htmx-request .htmx-indicator {
        display: inline-block !important;
    }
</style>
