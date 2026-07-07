<?php
// templates/admin/logs.php
/**
 * @var array $logs
 * @var int $currentPage
 * @var int $totalPages
 * @var string|null $currentLevel
 * @var string|null $currentCategory
 */
?>

<div class="card shadow-sm">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">System Logs</h5>
        <div>
            <form method="get" class="d-flex gap-2">
                <select name="level" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="ALL">All Levels</option>
                    <option value="INFO" <?= $currentLevel === 'INFO' ? 'selected' : '' ?>>Info</option>
                    <option value="WARNING" <?= $currentLevel === 'WARNING' ? 'selected' : '' ?>>Warning</option>
                    <option value="ERROR" <?= $currentLevel === 'ERROR' ? 'selected' : '' ?>>Error</option>
                </select>
                <select name="category" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="ALL">All Categories</option>
                    <option value="AUTH" <?= $currentCategory === 'AUTH' ? 'selected' : '' ?>>Auth</option>
                    <option value="API" <?= $currentCategory === 'API' ? 'selected' : '' ?>>API</option>
                    <option value="ADMIN" <?= $currentCategory === 'ADMIN' ? 'selected' : '' ?>>Admin</option>
                    <option value="SYSTEM" <?= $currentCategory === 'SYSTEM' ? 'selected' : '' ?>>System</option>
                </select>
            </form>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover table-striped mb-0">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Level</th>
                        <th>Category</th>
                        <th>User</th>
                        <th>Message</th>
                        <th>Context</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-3">No logs found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td class="text-nowrap" style="font-size: 0.85rem;"><?= htmlspecialchars($log['created_at']) ?></td>
                                <td>
                                    <?php
                                    $badgeClass = match($log['level']) {
                                        'INFO' => 'bg-info text-dark',
                                        'WARNING' => 'bg-warning text-dark',
                                        'ERROR' => 'bg-danger',
                                        default => 'bg-secondary'
                                    };
                                    ?>
                                    <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($log['level']) ?></span>
                                </td>
                                <td><span class="badge bg-secondary"><?= htmlspecialchars($log['category']) ?></span></td>
                                <td>
                                    <?php if ($log['username']): ?>
                                        <?= htmlspecialchars($log['username']) ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($log['message']) ?></td>
                                <td>
                                    <?php if ($log['context'] && $log['context'] !== '[]'): ?>
                                        <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#ctx-<?= $log['id'] ?>">
                                            Show
                                        </button>
                                        <div class="collapse mt-1" id="ctx-<?= $log['id'] ?>">
                                            <pre class="small bg-body-tertiary p-2 mb-0" style="max-width: 300px; overflow:auto;"><?= htmlspecialchars(json_encode(json_decode($log['context']), JSON_PRETTY_PRINT)) ?></pre>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card-footer">
        <nav>
            <ul class="pagination justify-content-center mb-0">
                <?php if ($currentPage > 1): ?>
                    <li class="page-item">
                        <a class="page-link" href="?page=<?= $currentPage - 1 ?>&level=<?= $currentLevel ?>&category=<?= $currentCategory ?>">Previous</a>
                    </li>
                <?php endif; ?>
                
                <li class="page-item disabled"><span class="page-link">Page <?= $currentPage ?> of <?= max(1, $totalPages) ?></span></li>
                
                <?php if ($currentPage < $totalPages): ?>
                    <li class="page-item">
                        <a class="page-link" href="?page=<?= $currentPage + 1 ?>&level=<?= $currentLevel ?>&category=<?= $currentCategory ?>">Next</a>
                    </li>
                <?php endif; ?>
            </ul>
        </nav>
    </div>
</div>
