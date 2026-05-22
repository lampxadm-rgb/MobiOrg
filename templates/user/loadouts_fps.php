<?php
/** @var App\Model\User $user */
/** @var bool $isAdmin */
/** @var bool $isCaptain */
/** @var App\Model\LoadoutFps[] $myLoadouts */
/** @var App\Model\LoadoutFps[] $otherLoadouts */
/** @var array $itemsMap */
/** @var array $rolesMap */

$canCreate = $isAdmin || $isCaptain;
?>

<div class="card shadow-sm">
    <div class="card-header border-bottom-0 pt-2 pb-0 d-flex justify-content-between align-items-end">
        <ul class="nav nav-tabs border-bottom mb-0" id="loadoutsTabs" role="tablist" style="flex-grow: 1;">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="my-loadouts-tab" data-bs-toggle="tab" data-bs-target="#my-loadouts-pane" type="button" role="tab" aria-controls="my-loadouts-pane" aria-selected="true">
                    <?= trans('loadouts.my_loadouts') ?>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="other-loadouts-tab" data-bs-toggle="tab" data-bs-target="#other-loadouts-pane" type="button" role="tab" aria-controls="other-loadouts-pane" aria-selected="false">
                    <?= trans('loadouts.other_loadouts') ?>
                </button>
            </li>
        </ul>
        <?php if ($canCreate): ?>
            <div class="text-end mb-2">
                <button class="btn btn-outline-primary btn-sm" hx-get="/admin/loadouts/create" hx-target="#modal-container" data-bs-toggle="modal" data-bs-target="#actionModal">
                    <i class="bi bi-plus-lg"></i> <?= trans('app.add') ?>
                </button>
            </div>
        <?php endif; ?>
    </div>
    
    <div class="card-body">
        <div class="tab-content" id="loadoutsTabContent">
            
            <!-- My Loadouts Pane -->
            <div class="tab-pane fade show active" id="my-loadouts-pane" role="tabpanel" aria-labelledby="my-loadouts-tab" tabindex="0">
                <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">
                    <?php if (empty($myLoadouts)): ?>
                        <div class="col-12 text-center py-5 text-muted">
                            <i class="bi bi-shield-shaded display-4 d-block mb-3"></i>
                            <p><?= trans('loadouts.no_unit_loadouts') ?></p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($myLoadouts as $loadout): ?>
                            <?php $this->renderPartial('user/partials/loadout_card', ['loadout' => $loadout, 'canEdit' => $canCreate, 'userId' => $userId ?? 0, 'isAdmin' => $isAdmin, 'itemsMap' => $itemsMap ?? [], 'rolesMap' => $rolesMap ?? []]); ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Other Loadouts Pane -->
            <div class="tab-pane fade" id="other-loadouts-pane" role="tabpanel" aria-labelledby="other-loadouts-tab" tabindex="0">
                <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4">
                    <?php if (empty($otherLoadouts)): ?>
                        <div class="col-12 text-center py-5 text-muted">
                            <i class="bi bi-shield-shaded display-4 d-block mb-3"></i>
                            <p><?= trans('loadouts.no_loadouts') ?></p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($otherLoadouts as $loadout): ?>
                            <?php $this->renderPartial('user/partials/loadout_card', ['loadout' => $loadout, 'canEdit' => $canCreate, 'userId' => $userId ?? 0, 'isAdmin' => $isAdmin, 'itemsMap' => $itemsMap ?? [], 'rolesMap' => $rolesMap ?? []]); ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            
        </div>
    </div>
</div>

<!-- Modal Shell setup for HTMX dynamic loading -->
<div class="modal fade" id="actionModal" tabindex="-1" aria-labelledby="actionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" id="modal-container">
            <!-- Loading indicator while HTMX fetches the form -->
            <div class="modal-body text-center py-5">
                <div class="spinner-grow text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Restore active tab from sessionStorage
    const activeTab = sessionStorage.getItem('loadoutsActiveTab');
    if (activeTab) {
        const tabEl = document.querySelector(activeTab);
        if (tabEl) {
            const tab = new bootstrap.Tab(tabEl);
            tab.show();
        }
    }

    // Save active tab on change
    const tabEls = document.querySelectorAll('button[data-bs-toggle="tab"]');
    tabEls.forEach(function(el) {
        el.addEventListener('shown.bs.tab', function (e) {
            sessionStorage.setItem('loadoutsActiveTab', '#' + e.target.id);
        });
    });
});
</script>
