<?php
/**
 * Vehicle driving licences — single page.
 *
 * Variables:
 * @var array<int, array<string, mixed>> $licences          all licence rows
 * @var array<int, array<int, array<string, mixed>>> $vehiclesByLicence licence_id => vehicle rows (id, name)
 * @var array<int, bool> $myLicenceIds                       licence ids held by the current user
 * @var bool $canManage                                       ADMIN (CRUD)
 * @var bool $canAssign                                       ADMIN or enabled Discord role
 *
 * Also includes (modals, only rendered when needed):
 * - licence_form.php        create/edit modal (ADMIN)
 * - licence_assign_modal.php assign/revoke modal (ADMIN + assigners)
 * Uses App\Service\LicenceService for labels.
 */
use App\Service\LicenceService;

$service = new LicenceService();
?>
<div class="container">

    <!-- Header -->
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-2">
        <h1 class="h3 mb-0"><i class="bi bi-patch-check me-2"></i><?= trans('licences.title') ?></h1>
        <?php if ($canManage): ?>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#licenceFormModal"
                    onclick="resetLicenceForm()">
                <i class="bi bi-plus-lg me-1"></i><?= trans('licences.new_licence') ?>
            </button>
        <?php endif; ?>
    </div>

    <!-- Catalogue -->
    <?php if ($licences === []): ?>
        <div class="alert alert-info"><?= trans('licences.empty') ?></div>
    <?php else: ?>
        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
            <?php foreach ($licences as $licence): ?>
                <?php
                $lid = (int)$licence['id'];
                $vehicles = $vehiclesByLicence[$lid] ?? [];
                $isAuto = ($licence['assignment_type'] ?? 'manual') === 'auto';
                $mine = !empty($myLicenceIds[$lid]);
                ?>
                <div class="col">
                    <div class="card h-100 <?= $mine ? 'border-primary' : '' ?>">
                        <div class="card-body">
                            <div class="d-flex align-items-start gap-3 mb-2">
                                <span class="flex-shrink-0 d-inline-flex align-items-center justify-content-center rounded fs-3"
                                      style="width: 56px; height: 56px;">
                                    <i class="bi <?= htmlspecialchars($licence['icon']) ?>"></i>
                                </span>
                                <div class="flex-grow-1">
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <span class="badge bg-primary"><?= htmlspecialchars($licence['code']) ?></span>
                                        <h5 class="card-title mb-0"><?= htmlspecialchars($licence['name']) ?></h5>
                                        <?php if ($mine): ?>
                                            <span class="badge bg-success" title="<?= trans('licences.your_licence') ?>">
                                                <i class="bi bi-check2-circle me-1"></i><?= trans('licences.your_licence') ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($licence['description'])): ?>
                                        <p class="card-text text-muted small mt-1 mb-0"><?= nl2br(htmlspecialchars($licence['description'])) ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <hr class="my-2">

                            <!-- Vehicle coverage -->
                            <div class="small">
                                <span class="fw-bold"><?= trans('licences.vehicles_covered') ?>:</span>
                                <?php if ($isAuto): ?>
                                    <!-- Auto filter summary -->
                                    <div class="mt-1">
                                        <span class="badge text-bg-light border"><?= trans('licences.type_auto') ?></span>
                                        <?php
                                        $careers = $service->jsonArray($licence['career_filter'] ?? []);
                                        $roles = $service->jsonArray($licence['role_filter'] ?? []);
                                        $sizes = array_map('intval', $service->jsonArray($licence['size_filter'] ?? []));
                                        $parts = [];
                                        if ($careers !== []) {
                                            $parts[] = trans('licences.careers') . ': ' . htmlspecialchars(implode(', ', $careers));
                                        }
                                        if ($roles !== []) {
                                            $parts[] = trans('licences.roles') . ': ' . htmlspecialchars(implode(', ', $roles));
                                        }
                                        if ($sizes !== []) {
                                            $labels = array_map(fn($s) => trans('licences.size_' . (LicenceService::SIZE_CLASSES[$s] ?? 'small')), $sizes);
                                            $parts[] = trans('licences.sizes') . ': ' . htmlspecialchars(implode(', ', $labels));
                                        }
                                        ?>
                                        <div class="text-muted mt-1"><?= implode(' &middot; ', $parts) ?></div>
                                    </div>
                                <?php endif; ?>
                                <div class="text-muted mt-1">
                                    <i class="bi bi-collection me-1"></i>
                                    <?= count($vehicles) ?> <?= trans('licences.vehicles_count') ?>
                                    <?php if ($vehicles !== []): ?>— <?= htmlspecialchars(implode(', ', array_slice(array_column($vehicles, 'name'), 0, 3))) ?>
                                        <?php if (count($vehicles) > 3): ?> <span class="text-muted"><?= str_replace(':count', (string)(count($vehicles) - 3), trans('licences.and_others')) ?></span><?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php if ($canManage || $canAssign): ?>
                            <div class="card-footer d-flex gap-2 justify-content-end">
                                <?php if ($canManage): ?>
                                    <button class="btn btn-sm btn-outline-secondary"
                                            onclick="editLicence(<?= json_encode([
                                                'id' => $lid,
                                                'code' => $licence['code'],
                                                'name' => $licence['name'],
                                                'description' => $licence['description'] ?? '',
                                                'icon' => $licence['icon'],
                                                'assignment_type' => $licence['assignment_type'],
                                                'vehicle_ids' => array_map('intval', $service->jsonArray($licence['vehicle_ids'] ?? [])),
                                                'vehicle_names' => array_column($vehicles, 'name', 'id'),
                                                'career_filter' => $careers ?? [],
                                                'role_filter' => $roles ?? [],
                                                'size_filter' => $sizes ?? [],
                                            ], JSON_UNESCAPED_UNICODE) ?>)">
                                        <i class="bi bi-pencil me-1"></i><?= trans('app.edit') ?>
                                    </button>
                                    <form method="post" action="/licences/delete" class="d-inline"
                                          onsubmit="return confirm(<?= htmlspecialchars(json_encode(trans('licences.confirm_delete'), JSON_UNESCAPED_UNICODE)) ?>)">
                                        <?php require __DIR__ . '/../partials/form_csrf.php'; ?>
                                        <input type="hidden" name="licence_id" value="<?= $lid ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-trash me-1"></i><?= trans('app.delete') ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canAssign): ?>
                                    <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#licenceAssignModal"
                                            onclick="openAssignModal(<?= $lid ?>, <?= htmlspecialchars(json_encode($licence['name'], JSON_UNESCAPED_UNICODE)) ?>, <?= htmlspecialchars(json_encode($licence['code'])) ?>)">
                                        <i class="bi bi-person-plus me-1"></i><?= trans('licences.assign') ?>
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($canManage): ?>
        <?php $this->renderPartial('licences/partials/licence_form', [
            'availableVehicles' => $service->getSelectableVehicles(),
            'careers' => $service->getDistinctCareers(),
            'roles' => $service->getDistinctRoles(),
            'sizeClasses' => LicenceService::SIZE_CLASSES,
        ]); ?>
    <?php endif; ?>

    <?php if ($canAssign): ?>
        <?php $this->renderPartial('licences/partials/licence_assign_modal'); ?>
    <?php endif; ?>

</div>

<script>
(function() {
    var formModal = null;
    var formEl = null;

    function ensureForm() {
        formModal = document.getElementById('licenceFormModal');
        formEl = document.getElementById('licence-form');
    }

    // Fill the create/edit modal with licence data (or reset it for creation)
    window.resetLicenceForm = function() {
        ensureForm();
        if (!formEl) return;
        formEl.reset();
        document.getElementById('licence-form-title').textContent = <?= json_encode(trans('licences.new_licence'), JSON_UNESCAPED_UNICODE) ?>;
        formEl.action = '/licences/create';
        document.getElementById('licence-id').value = '';
        // Clear manual vehicle rows and filters preview
        var c = document.getElementById('vehiclesContainer');
        if (c) c.innerHTML = '';
        var autoBox = document.getElementById('auto-preview');
        if (autoBox) autoBox.innerHTML = '';
        // Reset icon preview
        var iconSel = document.getElementById('licence-icon');
        var iconPrev = document.getElementById('licence-icon-preview');
        if (iconSel && iconPrev) iconPrev.className = 'bi ' + (iconSel.value || 'bi-card-checklist');
        setMode('manual');
    };

    window.editLicence = function(data) {
        ensureForm();
        if (!formEl) return;
        resetLicenceForm();
        document.getElementById('licence-form-title').textContent = <?= json_encode(trans('licences.edit_licence'), JSON_UNESCAPED_UNICODE) ?> + ' — ' + data.code;
        formEl.action = '/licences/update';
        document.getElementById('licence-id').value = data.id;
        document.getElementById('licence-code').value = data.code;
        document.getElementById('licence-name').value = data.name;
        document.getElementById('licence-description').value = data.description;
        var iconSel = document.getElementById('licence-icon');
        if (iconSel) {
            // Option may not exist in the curated list if it was set differently — add it
            if (data.icon && !iconSel.querySelector('option[value="' + data.icon + '"]')) {
                var opt = document.createElement('option');
                opt.value = data.icon; opt.textContent = data.icon;
                iconSel.appendChild(opt);
            }
            iconSel.value = data.icon;
            var iconPrev = document.getElementById('licence-icon-preview');
            if (iconPrev) iconPrev.className = 'bi ' + data.icon;
        }

        // Mode
        setMode(data.assignment_type || 'manual');

        // Manual vehicles: pre-render rows
        var container = document.getElementById('vehiclesContainer');
        if (container) {
            container.innerHTML = '';
            (data.vehicle_ids || []).forEach(function(vid) {
                var name = (data.vehicle_names && data.vehicle_names[vid]) ? data.vehicle_names[vid] : ('#' + vid);
                addVehicleRow(name, vid);
            });
        }

        // Auto filters: check the matching checkboxes (lookup by value — the
        // checkbox ids contain a hash of the value, ids may differ)
        ['career', 'role', 'size'].forEach(function(dim) {
            var values = data[dim + '_filter'] || [];
            values.forEach(function(v) {
                var cb = document.querySelector('input[name="' + dim + '_filter[]"][value="' + v + '"]');
                if (cb) cb.checked = true;
            });
        });
        refreshPreview();

        var modal = bootstrap.Modal.getInstance(formModal);
        if (!modal) modal = new bootstrap.Modal(formModal);
        modal.show();
    };

    // Add a manual vehicle row (name readonly + hidden id + trash)
    function addVehicleRow(name, id) {
        var container = document.getElementById('vehiclesContainer');
        if (!container) return;
        var row = document.createElement('div');
        row.className = 'input-group mb-2 vehicle-row';
        row.innerHTML =
            '<input type="text" class="form-control bg-body-tertiary" value="' + String(name).replace(/"/g, '&quot;') + '" readonly>' +
            '<input type="hidden" name="vehicle_ids[]" value="' + id + '">' +
            '<button class="btn btn-outline-danger" type="button" onclick="this.closest(\'.vehicle-row\').remove()"><i class="bi bi-trash"></i></button>';
        container.appendChild(row);
    }

    window.addVehicle = function() {
        var input = document.getElementById('vehicle-input');
        var hidden = document.getElementById('vehicle-input-hidden');
        var val = (input && input.value) ? input.value.trim() : '';
        var id = hidden ? hidden.value : '';
        if (!val || !id) {
            alert(<?= json_encode(trans('licences.errors.pick_vehicle_first'), JSON_UNESCAPED_UNICODE) ?>);
            return;
        }
        addVehicleRow(val, id);
        input.value = '';
        if (hidden) hidden.value = '';
    };

    // Switch manual/auto section visibility
    function setMode(mode) {
        var manual = document.getElementById('licence-mode-manual');
        var auto = document.getElementById('licence-mode-auto');
        if (manual) manual.style.display = (mode === 'manual') ? '' : 'none';
        if (auto) auto.style.display = (mode === 'auto') ? '' : 'none';
        // Radio sync
        var radio = document.querySelector('input[name="assignment_type"][value="' + mode + '"]');
        if (radio) radio.checked = true;
        refreshPreview();
    }

    // Live preview of the auto filter (HTMX target)
    function refreshPreview() {
        var autoBox = document.getElementById('auto-preview');
        if (autoBox && typeof htmx !== 'undefined') {
            htmx.trigger(autoBox, 'refresh-preview');
        }
    }

    // Icon live preview
    document.addEventListener('change', function(e) {
        if (e.target && e.target.id === 'licence-icon') {
            var prev = document.getElementById('licence-icon-preview');
            if (prev) prev.className = 'bi ' + (e.target.value || 'bi-card-checklist');
        }
        if (e.target && (e.target.name === 'career_filter[]' || e.target.name === 'role_filter[]' || e.target.name === 'size_filter[]')) {
            refreshPreview();
        }
        if (e.target && e.target.name === 'assignment_type') {
            setMode(e.target.value);
        }
    });

    // Autocomplete for the manual vehicle picker
    var acInput = document.getElementById('vehicle-input');
    if (acInput) {
        var dd = document.querySelector(acInput.getAttribute('data-dropdown'));
        var hidden = document.querySelector(acInput.getAttribute('data-hidden'));
        var options = dd ? dd.querySelectorAll('.autocomplete-option') : [];
        var justSelected = false;

        function filterAndShow() {
            if (justSelected) { justSelected = false; return; }
            var val = (acInput.value || '').toLowerCase().trim();
            (options || []).forEach(function(opt) {
                var name = (opt.getAttribute('data-name') || '').toLowerCase();
                opt.style.display = name.indexOf(val) !== -1 ? '' : 'none';
            });
            if (dd) dd.classList.add('show');
        }
        function hide() { if (dd) dd.classList.remove('show'); }

        acInput.addEventListener('focus', filterAndShow);
        acInput.addEventListener('click', filterAndShow);
        acInput.addEventListener('input', filterAndShow);
        (options || []).forEach(function(opt) {
            opt.addEventListener('click', function(e) {
                e.preventDefault();
                acInput.value = opt.getAttribute('data-name');
                if (hidden) hidden.value = opt.getAttribute('data-id');
                justSelected = true;
                hide();
                acInput.focus();
            });
        });
        document.addEventListener('click', function(e) {
            if (!acInput.contains(e.target) && !(dd && dd.contains(e.target))) hide();
        });
        acInput.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                hide();
            } else if (e.key === 'Enter') {
                var first = null;
                (options || []).forEach(function(opt) {
                    if (opt.style.display !== 'none' && !first) first = opt;
                });
                if (first && dd && dd.classList.contains('show')) {
                    e.preventDefault();
                    first.click();
                }
            }
        });
    }
})();
</script>