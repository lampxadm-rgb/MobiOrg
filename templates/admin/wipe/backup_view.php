<?php
/** @var array $backup */
/** @var array $archiveTables */
$backupId = (int)$backup['id'];
?>
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-archive me-2"></i><?= trans('wipe.backups.view_title') ?> #<?= $backupId ?></h2>
        <div class="d-flex gap-2">
            <a href="/admin/wipe/backups" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> <?= trans('wipe.backups.title') ?></a>
            <a href="/admin" class="btn btn-secondary btn-sm"><?= trans('action.back') ?? trans('general.back') ?></a>
        </div>
    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-header"><h5 class="mb-0"><?= trans('wipe.backups.detail') ?></h5></div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3"><?= trans('wipe.backups.date') ?></dt>
                <dd class="col-sm-9"><?= htmlspecialchars((string)$backup['created_at']) ?></dd>
                <dt class="col-sm-3"><?= trans('wipe.backups.operation') ?></dt>
                <dd class="col-sm-9"><span class="badge bg-primary"><?= htmlspecialchars($backup['operation_type']) ?></span></dd>
                <dt class="col-sm-3"><?= trans('wipe.backups.scope') ?></dt>
                <dd class="col-sm-9"><?= htmlspecialchars($backup['scope']) ?></dd>
                <dt class="col-sm-3"><?= trans('wipe.backups.rows') ?></dt>
                <dd class="col-sm-9"><?= number_format((int)$backup['row_count']) ?></dd>
                <dt class="col-sm-3"><?= trans('wipe.backups.status') ?></dt>
                <dd class="col-sm-9"><span class="badge bg-success"><?= htmlspecialchars($backup['status']) ?></span></dd>
                <dt class="col-sm-3"><?= trans('wipe.backups.admin') ?></dt>
                <dd class="col-sm-9"><?= htmlspecialchars($backup['created_by_username'] ?? '—') ?></dd>
                <dt class="col-sm-3"><?= trans('wipe.backups.type') ?></dt>
                <dd class="col-sm-9"><?= !empty($backup['is_annual']) ? trans('wipe.backups.annual') : trans('wipe.backups.manual') ?></dd>
                <?php if (!empty($backup['notes'])): ?>
                    <dt class="col-sm-3"><?= trans('wipe.backups.notes') ?></dt>
                    <dd class="col-sm-9"><?= htmlspecialchars($backup['notes']) ?></dd>
                <?php endif; ?>
            </dl>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header"><h5 class="mb-0"><?= trans('wipe.backups.archive_tables') ?></h5></div>
        <div class="card-body p-0">
            <?php if (empty($archiveTables)): ?>
                <div class="p-3 text-muted"><?= trans('wipe.backups.no_archive') ?></div>
            <?php else: ?>
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th><?= trans('wipe.backups.source_table') ?></th>
                            <th class="text-end"><?= trans('wipe.backups.rows') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($archiveTables as $t): ?>
                            <tr>
                                <td><code><?= htmlspecialchars($t['table']) ?></code> <small class="text-muted">(<?= htmlspecialchars($t['label']) ?>)</small></td>
                                <td class="text-end"><?= number_format((int)$t['row_count']) ?></td>
                                <td class="text-end">
                                    <button class="btn btn-sm btn-outline-primary"
                                            hx-get="/admin/wipe/backups/browse?id=<?= $backupId ?>&table=<?= urlencode($t['table']) ?>"
                                            hx-target="#archive-browser"
                                            hx-swap="innerHTML">
                                        <i class="bi bi-table me-1"></i><?= trans('wipe.backups.browse') ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <div id="archive-browser" class="mt-4"></div>
</div>