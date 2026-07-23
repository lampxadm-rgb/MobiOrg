<?php
/**
 * @var array $result  Test connection result from StarCommsService::testConnection()
 */
$ok = $result['ok'] ?? false;
$message = $result['message'] ?? 'starcomms.test.failed';
?>
<?php if ($ok): ?>
    <div class="alert alert-success d-flex align-items-center gap-2 py-2">
        <i class="bi bi-check-circle-fill"></i>
        <span><?= trans('admin_starcomms.test_ok') ?></span>
    </div>
    <?php if (!empty($result['missing_scopes'])): ?>
        <div class="alert alert-warning d-flex align-items-center gap-2 py-2 mt-2">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span><?= trans('admin_starcomms.test_ok_missing_scopes', ['scopes' => implode(', ', $result['missing_scopes'])]) ?></span>
        </div>
    <?php endif; ?>
    <?php if (!empty($result['status'])): ?>
        <details class="small text-muted">
            <summary><?= trans('admin_starcomms.test_status_detail') ?></summary>
            <pre class="mt-2 p-2 bg-light rounded"><code><?= htmlspecialchars(json_encode($result['status'], JSON_PRETTY_PRINT)) ?></code></pre>
        </details>
    <?php endif; ?>
<?php else: ?>
    <div class="alert alert-danger d-flex align-items-center gap-2 py-2">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <span><?= trans('admin_starcomms.test_failed') ?></span>
    </div>
    <?php if (!empty($result['error'])): ?>
        <div class="small text-muted mt-1"><?= htmlspecialchars($result['error']) ?></div>
    <?php endif; ?>
<?php endif; ?>