<?php
/**
 * @var string|null $roleContext
 * @var array $items
 * @var array $commodities
 * @var array $locations
 */
?>
<div class="modal fade" id="addAssetModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-scrollable">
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
                    <div class="mb-3" id="assetSelectContainer">
                        <label class="form-label fw-bold" for="asset_search_input">Asset (Item / Commodity)</label>
                        <div class="position-relative autocomplete-wrap">
                            <input type="text" class="form-control autocomplete-input" id="asset_search_input"
                                   placeholder="Cerca asset..." autocomplete="off" required
                                   data-dropdown="#assets_dropdown" data-hidden="#finalReferenceId">
                            <input type="hidden" name="reference_id" id="finalReferenceId" value="">
                            <input type="hidden" name="asset_type" id="hiddenAssetType" value="">
                            <div class="dropdown-menu autocomplete-dropdown" id="assets_dropdown"
                                 style="max-height: 250px; overflow-y: auto;">
                                <?php foreach ($items as $item): ?>
                                    <a href="#" class="dropdown-item autocomplete-option py-1"
                                       data-id="<?= htmlspecialchars((string)$item['id']) ?>"
                                       data-type="ITEM"
                                       data-name="<?= htmlspecialchars($item['name']) ?>">
                                        <?= htmlspecialchars($item['name']) ?>
                                        <small class="text-muted">(Item)</small>
                                    </a>
                                <?php endforeach; ?>
                                <?php foreach ($commodities as $comm): ?>
                                    <a href="#" class="dropdown-item autocomplete-option py-1"
                                       data-id="<?= htmlspecialchars((string)$comm['id']) ?>"
                                       data-type="COMMODITY"
                                       data-name="<?= htmlspecialchars($comm['name']) ?>">
                                        <?= htmlspecialchars($comm['name']) ?>
                                        <small class="text-muted">(Commodity)</small>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="row mb-3" id="qtyQualContainer" style="display: none;">
                        <div class="col-6">
                            <label class="form-label fw-bold">Quantity</label>
                            <input type="number" class="form-control" name="quantity" id="quantityInput" min="0.001" step="0.001" value="1" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold">Quality (0-1000)</label>
                            <input type="number" class="form-control" name="quality" min="0" max="1000" value="500" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold" for="location_search_input">Location</label>
                        <div class="position-relative autocomplete-wrap">
                            <input type="text" class="form-control autocomplete-input" id="location_search_input"
                                   placeholder="Cerca location..." autocomplete="off" required
                                   data-dropdown="#locations_dropdown" data-hidden="#locationSelect">
                            <input type="hidden" name="location" id="locationSelect">
                            <div class="dropdown-menu autocomplete-dropdown" id="locations_dropdown"
                                 style="max-height: 250px; overflow-y: auto;">
                                <?php foreach ($locations as $loc): ?>
                                    <?php $locLabel = \App\Service\ScwService::formatLocationLabel($loc['name'], $loc['parent_name'] ?? ''); ?>
                                    <a href="#" class="dropdown-item autocomplete-option py-1"
                                       data-id="<?= htmlspecialchars($loc['type'] . '-' . $loc['id']) ?>"
                                       data-name="<?= htmlspecialchars($locLabel) ?>">
                                        <?= htmlspecialchars($locLabel) ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Notes (Optional)</label>
                        <textarea class="form-control" name="notes" rows="2" placeholder="Where did you get it?"></textarea>
                    </div>
                </div>
            </form>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="add-asset-form" class="btn btn-primary"><i class="bi bi-floppy me-2"></i>Save Asset</button>
            </div>
        </div>
    </div>
</div>

<script>
// Custom autocomplete for asset search (replaces native datalist)
(function() {
    var input = document.getElementById('asset_search_input');
    if (!input) return;
    var ddSelector = input.getAttribute('data-dropdown');
    var hiddenSelector = input.getAttribute('data-hidden');
    var dropdown = document.querySelector(ddSelector);
    var hiddenInput = document.querySelector(hiddenSelector);
    var typeInput = document.getElementById('hiddenAssetType');
    var qtyQualContainer = document.getElementById('qtyQualContainer');
    var qtyInput = document.getElementById('quantityInput');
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
        // Use position: fixed to escape overflow containers (e.g. .modal-body)
        var rect = input.getBoundingClientRect();
        dropdown.style.position = 'fixed';
        dropdown.style.top = rect.bottom + 'px';
        dropdown.style.left = rect.left + 'px';
        dropdown.style.width = rect.width + 'px';
        dropdown.style.zIndex = '1060';
        dropdown.classList.add('show');
    }

    function hideDropdown() {
        dropdown.classList.remove('show');
    }

    // Hide on scroll/resize (position: fixed doesn't follow the input)
    function hideOnScroll(e) {
        if (dropdown.contains(e.target)) return;
        hideDropdown();
    }
    window.addEventListener('scroll', hideOnScroll, true);
    window.addEventListener('resize', hideDropdown);

    function handleAssetType(type) {
        if (type === 'ITEM') {
            typeInput.value = 'ITEM';
            qtyInput.min = "1";
            qtyInput.step = "1";
            qtyQualContainer.style.display = 'flex';
        } else if (type === 'COMMODITY') {
            typeInput.value = 'COMMODITY';
            qtyInput.min = "0.001";
            qtyInput.step = "0.001";
            qtyQualContainer.style.display = 'flex';
        } else {
            typeInput.value = '';
            qtyQualContainer.style.display = 'none';
        }
    }

    input.addEventListener('focus', filterAndShow);
    input.addEventListener('click', filterAndShow);
    input.addEventListener('input', filterAndShow);

    options.forEach(function(opt) {
        opt.addEventListener('click', function(e) {
            e.preventDefault();
            input.value = opt.getAttribute('data-name');
            if (hiddenInput) {
                hiddenInput.value = opt.getAttribute('data-id');
            }
            handleAssetType(opt.getAttribute('data-type'));
            justSelected = true;
            hideDropdown();
            input.focus();
        });
    });

    document.addEventListener('click', function(e) {
        if (!input.contains(e.target) && !dropdown.contains(e.target)) {
            hideDropdown();
        }
    });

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
})();

// Custom autocomplete for location search (replaces native datalist)
(function() {
    var input = document.getElementById('location_search_input');
    if (!input) return;
    var ddSelector = input.getAttribute('data-dropdown');
    var hiddenSelector = input.getAttribute('data-hidden');
    var dropdown = document.querySelector(ddSelector);
    var hiddenInput = document.querySelector(hiddenSelector);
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
        // Use position: fixed to escape overflow containers (e.g. .modal-body)
        var rect = input.getBoundingClientRect();
        dropdown.style.position = 'fixed';
        dropdown.style.top = rect.bottom + 'px';
        dropdown.style.left = rect.left + 'px';
        dropdown.style.width = rect.width + 'px';
        dropdown.style.zIndex = '1060';
        dropdown.classList.add('show');
    }

    function hideDropdown() {
        dropdown.classList.remove('show');
    }

    // Hide on scroll/resize (position: fixed doesn't follow the input)
    function hideOnScroll(e) {
        if (dropdown.contains(e.target)) return;
        hideDropdown();
    }
    window.addEventListener('scroll', hideOnScroll, true);
    window.addEventListener('resize', hideDropdown);

    input.addEventListener('focus', filterAndShow);
    input.addEventListener('click', filterAndShow);
    input.addEventListener('input', filterAndShow);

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

    document.addEventListener('click', function(e) {
        if (!input.contains(e.target) && !dropdown.contains(e.target)) {
            hideDropdown();
        }
    });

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
})();

// Form submit validation
document.getElementById('add-asset-form').addEventListener('submit', function(e) {
    var refId = document.getElementById('finalReferenceId');
    var locHidden = document.getElementById('locationSelect');
    if (!refId.value) {
        e.preventDefault();
        alert('Seleziona un asset (Item o Commodity) valido dalla lista.');
        return;
    }
    if (!locHidden.value) {
        e.preventDefault();
        alert('Seleziona una location valida dalla lista.');
        return;
    }
});
</script>