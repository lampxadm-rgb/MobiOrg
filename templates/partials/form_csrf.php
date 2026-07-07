<?php
/**
 * CSRF hidden field partial.
 * Usage: <?php require __DIR__ . '/partials/form_csrf.php'; ?>
 * Or via renderPartial in controllers.
 */
?>
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>">