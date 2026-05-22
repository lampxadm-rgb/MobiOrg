<?php
// Variables: $event, $participants, $assignmentsMap, $userVehiclesMap, $locations
$groupedLocations = [];
foreach (($locations ?? []) as $loc) {
    $type = (string)($loc['type'] ?? '');
    $groupLabel = (string)($loc['group_label'] ?? ucfirst($type));
    if ($type === '' || !isset($loc['id'])) {
        continue;
    }
    $groupedLocations[$groupLabel][] = $loc;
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
                                            <select name="location" class="form-select form-select-sm" required onchange="if(this.form.vehicle_id.value && this.form.location.value) this.form.requestSubmit();">
                                                <option value=""><?= trans('events.assignments.spawn') ?></option>
                                                <?php foreach ($groupedLocations as $groupLabel => $locs): ?>
                                                    <optgroup label="<?= htmlspecialchars($groupLabel) ?>">
                                                    <?php foreach ($locs as $loc): ?>
                                                        <?php $type = (string)($loc['type'] ?? ''); ?>
                                                        <?php $val = $type . '_' . $loc['id']; ?>
                                                        <option value="<?= htmlspecialchars($val) ?>" <?= ($assigned && $assigned['location_type'] === $type && (int)$assigned['location_id'] === (int)$loc['id']) ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($loc['name']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                    </optgroup>
                                                <?php endforeach; ?>
                                            </select>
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
