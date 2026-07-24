<?php
/**
 * @var int $pendingShareCount
 */
?>
<?php if ($pendingShareCount > 0): ?>
    <a href="/admin/collaboration" class="text-decoration-none">
        <span class="badge bg-danger rounded-pill">
            <i class="bi bi-calendar-event"></i>
            <?= $pendingShareCount ?> <?= trans('admin_collab.event_share_pending_count') ?>
        </span>
    </a>
<?php else: ?>
    <span class="text-muted small">
        <i class="bi bi-calendar-event"></i>
        <?= trans('admin_collab.event_shares_no_incoming') ?>
    </span>
<?php endif; ?>