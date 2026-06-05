<?php
/**
 * @var \App\Model\Operation $operation
 * @var array $permissions
 * @var string $backUrl
 * @var string $currentUri
 * @var bool $isPendingOp
 * @var bool $canDelete
 * @var string $managerRole
 */

use App\Enum\OperationType;
use App\Enum\OperationStatus;

$statusColors = [
    'PENDING'   => 'bg-warning text-dark',
    'COMPLETED' => 'bg-success',
    'CANCELLED' => 'bg-secondary',
];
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
            <?php if ($canDelete): ?>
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
                    <?= htmlspecialchars(strtoupper($operation->manager_role ?? 'Personal')) ?>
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
        </div>
    </div>
</div>