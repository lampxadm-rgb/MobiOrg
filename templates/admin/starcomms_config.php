<?php
/**
 * @var array $cfg  Star Comms settings (enabled, mode, shard_url, api_key, presence_source, safety_delay)
 * @var string $pageTitle
 */
?>
<div class="container-fluid py-4">
    <div class="d-flex align-items-center mb-4 gap-2">
        <h1 class="h3 mb-0"><i class="bi bi-broadcast"></i> <?= htmlspecialchars($pageTitle) ?></h1>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header">
            <h2 class="card-title h5 mb-0"><i class="bi bi-gear"></i> <?= trans('admin_starcomms.config_title') ?></h2>
        </div>
        <div class="card-body">
            <p class="text-muted small"><?= trans('admin_starcomms.config_desc') ?></p>

            <form method="post" action="/admin/starcomms/save">
                <?= csrf_field() ?>

                <!-- Enable -->
                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="scEnabled" name="enabled"
                        <?= $cfg['enabled'] ? 'checked' : '' ?>>
                    <label class="form-check-label fw-bold" for="scEnabled"><?= trans('admin_starcomms.enabled') ?></label>
                    <div class="form-text"><?= trans('admin_starcomms.enabled_help') ?></div>
                </div>

                <div class="row g-3">
                    <!-- Mode -->
                    <div class="col-md-6">
                        <label class="form-label fw-bold"><?= trans('admin_starcomms.mode') ?></label>
                        <select class="form-select" name="mode">
                            <option value="self" <?= $cfg['mode'] === 'self' ? 'selected' : '' ?>><?= trans('admin_starcomms.mode_self') ?></option>
                            <option value="central" <?= $cfg['mode'] === 'central' ? 'selected' : '' ?>><?= trans('admin_starcomms.mode_central') ?></option>
                        </select>
                        <div class="form-text"><?= trans('admin_starcomms.mode_help') ?></div>
                    </div>

                    <!-- Presence source -->
                    <div class="col-md-6">
                        <label class="form-label fw-bold"><?= trans('admin_starcomms.presence_source') ?></label>
                        <select class="form-select" name="presence_source">
                            <option value="discord" <?= $cfg['presence_source'] === 'discord' ? 'selected' : '' ?>><?= trans('admin_starcomms.presence_discord') ?></option>
                            <option value="starcomms" <?= $cfg['presence_source'] === 'starcomms' ? 'selected' : '' ?>><?= trans('admin_starcomms.presence_starcomms') ?></option>
                        </select>
                        <div class="form-text"><?= trans('admin_starcomms.presence_source_help') ?></div>
                    </div>

                    <!-- Shard URL -->
                    <div class="col-md-6">
                        <label class="form-label fw-bold"><?= trans('admin_starcomms.shard_url') ?></label>
                        <input type="url" class="form-control" name="shard_url"
                            value="<?= htmlspecialchars($cfg['shard_url']) ?>"
                            placeholder="https://your-shard.example.com">
                        <div class="form-text"><?= trans('admin_starcomms.shard_url_help') ?></div>
                    </div>

                    <!-- API Key -->
                    <div class="col-md-6">
                        <label class="form-label fw-bold"><?= trans('admin_starcomms.api_key') ?></label>
                        <input type="password" class="form-control" name="api_key"
                            value="<?= htmlspecialchars($cfg['api_key']) ?>"
                            placeholder="scok_..."
                            autocomplete="off">
                        <div class="form-text"><?= trans('admin_starcomms.api_key_help') ?></div>
                    </div>

                    <!-- Net safety delay -->
                    <div class="col-md-6">
                        <label class="form-label fw-bold"><?= trans('admin_starcomms.safety_delay') ?></label>
                        <input type="number" step="0.5" min="0" name="safety_delay" class="form-control"
                            value="<?= htmlspecialchars((string)$cfg['safety_delay']) ?>">
                        <div class="form-text"><?= trans('admin_starcomms.safety_delay_help') ?></div>
                    </div>
                </div>

                <!-- Test + Save buttons -->
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <button type="submit" class="btn btn-primary d-flex align-items-center gap-2">
                        <i class="bi bi-save"></i> <?= trans('admin_starcomms.save') ?>
                    </button>
                </div>
            </form>

            <!-- Test connection (HTMX, separate form so it can test unsaved values) -->
            <hr class="my-4">
            <h3 class="h6 fw-bold mb-2"><i class="bi bi-plug"></i> <?= trans('admin_starcomms.test_title') ?></h3>
            <p class="text-muted small"><?= trans('admin_starcomms.test_desc') ?></p>
            <form hx-post="/admin/starcomms/test" hx-target="#scTestResult" hx-swap="innerHTML" hx-indicator="#scTestSpinner">
                <?= csrf_field() ?>
                <input type="hidden" name="shard_url" value="<?= htmlspecialchars($cfg['shard_url']) ?>">
                <input type="hidden" name="api_key" value="<?= htmlspecialchars($cfg['api_key']) ?>">
                <button type="submit" class="btn btn-outline-secondary d-flex align-items-center gap-2">
                    <i class="bi bi-lightning"></i> <?= trans('admin_starcomms.test_btn') ?>
                    <span class="spinner-grow spinner-grow-sm ms-1 htmx-indicator" id="scTestSpinner" role="status"></span>
                </button>
            </form>
            <div id="scTestResult" class="mt-2"></div>
        </div>
    </div>

    <!-- Leader Net Settings -->
    <div class="card shadow-sm mb-4">
        <div class="card-header">
            <h2 class="card-title h5 mb-0"><i class="bi bi-star-fill"></i> <?= trans('admin_starcomms.leader_net_title') ?></h2>
        </div>
        <div class="card-body">
            <p class="text-muted small"><?= trans('admin_starcomms.leader_net_desc') ?></p>
            <form hx-post="/admin/starcomms/rename-leader-net" hx-target="#leaderNetRenameResult" hx-swap="innerHTML" class="row g-3 align-items-end">
                <?= csrf_field() ?>
                <div class="col-md-8">
                    <label class="form-label fw-bold"><?= trans('admin_starcomms.leader_net_name') ?></label>
                    <input type="text" class="form-control" name="leader_net_name"
                        value="<?= htmlspecialchars($cfg['leader_net_name'] ?: 'Squad Leaders') ?>"
                        placeholder="Squad Leaders">
                    <div class="form-text">
                        <?= trans('admin_starcomms.leader_net_name_help') ?>
                        <?php if (!empty($cfg['leader_net_uid'])): ?>
                            <br><span class="badge bg-success"><i class="bi bi-check-circle"></i> <?= trans('admin_starcomms.leader_net_active') ?></span>
                            <code class="small"><?= htmlspecialchars($cfg['leader_net_uid']) ?></code>
                        <?php else: ?>
                            <br><span class="badge bg-secondary"><?= trans('admin_starcomms.leader_net_not_created') ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-outline-primary w-100" <?= empty($cfg['leader_net_uid']) ? 'disabled' : '' ?>>
                        <i class="bi bi-pencil"></i> <?= trans('admin_starcomms.leader_net_rename_btn') ?>
                    </button>
                </div>
            </form>
            <div id="leaderNetRenameResult" class="mt-2"></div>
        </div>
    </div>

    <!-- Help / links -->
    <div class="card shadow-sm">
        <div class="card-header">
            <h2 class="card-title h5 mb-0"><i class="bi bi-info-circle"></i> <?= trans('admin_starcomms.help_title') ?></h2>
        </div>
        <div class="card-body">
            <p class="small text-muted"><?= trans('admin_starcomms.help_desc') ?></p>
            <ul class="list-unstyled small">
                <li><a href="https://www.star-comms.org/api-docs.html" target="_blank" rel="noopener"><?= trans('admin_starcomms.help_api_docs') ?></a></li>
                <li><a href="https://www.star-comms.org/self-hosted-setup.html" target="_blank" rel="noopener"><?= trans('admin_starcomms.help_self_hosted') ?></a></li>
                <li><a href="https://www.star-comms.org/central-hosted-shards.html" target="_blank" rel="noopener"><?= trans('admin_starcomms.help_central_hosted') ?></a></li>
            </ul>
        </div>
    </div>
</div>