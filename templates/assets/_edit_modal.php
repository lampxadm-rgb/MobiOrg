<?php
/**
 * @var App\Model\Asset $asset
 * @var array $locations
 */
$step = ($asset->asset_type === \App\Enum\AssetType::ITEM) ? '1' : '0.001';
?>
<div class="modal fade" id="editAssetModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="bi bi-pencil me-2"></i> <?= trans('assets.edit_asset') ?></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
            </div>
            <form method="POST" action="/assets/edit" id="edit-asset-form">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="id" value="<?= $asset->id ?>">
                <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath ?? '') ?>">
                <input type="hidden" name="notes" value="">

                <div class="modal-body">
                    <p><?= trans('assets.editing') ?> <strong><?= htmlspecialchars($asset->name) ?></strong></p>

                    <div class="mb-3">
                        <label class="form-label fw-bold"><?= trans('assets.quantity') ?></label>
                        <input type="number" class="form-control" name="quantity" min="0" step="<?= $step ?>" value="<?= $asset->quantity ?>" required>
                    </div>

                    <?php
                    // Pre-select the asset's current location
                    $currentLocLabel = '';
                    $currentLocVal = '';
                    if ($asset->location_type && $asset->location_id) {
                        $currentLocVal = $asset->location_type . '-' . $asset->location_id;
                        foreach ($locations as $loc) {
                            if ($asset->location_type === $loc['type'] && (int)$asset->location_id === (int)$loc['id']) {
                                $currentLocLabel = \App\Service\ScwService::formatLocationLabel($loc['name'], $loc['parent_name'] ?? '');
                                break;
                            }
                        }
                    }
                    ?>
                    <div class="mb-3">
                        <label class="form-label fw-bold"><?= trans('assets.location') ?></label>
                        <div class="position-relative autocomplete-wrap">
                            <input type="text" class="form-control autocomplete-input" id="edit_location_search_input"
                                   placeholder="<?= trans('assets.search_location') ?>" autocomplete="off"
                                   value="<?= htmlspecialchars($currentLocLabel) ?>"
                                   data-dropdown="#edit_locations_dropdown" data-hidden="#edit_locationSelect">
                            <input type="hidden" name="location" id="edit_locationSelect" value="<?= htmlspecialchars($currentLocVal) ?>">
                            <button type="button" class="btn btn-link btn-sm position-absolute end-0 top-0 p-1 text-muted" id="edit_location_clear" title="<?= trans('assets.no_location_option') ?>" style="z-index:5;">
                                <i class="bi bi-x-circle"></i>
                            </button>
                            <div class="dropdown-menu autocomplete-dropdown" id="edit_locations_dropdown"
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
                </div>
            </form>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <button type="submit" form="edit-asset-form" class="btn btn-primary">
                    <span class="spinner-grow spinner-grow-sm d-none" role="status" aria-hidden="true"></span>
                    <?= trans('assets.save_changes') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// Custom autocomplete for location search in edit asset modal
(function() {
    var input = document.getElementById('edit_location_search_input');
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
        options.forEach(function(opt) {
            var name = (opt.getAttribute('data-name') || '').toLowerCase();
            opt.style.display = name.indexOf(val) !== -1 ? '' : 'none';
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
    function hideDropdown() { dropdown.classList.remove('show'); }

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
    input.addEventListener('input', function() {
        var currentText = input.value.trim();
        var matched = false;
        options.forEach(function(opt) {
            if (opt.getAttribute('data-name') === currentText) { matched = true; }
        });
        if (!matched) { hiddenInput.value = ''; }
    });

    options.forEach(function(opt) {
        opt.addEventListener('click', function(e) {
            e.preventDefault();
            input.value = opt.getAttribute('data-name');
            hiddenInput.value = opt.getAttribute('data-id');
            justSelected = true;
            hideDropdown();
            input.focus();
        });
    });

    document.addEventListener('click', function(e) {
        if (!input.contains(e.target) && !dropdown.contains(e.target)) hideDropdown();
    });

    input.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') { hideDropdown(); }
        else if (e.key === 'Enter') {
            var firstVisible = null;
            options.forEach(function(opt) {
                if (opt.style.display !== 'none' && !firstVisible) firstVisible = opt;
            });
            if (firstVisible && dropdown.classList.contains('show')) {
                e.preventDefault();
                firstVisible.click();
            }
        }
    });

    // Clear button — empties both visible input and hidden value
    var clearBtn = document.getElementById('edit_location_clear');
    if (clearBtn) {
        clearBtn.addEventListener('click', function(e) {
            e.preventDefault();
            input.value = '';
            hiddenInput.value = '';
            filterAndShow();
            input.focus();
        });
    }
})();
</script>
