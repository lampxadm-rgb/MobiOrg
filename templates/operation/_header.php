<?php
/**
 * @var \App\Model\Operation $operation
 * @var array $permissions
 * @var string $backUrl
 * @var string $currentUri
 * @var bool $isPendingOp
 * @var bool $canDelete
 * @var string $managerRole
 * @var string|null $viewContext  Role context from URL path (null=personal, 'admin'|'banker'|'captain'|'merchant')
 */

use App\Enum\OperationType;
use App\Enum\OperationStatus;
use App\Enum\SystemRole;

$statusColors = [
    OperationStatus::PENDING->value   => 'bg-warning text-dark',
    OperationStatus::COMPLETED->value => 'bg-success',
    OperationStatus::CANCELLED->value => 'bg-secondary',
];

$viewContext = $viewContext ?? null;
// Show delete operation button only in admin or banker context
$showDeleteOperation = $canDelete && in_array($viewContext, [SystemRole::ADMIN->value, SystemRole::BANKER->value], true);
?>
<div class="card shadow-sm border-0 mb-4 <?= $isPendingOp ? 'border-warning' : '' ?>">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">
            <i class="bi bi-box-seam me-2"></i>
            <?= trans('operations.detail_title') ?> #<?= (int)$operation->id ?>
        </h5>
        <div class="d-flex align-items-center gap-2">
            <span class="badge <?= $statusColors[$operation->status] ?? 'bg-secondary' ?>">
                <?= htmlspecialchars(OperationStatus::from($operation->status)->label()) ?>
            </span>
            <?php if ($showDeleteOperation): ?>
                <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#deleteOperationModal">
                    <i class="bi bi-trash me-1"></i><?= trans('operations.delete') ?>
                </button>
            <?php endif; ?>
            <a href="<?= htmlspecialchars($backUrl) ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i><?= trans('common.back') ?>
            </a>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <small class="text-muted d-block"><?= trans('common.type') ?></small>
                <span class="fw-semibold"><?= htmlspecialchars(OperationType::from($operation->type)->label()) ?></span>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block"><?= trans('common.status') ?></small>
                <span class="badge <?= $statusColors[$operation->status] ?? 'bg-secondary' ?>">
                    <?= htmlspecialchars(OperationStatus::from($operation->status)->label()) ?>
                </span>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block"><?= trans('common.created_by') ?></small>
                <span><?= htmlspecialchars($operation->created_by_username ?? (string)($operation->created_by ?? '-')) ?></span>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block"><?= trans('common.date') ?></small>
                <span><?= date('Y-m-d H:i', strtotime($operation->created_at)) ?></span>
            </div>
            <div class="col-md-3">
                <small class="text-muted d-block"><?= trans('operations.manager') ?></small>
                <span class="badge bg-primary">
                    <?php
                    $displayRole = $operation->manager_role ?? 'Personal';
                    if ($displayRole === SystemRole::UNIT_ROLE->value) $displayRole = 'Personal';
                    ?>
                    <?= htmlspecialchars(strtoupper($displayRole)) ?>
                    <?php if (!empty($operation->manager_username)): ?>
                        - <?= htmlspecialchars($operation->manager_username) ?>
                    <?php endif; ?>
                </span>
            </div>
            <?php if (!empty($operation->description)): ?>
            <div class="col-12 mt-2">
                <small class="text-muted d-block"><?= trans('common.description') ?></small>
                <span><?= nl2br(htmlspecialchars($operation->description)) ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($operation->source_operation_id)): ?>
            <div class="col-12 mt-2">
                <a href="<?= htmlspecialchars($operationPath ?? '/bank/operation') ?>?id=<?= (int)$operation->source_operation_id ?>" class="btn btn-sm btn-outline-info">
                    <i class="bi bi-box-seam me-1"></i> <?= trans('operations.view_source_operation') ?> #<?= (int)$operation->source_operation_id ?>
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>