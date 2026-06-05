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
                            <input type="text" name="channel_id" id="channelId" required class="form-control" placeholder="Es. 123456789012345678" maxlength="20">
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
                                <div class="col-6 col-md-2 text-truncate" title="<?= htmlspecialchars($cat->channel_id ?? ''); ?>">
                                    <span class="text-muted small"><?= trans('admin_events.channel_id'); ?></span><br>
                                    <span><?= htmlspecialchars($cat->channel_id ?? ''); ?></span>
                                </div>
                                <div class="col-6 col-md-1">
                                    <span class="text-muted small"><?= trans('admin_events.credits'); ?></span><br>
                                    <?= htmlspecialchars((string)($cat->credits ?? '0')); ?>
                                </div>
                                <div class="col-6 col-md-2">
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
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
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
    const channelId = document.getElementById('channelId');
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
    });

    editBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            categoryId.value = this.dataset.id;
            categoryName.value = this.dataset.category;
            channelId.value = this.dataset.channel;
            credits.value = this.dataset.credits;
            percentage.value = this.dataset.percentage;
            sellGroupSwitch.checked = (String(this.dataset.sellGroup) === '1');
            
            document.getElementById('allowJoinSwitch').checked = (String(this.dataset.allowJoin) === '1');
            document.getElementById('allowMaybeSwitch').checked = (String(this.dataset.allowMaybe) === '1');
            document.getElementById('allowDeclineSwitch').checked = (String(this.dataset.allowDecline) === '1');
            document.getElementById('allowRemoveSwitch').checked = (String(this.dataset.allowRemove) === '1');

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
        
        var collapse = bootstrap.Collapse.getInstance(collapseForm);
        if (collapse) {
            collapse.hide();
        }
    });
});
</script>
