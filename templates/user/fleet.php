<div class="row">
    <div class="col-12">
        <?php
        $vehicleCount = count($fleet);
        $totalUnits = 0;
        foreach ($fleet as $entry) {
            $totalUnits += $entry['total'];
        }
        // Owners shown inline before truncating; the rest go into a per-row
        // Bootstrap collapse toggled by the "+N" badge.
        $visibleOwners = 5;

        // Owner badge markup renderer (shared by visible + collapsed sections).
        $renderOwner = function (array $owner): string {
            ob_start(); ?>
                                            <span class="d-inline-flex align-items-center gap-1">
                                                <a href="/profile?user_id=<?= $owner['user_id'] ?>" class="text-decoration-none fw-bold small">
                                                    <?= htmlspecialchars($owner['username']) ?>
                                                </a>
                                                <?php if ($owner['is_loaner']): ?>
                                                    <span class="badge bg-warning text-dark border border-warning" title="<?= trans('vehicles.loaner') ?>"><?= trans('vehicles.loaner') ?></span>
                                                <?php elseif ($owner['pledge']): ?>
                                                    <span class="badge bg-success"><?= trans('vehicles.pledge') ?></span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary"><?= trans('vehicles.in_game') ?></span>
                                                <?php endif; ?>
                                            </span>
            <?php return ob_get_clean();
        };
        ?>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 border-bottom pb-2 mb-3">
            <div class="d-flex gap-2 align-items-center flex-wrap">
                <a href="/vehicles" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left"></i> <?= trans('general.back') ?>
                </a>
                <form method="GET" action="/vehicles/fleet" class="d-flex gap-3 align-items-center ms-2" id="fleet-filters">
                    <div class="form-check mb-0">
                        <!-- hidden 0 + checkbox 1: unchecked checkboxes send nothing, the hidden field guarantees "0" reaches the query string (same pattern as the roles licence-assigner toggle) -->
                        <input type="hidden" name="loaners" value="0">
                        <input class="form-check-input" type="checkbox" name="loaners" value="1" id="fleetShowLoaners"
                               onchange="this.form.submit()" <?= $showLoaners ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="fleetShowLoaners"><?= trans('vehicles.fleet_show_loaners') ?></label>
                    </div>
                    <div class="form-check mb-0">
                        <input type="hidden" name="ingame" value="0">
                        <input class="form-check-input" type="checkbox" name="ingame" value="1" id="fleetShowInGame"
                               onchange="this.form.submit()" <?= $showInGame ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="fleetShowInGame"><?= trans('vehicles.fleet_show_in_game') ?></label>
                    </div>
                </form>
            </div>
            <span class="text-muted small">
                <?= trans('vehicles.fleet_summary', ['vehicles' => $vehicleCount, 'units' => $totalUnits]) ?>
            </span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle shadow-sm">
                <thead class="table-light">
                    <tr>
                        <th style="width: 120px"><?= trans('vehicles.photo') ?></th>
                        <th><?= trans('vehicles.name') ?></th>
                        <th style="width: 130px" class="text-center"><?= trans('vehicles.fleet_count') ?></th>
                        <th><?= trans('vehicles.fleet_owners') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($fleet)): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted py-4"><?= trans('vehicles.fleet_empty') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($fleet as $entry): ?>
                            <?php $v = $entry['vehicle']; ?>
                            <tr>
                                <td>
                                    <?php if (!empty($v['photo'])): ?>
                                        <img src="<?= htmlspecialchars($v['photo']) ?>" alt="<?= trans('vehicles.photo') ?>" class="img-thumbnail" style="max-height: 60px;">
                                    <?php else: ?>
                                        <div class="bg-secondary text-white d-flex justify-content-center align-items-center rounded" style="width: 80px; height: 60px; font-size: 0.8rem;"><?= trans('vehicles.no_photo') ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-bold">
                                    <?= htmlspecialchars($v['name']) ?>
                                    <?php if (!empty($v['manufacturer_name'])): ?>
                                        <br><small class="text-muted" style="font-size: 0.75rem;">
                                            <?= htmlspecialchars($v['manufacturer_name']) ?><?php if (!empty($v['manufacturer_code'])): ?> (<?= htmlspecialchars($v['manufacturer_code']) ?>)<?php endif; ?>
                                        </small>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-primary fs-6"><?= $entry['total'] ?></span>
                                    <?php if ($entry['loaner_count'] > 0): ?>
                                        <div class="small text-muted mt-1" style="font-size: 0.7rem;">
                                            <?= trans('vehicles.fleet_loaners_short', ['count' => $entry['loaner_count']]) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $ownersShown = array_slice($entry['owners'], 0, $visibleOwners);
                                    $ownersHidden = array_slice($entry['owners'], $visibleOwners);
                                    $hiddenCount = count($ownersHidden);
                                    ?>
                                    <div class="d-flex flex-wrap gap-2 align-items-center">
                                        <?php foreach ($ownersShown as $owner) echo $renderOwner($owner); ?>
                                        <?php if ($hiddenCount > 0): ?>
                                            <button type="button" class="btn p-0 border-0 fleet-owners-toggle"
                                                    data-bs-toggle="collapse" data-bs-target="#fleet-owners-more-<?= $v['vehicle_id'] ?>"
                                                    aria-expanded="false" aria-controls="fleet-owners-more-<?= $v['vehicle_id'] ?>"
                                                    data-count="<?= $hiddenCount ?>"
                                                    title="<?= htmlspecialchars(trans('vehicles.fleet_show_all_owners', ['count' => $hiddenCount])) ?>"
                                                    aria-label="<?= htmlspecialchars(trans('vehicles.fleet_show_all_owners', ['count' => $hiddenCount])) ?>">
                                                <span class="badge rounded-pill text-bg-secondary"><i class="bi bi-chevron-down"></i> +<?= $hiddenCount ?></span>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($hiddenCount > 0): ?>
                                        <div class="collapse" id="fleet-owners-more-<?= $v['vehicle_id'] ?>">
                                            <div class="d-flex flex-wrap gap-2 align-items-center pt-2 mt-1 border-top border-opacity-25">
                                                <?php foreach ($ownersHidden as $owner) echo $renderOwner($owner); ?>
                                            </div>
                                        </div>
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
// Fleet owners expand/collapse: swap the "+N" badge to "−N" while the
// per-row collapse is open (Bootstrap fires shown/hidden events on it).
document.querySelectorAll('.fleet-owners-toggle').forEach(function(btn) {
    var target = document.querySelector(btn.getAttribute('data-bs-target'));
    if (!target) return;
    var label = btn.querySelector('.badge');
    var count = btn.getAttribute('data-count');
    target.addEventListener('shown.bs.collapse', function() {
        label.innerHTML = '<i class="bi bi-chevron-up"></i> &minus;' + count;
    });
    target.addEventListener('hidden.bs.collapse', function() {
        label.innerHTML = '<i class="bi bi-chevron-down"></i> +' + count;
    });
});
</script>