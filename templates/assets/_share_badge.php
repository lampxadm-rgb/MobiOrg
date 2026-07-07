<?php
/**
 * Share toggle badge partial — HTMX response for asset share toggle.
 *
 * @var int $assetId
 * @var bool $isShared
 */
if ($isShared): ?>
    <span class="badge bg-success" style="cursor:pointer;" hx-post="/assets/share" hx-vals='{"asset_id": <?= (int)$assetId ?>, "is_shared": 0}' hx-target="#share-toggle-<?= (int)$assetId ?>"><i class="bi bi-people-fill me-1"></i> <?= trans('assets.shared') ?></span>
<?php else: ?>
    <span class="badge bg-secondary" style="cursor:pointer;" hx-post="/assets/share" hx-vals='{"asset_id": <?= (int)$assetId ?>, "is_shared": 1}' hx-target="#share-toggle-<?= (int)$assetId ?>"><i class="bi bi-lock-fill me-1"></i> <?= trans('assets.private') ?></span>
<?php endif; ?>