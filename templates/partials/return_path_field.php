<?php
/**
 * Return path hidden field partial.
 * Used by modal forms to preserve the user's navigation context across POST actions.
 *
 * @var string $returnPath  The return path (already validated by controller)
 */
$returnPath = $returnPath ?? '';
?>
<input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath, ENT_QUOTES) ?>">