<div class="row">
    <div class="col-12">
        <div class="card shadow-sm mb-4">
            <div class="card-header">
                <h5 class="mb-0"><?= trans('vehicles.details_title') ?></h5>
            </div>
            <div class="card-body text-center">
                <?php if (!empty($vehicle->photo)): ?>
                    <img src="<?= htmlspecialchars($vehicle->photo) ?>" alt="<?= htmlspecialchars($vehicle->vehicle_name) ?>" class="img-fluid rounded mb-3" style="max-height: 300px;">
                <?php else: ?>
                    <div class="bg-secondary text-white d-flex justify-content-center align-items-center rounded mb-3" style="height: 200px; font-size: 1.2rem;">
                        <?= trans('vehicles.no_photo') ?>
                    </div>
                <?php endif; ?>
                <h4><?= htmlspecialchars($vehicle->vehicle_name) ?></h4>
                <p class="text-muted mb-1">
                    <?php if ($vehicle->pledge): ?>
                        <span class="badge bg-success"><?= trans('vehicles.pledge') ?></span>
                    <?php else: ?>
                        <span class="badge bg-secondary"><?= trans('vehicles.in_game') ?></span>
                    <?php endif; ?>
                    <?php if (!empty($vehicle->production_status)): ?>
                        <?php
                        $psBadge = match ($vehicle->production_status) {
                            'flight-ready' => 'bg-success',
                            'in-concept', 'concept' => 'bg-warning text-dark',
                            default => 'bg-info',
                        };
                        ?>
                        <span class="badge <?= $psBadge ?>"><?= htmlspecialchars($vehicle->production_status) ?></span>
                    <?php endif; ?>
                </p>
            </div>
        </div>
    </div>
</div>

<!-- Loadout Section (HTMX lazy-load) -->
<?php if (!empty($scwVehicleId)): ?>
<div class="row mt-3">
    <div class="col-12">
        <div class="card shadow-sm">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-grid-3x3-gap"></i> <?= trans('vehicles.loadout') ?></h5>
            </div>
            <div class="card-body" id="loadouts-container"
                 hx-get="/vehicles/<?= (int)$scwVehicleId ?>/loadouts?uvid=<?= (int)($userVehicleId ?? 0) ?>"
                 hx-trigger="load"
                 hx-swap="innerHTML">
                <div class="text-center py-4">
                    <div class="spinner-grow text-primary" role="status"></div>
                    <p class="text-muted mt-2"><?= trans('vehicles.loadout_loading') ?></p>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
