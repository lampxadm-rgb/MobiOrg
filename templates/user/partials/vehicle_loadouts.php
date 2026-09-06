<?php
/**
 * Vehicle Loadouts partial — Erkul.games URL model.
 *
 * Variables passed from VehicleController::loadouts():
 * - $scwVehicleId      int    scw_vehicles.id
 * - $userVehicleId     int    users_vehicles.id (0 if not owner)
 * - $loadouts          array  [{id, name, erkul_url, owner_name, is_owner}, ...]
 * - $selectedLoadoutId ?int   currently selected loadout id (null = default)
 * - $selectedErkulUrl  string currently selected loadout's Erkul URL
 * - $selectedIsOwner   bool   whether the selected loadout is owned by current user
 * - $isAdmin           bool   whether current user is admin
 */
?>
<div id="loadouts-partial" class="loadouts-partial">
    <!-- Loadout selector -->
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <label for="loadout-selector" class="form-label mb-0 text-muted">
            <i class="bi bi-collection"></i> <?= trans('vehicles.loadout_select_label') ?>
        </label>
        <select id="loadout-selector" class="form-select form-select-sm" style="width: auto;"
                data-vehicle-id="<?= (int)$scwVehicleId ?>"
                data-user-vehicle-id="<?= (int)$userVehicleId ?>">
            <option value="0"><?= trans('vehicles.loadout_default') ?></option>
            <?php
            $myLoadouts = array_filter($loadouts, fn($lo) => $lo['is_owner']);
            $otherLoadouts = array_filter($loadouts, fn($lo) => !$lo['is_owner']);
            ?>
            <?php if (!empty($myLoadouts)): ?>
                <optgroup label="<?= trans('vehicles.loadout_my_group') ?>">
                    <?php foreach ($myLoadouts as $lo): ?>
                        <option value="<?= (int)$lo['id'] ?>" <?= $selectedLoadoutId === $lo['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($lo['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endif; ?>
            <?php if (!empty($otherLoadouts)): ?>
                <optgroup label="<?= trans('vehicles.loadout_others_group') ?>">
                    <?php foreach ($otherLoadouts as $lo): ?>
                        <option value="<?= (int)$lo['id'] ?>" <?= $selectedLoadoutId === $lo['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($lo['name']) ?> (<?= htmlspecialchars($lo['owner_name'] ?? '?') ?>)
                        </option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endif; ?>
        </select>

        <!-- Add new loadout -->
        <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#loadout-edit-modal" data-mode="add">
            <i class="bi bi-plus-circle"></i> <?= trans('vehicles.loadout_add') ?>
        </button>

        <?php if ($selectedLoadoutId !== null): ?>
            <!-- Edit selected loadout (owner only) -->
            <?php if ($selectedIsOwner): ?>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#loadout-edit-modal" data-mode="edit"
                        data-loadout-id="<?= (int)$selectedLoadoutId ?>" data-loadout-name="<?= htmlspecialchars($selectedLoadoutName ?? '') ?>" data-loadout-url="<?= htmlspecialchars($selectedErkulUrl) ?>">
                    <i class="bi bi-pencil"></i> <?= trans('vehicles.loadout_edit') ?>
                </button>
            <?php endif; ?>

            <!-- Save As (copy to own) -->
            <?php if (!$selectedIsOwner): ?>
                <button type="button" class="btn btn-sm btn-outline-primary" id="loadout-saveas-btn"
                        data-loadout-id="<?= (int)$selectedLoadoutId ?>">
                    <i class="bi bi-files"></i> <?= trans('vehicles.loadout_save_as') ?>
                </button>
            <?php endif; ?>

            <!-- Delete (owner or admin) -->
            <?php if ($selectedIsOwner || $isAdmin): ?>
                <button type="button" class="btn btn-sm btn-outline-danger" id="loadout-delete-btn"
                        data-loadout-id="<?= (int)$selectedLoadoutId ?>">
                    <i class="bi bi-trash"></i> <?= trans('vehicles.delete_title') ?>
                </button>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Selected loadout URL display -->
    <?php if ($selectedLoadoutId !== null && !empty($selectedErkulUrl)): ?>
        <div class="alert alert-info d-flex align-items-center gap-2">
            <i class="bi bi-link-45deg fs-5"></i>
            <div class="flex-grow-1 text-truncate">
                <a href="<?= htmlspecialchars($selectedErkulUrl) ?>" target="_blank" rel="noopener noreferrer" class="alert-link">
                    <?= trans('vehicles.loadout_open_erkul') ?>
                </a>
            </div>
            <a href="<?= htmlspecialchars($selectedErkulUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-primary">
                <i class="bi bi-box-arrow-up-right"></i> <?= trans('vehicles.loadout_open_erkul') ?>
            </a>
        </div>
    <?php elseif ($selectedLoadoutId !== null && empty($selectedErkulUrl)): ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle"></i> <?= trans('vehicles.loadout_no_url') ?>
        </div>
    <?php else: ?>
        <div class="text-muted small">
            <i class="bi bi-info-circle"></i>
            <?= trans('vehicles.loadout_no_selection') ?>
            <a href="https://erkul.games/calculator" target="_blank" rel="noopener noreferrer">erkul.games/calculator</a>
        </div>
    <?php endif; ?>

    <!-- Hidden data for JS -->
    <input type="hidden" id="loadout-vehicle-id" value="<?= (int)$scwVehicleId ?>">
    <input type="hidden" id="loadout-user-vehicle-id" value="<?= (int)$userVehicleId ?>">
</div>

<!-- Add/Edit Modal -->
<div class="modal fade" id="loadout-edit-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="loadout-edit-form">
                <div class="modal-header">
                    <h5 class="modal-title" id="loadout-edit-title"><?= trans('vehicles.loadout_add') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="loadout-edit-mode" value="add">
                    <input type="hidden" id="loadout-edit-id" value="0">
                    <div class="mb-3">
                        <label for="loadout-edit-name" class="form-label"><?= trans('vehicles.loadout_name') ?></label>
                        <input type="text" class="form-control" id="loadout-edit-name" maxlength="100" required>
                    </div>
                    <div class="mb-3">
                        <label for="loadout-edit-url" class="form-label"><?= trans('vehicles.loadout_erkul_url') ?></label>
                        <input type="url" class="form-control" id="loadout-edit-url" placeholder="https://erkul.games/calculator?u=..." required>
                        <div class="form-text"><?= trans('vehicles.loadout_erkul_url_help') ?></div>
                    </div>
                </div>
            </form>
            <!-- modal-footer is a DIRECT child of modal-content (outside the form):
                 a <form> wrapping body+footer breaks Bootstrap's flex chain and
                 clips the footer on small viewports. The Save button is attached
                 to the form via the form="loadout-edit-form" attribute. -->
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('vehicles.loadout_cancel') ?></button>
                <button type="submit" class="btn btn-primary" form="loadout-edit-form"><?= trans('vehicles.loadout_save') ?></button>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    const partial = document.getElementById('loadouts-partial');
    if (!partial) return;

    const vehicleId = <?= (int)$scwVehicleId ?>;
    const userVehicleId = <?= (int)$userVehicleId ?>;
    const isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;

    // CSRF token from meta tag
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';

    // Reload the partial via HTMX
    function reloadPartial() {
        htmx.ajax('GET', '/vehicles/' + vehicleId + '/loadouts?uvid=' + userVehicleId, {
            target: '#loadouts-container',
            swap: 'innerHTML'
        });
    }

    // Select loadout (dropdown change)
    const selector = document.getElementById('loadout-selector');
    if (selector) {
        selector.addEventListener('change', function() {
            const loadoutId = parseInt(this.value, 10);
            fetch('/vehicles/loadouts/select', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-Token': csrfToken
                },
                body: 'user_vehicle_id=' + userVehicleId + '&loadout_id=' + loadoutId
            }).then(() => reloadPartial());
        });
    }

    // Modal setup (add/edit)
    const editModal = document.getElementById('loadout-edit-modal');
    if (editModal) {
        editModal.addEventListener('show.bs.modal', function(e) {
            const btn = e.relatedTarget;
            const mode = btn?.dataset.mode || 'add';
            const modalTitle = document.getElementById('loadout-edit-title');
            const modeField = document.getElementById('loadout-edit-mode');
            const idField = document.getElementById('loadout-edit-id');
            const nameField = document.getElementById('loadout-edit-name');
            const urlField = document.getElementById('loadout-edit-url');

            if (mode === 'edit') {
                modalTitle.textContent = <?= json_encode(trans('vehicles.loadout_edit')) ?>;
                modeField.value = 'edit';
                idField.value = btn.dataset.loadoutId || '0';
                nameField.value = btn.dataset.loadoutName || '';
                urlField.value = btn.dataset.loadoutUrl || '';
            } else {
                modalTitle.textContent = <?= json_encode(trans('vehicles.loadout_add')) ?>;
                modeField.value = 'add';
                idField.value = '0';
                nameField.value = '';
                urlField.value = '';
            }
        });

        // Form submit
        const form = document.getElementById('loadout-edit-form');
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            const mode = document.getElementById('loadout-edit-mode').value;
            const name = document.getElementById('loadout-edit-name').value.trim();
            const url = document.getElementById('loadout-edit-url').value.trim();
            const id = document.getElementById('loadout-edit-id').value;

            if (!name || !url) return;

            const endpoint = mode === 'edit' ? '/vehicles/loadouts/update' : '/vehicles/loadouts/save';
            const params = new URLSearchParams();
            params.append('name', name);
            params.append('erkul_url', url);
            if (mode === 'edit') {
                params.append('loadout_id', id);
            } else {
                params.append('vehicle_id', vehicleId);
            }

            fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-Token': csrfToken
                },
                body: params.toString()
            })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    bootstrap.Modal.getInstance(editModal).hide();
                    reloadPartial();
                } else {
                    alert(data.error || 'Error');
                }
            });
        });
    }

    // Save As button
    const saveAsBtn = document.getElementById('loadout-saveas-btn');
    if (saveAsBtn) {
        saveAsBtn.addEventListener('click', function() {
            const sourceId = this.dataset.loadoutId;
            const newName = prompt(<?= json_encode(trans('vehicles.loadout_save_as_prompt')) ?>);
            if (!newName || !newName.trim()) return;

            const params = new URLSearchParams();
            params.append('source_loadout_id', sourceId);
            params.append('new_name', newName.trim());

            fetch('/vehicles/loadouts/save-as', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-Token': csrfToken
                },
                body: params.toString()
            })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    reloadPartial();
                } else {
                    alert(data.error || 'Error');
                }
            });
        });
    }

    // Delete button
    const deleteBtn = document.getElementById('loadout-delete-btn');
    if (deleteBtn) {
        deleteBtn.addEventListener('click', function() {
            if (!confirm(<?= json_encode(trans('vehicles.loadout_confirm_delete')) ?>)) return;
            const loadoutId = this.dataset.loadoutId;

            const params = new URLSearchParams();
            params.append('loadout_id', loadoutId);

            fetch('/vehicles/loadouts/delete', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-Token': csrfToken
                },
                body: params.toString()
            })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    reloadPartial();
                } else {
                    alert(data.error || 'Error');
                }
            });
        });
    }
})();
</script>