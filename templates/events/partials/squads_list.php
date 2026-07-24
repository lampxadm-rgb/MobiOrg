<?php
// Variables available: $event, $squads, $squadMembers, $unassigned, $loadouts
?>
<div class="row" id="squads-container"> <!-- outer ID match for htmx replace -->

    <div class="col-md-4 mb-4">
        <!-- Unassigned members -->
        <div class="card shadow-sm h-100">
            <div class="card-header bg-secondary text-white">
                <h5 class="mb-0"><i class="bi bi-people"></i> <?= trans('events.squads.unassigned_participants') ?></h5>
            </div>
            <div class="card-body p-2" style="background-color: var(--site-base-80); min-height: 200px;">
                <?php if (empty($unassigned)): ?>
                    <p class="text-muted text-center mt-3"><?= trans('events.squads.no_users_available') ?></p>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                    <?php foreach ($unassigned as $u): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center mb-1 rounded">
                            <span class="d-flex align-items-center">
                                <?= htmlspecialchars($u['username'] ?: ($u['discord_nick'] ?: ($u['display_name'] ?: $u['discord_name']))) ?>
                                
                                <?php if (!empty($u['is_captain'])): ?>
                                    <span class="badge bg-warning ms-2" title="<?= trans('events.squads.captain_title') ?>">C</span>
                                <?php endif; ?>

                                <?php if (!empty($u['unit_initials'])): ?>
                                    <?php foreach($u['unit_initials'] as $idx => $initials): ?>
                                        <span class="badge bg-secondary ms-1" title="<?= htmlspecialchars($u['unit_names'][$idx]) ?>"> <?= htmlspecialchars($initials) ?> </span>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </span>
                            
                            <!-- Assegna a squadra -->
                            <?php if (!empty($squads)): ?>
                            <form hx-post="/events/squads/member/add" hx-target="#squads-container" hx-swap="outerHTML" style="margin:0;">
                                <input type="hidden" name="event_id" value="<?= $event['id'] ?>">
                                <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                                <div class="input-group input-group-sm">
                                    <select name="squad_id" class="form-select form-select-sm" required>
                                        <option value="" disabled selected><?= trans('events.squads.squad_placeholder') ?></option>
                                        <?php foreach ($squads as $sq): ?>
                                            <option value="<?= $sq['id'] ?>"><?= htmlspecialchars($sq['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="btn btn-outline-success" type="submit" title="<?= trans('events.squads.add_btn_title') ?>">
                                        <i class="bi bi-plus-lg"></i>
                                    </button>
                                </div>
                            </form>
                            <?php endif; ?>
                            
                        </li>
                    <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>


    <div class="col-md-8">
        
        <!-- Add Squad Form -->
        <div class="card mb-4 shadow-sm border-0">
            <div class="card-body bg-body-tertiary rounded">
                <form id="add-squad-form" hx-post="/events/squads/create" hx-target="#squads-container" hx-swap="outerHTML" class="d-flex w-100 gap-2 m-0 align-items-center">
                    <input type="hidden" name="event_id" value="<?= $event['id'] ?>">
                    <input type="hidden" name="starcomms_archive_uid" id="starcomms_archive_uid_hidden" value="">
                    <label class="fw-bold mb-0"><?= trans('events.squads.new_squad') ?></label>
                    <?php if (!empty($starCommsEnabled)): ?>
                        <input type="text" name="name" id="squad_name_input" class="form-control"
                               list="starcomms_archived_nets"
                               placeholder="<?= trans('events.squads.squad_name_placeholder') ?>"
                               autocomplete="off" required>
                        <datalist id="starcomms_archived_nets">
                            <?php foreach ($archivedNets as $net): ?>
                                <option data-uid="<?= htmlspecialchars($net['uid']) ?>" value="<?= htmlspecialchars($net['name']) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    <?php else: ?>
                        <input type="text" name="name" class="form-control"
                               placeholder="<?= trans('events.squads.squad_name_placeholder') ?>" required>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-plus-circle"></i> <?= trans('events.squads.create_btn') ?></button>
                </form>
            </div>
        </div>

        <div class="row">
            <?php foreach ($squads as $squad): ?>
            <div class="col-12 mb-3">
                <div class="card shadow-sm border-primary">
                    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center py-2">
                        <h5 class="mb-0 fw-bold"><?= htmlspecialchars($squad['name']) ?></h5>
                        <!-- Delete Squad -->
                        <form hx-post="/events/squads/delete" hx-target="#squads-container" hx-swap="outerHTML" class="m-0">
                            <input type="hidden" name="event_id" value="<?= $event['id'] ?>">
                            <input type="hidden" name="squad_id" value="<?= $squad['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-danger py-0 px-2" title="<?= trans('events.squads.delete_squad_title') ?>" data-confirm="<?= trans('events.squads.confirm_delete_squad') ?>" data-confirm-btn-class="btn-danger" data-confirm-btn-text="Elimina" data-confirm-title="Elimina Squad">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </form>
                    </div>
                    <div class="card-body p-2 bg-body">
                        <?php $members = $squadMembers[$squad['id']] ?? []; ?>
                        <?php if (empty($members)): ?>
                            <p class="text-muted small text-center m-2"><?= trans('events.squads.no_members_assign') ?></p>
                        <?php else: ?>
                            <ul class="list-group list-group-flush" data-squad-leaders="<?= (int)$squad['id'] ?>">
                            <?php foreach ($members as $m): ?>
                                <li class="list-group-item d-flex flex-wrap flex-md-nowrap justify-content-between align-items-center gap-2 mb-1 border rounded bg-body-tertiary">
                                    <div class="fw-bold d-flex align-items-center gap-2">
                                        <?php if ($m['is_leader']): ?>
                                            <span class="badge bg-warning text-dark"><i class="bi bi-star-fill"></i> <?= trans('events.squads.leader_badge') ?></span>
                                        <?php endif; ?>
                                        <?= htmlspecialchars($m['username'] ?: ($m['discord_nick'] ?: ($m['display_name'] ?: $m['discord_name']))) ?>
                                    </div>
                                    
                                    <!-- Update Member Form -->
                                    <form hx-post="/events/squads/member/update" hx-target="#squads-container" hx-swap="outerHTML" class="d-flex align-items-center gap-2 m-0 flex-grow-1 justify-content-end">
                                        <input type="hidden" name="event_id" value="<?= $event['id'] ?>">
                                        <input type="hidden" name="squad_id" value="<?= $squad['id'] ?>">
                                        <input type="hidden" name="user_id" value="<?= $m['user_id'] ?>">
                                        
                                        <div class="form-check form-switch m-0" style="min-width: 80px;" title="<?= trans('events.squads.leader_title') ?>">
                                            <input class="form-check-input squad-leader-cb" type="checkbox" name="is_leader" value="1" <?= $m['is_leader'] ? 'checked' : '' ?> onchange="SquadLeaders.onToggle(this)">
                                            <label class="form-check-label small"><?= trans('events.squads.ldr_label') ?></label>
                                        </div>

                                        <select name="set_id" class="form-select form-select-sm w-auto" style="min-width: 150px;" onchange="this.form.dispatchEvent(new Event('submit'))">
                                            <option value=""><?= trans('events.squads.no_set') ?></option>
                                            <?php foreach ($loadouts as $l): ?>
                                                <option value="<?= $l['id'] ?>" <?= $m['set_id'] == $l['id'] ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($l['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>

                                    <!-- Remove Member Form -->
                                    <form hx-post="/events/squads/member/remove" hx-target="#squads-container" hx-swap="outerHTML" class="m-0 ms-2">
                                        <input type="hidden" name="event_id" value="<?= $event['id'] ?>">
                                        <input type="hidden" name="squad_id" value="<?= $squad['id'] ?>">
                                        <input type="hidden" name="user_id" value="<?= $m['user_id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="<?= trans('events.squads.remove_member_title') ?>">
                                            <i class="bi bi-person-dash"></i>
                                        </button>
                                    </form>
                                    
                                </li>
                            <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<script>
// Squad leader uniqueness: each squad may have AT MOST ONE leader.
// When a leader checkbox is checked, all other leader checkboxes in the
// SAME squad are unchecked immediately (radio-like behavior), then the
// member's update form is submitted via HTMX. The backend (EventSquadService
// ::updateMember) also enforces the single-leader invariant, so this is a
// UX convenience that prevents confusing double-leader visuals between the
// checkbox toggle and the HTMX swap.
window.SquadLeaders = window.SquadLeaders || {
    onToggle: function(cb) {
        if (cb.checked) {
            var squadList = cb.closest('[data-squad-leaders]');
            if (squadList) {
                squadList.querySelectorAll('.squad-leader-cb').forEach(function(other) {
                    if (other !== cb) {
                        other.checked = false;
                    }
                });
            }
        }
        // Submit the member update form (HTMX handles the swap).
        cb.form.dispatchEvent(new Event('submit'));
    }
};
</script>

<?php if (!empty($starCommsEnabled)): ?>
<script>
// Resolve archived-net reuse: when the squad name matches an archived net in
// the datalist, set the hidden starcomms_archive_uid so the backend knows to
// restore that net on publish instead of creating a new one.
// Mirrors the vehicle-add pattern in templates/user/vehicles.php.
(function() {
    var form = document.getElementById('add-squad-form');
    if (!form) return;
    form.addEventListener('submit', function() {
        var input = document.getElementById('squad_name_input');
        var list  = document.getElementById('starcomms_archived_nets');
        var hidden = document.getElementById('starcomms_archive_uid_hidden');
        if (!input || !list || !hidden) return;
        hidden.value = '';
        for (var i = 0; i < list.options.length; i++) {
            if (list.options[i].value === input.value) {
                hidden.value = list.options[i].getAttribute('data-uid') || '';
                break;
            }
        }
    });
})();
</script>
<?php endif; ?>
