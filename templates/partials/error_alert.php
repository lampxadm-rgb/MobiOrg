<?php
/**
 * Error alert partial — used by controllers for HTMX error responses.
 *
 * @var string $message  The error message (already translated)
 * @var string $type     Alert type: 'danger' (default), 'warning', 'info', 'success'
 */
$type = $type ?? 'danger';
?>
<div class="alert alert-<?= htmlspecialchars($type) ?>"><?= htmlspecialchars($message) ?></div>