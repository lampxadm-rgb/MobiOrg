<?php
/** @var array $rows */
/** @var string $table */
/** @var int $backupId */
/** @var int $currentPage */
/** @var int $totalPages */
/** @var int $total */
if (empty($rows)) {
    echo '<div class="alert alert-info">' . trans('wipe.backups.no_rows') . '</div>';
    return;
}
$columns = array_keys($rows[0]);
?>
<div class="card shadow-sm">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h6 class="mb-0"><i class="bi bi-table me-2"></i><code><?= htmlspecialchars($table) ?></code>
            <small class="text-muted ms-2"><?= trans('wipe.backups.total') ?>: <?= number_format($total) ?></small>
        </h6>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive" style="max-height: 480px; overflow: auto;">
            <table class="table table-sm table-bordered table-hover mb-0">
                <thead class="table-light sticky-top">
                    <tr>
                        <?php foreach ($columns as $col): ?>
                            <th><?= htmlspecialchars($col) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach ($columns as $col): ?>
                                <td>
                                    <?php
                                    $val = $row[$col] ?? null;
                                    if ($val === null) {
                                        echo '<span class="text-muted">—</span>';
                                    } elseif (is_string($val) && strlen($val) > 60) {
                                        echo '<span title="' . htmlspecialchars($val) . '">' . htmlspecialchars(mb_substr($val, 0, 60)) . '…</span>';
                                    } else {
                                        echo htmlspecialchars((string)$val);
                                    }
                                    ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($totalPages > 1): ?>
    <nav class="mt-2">
        <ul class="pagination pagination-sm justify-content-center">
            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                    <button class="page-link"
                            hx-get="/admin/wipe/backups/browse?id=<?= $backupId ?>&table=<?= urlencode($table) ?>&page=<?= $p ?>"
                            hx-target="#archive-browser"
                            hx-swap="innerHTML"><?= $p ?></button>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
<?php endif; ?>