<?php
// Variables: $event, $participants, $assignmentsMap, $userVehiclesMap, $locations
$groupedLocations = [];
foreach (($locations ?? []) as $loc) {
    $type = (string)($loc['type'] ?? '');
    $groupKey = (string)($loc['parent_name'] ?? '');
    if ($type === '' || !isset($loc['id'])) {
        continue;
    }
    $groupedLocations[$groupKey][] = $loc;
}
// Pre-compute current location label/value for each participant (for pre-selection)
$currentLocLabels = [];
$currentLocVals = [];
foreach ($participants as $p) {
    $uid = $p['user_id'];
    $assigned = $assignmentsMap[$uid] ?? null;
    $currentLocLabels[$uid] = '';
    $currentLocVals[$uid] = '';
    if ($assigned && $assigned['location_type'] && $assigned['location_id']) {
        $currentLocVals[$uid] = $assigned['location_type'] . '_' . $assigned['location_id'];
        foreach (($locations ?? []) as $loc) {
            if ($assigned['location_type'] === (string)($loc['type'] ?? '') && (int)$assigned['location_id'] === (int)$loc['id']) {
                $currentLocLabels[$uid] = \App\Service\ScwService::formatLocationLabel($loc['name'], $loc['parent_name'] ?? '');
                break;
            }
        }
    }
}
?>
<div class="card shadow-sm border-0" id="assignments-container"> <!-- ID outer per HTMX swap -->
    <div class="card-header bg-primary text-white">
        <h5 class="mb-0"><i class="bi bi-rocket-takeoff"></i> <?= trans('events.assignments.header') ?></h5>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-striped mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th style="width: 25%;"><?= trans('events.assignments.pilot') ?></th>
                        <th style="width: 65%;"><?= trans('events.assignments.vehicle_location') ?></th>
                        <th style="width: 10%;" class="text-end"><?= trans('events.assignments.action') ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($participants)): ?>
                    <tr>
                        <td colspan="3" class="text-center text-muted py-4"><?= trans('events.assignments.no_participants') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($participants as $p): ?>
                        <?php 
                            $uid = $p['user_id'];
                            $name = htmlspecialchars($p['username'] ?: ($p['discord_nick'] ?: ($p['display_name'] ?: $p['discord_name'])));
                            $assigned = $assignmentsMap[$uid] ?? null;
                            $uVehicles = $userVehiclesMap[$uid] ?? [];
                        ?>
                        <tr>
                            <td class="fw-bold">
                                <?= $name ?>
                            </td>
                            <td>
                                <?php if (empty($uVehicles)): ?>
                                    <span class="text-muted small"><?= trans('events.assignments.no_vehicles') ?></span>
                                <?php else: ?>
                                    <form hx-post="/events/assignments/assign" hx-target="#assignments-container" hx-swap="outerHTML" class="row gx-2 gy-1 align-items-center m-0">
                                        <input type="hidden" name="event_id" value="<?= $event['id'] ?>">
                                        <input type="hidden" name="user_id" value="<?= $uid ?>">
                                        
                                        <div class="col-sm-6">
                                            <select name="vehicle_id" class="form-select form-select-sm" required onchange="if(this.form.vehicle_id.value && this.form.location.value) this.form.requestSubmit();">
                                                <option value=""><?= trans('events.assignments.select_ship') ?></option>
                                                <?php foreach ($uVehicles as $v): ?>
                                                    <option value="<?= $v->vehicle_id ?>" <?= ($assigned && $assigned['vehicle_id'] == $v->vehicle_id) ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($v->vehicle_name) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        
                                        <div class="col-sm-6">
                                            <div class="position-relative autocomplete-wrap">
                                                <input type="text" class="form-control form-control-sm autocomplete-input evt-loc-autocomplete-input" id="loc_search_<?= (int)$uid ?>"
                                                       placeholder="<?= trans('events.assignments.search_location') ?>" autocomplete="off" required
                                                       data-dropdown="#loc_dropdown_<?= (int)$uid ?>" data-hidden="#loc_hidden_<?= (int)$uid ?>"
                                                       value="<?= htmlspecialchars($currentLocLabels[$uid] ?? '') ?>">
                                                <input type="hidden" name="location" id="loc_hidden_<?= (int)$uid ?>" value="<?= htmlspecialchars($currentLocVals[$uid] ?? '') ?>">
                                                <div class="dropdown-menu autocomplete-dropdown" id="loc_dropdown_<?= (int)$uid ?>"
                                                     style="max-height: 250px; overflow-y: auto;">
                                                    <?php foreach ($groupedLocations as $groupLabel => $locs): ?>
                                                        <div class="dropdown-header small fw-bold text-muted px-2 py-1"><?= htmlspecialchars($groupLabel) ?></div>
                                                        <?php foreach ($locs as $loc): ?>
                                                            <?php $type = (string)($loc['type'] ?? ''); ?>
                                                            <?php $val = $type . '_' . $loc['id']; ?>
                                                            <?php $locLabel = \App\Service\ScwService::formatLocationLabel($loc['name'], $loc['parent_name'] ?? ''); ?>
                                                            <a href="#" class="dropdown-item autocomplete-option py-1"
                                                               data-id="<?= htmlspecialchars($val) ?>"
                                                               data-name="<?= htmlspecialchars($locLabel) ?>">
                                                                <?= htmlspecialchars($locLabel) ?>
                                                            </a>
                                                        <?php endforeach; ?>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </form>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($assigned): ?>
                                    <form hx-post="/events/assignments/remove" hx-target="#assignments-container" hx-swap="outerHTML" class="m-0">
                                        <input type="hidden" name="event_id" value="<?= $event['id'] ?>">
                                        <input type="hidden" name="user_id" value="<?= $uid ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="<?= trans('events.assignments.remove') ?>">
                                            <i class="bi bi-x-circle"></i>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge bg-secondary"><?= trans('events.assignments.empty') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script>
document.querySelectorAll('.evt-loc-autocomplete-input').forEach(function(input) {
    if (input.dataset.bound) return;
    input.dataset.bound = '1';
    var ddSelector = input.getAttribute('data-dropdown');
    var hiddenSelector = input.getAttribute('data-hidden');
    var dropdown = document.querySelector(ddSelector);
    var hiddenInput = document.querySelector(hiddenSelector);
    if (!dropdown || !hiddenInput) return;
    var options = dropdown.querySelectorAll('.autocomplete-option');
    var justSelected = false;

    function filterAndShow() {
        if (justSelected) { justSelected = false; return; }
        var val = (input.value || '').toLowerCase().trim();
        options.forEach(function(opt) {
            var name = (opt.getAttribute('data-name') || '').toLowerCase();
            opt.style.display = name.indexOf(val) !== -1 ? '' : 'none';
        });
        // Use position: fixed to escape overflow containers (e.g. .table-responsive)
        var rect = input.getBoundingClientRect();
        dropdown.style.position = 'fixed';
        dropdown.style.top = rect.bottom + 'px';
        dropdown.style.left = rect.left + 'px';
        dropdown.style.width = rect.width + 'px';
        dropdown.style.zIndex = '1060';
        dropdown.classList.add('show');
    }
    function hideDropdown() { dropdown.classList.remove('show'); }

    // Hide on scroll/resize (position: fixed doesn't follow the input)
    function hideOnScroll(e) {
        if (dropdown.contains(e.target)) return;
        hideDropdown();
    }
    window.addEventListener('scroll', hideOnScroll, true);
    window.addEventListener('resize', hideDropdown);

    input.addEventListener('focus', filterAndShow);
    input.addEventListener('click', filterAndShow);
    input.addEventListener('input', filterAndShow);
    input.addEventListener('input', function() {
        var currentText = input.value.trim();
        var matched = false;
        options.forEach(function(opt) {
            if (opt.getAttribute('data-name') === currentText) { matched = true; }
        });
        if (!matched) { hiddenInput.value = ''; }
    });

    options.forEach(function(opt) {
        opt.addEventListener('click', function(e) {
            e.preventDefault();
            input.value = opt.getAttribute('data-name');
            if (hiddenInput) { hiddenInput.value = opt.getAttribute('data-id'); }
            justSelected = true;
            hideDropdown();
            input.focus();
            // Auto-submit if vehicle is also selected
            var form = input.closest('form');
            if (form) {
                var vehicleSelect = form.querySelector('[name="vehicle_id"]');
                if (vehicleSelect && vehicleSelect.value && hiddenInput.value) {
                    form.requestSubmit();
                }
            }
        });
    });

    document.addEventListener('click', function(e) {
        if (!input.contains(e.target) && !dropdown.contains(e.target)) hideDropdown();
    });

    input.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') { hideDropdown(); }
        else if (e.key === 'Enter') {
            var firstVisible = null;
            options.forEach(function(opt) {
                if (opt.style.display !== 'none' && !firstVisible) firstVisible = opt;
            });
            if (firstVisible && dropdown.classList.contains('show')) {
                e.preventDefault();
                firstVisible.click();
            }
        }
    });
});
</script>
