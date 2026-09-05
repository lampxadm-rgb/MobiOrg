<?php
/**
 * Live preview of the auto-filter vehicle list (HTMX partial).
 *
 * Variables:
 * @var array<int, array<string, mixed>> $vehicles matched vehicles (id, name)
 */
$shown = array_slice($vehicles, 0, 8);
$others = count($vehicles) - count($shown);
?>
<div class="alert alert-secondary small py-2 mt-3">
    <i class="bi bi-collection me-1"></i>
    <strong><?= count($vehicles) ?></strong> <?= trans('licences.vehicles_matched') ?>
    <?php if ($shown !== []): ?>
        — <?= htmlspecialchars(implode(', ', array_column($shown, 'name'))) ?>
        <?php if ($others > 0): ?>
            <span class="text-muted"><?= str_replace(':count', (string)$others, trans('licences.and_others')) ?></span>
        <?php endif; ?>
    <?php endif; ?>
</div>