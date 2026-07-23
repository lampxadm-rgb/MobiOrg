<?php
/**
 * @var int $pendingCount  Number of pending (unnotified) collaboration requests.
 */
?>
<?php if ($pendingCount > 0): ?>
    <a href="/admin/collaboration" class="text-decoration-none">
        <span class="badge rounded-pill bg-danger">
            <i class="bi bi-people"></i>
            <?= $pendingCount ?> <?= trans('admin_collab.pending_requests') ?>
        </span>
    </a>
<?php else: ?>
    <span class="text-muted small">
        <i class="bi bi-people"></i>
        <?= trans('admin_collab.no_pending_requests') ?>
    </span>
<?php endif; ?>