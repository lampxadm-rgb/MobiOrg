<?php
/**
 * Submit button with spinner partial.
 *
 * @var string $label   Button text (already translated)
 * @var string $icon    Bootstrap icon class (e.g. 'bi-check-circle'), optional
 * @var string $class   Additional CSS classes (optional, defaults to 'btn-primary')
 * @var string $id      Button ID (optional)
 */
$class = $class ?? 'btn-primary';
$id = $id ?? '';
$idAttr = $id !== '' ? ' id="' . htmlspecialchars($id, ENT_QUOTES) . '"' : '';
$iconHtml = !empty($icon) ? '<i class="bi ' . htmlspecialchars($icon) . '"></i> ' : '';
?>
<button type="submit" class="btn <?= htmlspecialchars($class, ENT_QUOTES) ?>"<?= $idAttr ?>>
    <?= $iconHtml ?><?= htmlspecialchars($label, ENT_QUOTES) ?>
    <span class="spinner-grow spinner-grow-sm d-none" role="status" aria-hidden="true"></span>
</button>