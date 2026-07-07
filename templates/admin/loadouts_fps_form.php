<?php
/** @var App\Model\LoadoutFps $loadout */
/** @var array $unitRoles */
/** @var array $fpsItems */
/** @var bool $isEdit */

$render_datalist = function($label, $fieldName, $categoryItems, $currentId, $required = false) {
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
    $listId = "datalist-" . $fieldName;
    $inputId = "input-" . $fieldName;
    $hiddenId = "hidden-" . $fieldName;
    
    echo '<div class="col-md-6 mb-3">';
    echo '<label for="'.$inputId.'" class="form-label">' . htmlspecialchars($label) . ($required ? ' <span class="text-danger">*</span>' : '') . '</label>';
    echo '<input class="form-control" list="' . $listId . '" id="' . $inputId . '" placeholder="Cerca..." onchange="updateItemId(this, \'' . $hiddenId . '\', \'' . $listId . '\')" value="' . htmlspecialchars($currentName) . '" ' . ($required ? 'required' : '') . ' autocomplete="off">';
    echo '<datalist id="' . $listId . '">';
    foreach ($categoryItems as $i) {
        echo '<option data-id="' . $i['id'] . '" value="' . htmlspecialchars($i['name']) . '"></option>';
    }
    echo '</datalist>';
    echo '<input type="hidden" id="' . $hiddenId . '" name="' . $fieldName . '" value="' . htmlspecialchars((string)$currentId) . '">';
    echo '</div>';
};
?>
<div class="modal fade" id="loadoutFormModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title"><?= $isEdit ? 'Edit Loadout' : 'Create New Loadout' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="/admin/loadouts/save" method="POST">
                <?= csrf_field() ?>
                <div class="modal-body border-bottom px-4">
        <?php if ($isEdit): ?>
            <input type="hidden" name="id" value="<?= $loadout->id ?>">
        <?php endif; ?>
        
        <div class="mb-4">
            <label for="set_name" class="form-label fw-bold">Set Name <span class="text-danger">*</span></label>
            <input type="text" class="form-control form-control-lg" id="set_name" name="set_name" value="<?= htmlspecialchars($loadout->name ?? '') ?>" required placeholder="Es. Heavy Assault">
        </div>

        <h6 class="fw-bold mb-3 border-bottom pb-2 text-primary">Equipment</h6>
        <div class="row">
            <?php 
            $render_datalist('Helmets', 'helmet_id', $fpsItems['Helmets'] ?? [], $loadout->helmetId, true);
            $render_datalist('Undersuits', 'undersuit_id', $fpsItems['Undersuits'] ?? [], $loadout->undersuitId);
            $render_datalist('Torso / Core', 'torso_id', $fpsItems['Torso'] ?? [], $loadout->coreId);
            $render_datalist('Arms', 'arms_id', $fpsItems['Arms'] ?? [], $loadout->armsId);
            $render_datalist('Legs', 'legs_id', $fpsItems['Legs'] ?? [], $loadout->legsId);
            $render_datalist('Backpacks', 'backpack_id', $fpsItems['Backpacks'] ?? [], $loadout->backpackId);
            ?>
        </div>

        <h6 class="fw-bold mt-4 mb-3 border-bottom pb-2 text-primary">Weapons</h6>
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
            
            <!-- Add weapon area -->
            <div class="input-group">
                <input class="form-control" list="datalist-weapons" id="weapon-input" placeholder="Cerca arma da aggiungere..." autocomplete="off">
                <datalist id="datalist-weapons">
                    <?php if (isset($fpsItems['Personal Weapons'])): foreach ($fpsItems['Personal Weapons'] as $i): ?>
                        <option data-id="<?= $i['id'] ?>" value="<?= htmlspecialchars($i['name']) ?>"></option>
                    <?php endforeach; endif; ?>
                </datalist>
                <button type="button" class="btn btn-secondary" onclick="addWeapon()">Affianca Arma</button>
            </div>
            <small class="text-muted d-block mt-1">Cerca il nome dell'arma e premi su Affianca per aggiungerla al loadout.</small>
        </div>

        <h6 class="fw-bold mt-4 mb-3 border-bottom pb-2 text-primary">Assign to Unit Roles</h6>
        <div class="mb-3">
            <div class="row row-cols-1 row-cols-sm-2 g-2 mt-2">
                <?php foreach ($unitRoles as $role): ?>
                    <div class="col">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="roles[]" value="<?= htmlspecialchars($role['role_id']) ?>" id="role_<?= htmlspecialchars($role['role_id']) ?>" <?= in_array($role['role_id'], $loadout->roles ?? []) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="role_<?= htmlspecialchars($role['role_id']) ?>">
                                <?= htmlspecialchars($role['name']) ?>
                            </label>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($unitRoles)): ?>
                    <div class="col-12 text-muted fst-italic">No Unit Roles found.</div>
                <?php endif; ?>
            </div>
        </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annulla</button>
                    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i> Salva Loadout</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    // JS for updating hidden input when datalist is used
    function updateItemId(inputElement, hiddenId, listId) {
        var val = inputElement.value;
        var hiddenInput = document.getElementById(hiddenId);
        var options = document.getElementById(listId).options;
        var id = null;

        for (var i = 0; i < options.length; i++) {
            if (options[i].value === val) {
                id = options[i].getAttribute('data-id');
                break;
            }
        }
        
        if (id) {
            hiddenInput.value = id;
        } else {
            hiddenInput.value = '';
            // Se l'utente scrive qualcosa che non corrisponde, potremmo sbiancarlo o lasciarlo testuale.
            // Sbianchiamo l'ID hidden se non mappa a niente.
        }
    }

    // JS for adding a weapon to the weapon list
    function addWeapon() {
        var input = document.getElementById('weapon-input');
        var val = input.value;
        var listId = 'datalist-weapons';
        var options = document.getElementById(listId).options;
        var container = document.getElementById('weaponsContainer');
        var id = null;

        if (!val.trim()) return;

        for (var i = 0; i < options.length; i++) {
            if (options[i].value === val) {
                id = options[i].getAttribute('data-id');
                break;
            }
        }

        if (id) {
            var row = document.createElement('div');
            row.className = 'input-group mb-2 shadow-sm weapon-row border-start border-3 border-success';
            row.innerHTML = `
                <input type="text" class="form-control bg-body-tertiary border-0" value="` + val.replace(/"/g, '&quot;') + `" readonly>
                <input type="hidden" name="weapon_ids[]" value="` + id + `">
                <button class="btn btn-outline-danger border-0" type="button" onclick="this.closest('.weapon-row').remove()"><i class="bi bi-trash"></i></button>
            `;
            container.appendChild(row);
            input.value = ''; // Svuota il campo di ricerca
        } else {
            alert('Seleziona un\'arma valida dalla lista.');
        }
    }
</script>
