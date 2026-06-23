<?php
/**
 * @var string|null $roleContext
 * @var array $items
 * @var array $commodities
 * @var array $locations
 */
?>
<div class="modal fade" id="addAssetModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="bi bi-plus-circle me-2"></i> Add Asset</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="/assets/add" id="add-asset-form">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="role_context" value="<?= htmlspecialchars($roleContext ?? '') ?>">
                <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath ?? '') ?>">
                
                <div class="modal-body">
                    <input type="hidden" name="asset_type" id="hiddenAssetType" value="">
                    
                    <div class="mb-3" id="assetSelectContainer">
                        <label class="form-label fw-bold" for="asset_search_input">Asset (Item / Commodity)</label>
                        <input class="form-control" list="assets_list" id="asset_search_input" placeholder="Cerca asset..." autocomplete="off" required oninput="handleAssetSelection()">
                        <datalist id="assets_list">
                            <?php foreach ($items as $item): ?>
                                <option data-id="<?= htmlspecialchars((string)$item['id']) ?>" data-type="ITEM" value="<?= htmlspecialchars($item['name']) ?>"></option>
                            <?php endforeach; ?>
                            <?php foreach ($commodities as $comm): ?>
                                <option data-id="<?= htmlspecialchars((string)$comm['id']) ?>" data-type="COMMODITY" value="<?= htmlspecialchars($comm['name']) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>

                    <!-- Hidden actual reference_id to be populated by JS before submit -->
                    <input type="hidden" name="reference_id" id="finalReferenceId" value="">

                    <div class="row mb-3" id="qtyQualContainer" style="display: none;">
                        <div class="col-6">
                            <label class="form-label fw-bold">Quantity</label>
                            <input type="number" class="form-control" name="quantity" id="quantityInput" min="0.001" step="0.001" value="1" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold">Quality (0-1000)</label>
                            <input type="number" class="form-control" name="quality" min="0" max="1000" value="1000" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold" for="location_search_input">Location</label>
                        <input class="form-control" list="locations_list" id="location_search_input" placeholder="Cerca location..." autocomplete="off" required>
                        <datalist id="locations_list">
                            <?php foreach ($locations as $loc): ?>
                                <option data-id="<?= htmlspecialchars($loc['type'] . '-' . $loc['id']) ?>" value="<?= htmlspecialchars('['.$loc['group_label'].'] ' . $loc['name']) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                        <input type="hidden" name="location" id="locationSelect">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Notes (Optional)</label>
                        <textarea class="form-control" name="notes" rows="2" placeholder="Where did you get it?"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-floppy me-2"></i>Save Asset</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function handleAssetSelection() {
    const input = document.getElementById('asset_search_input');
    const list = document.getElementById('assets_list');
    const typeInput = document.getElementById('hiddenAssetType');
    const qtyQualContainer = document.getElementById('qtyQualContainer');
    const qtyInput = document.getElementById('quantityInput');
    
    let foundType = null;

    for (let i = 0; i < list.options.length; i++) {
        if (list.options[i].value === input.value) {
            foundType = list.options[i].getAttribute('data-type');
            break;
        }
    }

    if (foundType === 'ITEM') {
        typeInput.value = 'ITEM';
        qtyInput.min = "1";
        qtyInput.step = "1";
        qtyQualContainer.style.display = 'flex';
    } else if (foundType === 'COMMODITY') {
        typeInput.value = 'COMMODITY';
        qtyInput.min = "0.001";
        qtyInput.step = "0.001";
        qtyQualContainer.style.display = 'flex';
    } else {
        typeInput.value = '';
        qtyQualContainer.style.display = 'none';
    }
}

document.getElementById('add-asset-form').addEventListener('submit', function(e) {
    const input = document.getElementById('asset_search_input');
    const list = document.getElementById('assets_list');
    let foundId = null;
    let foundType = null;

    for (let i = 0; i < list.options.length; i++) {
        if (list.options[i].value === input.value) {
            foundId = list.options[i].getAttribute('data-id');
            foundType = list.options[i].getAttribute('data-type');
            break;
        }
    }

    if (foundId && foundType) {
        document.getElementById('finalReferenceId').value = foundId;
        document.getElementById('hiddenAssetType').value = foundType;
    } else {
        e.preventDefault();
        alert('Seleziona un asset (Item o Commodity) valido dalla lista.');
        return;
    }

    // Handle Location match
    const locInput = document.getElementById('location_search_input');
    const locList = document.getElementById('locations_list');
    let locFoundId = null;
    
    for (let i = 0; i < locList.options.length; i++) {
        // Strict matching with value output in template
        if (locList.options[i].value === locInput.value) {
            locFoundId = locList.options[i].getAttribute('data-id');
            break;
        }
    }
    
    if (locFoundId) {
        document.getElementById('locationSelect').value = locFoundId;
    } else {
        e.preventDefault();
        alert('Seleziona una location valida dalla lista.');
        return;
    }
});
</script>