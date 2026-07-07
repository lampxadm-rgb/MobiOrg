<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="bi bi-archive-fill me-2"></i><?= trans('wipe.backups.title') ?></h2>
        <div class="d-flex gap-2">
            <a href="/admin/wipe" class="btn btn-secondary btn-sm"><i class="bi bi-eraser"></i> <?= trans('wipe.dashboard_title') ?></a>
            <a href="/admin" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> <?= trans('action.back') ?? trans('general.back') ?></a>
        </div>
    </div>

    <?php if (empty($backups)): ?>
        <div class="alert alert-info"><?= trans('wipe.backups.no_backups') ?></div>
    <?php else: ?>
        <div class="card shadow-sm">
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th><?= trans('wipe.backups.date') ?></th>
                            <th><?= trans('wipe.backups.operation') ?></th>
                            <th><?= trans('wipe.backups.scope') ?></th>
                            <th class="text-end"><?= trans('wipe.backups.rows') ?></th>
                            <th><?= trans('wipe.backups.status') ?></th>
                            <th><?= trans('wipe.backups.admin') ?></th>
                            <th><?= trans('wipe.backups.type') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($backups as $b): ?>
                            <tr>
                                <td>#<?= (int)$b['id'] ?></td>
                                <td><?= htmlspecialchars((string)$b['created_at']) ?></td>
                                <td>
                                    <span class="badge bg-primary"><?= htmlspecialchars($b['operation_type']) ?></span>
                                </td>
                                <td><?= htmlspecialchars($b['scope']) ?></td>
                                <td class="text-end"><?= number_format((int)$b['row_count']) ?></td>
                                <td>
                                    <?php
                                    $cls = match($b['status']) {
                                        'COMPLETED' => 'success',
                                        'RUNNING' => 'warning',
                                        'FAILED' => 'danger',
                                        default => 'secondary',
                                    };
                                    ?>
                                    <span class="badge bg-<?= $cls ?>"><?= htmlspecialchars($b['status']) ?></span>
                                </td>
                                <td><?= htmlspecialchars($b['created_by_username'] ?? '—') ?></td>
                                <td>
                                    <?php if (!empty($b['is_annual'])): ?>
                                        <span class="badge bg-info text-dark"><?= trans('wipe.backups.annual') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="/admin/wipe/backups/view?id=<?= (int)$b['id'] ?>" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="mt-3">
                <ul class="pagination justify-content-center">
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                            <a class="page-link" href="/admin/wipe/backups?page=<?= $p ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>