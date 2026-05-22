<?php
/**
 * @var array $operations
 * @var string $pageTitle
 * @var string|null $cardTitle
 * @var bool $showRoles
 */
$showRoles = $showRoles ?? true;
?>
<div class="container-fluid p-0">
    <div class="card shadow-sm border-0 mb-4 border-secondary">
        <?php if (!empty($cardTitle)): ?>
        <div class="card-header bg-secondary text-white">
            <h5 class="mb-0"><?= htmlspecialchars($cardTitle) ?></h5>
        </div>
        <?php endif; ?>
        <div class="card-body p-0">
            <?php include __DIR__ . '/partials/operation_table.php'; ?>
        </div>
    </div>
</div>
