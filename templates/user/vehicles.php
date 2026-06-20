<div class="row">
    <div class="col-12">
        <div class="card shadow-sm mb-4">
            <div class="card-header">
                <h5 class="mb-0"><?= trans('vehicles.add_vehicle') ?></h5>
            </div>
            <div class="card-body">
                <form action="/vehicles/add" method="POST" class="row gx-3 gy-2 align-items-center" id="add-vehicle-form">
    <?= csrf_field() ?>
                    <div class="col-sm-5">
                        <label class="visually-hidden" for="vehicle_search_input"><?= trans('vehicles.vehicle') ?></label>
                        <input class="form-control" list="vehicles_list" id="vehicle_search_input" required placeholder="<?= trans('vehicles.search_placeholder') ?>" autocomplete="off">
                        <datalist id="vehicles_list">
                            <?php foreach ($allVehicles as $v): ?>
                                <option data-id="<?= $v->id ?>" value="<?= htmlspecialchars($v->name) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                        <input type="hidden" name="vehicle_id" id="vehicle_id_hidden">
                    </div>
                    <div class="col-sm-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="pledgeCheck" name="pledge" value="1" checked>
                            <label class="form-check-label" for="pledgeCheck">
                                <?= trans('vehicles.pledge') ?>
                            </label>
                        </div>
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary"><?= trans('app.add') ?></button>
                    </div>
                </form>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3">
            <h3 class="mb-0"><?= trans('vehicles.list') ?></h3>
            <form action="/vehicles/update-loaners" method="POST" class="d-inline">
    <?= csrf_field() ?>
                <button type="submit" class="btn btn-secondary btn-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-arrow-clockwise" viewBox="0 0 16 16">
                      <path fill-rule="evenodd" d="M8 3a5 5 0 1 0 4.546 2.914.5.5 0 0 1 .908-.417A6 6 0 1 1 8 2v1z"/>
                      <path d="M8 4.466V.534a.25.25 0 0 1 .41-.192l2.36 1.966c.12.1.12.284 0 .384L8.41 4.658A.25.25 0 0 1 8 4.466z"/>
                    </svg> <?= trans('vehicles.update_loaners') ?>
                </button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle shadow-sm">
                <thead class="table-light">
                    <tr>
                        <th style="width: 120px"><?= trans('vehicles.photo') ?></th>
                        <th><?= trans('vehicles.name') ?></th>
                        <th><?= trans('vehicles.status') ?></th>
                        <th class="text-end"><?= trans('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($vehicles)): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted py-4"><?= trans('vehicles.no_vehicles') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($vehicles as $uv): ?>
                            <tr>
                                <td>
                                    <?php if (!empty($uv->photo)): ?>
                                        <img src="<?= htmlspecialchars($uv->photo) ?>" alt="<?= trans('vehicles.photo') ?>" class="img-thumbnail" style="max-height: 60px;">
                                    <?php else: ?>
                                        <div class="bg-secondary text-white d-flex justify-content-center align-items-center rounded" style="width: 80px; height: 60px; font-size: 0.8rem;"><?= trans('vehicles.no_photo') ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-bold">
                                    <a href="/vehicles/<?= $uv->id ?>" class="text-decoration-none">
                                        <?= htmlspecialchars($uv->vehicle_name) ?>
                                    </a>
                                    <?php if ($uv->has_loaner): ?>
                                        <br><small class="text-info"><i class="bi bi-diagram-2"></i> <?= trans('vehicles.generates_loaners') ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($uv->loaner_source_id !== null): ?>
                                        <span class="badge bg-warning text-dark border border-warning" title="<?= trans('vehicles.loaner') ?>"><?= trans('vehicles.loaner') ?></span>
                                        <div class="small text-muted mt-1" style="font-size: 0.75rem;"><?= trans('vehicles.loaner_of') ?> <?= htmlspecialchars($uv->loaner_source_name ?? trans('vehicles.not_found')) ?></div>
                                    <?php elseif ($uv->pledge): ?>
                                        <span class="badge bg-success"><?= trans('vehicles.pledge') ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary"><?= trans('vehicles.in_game') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($uv->loaner_source_id !== null): ?>
                                    <button class="btn btn-sm btn-secondary" disabled title="<?= trans('vehicles.cannot_remove_loaner') ?>">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-trash" viewBox="0 0 16 16">
                                          <path d="M5.5 5.5A.5.5 0 0 1 6 6v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5m2.5 0a.5.5 0 0 1 .5.5v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5m3 .5a.5.5 0 0 0-1 0v6a.5.5 0 0 0 1 0z"/>
                                          <path d="M14.5 3a1 1 0 0 1-1 1H13v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4h-.5a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1H6a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1h3.5a1 1 0 0 1 1 1zM4.118 4 4 4.059V13a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V4.059L11.882 4zM2.5 3h11V2h-11z"/>
                                        </svg>
                                    </button>
                                    <?php else: ?>
                                    <form action="/vehicles/delete" method="POST" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="user_vehicle_id" value="<?= $uv->id ?>">
                                        <button type="submit" class="btn btn-sm btn-primary" data-confirm="<?= trans('vehicles.confirm_delete', ['loaners' => $uv->has_loaner ? trans('vehicles.confirm_delete_loaners_suffix') : '']) ?>?" data-confirm-btn-class="btn-danger" data-confirm-btn-text="<?= trans('app.delete') ?>" data-confirm-title="<?= trans('vehicles.delete_title') ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-trash" viewBox="0 0 16 16">
                                              <path d="M5.5 5.5A.5.5 0 0 1 6 6v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5m2.5 0a.5.5 0 0 1 .5.5v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5m3 .5a.5.5 0 0 0-1 0v6a.5.5 0 0 0 1 0z"/>
                                              <path d="M14.5 3a1 1 0 0 1-1 1H13v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4h-.5a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1H6a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1h3.5a1 1 0 0 1 1 1zM4.118 4 4 4.059V13a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V4.059L11.882 4zM2.5 3h11V2h-11z"/>
                                            </svg>
                                        </button>
                                    </form>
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
document.addEventListener("DOMContentLoaded", function() {
    const pledgeCheck = document.getElementById('pledgeCheck');
    
    // Restore pledge switch state from localStorage
    const savedPledgeState = localStorage.getItem('userPledgeCheckState');
    if (savedPledgeState !== null) {
        pledgeCheck.checked = savedPledgeState === 'true';
    }

    // Save pledge switch state when changed
    pledgeCheck.addEventListener('change', function() {
        localStorage.setItem('userPledgeCheckState', this.checked);
    });
});

document.getElementById('add-vehicle-form').addEventListener('submit', function(e) {
    const input = document.getElementById('vehicle_search_input');
    const list = document.getElementById('vehicles_list');
    const hidden = document.getElementById('vehicle_id_hidden');
    
    let foundId = null;
    // Iterate over the datalist options to find the matching name
    for (let i = 0; i < list.options.length; i++) {
        if (list.options[i].value === input.value) {
            foundId = list.options[i].getAttribute('data-id');
            break;
        }
    }
    
    if (foundId) {
        hidden.value = foundId;
    } else {
        e.preventDefault();
        alert('<?= trans('vehicles.alert_invalid') ?>');
    }
});
</script>
