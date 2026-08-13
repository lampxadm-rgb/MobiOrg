<?php
/** @var App\Model\LoadoutFps $loadout */
/** @var array $unitRoles */
/** @var array $fpsItems */
/** @var bool $isEdit */

/**
 * Render a custom autocomplete field (replaces native <datalist>).
 *
 * The native <input list="..."> + <datalist> combo has two problems inside a
 * Bootstrap modal with backdrop=static:
 *   1. The dropdown requires a double-click to appear (Bootstrap's focus trap
 *      steals focus on modal show, and the native picker doesn't reopen on
 *      the first click inside the modal).
 *   2. The native dropdown panel cannot be scrolled with the mouse wheel
 *      when the modal body has overflow constraints.
 *
 * This custom dropdown opens on focus (single click), filters as you type,
 * and scrolls naturally within the modal.
 */
$render_autocomplete = function($label, $fieldName, $categoryItems, $currentId, $required = false) {
    if (!isset($categoryItems) || !is_array($categoryItems)) $categoryItems = [];
    $currentName = '';
    if ($currentId) {
        foreach ($categoryItems as $i) {
            if ($i['id'] == $currentId) {
                $currentName = $i['name'];
                break;
            }
        }
    }
    $inputId  = "input-" . $fieldName;
    $hiddenId = "hidden-" . $fieldName;
    $ddId     = "dd-" . $fieldName;
    ?>
    <div class="col-md-6 mb-3">
        <label for="<?= $inputId ?>" class="form-label">
            <?= htmlspecialchars($label) ?><?php if ($required): ?> <span class="text-danger">*</span><?php endif; ?>
        </label>
        <div class="position-relative autocomplete-wrap">
            <input type="text"
                   class="form-control autocomplete-input"
                   id="<?= $inputId ?>"
                   placeholder="<?= trans('loadouts.form.search_placeholder') ?>"
                   value="<?= htmlspecialchars($currentName) ?>"
                   autocomplete="off"
                   data-dropdown="#<?= $ddId ?>"
                   data-hidden="#<?= $hiddenId ?>"
                <?php if ($required): ?>required<?php endif; ?>>
            <input type="hidden" id="<?= $hiddenId ?>" name="<?= $fieldName ?>" value="<?= htmlspecialchars((string)$currentId) ?>">
            <div class="dropdown-menu autocomplete-dropdown w-100"
                 id="<?= $ddId ?>"
                 style="max-height: 200px; overflow-y: auto;">
                <?php if (empty($categoryItems)): ?>
                    <span class="dropdown-item-text text-muted small"><?= trans('loadouts.form.no_results') ?></span>
                <?php else: ?>
                    <?php foreach ($categoryItems as $i): ?>
                        <a href="#" class="dropdown-item autocomplete-option py-1"
                           data-id="<?= htmlspecialchars((string)$i['id']) ?>"
                           data-name="<?= htmlspecialchars($i['name']) ?>">
                            <?= htmlspecialchars($i['name']) ?>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
};
?>
<div class="modal fade" id="loadoutFormModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <!-- modal-dialog-scrollable: makes modal-body scrollable when content overflows the viewport -->
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title"><?= $isEdit ? trans('loadouts.form.edit_title') : trans('loadouts.form.create_title') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
            </div>
            <form action="/admin/loadouts/save" method="POST">
                <?= csrf_field() ?>
                <div class="modal-body border-bottom px-4">
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="id" value="<?= $loadout->id ?>">
                    <?php endif; ?>

                    <div class="mb-4">
                        <label for="set_name" class="form-label fw-bold">
                            <?= trans('loadouts.form.set_name') ?> <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control form-control-lg" id="set_name" name="set_name"
                               value="<?= htmlspecialchars($loadout->name ?? '') ?>" required
                               placeholder="<?= trans('loadouts.form.set_name_placeholder') ?>">
                    </div>

                    <h6 class="fw-bold mb-3 border-bottom pb-2 text-primary"><?= trans('loadouts.form.equipment') ?></h6>
                    <div class="row">
                        <?php
                        $render_autocomplete(trans('loadouts.form.helmets'),    'helmet_id',    $fpsItems['Helmets']  ?? [], $loadout->helmetId,    true);
                        $render_autocomplete(trans('loadouts.form.undersuits'), 'undersuit_id', $fpsItems['Undersuits'] ?? [], $loadout->undersuitId);
                        $render_autocomplete(trans('loadouts.form.torso_core'), 'torso_id',     $fpsItems['Torso']    ?? [], $loadout->coreId);
                        $render_autocomplete(trans('loadouts.form.arms'),       'arms_id',      $fpsItems['Arms']     ?? [], $loadout->armsId);
                        $render_autocomplete(trans('loadouts.form.legs'),       'legs_id',      $fpsItems['Legs']     ?? [], $loadout->legsId);
                        $render_autocomplete(trans('loadouts.form.backpacks'),  'backpack_id',  $fpsItems['Backpacks'] ?? [], $loadout->backpackId);
                        ?>
                    </div>

                    <h6 class="fw-bold mt-4 mb-3 border-bottom pb-2 text-primary"><?= trans('loadouts.form.weapons') ?></h6>
                    <div class="mb-4">
                        <div id="weaponsContainer" class="mb-2">
                            <?php foreach ($loadout->weaponIds as $index => $weaponId):
                                $weaponName = '';
                                if (isset($fpsItems['Personal Weapons'])) {
                                    foreach ($fpsItems['Personal Weapons'] as $w) {
                                        if ($w['id'] == $weaponId) {
                                            $weaponName = $w['name'];
                                            break;
                                        }
                                    }
                                }
                            ?>
                                <div class="input-group mb-2 shadow-sm weapon-row">
                                    <input type="text" class="form-control bg-body-tertiary" value="<?= htmlspecialchars($weaponName) ?>" readonly>
                                    <input type="hidden" name="weapon_ids[]" value="<?= htmlspecialchars((string)$weaponId) ?>">
                                    <button class="btn btn-outline-danger" type="button" onclick="this.closest('.weapon-row').remove()"><i class="bi bi-trash"></i></button>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Add weapon area (custom autocomplete, same pattern) -->
                        <div class="position-relative autocomplete-wrap">
                            <input type="text"
                                   class="form-control autocomplete-input"
                                   id="weapon-input"
                                   placeholder="<?= trans('loadouts.form.weapon_search_placeholder') ?>"
                                   autocomplete="off"
                                   data-dropdown="#dd-weapons"
                                   data-hidden="#weapon-input-hidden">
                            <input type="hidden" id="weapon-input-hidden" value="">
                            <div class="dropdown-menu autocomplete-dropdown w-100"
                                 id="dd-weapons"
                                 style="max-height: 200px; overflow-y: auto;">
                                <?php if (isset($fpsItems['Personal Weapons'])): foreach ($fpsItems['Personal Weapons'] as $i): ?>
                                    <a href="#" class="dropdown-item autocomplete-option py-1"
                                       data-id="<?= htmlspecialchars((string)$i['id']) ?>"
                                       data-name="<?= htmlspecialchars($i['name']) ?>">
                                        <?= htmlspecialchars($i['name']) ?>
                                    </a>
                                <?php endforeach; endif; ?>
                            </div>
                        </div>
                        <button type="button" class="btn btn-secondary mt-2" onclick="addWeapon()">
                            <i class="bi bi-plus-lg me-1"></i> <?= trans('loadouts.form.add_weapon') ?>
                        </button>
                        <small class="text-muted d-block mt-1"><?= trans('loadouts.form.weapon_help') ?></small>
                    </div>

                    <h6 class="fw-bold mt-4 mb-3 border-bottom pb-2 text-primary"><?= trans('loadouts.form.assign_roles') ?></h6>
                    <div class="mb-3">
                        <div class="row row-cols-1 row-cols-sm-2 g-2 mt-2">
                            <?php foreach ($unitRoles as $role): ?>
                                <div class="col">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="roles[]"
                                               value="<?= htmlspecialchars($role['role_id']) ?>"
                                               id="role_<?= htmlspecialchars($role['role_id']) ?>"
                                               <?= in_array($role['role_id'], $loadout->roles ?? []) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="role_<?= htmlspecialchars($role['role_id']) ?>">
                                            <?= htmlspecialchars($role['name']) ?>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            <?php if (empty($unitRoles)): ?>
                                <div class="col-12 text-muted fst-italic"><?= trans('loadouts.form.no_unit_roles') ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('app.cancel') ?></button>
                    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i> <?= trans('loadouts.form.save_btn') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function() {
    var modalEl = document.getElementById('loadoutFormModal');

    /**
     * Initialise a custom autocomplete input inside the modal.
     *
     * Why not native <datalist>?
     *   - Native datalist dropdowns don't open on first focus inside a
     *     Bootstrap modal with backdrop=static (the focus trap interferes).
     *   - The native dropdown panel cannot be mouse-wheel scrolled inside
     *     a modal body with overflow constraints.
     *
     * This custom dropdown:
     *   - Opens on focus (single click) → fixes "double click" bug
     *   - Uses a real .dropdown-menu with overflow-y:auto → fixes scroll
     *   - Filters options as the user types
     *   - Clicking an option sets the hidden input value
     */
    function initAutocomplete(input) {
        if (input.dataset.autocompleteReady) return;
        input.dataset.autocompleteReady = '1';

        var ddSelector = input.getAttribute('data-dropdown');
        var hiddenSelector = input.getAttribute('data-hidden');
        var dropdown = modalEl.querySelector(ddSelector);
        var hiddenInput = modalEl.querySelector(hiddenSelector);
        var options = dropdown.querySelectorAll('.autocomplete-option');
        var justSelected = false;

        function filterAndShow() {
            if (justSelected) { justSelected = false; return; }
            var val = (input.value || '').toLowerCase().trim();
            var visibleCount = 0;
            options.forEach(function(opt) {
                var name = (opt.getAttribute('data-name') || '').toLowerCase();
                if (name.indexOf(val) !== -1) {
                    opt.style.display = '';
                    visibleCount++;
                } else {
                    opt.style.display = 'none';
                }
            });
            dropdown.classList.add('show');
        }

        function hideDropdown() {
            dropdown.classList.remove('show');
        }

        // Open on focus — this is the key fix for the "double-click" bug
        input.addEventListener('focus', filterAndShow);

        // Re-open on click (in case focus was already set)
        input.addEventListener('click', filterAndShow);

        // Filter as user types
        input.addEventListener('input', filterAndShow);

        // Option click — set value
        options.forEach(function(opt) {
            opt.addEventListener('click', function(e) {
                e.preventDefault();
                input.value = opt.getAttribute('data-name');
                if (hiddenInput) {
                    hiddenInput.value = opt.getAttribute('data-id');
                }
                justSelected = true;
                hideDropdown();
                input.focus();
            });
        });

        // Hide dropdown when clicking outside
        document.addEventListener('click', function(e) {
            if (!input.contains(e.target) && !dropdown.contains(e.target)) {
                hideDropdown();
            }
        });

        // Keyboard: Escape closes, Enter selects first visible
        input.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                hideDropdown();
            } else if (e.key === 'Enter') {
                var firstVisible = null;
                options.forEach(function(opt) {
                    if (opt.style.display !== 'none' && !firstVisible) {
                        firstVisible = opt;
                    }
                });
                if (firstVisible && dropdown.classList.contains('show')) {
                    e.preventDefault();
                    firstVisible.click();
                }
            }
        });
    }

    // Initialise all autocomplete inputs in the modal
    var autocompleteInputs = modalEl.querySelectorAll('.autocomplete-input');
    autocompleteInputs.forEach(initAutocomplete);

    // JS for adding a weapon to the weapon list
    window.addWeapon = function() {
        var input = document.getElementById('weapon-input');
        var hiddenWeapon = document.getElementById('weapon-input-hidden');
        var val = (input.value || '').trim();
        var id = hiddenWeapon ? hiddenWeapon.value : '';

        if (!val || !id) {
            alert(<?= json_encode(trans('loadouts.form.invalid_weapon'), JSON_UNESCAPED_UNICODE) ?>);
            return;
        }

        var container = document.getElementById('weaponsContainer');
        var row = document.createElement('div');
        row.className = 'input-group mb-2 shadow-sm weapon-row border-start border-3 border-success';
        row.innerHTML =
            '<input type="text" class="form-control bg-body-tertiary border-0" value="' + val.replace(/"/g, '&quot;') + '" readonly>' +
            '<input type="hidden" name="weapon_ids[]" value="' + id + '">' +
            '<button class="btn btn-outline-danger border-0" type="button" onclick="this.closest(\'.weapon-row\').remove()"><i class="bi bi-trash"></i></button>';
        container.appendChild(row);
        input.value = '';
        if (hiddenWeapon) hiddenWeapon.value = '';
    };
})();
</script>
