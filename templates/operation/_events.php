<?php
/**
 * @var \App\Model\Operation $operation
 * @var array $relatedEvents
 * @var array $sellGroupEvents
 * @var array $unassignedEvents
 * @var array $permissions
 * @var string $currentUri
 * @var string $backUrl
 * @var bool $canManage
 */

$relatedEvents = $relatedEvents ?? [];
$sellGroupEvents = $sellGroupEvents ?? [];
$unassignedEvents = $unassignedEvents ?? [];
$canManage = $canManage ?? false;
?>
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header">
        <h6 class="mb-0"><i class="bi bi-calendar-event me-2"></i><?= trans('operations.linked_events') ?></h6>
    </div>
    <div class="card-body">
        <?php if (!empty($relatedEvents)): ?>
            <ul class="list-unstyled mb-0">
                <?php foreach ($relatedEvents as $ev): ?>
                    <li class="mb-1 d-flex align-items-center">
                        <div>
                            <i class="bi bi-arrow-right-short text-primary"></i>
                            <strong><?= htmlspecialchars($ev['name']) ?></strong> [<?= htmlspecialchars($ev['category_name']) ?>]
                            <span class="text-muted small ms-2">(<?= date('Y-m-d', strtotime($ev['start_time'])) ?>)</span>
                        </div>
                        <?php if ($canManage): ?>
                            <form method="post" action="/operation/manage" class="d-inline ms-2">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                <input type="hidden" name="action" value="unlink_event">
                                <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                                <input type="hidden" name="event_id" value="<?= (int)$ev['id'] ?>">
                                <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-1" title="<?= trans('operations.unlink_event') ?>"><i class="bi bi-x"></i></button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php elseif (!empty($sellGroupEvents)): ?>
            <ul class="list-unstyled mb-0">
                <?php foreach ($sellGroupEvents as $ev): ?>
                    <li class="mb-1">
                        <i class="bi bi-arrow-right-short text-primary"></i>
                        <strong><?= htmlspecialchars($ev['name']) ?></strong> [<?= htmlspecialchars($ev['category_name']) ?>]
                        <span class="text-muted small ms-2">(<?= date('Y-m-d', strtotime($ev['start_time'])) ?>)</span>
                        <span class="ms-1 badge bg-secondary"><i class="bi bi-building"></i> Org</span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <span><i class="bi bi-building"></i> Org</span>
        <?php endif; ?>

        <?php if ($canManage): ?>
            <?php
                $linkableEvents = [];
                if (!empty($unassignedEvents)) {
                    foreach ($unassignedEvents as $ue) {
                        $linkableEvents[$ue['id']] = $ue;
                    }
                }
                if (empty($relatedEvents) && !empty($sellGroupEvents)) {
                    foreach ($sellGroupEvents as $se) {
                        $linkableEvents[$se['id']] = $se;
                    }
                }
            ?>
            <?php if (!empty($linkableEvents)): ?>
                <div class="mt-3 pt-3 border-top">
                    <form method="post" action="/operation/manage" class="d-flex align-items-center gap-2">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                        <input type="hidden" name="action" value="link_event">
                        <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                        <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                        <select name="event_id" class="form-select form-select-sm" required style="max-width: 300px;">
                            <option value="" disabled selected><?= trans('operations.add_event') ?>…</option>
                            <?php foreach ($linkableEvents as $le): ?>
                                <option value="<?= (int)$le['id'] ?>">
                                    <?= htmlspecialchars($le['name']) ?> [<?= htmlspecialchars($le['category_name']) ?>] (<?= date('Y-m-d', strtotime($le['start_time'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-sm btn-primary"><?= trans('operations.link') ?></button>
                    </form>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>