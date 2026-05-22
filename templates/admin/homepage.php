<div class="row">
    <div class="col-md-12">
        <div class="card shadow-sm mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0"><?= trans('admin_homepage.generation_title') ?></h5>
            </div>
            <div class="card-body">
                <p><?= trans('admin_homepage.last_update') ?>: <strong id="last-update-val"><?= htmlspecialchars($last_update) ?></strong></p>
                <div class="alert alert-info">
                    <small><?= trans('admin_homepage.generation_info') ?></small>
                </div>
                
                <?php if (empty($api_id) || empty($org_sid)): ?>
                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-triangle"></i> <?= trans('admin_homepage.missing_config') ?>
                        <br><br>
                        <a href="/admin/settings" class="btn btn-warning btn-sm"> <?= trans('admin_homepage.go_to_settings') ?></a>
                    </div>
                <?php else: ?>
                <form hx-post="/admin/homepage/update" hx-swap="none" hx-indicator="#gen-spinner" onsubmit="return confirm('<?= trans('admin_homepage.confirm_generate') ?>');">
                    <div class="mb-3">
                        <label for="template" class="form-label">Template</label>
                        <select class="form-select" id="template" name="template">
                            <option value="paper">Paper</option>
                            <option value="new_united">New United</option>
                        </select>
                    </div>
                    <input type="hidden" name="action" value="generate">
                    <button type="submit" class="btn btn-success w-100">
                        <span id="gen-spinner" class="spinner-grow spinner-grow-sm htmx-indicator" role="status" aria-hidden="true"></span>
                        <?= trans('admin_homepage.generate_btn') ?>
                    </button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<style>
    .htmx-indicator {
        display: none;
    }
    .htmx-request .htmx-indicator{
        display: inline-block;
    }
    .htmx-request.htmx-indicator{
        display: inline-block;
    }
</style>
