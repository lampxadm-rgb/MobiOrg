<?php
/**
 * Live preview of the auto-filter vehicle list (HTMX partial).
 *
 * Variables:
 * @var array<int, array<string, mixed>> $vehicles matched vehicles (id, name)
 *
 * Shows the FULL matched list (never truncated): collapsed (default) a
 * single CSS-truncated line, expanded a scrollable block capped at 240px.
 * HTMX swaps the innerHTML of #auto-preview on every filter change and
 * re-executes the inline <script> below, so the toggle re-wires itself on
 * each swap. State resets to collapsed (desirable: the list changed).
 */
$total = count($vehicles);
?>
<div class="alert alert-secondary small py-2 mt-3">
    <div class="d-flex align-items-start gap-2">
        <div class="flex-grow-1" style="min-width: 0;">
            <i class="bi bi-collection me-1"></i>
            <strong><?= $total ?></strong> <?= trans('licences.vehicles_matched') ?>
        </div>
        <?php if ($total > 0): ?>
            <button type="button" id="licence-preview-toggle"
                    class="btn btn-sm btn-outline-secondary py-0 px-2"
                    title="<?= htmlspecialchars(trans('licences.show_all_vehicles')) ?>"
                    aria-label="<?= htmlspecialchars(trans('licences.show_all_vehicles')) ?>"
                    aria-expanded="false"
                    aria-controls="licence-preview-full">
                <i class="bi bi-chevron-down"></i>
            </button>
        <?php endif; ?>
    </div>
    <?php if ($total > 0): ?>
        <div id="licence-preview-oneline" class="text-truncate mt-1"
             title="<?= htmlspecialchars(implode(', ', array_column($vehicles, 'name'))) ?>">
            <?= htmlspecialchars(implode(', ', array_column($vehicles, 'name'))) ?>
        </div>
        <div id="licence-preview-full" style="display: none; max-height: 240px; overflow-y: auto;">
            <?= htmlspecialchars(implode(', ', array_column($vehicles, 'name'))) ?>
        </div>
    <?php endif; ?>
</div>
<?php if ($total > 0): ?>
<script>
(function () {
    'use strict';
    var btn = document.getElementById('licence-preview-toggle');
    if (!btn) return;
    var oneLine = document.getElementById('licence-preview-oneline');
    var full = document.getElementById('licence-preview-full');
    if (!oneLine || !full) return;

    var labelShow = <?= json_encode(trans('licences.show_all_vehicles'), JSON_UNESCAPED_UNICODE) ?>;
    var labelHide = <?= json_encode(trans('licences.hide_all_vehicles'), JSON_UNESCAPED_UNICODE) ?>;
    var expanded = false;

    function render() {
        oneLine.style.display = expanded ? 'none' : '';
        full.style.display = expanded ? '' : 'none';
        var icon = btn.querySelector('.bi');
        if (icon) {
            icon.classList.toggle('bi-chevron-down', !expanded);
            icon.classList.toggle('bi-chevron-up', expanded);
        }
        btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        btn.setAttribute('title', expanded ? labelHide : labelShow);
        btn.setAttribute('aria-label', expanded ? labelHide : labelShow);
    }

    btn.addEventListener('click', function () {
        expanded = !expanded;
        render();
    });
})();
</script>
<?php endif; ?>