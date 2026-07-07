<?php
/** @var App\Model\User $targetUser */
/** @var float $balance */
/** @var float $pending */
/** @var App\Model\UserCredit[] $history */
/** @var bool $isAdminView */
/** @var array $eventBreakdown */
/** @var float $totalEventCredits */
/** @var float $totalLedgerEarned */
/** @var float $totalSpent */
use App\Enum\CreditSourceType;
use App\Enum\CreditStatus;
?>
<div class="container mt-4">
    <div class="row mb-4">
        <div class="col-12">
            <h1 class="mb-0">
                <i class="bi bi-cash-stack me-2"></i>
                <?php if ($isAdminView): ?>
                    <?= trans('credits.admin_history_title') ?> <?= htmlspecialchars($targetUser->username) ?>
                <?php else: ?>
                    <?= trans('credits.title') ?>
                <?php endif; ?>
            </h1>
        </div>
    </div>

    <?php if ($isAdminView): ?>
        <div class="row mb-3">
            <div class="col-12">
                <a href="/members" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i> <?= trans('credits.back_to_members') ?>
                </a>
                <a href="/admin/credits/adjust?user_id=<?= $targetUser->id ?>" class="btn btn-sm btn-warning ms-2">
                    <i class="bi bi-pencil-square me-1"></i> <?= trans('members.adjust_credits') ?>
                </a>
            </div>
        </div>
    <?php endif; ?>

    <!-- Balance Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card shadow-sm h-100">
                <div class="card-body text-center py-4">
                    <p class="text-muted mb-1"><?= trans('credits.balance') ?></p>
                    <div class="display-4 fw-bold text-success">
                        <?= number_format($balance, 2, ',', '.') ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card shadow-sm h-100">
                <div class="card-body text-center py-4">
                    <p class="text-muted mb-1"><?= trans('credits.pending') ?></p>
                    <div class="display-4 fw-bold <?= $pending > 0 ? 'text-warning' : 'text-muted' ?>">
                        <?= number_format($pending, 2, ',', '.') ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Credit Sources -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-diagram-3 me-1"></i> <?= trans('credits.sources') ?></h5>
                </div>
                <div class="card-body">
                    <!-- Event Credits Detail Table -->
                    <h6 class="text-muted mb-3"><i class="bi bi-calendar-event me-1"></i> <?= trans('credits.event_details') ?></h6>
                    <?php if (empty($eventBreakdown)): ?>
                        <div class="alert alert-info mb-4">
                            <?= trans('credits.no_history') ?>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive mb-4">
                            <table class="table table-hover align-middle table-sm">
                                <thead>
                                    <tr>
                                        <th scope="col"><?= trans('credits.category') ?></th>
                                        <th scope="col"><?= trans('credits.event_name') ?></th>
                                        <th scope="col"><?= trans('credits.event_date') ?></th>
                                        <th scope="col" class="text-end"><?= trans('credits.earned') ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($eventBreakdown as $event): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($event['category']) ?></td>
                                            <td><?= htmlspecialchars($event['event_name']) ?></td>
                                            <td><?= htmlspecialchars($event['event_date']) ?></td>
                                            <td class="text-end fw-bold text-success">
                                                +<?= number_format($event['credits'], 2, ',', '.') ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="table-group-divider">
                                        <td colspan="3" class="fw-bold text-end"><?= trans('credits.total_event_credits') ?></td>
                                        <td class="text-end fw-bold text-success">
                                            <?= number_format($totalEventCredits, 2, ',', '.') ?>
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    <?php endif; ?>

                    <!-- Summary Badges -->
                    <div class="row g-3">
                        <div class="col-md-3 col-6">
                            <div class="card text-center h-100">
                                <div class="card-body py-3">
                                    <p class="text-muted mb-1 small"><?= trans('credits.total_event_credits') ?></p>
                                    <div class="h5 fw-bold text-success">
                                        <?= number_format($totalEventCredits, 2, ',', '.') ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="card text-center h-100">
                                <div class="card-body py-3">
                                    <p class="text-muted mb-1 small"><?= trans('credits.total_ledger_earned') ?></p>
                                    <div class="h5 fw-bold text-success">
                                        <?= number_format($totalLedgerEarned, 2, ',', '.') ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="card text-center h-100">
                                <div class="card-body py-3">
                                    <p class="text-muted mb-1 small"><?= trans('credits.total_spent') ?></p>
                                    <div class="h5 fw-bold text-danger">
                                        −<?= number_format($totalSpent, 2, ',', '.') ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="card text-center h-100">
                                <div class="card-body py-3">
                                    <p class="text-muted mb-1 small"><?= trans('credits.balance') ?></p>
                                    <div class="h5 fw-bold text-success">
                                        <?= number_format($balance, 2, ',', '.') ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- History Table -->
    <div class="row">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bi bi-clock-history me-1"></i> <?= trans('credits.history') ?></h5>
                </div>
                <div class="card-body">
                    <?php if (empty($history)): ?>
                        <div class="alert alert-info mb-0">
                            <?= trans('credits.no_history') ?>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th scope="col"><?= trans('credits.date') ?></th>
                                        <th scope="col"><?= trans('credits.type') ?></th>
                                        <th scope="col" class="text-end"><?= trans('credits.amount') ?></th>
                                        <th scope="col"><?= trans('credits.status') ?></th>
                                        <th scope="col"><?= trans('credits.note') ?></th>
                                        <th scope="col"><?= trans('credits.operation') ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($history as $credit): ?>
                                        <?php
                                        $sourceEnum = $credit->getSourceTypeEnum();
                                        $statusEnum = $credit->getStatusEnum();
                                        $typeLabel = $sourceEnum ? $sourceEnum->label() : htmlspecialchars($credit->source_type);
                                        $statusLabel = $statusEnum ? $statusEnum->label() : htmlspecialchars($credit->status);
                                        $amountClass = $credit->isPositive() ? 'text-success' : 'text-danger';
                                        ?>
                                        <tr>
                                            <td><?= htmlspecialchars($credit->created_at ?? '—') ?></td>
                                            <td>
                                                <span class="badge text-bg-secondary"><?= $typeLabel ?></span>
                                            </td>
                                            <td class="text-end fw-bold <?= $amountClass ?>">
                                                <?= $credit->getFormattedAmount() ?>
                                            </td>
                                            <td>
                                                <span class="badge <?= $credit->getStatusBadgeClass() ?>">
                                                    <?= $statusLabel ?>
                                                </span>
                                            </td>
                                            <td><?= htmlspecialchars($credit->note ?? '—') ?></td>
                                            <td>
                                                <?php if (!empty($credit->operation_id) && $credit->operation_id > 0): ?>
                                                    <a href="/operation?id=<?= (int)$credit->operation_id ?>"
                                                       class="text-decoration-none small"
                                                       title="<?= trans('credits.operation') ?> #<?= (int)$credit->operation_id ?>">
                                                        #<?= (int)$credit->operation_id ?>
                                                        <i class="bi bi-box-arrow-up-right ms-1"></i>
                                                    </a>
                                                <?php else: ?>
                                                    —
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>