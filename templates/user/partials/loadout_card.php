<?php
/** @var App\Model\LoadoutFps $loadout */
/** @var bool $canEdit */
/** @var array $itemsMap */
/** @var array $rolesMap */

$getItemName = function($id) use ($itemsMap) {
    if (!$id) return '';
    return isset($itemsMap[$id]) ? htmlspecialchars($itemsMap[$id]) : "ID #{$id}";
};

$getRoleName = function($id) use ($rolesMap) {
    if (!$id) return '';
    return isset($rolesMap[$id]) ? htmlspecialchars($rolesMap[$id]) : "Role #{$id}";
};
?>
<div class="col">
    <div class="card h-100 shadow-sm border-primary border-opacity-25">
        <div class="card-header bg-primary bg-opacity-10 d-flex justify-content-between align-items-center">
            <h5 class="card-title fw-bold mb-0 text-primary">
                <?= htmlspecialchars($loadout->name) ?>
            </h5>
            <?php if ($canEdit): ?>
                <div class="dropdown">
                    <button class="btn btn-sm btn-link text-decoration-none dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-gear"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                        <li><a class="dropdown-item" href="#" hx-get="/admin/loadouts/<?= $loadout->id ?>/edit" hx-target="#modal-container"><i class="bi bi-pencil me-2"></i> <?= trans('app.edit') ?></a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="#" hx-post="/admin/loadouts/<?= $loadout->id ?>/delete" hx-confirm="<?= trans('app.confirm_delete') ?>"><i class="bi bi-trash me-2"></i> <?= trans('app.delete') ?></a></li>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <ul class="list-group list-group-flush mb-3 small">
                <?php if ($loadout->undersuitId): ?>
                    <li class="list-group-item d-flex justify-content-between px-0 py-1 border-0">
                        <span class="text-muted"><?= trans('loadouts.form.undersuits') ?></span>
                        <span class="text-end fw-semibold"><?= $getItemName($loadout->undersuitId) ?></span>
                    </li>
                <?php endif; ?>
                <?php if ($loadout->helmetId): ?>
                    <li class="list-group-item d-flex justify-content-between px-0 py-1 border-0">
                        <span class="text-muted"><?= trans('loadouts.form.helmets') ?></span>
                        <span class="text-end fw-semibold"><?= $getItemName($loadout->helmetId) ?></span>
                    </li>
                <?php endif; ?>
                <?php if ($loadout->coreId): ?>
                    <li class="list-group-item d-flex justify-content-between px-0 py-1 border-0">
                        <span class="text-muted"><?= trans('loadouts.form.torso_core') ?></span>
                        <span class="text-end fw-semibold"><?= $getItemName($loadout->coreId) ?></span>
                    </li>
                <?php endif; ?>
                <?php if ($loadout->armsId): ?>
                    <li class="list-group-item d-flex justify-content-between px-0 py-1 border-0">
                        <span class="text-muted"><?= trans('loadouts.form.arms') ?></span>
                        <span class="text-end fw-semibold"><?= $getItemName($loadout->armsId) ?></span>
                    </li>
                <?php endif; ?>
                <?php if ($loadout->legsId): ?>
                    <li class="list-group-item d-flex justify-content-between px-0 py-1 border-0">
                        <span class="text-muted"><?= trans('loadouts.form.legs') ?></span>
                        <span class="text-end fw-semibold"><?= $getItemName($loadout->legsId) ?></span>
                    </li>
                <?php endif; ?>
                <?php if ($loadout->backpackId): ?>
                    <li class="list-group-item d-flex justify-content-between px-0 py-1 border-0">
                        <span class="text-muted"><?= trans('loadouts.form.backpacks') ?></span>
                        <span class="text-end fw-semibold"><?= $getItemName($loadout->backpackId) ?></span>
                    </li>
                <?php endif; ?>
            </ul>
            
            <?php if (!empty($loadout->weaponIds)): ?>
                <div class="mt-2 pt-2 border-top">
                    <span class="d-block small text-muted mb-2 fw-semibold"><?= trans('loadouts.form.weapons') ?></span>
                    <?php foreach ($loadout->weaponIds as $weaponId): ?>
                        <span class="badge border border-secondary text-secondary bg-transparent mb-1 text-wrap text-start"><?= $getItemName($weaponId) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if (!empty($loadout->roles)): ?>
            <div class="card-footer bg-transparent py-2 border-top" style="font-size: 0.75rem;">
                <span class="text-muted d-block mb-1"><?= trans('loadouts.form.assign_roles') ?>:</span>
                <?php foreach ($loadout->roles as $r_id): ?>
                    <span class="badge bg-secondary text-white"><?= $getRoleName($r_id) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
