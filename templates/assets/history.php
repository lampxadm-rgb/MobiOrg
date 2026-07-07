<?php
/** @var string|null $roleContext */
use App\Enum\SystemRole;

$roleContext  = $roleContext ?? null;
$backUrl      = $roleContext ? '/assets/' . htmlspecialchars($roleContext) : '/assets';
$opBasePath   = $roleContext
    ? '/assets/' . htmlspecialchars($roleContext) . '/operation'
    : '/assets/operation';
// Preserve the full request URI (path + query string) so that the `from`
// parameter carries the asset id when opening modals. Without the query
// string, the return path loses ?id=XX and the history() handler rejects it
// with "invalid asset ID" after a successful edit.
$_currentPath = $_SERVER['REQUEST_URI'] ?? '/';
$_fromParam   = urlencode($_currentPath);
$canDeleteLog = ($canDelete ?? false) && $roleContext === SystemRole::ADMIN->value;
?>
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><?= trans('assets.asset_details_title') ?>: <?= htmlspecialchars($asset->name) ?></h2>
        <a href="<?= $backUrl ?>" class="btn btn-secondary"><?= trans('general.back') ?></a>
    </div>

    <!-- Action Bar -->
    <?php if ($canModify || $canTransfer || $canShare || $canDonate): ?>
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body py-2 d-flex gap-2 flex-wrap align-items-center">
            <strong class="me-2"><?= trans('assets.actions_label') ?></strong>
            <?php if ($canShare && $roleContext !== 'admin'): ?>
                <div id="share-toggle-<?= $asset->id ?>">
                    <?php if ($asset->is_shared): ?>
                        <button class="btn btn-sm btn-success" hx-post="/assets/share" hx-vals='{"asset_id": <?= $asset->id ?>, "is_shared": 0}' hx-target="#share-toggle-<?= $asset->id ?>"><i class="bi bi-people-fill me-1"></i> <?= trans('assets.make_private') ?></button>
                    <?php else: ?>
                        <button class="btn btn-sm btn-secondary" hx-post="/assets/share" hx-vals='{"asset_id": <?= $asset->id ?>, "is_shared": 1}' hx-target="#share-toggle-<?= $asset->id ?>"><i class="bi bi-lock-fill me-1"></i> <?= trans('assets.make_shared') ?></button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($canDonate && $roleContext !== 'admin'): ?>
                <button class="btn btn-sm btn-outline-success" hx-get="/assets/donate?id=<?= $asset->id ?>&from=<?= $_fromParam ?>" hx-target="#modal-container" title="<?= trans('assets.donate_to_org') ?>">
                    <i class="bi bi-gift me-1"></i> <?= trans('assets.donate') ?>
                </button>
            <?php endif; ?>
            <?php if ($canModify && $asset->quantity > 0): ?>
                <button class="btn btn-sm btn-outline-primary" hx-get="/assets/use-in-event?id=<?= $asset->id ?>&from=<?= $_fromParam ?>" hx-target="#modal-container" title="<?= trans('assets.use_in_event') ?>">
                    <i class="bi bi-calendar-event me-1"></i> <?= trans('assets.use_in_event') ?>
                </button>
            <?php endif; ?>
            <?php if ($canTransfer): ?>
            <button class="btn btn-sm btn-warning text-dark" hx-get="/assets/transfer?id=<?= $asset->id ?>&from=<?= $_fromParam ?>" hx-target="#modal-container" title="<?= trans('assets.transfer') ?>">
                <i class="bi bi-send me-1"></i> <?= trans('assets.transfer') ?>
            </button>
            <?php endif; ?>
            <?php if ($canModify): ?>
            <button class="btn btn-sm btn-primary" hx-get="/assets/edit?id=<?= $asset->id ?>&from=<?= $_fromParam ?>" hx-target="#modal-container" title="<?= trans('assets.edit') ?>">
                <i class="bi bi-pencil me-1"></i> <?= trans('assets.edit') ?>
            </button>
            <?php endif; ?>
            <?php if ($canDelete ?? false): ?>
            <button class="btn btn-sm btn-danger ms-auto" hx-get="/assets/delete?id=<?= $asset->id ?>&from=<?= $_fromParam ?>" hx-target="#modal-container" title="<?= trans('assets.delete') ?>">
                <i class="bi bi-trash me-1"></i> <?= trans('assets.delete') ?>
            </button>
            <?php endif; ?>
        </div>
    </div>
    <div id="modal-container"></div>
    <?php endif; ?>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><?= trans('assets.asset_details') ?></h5>
        </div>
        <div class="card-body">
            <ul>
                <li><strong><?= trans('common.type') ?>:</strong> <?= htmlspecialchars($asset->asset_type->value ?? $asset->asset_type) ?></li>
                <li><strong><?= trans('assets.current_quantity') ?>:</strong> <?= htmlspecialchars((string)$asset->quantity) ?></li>
                <li><strong><?= trans('assets.status') ?>:</strong> <?= htmlspecialchars($asset->status) ?></li>
                <li><strong><?= trans('assets.owner') ?>:</strong> <?= htmlspecialchars($asset->owner_username ?? $asset->owner_id) ?> (<?= htmlspecialchars($asset->role_context ?? trans('assets.personal')) ?>)</li>
                <li><strong><?= trans('assets.quality') ?>:</strong> <?= htmlspecialchars($asset->quality ?? trans('assets.unknown')) ?></li>
                <li><strong><?= trans('assets.location') ?>:</strong> <?= htmlspecialchars($asset->location_name ?? '—') ?></li>
            </ul>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><?= trans('assets.logs') ?></h5>
        </div>
        <div class="card-body p-0">
            <?php if (empty($logs)): ?>
                <div class="p-3 text-muted"><?= trans('assets.no_history_logs') ?></div>
            <?php else: ?>
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th><?= trans('assets.date') ?></th>
                            <th><?= trans('assets.action') ?></th>
                            <th><?= trans('assets.operation') ?></th>
                            <th><?= trans('assets.initiator') ?></th>
                            <th><?= trans('assets.target') ?></th>
                            <th><?= trans('assets.quantity') ?></th>
                            <th><?= trans('assets.notes') ?></th>
                            <?php if ($canDeleteLog): ?>
                            <th class="text-end"><?= trans('common.actions') ?></th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?= date('Y-m-d H:i:s', strtotime($log->created_at)) ?></td>
                                <td><span class="badge bg-info text-dark"><?= htmlspecialchars($log->action->value ?? $log->action) ?></span></td>
                                <td>
                                    <?php if ($log->operation_id): ?>
                                        <a href="<?= $opBasePath ?>?id=<?= $log->operation_id ?>">#<?= $log->operation_id ?></a>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= htmlspecialchars($log->initiator_username ?? trans('assets.system')) ?>
                                    <?php if ($log->initiator_role_context): ?>
                                        <small class="text-muted">(<?= htmlspecialchars($log->initiator_role_context) ?>)</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= htmlspecialchars($log->target_username ?? '-') ?>
                                    <?php if ($log->target_role_context): ?>
                                        <small class="text-muted">(<?= htmlspecialchars($log->target_role_context) ?>)</small>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars((string)$log->quantity) ?></td>
                                <td><?= htmlspecialchars($log->notes ?? '') ?></td>
                                <?php if ($canDeleteLog): ?>
                                <td class="text-end">
                                    <form method="post" action="/assets/delete-log" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                        <input type="hidden" name="asset_log_id" value="<?= (int)$log->id ?>">
                                        <input type="hidden" name="asset_id" value="<?= (int)$asset->id ?>">
                                        <input type="hidden" name="operation_id" value="<?= (int)($log->operation_id ?? 0) ?>">
                                        <input type="hidden" name="return_path" value="<?= htmlspecialchars($_currentPath) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                            data-confirm="<?= trans('operations.delete_record_warning') ?>" data-confirm-btn-class="btn-danger" data-confirm-btn-text="<?= trans('operations.delete_record') ?>" data-confirm-title="<?= trans('operations.confirm_delete_record') ?>">
                                            <i class="bi bi-trash me-1"></i><?= trans('operations.delete_record') ?>
                                        </button>
                                    </form>
                                </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>
