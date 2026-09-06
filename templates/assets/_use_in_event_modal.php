<?php
/**
 * @var \App\Model\Asset $asset
 * @var array $pendingEventOperations
 * @var array $unassignedEvents
 * @var string $returnPath
 */

use App\Enum\AssetType;

$isItem  = $asset->asset_type === AssetType::ITEM;
$step    = $isItem ? '1' : '0.001';
$maxQty  = $asset->quantity;

$pendingEventOperations = $pendingEventOperations ?? [];
$unassignedEvents       = $unassignedEvents ?? [];
$existingCount          = count($pendingEventOperations);
$defaultSelection       = '';

if ($existingCount === 1) {
    $defaultSelection = (string)($pendingEventOperations[0]['id'] ?? '');
} elseif ($existingCount === 0) {
    $defaultSelection = 'new';
}
?>
<div class="modal fade" id="useInEventModal" tabindex="-1" aria-labelledby="useInEventModalLabel" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="useInEventModalLabel">
            <i class="bi bi-calendar-event me-2"></i><?= trans('assets.use_in_event_title') ?>: <?= htmlspecialchars($asset->name ?? 'Asset') ?>
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <form method="post" action="/assets/use-in-event?id=<?= $asset->id ?>" id="use-in-event-form">
          <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
          <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath ?? '') ?>">
        <div class="modal-body">
          <div class="alert alert-info py-2">
            <i class="bi bi-info-circle me-1"></i>
            <?= trans('assets.use_in_event_intro') ?>
          </div>

          <div class="mb-3">
            <label class="form-label"><?= trans('assets.use_in_event_operation') ?></label>
            <select name="operation_selection" id="operation_selection_event_use" class="form-select" required>
              <?php if ($existingCount > 1): ?>
                <option value="" <?= $defaultSelection === '' ? 'selected' : '' ?>><?= trans('assets.use_in_event_select_op') ?></option>
              <?php endif; ?>

              <?php foreach ($pendingEventOperations as $op): ?>
                <?php
                $opId = (int)($op['id'] ?? 0);
                $opDate = !empty($op['created_at']) ? date('Y-m-d H:i', strtotime((string)$op['created_at'])) : 'n/a';
                $opBy = (string)($op['created_by_username'] ?? 'unknown');
                $opTxCount = (int)($op['tx_count'] ?? 0);
                $opEventName = !empty($op['event_name']) ? ' | Event: ' . $op['event_name'] : '';
                ?>
                <option value="<?= $opId ?>" <?= $defaultSelection === (string)$opId ? 'selected' : '' ?>>
                  #<?= $opId ?> - <?= htmlspecialchars($opDate) ?> - <?= trans('common.created_by') ?>: <?= htmlspecialchars($opBy) ?> (<?= $opTxCount ?> tx)<?= htmlspecialchars($opEventName) ?>
                </option>
              <?php endforeach; ?>

              <option value="new" <?= $defaultSelection === 'new' ? 'selected' : '' ?>><?= trans('assets.use_in_event_new_op') ?></option>
            </select>
            <div class="form-text"><?= trans('assets.use_in_event_op_help') ?></div>
          </div>

          <div class="mb-3" id="event_assignment_group_event_use" style="display:none;">
            <label class="form-label"><?= trans('assets.use_in_event_event') ?></label>
            <select name="event_id" class="form-select">
              <option value=""><?= trans('assets.use_in_event_no_event') ?></option>
              <?php foreach ($unassignedEvents as $ev): ?>
                <option value="<?= htmlspecialchars($ev['id']) ?>">
                  <?= htmlspecialchars($ev['name']) ?> [<?= htmlspecialchars($ev['category_name']) ?>] (<?= date('Y-m-d', strtotime($ev['start_time'])) ?>)
                </option>
              <?php endforeach; ?>
            </select>
            <div class="form-text"><?= trans('assets.use_in_event_event_help') ?></div>
          </div>

          <div class="mb-3">
            <label class="form-label"><?= trans('assets.use_in_event_quantity') ?></label>
            <input type="number" name="quantity" class="form-control"
                   min="<?= $step ?>" max="<?= $maxQty ?>" step="<?= $step ?>"
                   value="<?= $step ?>" required>
            <div class="form-text"><?= trans('assets.available_qty') ?>: <?= htmlspecialchars((string)$maxQty) ?></div>
          </div>

          <div class="mb-3">
            <label class="form-label"><?= trans('assets.notes') ?></label>
            <textarea name="notes" class="form-control" rows="2" maxlength="255"></textarea>
          </div>
        </div>
        </form>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
          <button type="submit" form="use-in-event-form" class="btn btn-primary">
            <span class="spinner-grow spinner-grow-sm d-none me-1" role="status"></span>
            <i class="bi bi-calendar-event me-1"></i> <?= trans('assets.use_in_event') ?>
          </button>
        </div>
      </div>
  </div>
</div>

<script>
(function() {
    var sel = document.getElementById('operation_selection_event_use');
    var grp = document.getElementById('event_assignment_group_event_use');
    function toggleEventGroup() {
        if (sel && grp) {
            grp.style.display = (sel.value === 'new') ? '' : 'none';
        }
    }
    if (sel) {
        sel.addEventListener('change', toggleEventGroup);
        toggleEventGroup();
    }
})();
</script>