<div class="row">
    <div class="col-12">
        <div class="collapse mb-4" id="collapseCategoriaForm">
            <div class="card shadow-sm">
                <div class="card-header ">
                    <h3 class="card-title h5 mb-0" id="formTitle"><?= trans('admin_events.add_edit_category'); ?></h3>
                </div>
                <div class="card-body">
                    <form method="post" action="/admin/events/save" id="settingsForm">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_category" id="formAction">
                        <input type="hidden" name="id" value="" id="categoryId">
                        <div class="mb-3">
                            <label class="form-label fw-bold"><?= trans('admin_events.category_name'); ?></label>
                            <input type="text" name="category" id="categoryName" required class="form-control" placeholder="Es. Mining Operation" maxlength="32">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold"><?= trans('admin_events.channel_id'); ?></label>
                            <select name="channel_id" id="channelId" required class="form-select">
                                <option value="" disabled selected><?= trans('admin_events.channel_loading'); ?></option>
                            </select>
                            <input type="text" id="channelIdFallback" class="form-control mt-2 d-none" placeholder="Es. 123456789012345678" maxlength="20">
                            <div id="channelIdError" class="form-text text-danger d-none"><?= trans('admin_events.channel_fetch_error'); ?></div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <label class="form-label fw-bold"><?= trans('admin_events.credits'); ?></label>
                                <input type="number" step="0.01" name="credits" id="credits" class="form-control" value="0">
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" role="switch" id="sellGroupSwitch" name="sell_group" value="1">
                                    <label class="form-check-label fw-bold" for="sellGroupSwitch"><?= trans('admin_events.sell_group'); ?></label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold"><?= trans('admin_events.percentage'); ?></label>
                                <input type="number" step="0.01" name="percentage" id="percentage" class="form-control" value="0">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold mb-2"><?= trans('admin_events.enabled_participation_buttons'); ?></label>
                            <div class="border rounded p-3">
                                <div class="row g-2">
                                    <div class="col-12 col-sm-6 col-md-3">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" role="switch" id="allowJoinSwitch" name="allow_join" value="1" checked>
                                            <label class="form-check-label text-success fw-bold" for="allowJoinSwitch"><i class="bi bi-check-circle"></i> <?= trans('admin_events.join'); ?></label>
                                        </div>
                                    </div>
                                    <div class="col-12 col-sm-6 col-md-3">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" role="switch" id="allowMaybeSwitch" name="allow_maybe" value="1">
                                            <label class="form-check-label text-warning fw-bold" for="allowMaybeSwitch"><i class="bi bi-question-circle"></i> <?= trans('admin_events.maybe'); ?></label>
                                        </div>
                                    </div>
                                    <div class="col-12 col-sm-6 col-md-3">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" role="switch" id="allowDeclineSwitch" name="allow_decline" value="1" checked>
                                            <label class="form-check-label text-danger fw-bold" for="allowDeclineSwitch"><i class="bi bi-x-circle"></i> <?= trans('admin_events.decline'); ?></label>
                                        </div>
                                    </div>
                                    <div class="col-12 col-sm-6 col-md-3">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" role="switch" id="allowRemoveSwitch" name="allow_remove" value="1" checked>
                                            <label class="form-check-label text-secondary fw-bold" for="allowRemoveSwitch"><i class="bi bi-trash"></i> <?= trans('admin_events.cancel'); ?></label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="shareableSwitch" name="shareable" value="1">
                                <label class="form-check-label fw-bold" for="shareableSwitch"><i class="bi bi-share"></i> <?= trans('events.category_shareable'); ?></label>
                            </div>
                            <div class="form-text"><?= trans('events.category_shareable_help'); ?></div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold mb-2"><?= trans('admin_events.enabled_roles'); ?></label>
                            <div class="roles-grid border rounded p-3" style="max-height: 200px; overflow-y: auto;">
                                <div class="row g-2">
                                    <?php foreach ($available_roles as $role): ?>
                                        <div class="col-12 col-sm-6 col-md-4">
                                            <div class="form-check">
                                                <input class="form-check-input role-radio" type="radio" name="roles[]" value="<?= htmlspecialchars($role->system_role); ?>" id="role_<?= htmlspecialchars($role->system_role); ?>">
                                                <label class="form-check-label" for="role_<?= htmlspecialchars($role->system_role); ?>">
                                                    <?= htmlspecialchars($role->discord_role_name); ?>
                                                </label>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary" id="submitBtn"><?= trans('admin_events.add_category'); ?></button>
                            <button type="button" class="btn btn-secondary" id="cancelEditBtn"><?= trans('app.cancel'); ?></button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-end">
                <h3 class="card-title h5 mb-0"><?= trans('admin_events.category_list'); ?></h3>
                <button class="btn btn-outline-primary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#collapseCategoriaForm" aria-expanded="false" aria-controls="collapseCategoriaForm" id="showAddFormBtn">
                    <?= trans('admin_events.add_category'); ?>
                </button>
            </div>
            <div class="list-group list-group-flush">
                <?php if (count($categories) > 0): ?>
                    <?php foreach ($categories as $cat): ?>
                        <div class="list-group-item py-3">
                            <div class="row align-items-center g-2">
                                <div class="col-12 col-md-2">
                                    <span class="text-muted small"><?= trans('admin_events.category'); ?></span><br>
                                    <strong><?= htmlspecialchars($cat->category ?? ''); ?></strong>
                                </div>
                                <div class="col-6 col-md-1 text-truncate" title="<?= htmlspecialchars($cat->channel_id ?? ''); ?>">
                                    <span class="text-muted small"><?= trans('admin_events.channel_id'); ?></span><br>
                                    <span class="channel-name-display" data-channel-id="<?= htmlspecialchars($cat->channel_id ?? ''); ?>"><?= htmlspecialchars($cat->channel_id ?? ''); ?></span>
                                </div>
                                <div class="col-6 col-md-1">
                                    <span class="text-muted small"><?= trans('admin_events.credits'); ?></span><br>
                                    <?= htmlspecialchars((string)($cat->credits ?? '0')); ?>
                                </div>
                                <div class="col-6 col-md-1">
                                    <span class="text-muted small"><?= trans('admin_events.sell_group'); ?></span><br>
                                    <?php if ($cat->sell_group == 1): ?>
                                        <span class="badge bg-success"><?= trans('admin_events.yes'); ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><?= trans('admin_events.no'); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="col-6 col-md-1">
                                    <span class="text-muted small">%</span><br>
                                    <?= htmlspecialchars((string)($cat->percentage ?? '0')); ?>%
                                </div>
                                <div class="col-12 col-md-2">
                                    <span class="text-muted small"><?= trans('admin_events.enabled_participation_buttons'); ?></span><br>
                                    <?php
                                    $hasBtn = false;
                                    if (!empty($cat->allow_join)) {
                                        echo '<span class="badge bg-success me-1 mb-1"><i class="bi bi-check-circle me-1"></i>' . trans('admin_events.join') . '</span>';
                                        $hasBtn = true;
                                    }
                                    if (!empty($cat->allow_maybe)) {
                                        echo '<span class="badge bg-warning me-1 mb-1"><i class="bi bi-question-circle me-1"></i>' . trans('admin_events.maybe') . '</span>';
                                        $hasBtn = true;
                                    }
                                    if (!empty($cat->allow_decline)) {
                                        echo '<span class="badge bg-danger me-1 mb-1"><i class="bi bi-x-circle me-1"></i>' . trans('admin_events.decline') . '</span>';
                                        $hasBtn = true;
                                    }
                                    if (!empty($cat->allow_remove)) {
                                        echo '<span class="badge bg-secondary me-1 mb-1"><i class="bi bi-trash me-1"></i>' . trans('admin_events.cancel') . '</span>';
                                        $hasBtn = true;
                                    }
                                    if (!empty($cat->shareable)) {
                                        echo '<span class="badge bg-primary me-1 mb-1"><i class="bi bi-share me-1"></i>' . trans('events.category_shareable') . '</span>';
                                        $hasBtn = true;
                                    }
                                    if (!$hasBtn) {
                                        echo '<span class="badge bg-secondary">' . trans('admin_events.none') . '</span>';
                                    }
                                    ?>
                                </div>
                                <div class="col-12 col-md-2">
                                    <span class="text-muted small"><?= trans('admin_events.roles'); ?></span><br>
                                    <?php 
                                    $cat_roles = $cat->getRolesArray();
                                    if (is_array($cat_roles) && count($cat_roles) > 0) {
                                        foreach ($cat_roles as $rId) {
                                            $roleName = $rId; // Fallback
                                            foreach ($available_roles as $ar) {
                                                if ($ar->system_role == $rId) {
                                                    $roleName = $ar->discord_role_name;
                                                    break;
                                                }
                                            }
                                            echo '<span class="badge bg-info me-1 mb-1">' . htmlspecialchars($roleName) . '</span>';
                                        }
                                    } else {
                                        echo '<span class="badge bg-secondary">' . trans('admin_events.none') . '</span>';
                                    }
                                    ?>
                                </div>
                                <div class="col-12 col-md-2 d-flex justify-content-md-end gap-2 mt-2 mt-md-0">
                                    <button class="btn btn-sm btn-outline-primary btn-edit" 
                                        data-id="<?= $cat->id; ?>"
                                        data-category="<?= htmlspecialchars($cat->category ?? ''); ?>"
                                        data-channel="<?= htmlspecialchars($cat->channel_id ?? ''); ?>"
                                        data-credits="<?= htmlspecialchars((string)($cat->credits ?? '0')); ?>"
                                        data-sell-group="<?= htmlspecialchars($cat->sell_group ?? ''); ?>"
                                        data-percentage="<?= htmlspecialchars((string)($cat->percentage ?? '0')); ?>"
                                        data-roles='<?= htmlspecialchars($cat->roles ?? '[]'); ?>'
                                        data-allow-join="<?= $cat->allow_join ? '1' : '0' ?>"
                                        data-allow-maybe="<?= $cat->allow_maybe ? '1' : '0' ?>"
                                        data-allow-decline="<?= $cat->allow_decline ? '1' : '0' ?>"
                                        data-allow-remove="<?= $cat->allow_remove ? '1' : '0' ?>"
                                        data-shareable="<?= !empty($cat->shareable) ? '1' : '0' ?>"
                                        data-bs-toggle="collapse" data-bs-target="#collapseCategoriaForm"
                                    ><?= trans('app.edit'); ?></button>
                                    <form method="post" action="/admin/events/delete" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= $cat->id; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="<?= trans('admin_events.confirm_delete'); ?>" data-confirm-btn-class="btn-danger" data-confirm-btn-text="<?= trans('app.delete'); ?>" data-confirm-title="<?= trans('app.delete'); ?>"><?= trans('app.delete'); ?></button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="list-group-item p-4 text-center text-muted">
                        <?= trans('admin_events.no_categories'); ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Voice Channels for Presence Monitoring -->
        <div class="card shadow-sm mt-4">
            <div class="card-header">
                <h3 class="card-title h5 mb-0"><i class="bi bi-mic"></i> <?= trans('admin_events.voice_channels_title'); ?></h3>
            </div>
            <div class="card-body">
                <p class="text-muted small"><?= trans('admin_events.voice_channels_desc'); ?></p>
                <form method="post" action="/admin/events/save-voice-channels" id="voiceChannelsForm">
                    <?= csrf_field() ?>
                    <div id="voiceChannelsList" class="border rounded p-3 mb-3" style="max-height: 300px; overflow-y: auto;">
                        <div class="text-center py-3">
                            <span class="spinner-grow spinner-grow-sm" role="status"></span>
                            <span class="ms-2"><?= trans('admin_events.channel_loading'); ?></span>
                        </div>
                    </div>
                    <div id="voiceChannelsFallback" class="d-none border rounded p-3 mb-3 text-danger">
                        <?= trans('admin_events.channel_fetch_error'); ?>
                    </div>
                    <button type="submit" class="btn btn-primary d-flex align-items-center gap-2">
                        <i class="bi bi-save"></i> <?= trans('admin_events.voice_channels_save'); ?>
                    </button>
                </form>
            </div>
        </div>

        <!-- Bot Event Settings -->
        <div class="card shadow-sm mt-4">
            <div class="card-header">
                <h3 class="card-title h5 mb-0"><i class="bi bi-gear"></i> <?= trans('admin_events.bot_config_title'); ?></h3>
            </div>
            <div class="card-body">
                <p class="text-muted small"><?= trans('admin_events.bot_config_desc'); ?></p>
                <form method="post" action="/admin/events/save-bot-config">
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold"><?= trans('admin_events.bot_config_event_presence'); ?></label>
                            <input type="number" step="0.1" min="0" max="100" name="event_presence" class="form-control" value="<?= htmlspecialchars((string)($bot_config['event_presence'] ?? 50)); ?>">
                            <div class="form-text"><?= trans('admin_events.bot_config_event_presence_help'); ?></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold"><?= trans('admin_events.bot_config_event_check_interval'); ?></label>
                            <input type="number" step="1" min="10" name="event_check_interval" class="form-control" value="<?= htmlspecialchars((string)($bot_config['event_check_interval'] ?? 60)); ?>">
                            <div class="form-text"><?= trans('admin_events.bot_config_event_check_interval_help'); ?></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold"><?= trans('admin_events.bot_config_events_cleanup_interval'); ?></label>
                            <input type="number" step="1" min="10" name="events_cleanup_interval" class="form-control" value="<?= htmlspecialchars((string)($bot_config['events_cleanup_interval'] ?? 300)); ?>">
                            <div class="form-text"><?= trans('admin_events.bot_config_events_cleanup_interval_help'); ?></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold"><?= trans('admin_events.bot_config_event_cleanup_delay_hours'); ?></label>
                            <input type="number" step="0.1" min="0" name="event_cleanup_delay_hours" class="form-control" value="<?= htmlspecialchars((string)($bot_config['event_cleanup_delay_hours'] ?? 24)); ?>">
                            <div class="form-text"><?= trans('admin_events.bot_config_event_cleanup_delay_hours_help'); ?></div>
                        </div>
                    </div>
                    <div class="mt-3">
                        <button type="submit" class="btn btn-primary d-flex align-items-center gap-2">
                            <i class="bi bi-save"></i> <?= trans('admin_events.bot_config_save'); ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // --- Discord Channel Dropdown ---
    const channelSelect = document.getElementById('channelId');
    const channelFallback = document.getElementById('channelIdFallback');
    const channelError = document.getElementById('channelIdError');
    let channelsLoaded = false;

    async function loadChannels() {
        try {
            const response = await fetch('/api/channels', {
                headers: { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '' }
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const data = await response.json();
            const channels = data.channels || [];

            // Clear placeholder
            channelSelect.innerHTML = '';

            if (channels.length === 0) {
                // Bot offline or no channels — show fallback text input
                channelSelect.classList.add('d-none');
                channelSelect.removeAttribute('required');
                channelFallback.classList.remove('d-none');
                channelFallback.setAttribute('required', '');
                channelFallback.name = 'channel_id';
                channelSelect.removeAttribute('name');
                channelError.classList.remove('d-none');
                return;
            }

            channelSelect.name = 'channel_id';
            channelSelect.setAttribute('required', '');

            // Add default placeholder option
            const defaultOpt = document.createElement('option');
            defaultOpt.value = '';
            defaultOpt.disabled = true;
            defaultOpt.selected = true;
            defaultOpt.textContent = '<?= trans('admin_events.channel_select'); ?>';
            channelSelect.appendChild(defaultOpt);

            // Only show text channels for event category configuration
            // (voice/stage channels will be used for a different configuration)
            const textChannels = channels.filter(c => c.type === 'text' || c.type === '0').sort((a, b) => a.name.localeCompare(b.name));

            textChannels.forEach(ch => {
                const opt = document.createElement('option');
                opt.value = ch.id;
                opt.textContent = '#' + ch.name;
                channelSelect.appendChild(opt);
            });

            channelsLoaded = true;

            // Resolve channel names in the category list
            const channelMap = {};
            channels.forEach(ch => { channelMap[ch.id] = ch.name; });
            document.querySelectorAll('.channel-name-display').forEach(el => {
                const cid = el.dataset.channelId;
                if (cid && channelMap[cid]) {
                    el.textContent = channelMap[cid];
                    el.closest('.text-truncate, [class*="text-truncate"]')?.setAttribute('title', cid);
                }
            });
        } catch (e) {
            // Bot unreachable — show fallback text input
            channelSelect.classList.add('d-none');
            channelSelect.removeAttribute('required');
            channelFallback.classList.remove('d-none');
            channelFallback.setAttribute('required', '');
            channelFallback.name = 'channel_id';
            channelSelect.removeAttribute('name');
            channelError.classList.remove('d-none');
        }
    }

    loadChannels();

    // --- Voice Channels Presence Checklist ---
    const voiceChannelsList = document.getElementById('voiceChannelsList');
    const voiceChannelsFallback = document.getElementById('voiceChannelsFallback');
    // Saved channel IDs passed from PHP
    const savedVoiceChannels = <?= json_encode($voice_channels ?? []); ?>;

    async function loadVoiceChannels() {
        try {
            const response = await fetch('/api/channels', {
                headers: { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '' }
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const data = await response.json();
            const channels = data.channels || [];

            const voiceChannels = channels.filter(c => c.type === 'voice' || c.type === '2').sort((a, b) => a.name.localeCompare(b.name));
            const stageChannels = channels.filter(c => c.type === 'stage' || c.type === '13').sort((a, b) => a.name.localeCompare(b.name));

            if (voiceChannels.length === 0 && stageChannels.length === 0) {
                voiceChannelsList.innerHTML = '<div class="text-muted text-center py-2">' + '<?= trans('admin_events.voice_channels_none'); ?>' + '</div>';
                return;
            }

            let html = '';

            if (voiceChannels.length > 0) {
                html += '<div class="fw-bold small text-muted mb-1"><i class="bi bi-mic"></i> <?= trans('admin_events.channel_type_voice'); ?></div>';
                html += '<div class="row g-2 mb-3">';
                voiceChannels.forEach(ch => {
                    const checked = savedVoiceChannels.includes(ch.id) ? 'checked' : '';
                    html += '<div class="col-12 col-sm-6 col-md-4">';
                    html += '  <div class="form-check">';
                    html += '    <input class="form-check-input voice-channel-check" type="checkbox" name="voice_channels[]" value="' + ch.id + '" id="vc_' + ch.id + '" ' + checked + '>';
                    html += '    <label class="form-check-label" for="vc_' + ch.id + '"><i class="bi bi-mic me-1"></i>' + ch.name + '</label>';
                    html += '  </div>';
                    html += '</div>';
                });
                html += '</div>';
            }

            if (stageChannels.length > 0) {
                html += '<div class="fw-bold small text-muted mb-1"><i class="bi bi-broadcast"></i> <?= trans('admin_events.channel_type_stage'); ?></div>';
                html += '<div class="row g-2">';
                stageChannels.forEach(ch => {
                    const checked = savedVoiceChannels.includes(ch.id) ? 'checked' : '';
                    html += '<div class="col-12 col-sm-6 col-md-4">';
                    html += '  <div class="form-check">';
                    html += '    <input class="form-check-input voice-channel-check" type="checkbox" name="voice_channels[]" value="' + ch.id + '" id="vc_' + ch.id + '" ' + checked + '>';
                    html += '    <label class="form-check-label" for="vc_' + ch.id + '"><i class="bi bi-broadcast me-1"></i>' + ch.name + '</label>';
                    html += '  </div>';
                    html += '</div>';
                });
                html += '</div>';
            }

            voiceChannelsList.innerHTML = html;
        } catch (e) {
            voiceChannelsList.classList.add('d-none');
            voiceChannelsFallback.classList.remove('d-none');
        }
    }

    loadVoiceChannels();

    // --- Edit / Add Form Logic ---
    const editBtns = document.querySelectorAll('.btn-edit');
    const cancelBtn = document.getElementById('cancelEditBtn');
    const submitBtn = document.getElementById('submitBtn');
    const formAction = document.getElementById('formAction');
    const categoryId = document.getElementById('categoryId');
    const formTitle = document.getElementById('formTitle');
    const collapseForm = document.getElementById('collapseCategoriaForm');
    const settingsForm = document.getElementById('settingsForm');
    const showAddFormBtn = document.getElementById('showAddFormBtn');
    
    const categoryName = document.getElementById('categoryName');
    const credits = document.getElementById('credits');
    const sellGroupSwitch = document.getElementById('sellGroupSwitch');
    const percentage = document.getElementById('percentage');
    const roleRadios = document.querySelectorAll('.role-radio');
    let lastCheckedRole = null;

    roleRadios.forEach(rb => {
        rb.addEventListener('click', function(e) {
            if (lastCheckedRole === this) {
                this.checked = false;
                lastCheckedRole = null;
            } else {
                lastCheckedRole = this;
            }
        });
    });

    showAddFormBtn.addEventListener('click', function() {
        settingsForm.reset();
        categoryId.value = '';
        formAction.value = 'add_category';
        submitBtn.textContent = '<?= trans('admin_events.add_category'); ?>';
        formTitle.textContent = '<?= trans('admin_events.add_category'); ?>';
        roleRadios.forEach(rb => rb.checked = false);
        lastCheckedRole = null;
        // Reset shareable switch
        document.getElementById('shareableSwitch').checked = false;
        // Reset channel dropdown
        if (channelsLoaded) {
            channelSelect.selectedIndex = 0;
        } else {
            channelFallback.value = '';
        }
    });

    editBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            categoryId.value = this.dataset.id;
            categoryName.value = this.dataset.category;
            // Set channel value (dropdown or fallback)
            if (channelsLoaded) {
                channelSelect.value = this.dataset.channel;
                if (!channelSelect.value) {
                    // Channel not in list — add a custom option
                    const customOpt = document.createElement('option');
                    customOpt.value = this.dataset.channel;
                    customOpt.textContent = this.dataset.channel;
                    channelSelect.insertBefore(customOpt, channelSelect.firstChild);
                    channelSelect.value = this.dataset.channel;
                }
            } else {
                channelFallback.value = this.dataset.channel;
            }
            credits.value = this.dataset.credits;
            percentage.value = this.dataset.percentage;
            sellGroupSwitch.checked = (String(this.dataset.sellGroup) === '1');
            
            document.getElementById('allowJoinSwitch').checked = (String(this.dataset.allowJoin) === '1');
            document.getElementById('allowMaybeSwitch').checked = (String(this.dataset.allowMaybe) === '1');
            document.getElementById('allowDeclineSwitch').checked = (String(this.dataset.allowDecline) === '1');
            document.getElementById('allowRemoveSwitch').checked = (String(this.dataset.allowRemove) === '1');
            document.getElementById('shareableSwitch').checked = (String(this.dataset.shareable) === '1');

            roleRadios.forEach(rb => rb.checked = false);
            lastCheckedRole = null;
            try {
                const roles = JSON.parse(this.dataset.roles);
                if (Array.isArray(roles) && roles.length > 0) {
                    const firstRole = roles[0];
                    const rb = document.querySelector(`.role-radio[value="${firstRole}"]`);
                    if (rb) {
                        rb.checked = true;
                        lastCheckedRole = rb;
                    }
                }
            } catch(e) {
                console.error("Error parsing roles JSON", e);
            }
            
            formAction.value = 'edit_category';
            submitBtn.textContent = '<?= trans('admin_events.update_category'); ?>';
            formTitle.textContent = '<?= trans('admin_events.edit_category'); ?>';
            
            // Scroll to top
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    });

    cancelBtn.addEventListener('click', function() {
        settingsForm.reset();
        categoryId.value = '';
        formAction.value = 'add_category';
        submitBtn.textContent = '<?= trans('admin_events.add_category'); ?>';
        formTitle.textContent = '<?= trans('admin_events.add_category'); ?>';
        roleRadios.forEach(rb => rb.checked = false);
        lastCheckedRole = null;
        // Reset channel dropdown
        if (channelsLoaded) {
            channelSelect.selectedIndex = 0;
        } else {
            channelFallback.value = '';
        }
        
        var collapse = bootstrap.Collapse.getInstance(collapseForm);
        if (collapse) {
            collapse.hide();
        }
    });
});
</script>
