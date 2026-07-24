<?php
/**
 * @var array $participants [{org: {id, slug, name}, participant_count, updated_at}]
 * @var int $shareId
 */
?>
<?php if (empty($participants)): ?>
    <p class="text-muted small mb-0"><?= trans('admin_collab.event_share_no_participants') ?></p>
<?php else: ?>
    <ul class="list-unstyled mb-0">
        <?php foreach ($participants as $p): ?>
            <li class="d-flex justify-content-between align-items-center py-1">
                <span class="small">
                    <i class="bi bi-people"></i>
                    <?= htmlspecialchars($p['org']['name'] ?? 'Unknown') ?>
                </span>
                <span class="badge bg-primary rounded-pill">
                    <?= (int)$p['participant_count'] ?>
                </span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>