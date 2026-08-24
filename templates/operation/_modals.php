<?php
/**
 * @var \App\Model\Operation $operation
 * @var array $permissions
 * @var string $backUrl
 * @var string $currentUri
 * @var bool $canDelete
 * @var bool $canManage
 * @var bool $isEventOp
 * @var string $managerRole
 * @var float $taxPercentage
 */

$canDelete = $canDelete ?? false;
$canManage = $canManage ?? false;
$canCompleteEvent = $canCompleteEvent ?? false;
$taxPercentage = (new \App\Service\TransactionService())->getTaxPercentage();
?>
<?php if ($canDelete): ?>
<!-- Delete Operation Modal -->
<div class="modal fade" id="deleteOperationModal" tabindex="-1" aria-labelledby="deleteOperationModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteOperationModalLabel"><?= trans('operations.confirm_delete') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
            </div>
            <div class="modal-body">
                <?= trans('operations.delete_warning') ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <form method="post" action="/operation/manage" class="d-inline" id="deleteOperationForm">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                    <input type="hidden" name="action" value="delete_operation">
                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                    <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                    <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                    <button type="submit" class="btn btn-danger" id="btnConfirmDeleteOperation"><?= trans('operations.delete_operation') ?></button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canCompleteEvent): ?>
<!-- Complete Event Operation Modal -->
<div class="modal fade" id="completeEventModal" tabindex="-1" aria-labelledby="completeEventModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="completeEventModalLabel"><?= trans('operations.confirm_complete_event') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
            </div>
            <div class="modal-body">
                <?= trans('operations.complete_event_warning') ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <form method="post" action="/operation/manage" class="d-inline" id="completeEventForm">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                    <input type="hidden" name="action" value="complete_event">
                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                    <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                    <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                    <button type="submit" class="btn btn-success" id="btnConfirmCompleteEvent"><?= trans('operations.complete_event') ?></button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canManage): ?>
<!-- Approve Event Transaction Modal -->
<div class="modal fade" id="approveEventModal" tabindex="-1" aria-labelledby="approveEventModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-info text-dark">
                <h5 class="modal-title" id="approveEventModalLabel"><?= trans('operations.confirm_event_approval') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info mb-3">
                    <small class="d-block"><strong><?= trans('operations.initiator') ?>:</strong> <span id="approveEventInitiator">-</span></small>
                    <small class="d-block"><strong><?= trans('operations.transactions_included') ?>:</strong> <span id="approveEventTxCount">1</span></small>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <small class="text-muted d-block"><?= trans('operations.net_pending_amount') ?></small>
                        <span class="fw-bold"><span id="approveEventOriginalAmount">0</span></span>
                    </div>
                    <div class="col-6">
                        <small class="text-muted d-block"><?= trans('operations.tax') ?> (<span id="approveEventTaxPercent">0</span>%)</small>
                        <span class="fw-bold"><span id="approveEventTaxAmount">0</span></span>
                    </div>
                </div>
                <div class="alert alert-warning">
                    <small class="text-muted d-block"><?= trans('operations.actual_transfer_amount') ?></small>
                    <h6 class="mb-0" id="approveEventNetAmount">0</h6>
                </div>
                <div class="alert alert-secondary">
                    <small class="text-muted"><strong><?= trans('common.notes') ?>:</strong></small><br>
                    <small id="approveEventNote">-</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <form method="post" action="/operation/manage" id="approveEventForm" class="d-inline">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                    <input type="hidden" name="action" value="approve_transaction">
                    <input type="hidden" name="operation_id" id="approveEventOperationId" value="0">
                    <input type="hidden" name="transaction_id" id="approveEventTransactionId" value="0">
                    <input type="hidden" name="batch_transaction_ids" id="approveEventBatchTransactionIds" value="">
                    <input type="hidden" name="calculated_amount" id="approveEventCalculatedAmount" value="0">
                    <input type="hidden" name="return_url" id="approveEventReturnUrl" value="">
                    <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                    <button type="submit" class="btn btn-success" id="btnApproveEvent">
                        <span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true" style="display:none;" id="approveEventSpinner"></span>
                        <span id="approveEventBtnText"><?= trans('operations.confirm_approval') ?></span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canDelete || $canDeleteAsTargetBanker ?? false): ?>
<!-- Delete Transaction Modal -->
<div class="modal fade" id="deleteTransactionModal" tabindex="-1" aria-labelledby="deleteTransactionModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteTransactionModalLabel"><?= trans('operations.confirm_delete_transaction') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
            </div>
            <div class="modal-body">
                <?= trans('operations.delete_transaction_warning') ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <form method="post" action="/operation/manage" class="d-inline" id="deleteTransactionForm">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                    <input type="hidden" name="action" value="delete_transaction">
                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                    <input type="hidden" name="transaction_id" id="deleteTransactionId" value="0">
                    <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                    <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                    <button type="submit" class="btn btn-danger" id="btnConfirmDeleteTransaction"><?= trans('operations.delete_transaction') ?></button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canCrossOrgCancel ?? false): ?>
<!-- Cancel Cross-Org Purchase Modal -->
<div class="modal fade" id="cancelCrossOrgModal" tabindex="-1" aria-labelledby="cancelCrossOrgModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="cancelCrossOrgModalLabel"><?= trans('operations.cross_org_cancel') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
            </div>
            <div class="modal-body">
                <?= trans('operations.cross_org_cancel_warning') ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <form method="post" action="/operation/manage" class="d-inline" id="cancelCrossOrgForm">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                    <input type="hidden" name="action" value="cross_org_cancel">
                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                    <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                    <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                    <button type="submit" class="btn btn-danger" id="btnConfirmCancelCrossOrg"><?= trans('operations.cross_org_cancel') ?></button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canCrossOrgCancelSale ?? false): ?>
<!-- Cancel Cross-Org Sale Modal -->
<div class="modal fade" id="cancelCrossOrgSaleModal" tabindex="-1" aria-labelledby="cancelCrossOrgSaleModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="cancelCrossOrgSaleModalLabel"><?= trans('operations.cross_org_cancel_sale') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
            </div>
            <div class="modal-body">
                <?= trans('operations.cross_org_cancel_sale_warning') ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <form method="post" action="/operation/manage" class="d-inline" id="cancelCrossOrgSaleForm">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                    <input type="hidden" name="action" value="cross_org_cancel_sale">
                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                    <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                    <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                    <button type="submit" class="btn btn-danger" id="btnConfirmCancelCrossOrgSale"><?= trans('operations.cross_org_cancel_sale') ?></button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canCrossOrgConfirmSale ?? false): ?>
<!-- Confirm Cross-Org Sale (Dispatch) Modal -->
<div class="modal fade" id="confirmCrossOrgSaleModal" tabindex="-1" aria-labelledby="confirmCrossOrgSaleModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="confirmCrossOrgSaleModalLabel"><?= trans('operations.confirm_cross_org_sale') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
            </div>
            <div class="modal-body">
                <?= trans('operations.cross_org_sale_warning') ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <form method="post" action="/operation/manage" class="d-inline" id="confirmCrossOrgSaleForm">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                    <input type="hidden" name="action" value="cross_org_confirm_sale">
                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                    <input type="hidden" name="return_url" value="<?= htmlspecialchars($backUrl) ?>">
                    <input type="hidden" name="current_url" value="<?= htmlspecialchars($currentUri) ?>">
                    <button type="submit" class="btn btn-success" id="btnConfirmCrossOrgSale"><?= trans('operations.cross_org_confirm_sale') ?></button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($canManage || $canDelete || ($canManageAsTargetBanker ?? false) || ($canDeleteAsTargetBanker ?? false) || ($canCrossOrgCancel ?? false) || ($canCrossOrgCancelSale ?? false) || ($canCrossOrgConfirmSale ?? false)): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Approve event modal
    const approveEventModal = document.getElementById('approveEventModal');
    const transactionServiceTaxPercentage = <?= json_encode($taxPercentage) ?>;

    if (approveEventModal) {
        approveEventModal.addEventListener('show.bs.modal', function(event) {
            const triggerButton = event.relatedTarget;
            const transactionId = triggerButton?.getAttribute('data-transaction-id') || '0';
            const operationId = triggerButton?.getAttribute('data-operation-id') || '0';
            const initiatorUserId = triggerButton?.getAttribute('data-initiator-user-id') || '0';
            const initiatorUsername = triggerButton?.getAttribute('data-initiator-username') || '-';
            const returnUrl = triggerButton?.getAttribute('data-return-url') || '/';

            const relatedButtons = Array.from(document.querySelectorAll(
                '[data-event-approve="1"][data-operation-id="' + operationId + '"][data-initiator-user-id="' + initiatorUserId + '"]'
            ));

            const txIds = [];
            let rawNetAmount = 0;
            relatedButtons.forEach(function(btn) {
                const txId = btn.getAttribute('data-transaction-id') || '0';
                const sign = btn.getAttribute('data-transaction-sign') || '+';
                const amount = parseInt(btn.getAttribute('data-transaction-amount') || '0', 10);
                if (txId !== '0') {
                    txIds.push(txId);
                }
                rawNetAmount += sign === '-' ? -amount : amount;
            });

            if (txIds.length === 0) {
                txIds.push(transactionId);
            }

            const operationManagerId = '<?= (int)($operation->manager_user_id ?? 0) ?>';
            let taxAmount = 0;
            if (initiatorUserId !== operationManagerId) {
                taxAmount = Math.round(Math.abs(rawNetAmount) * transactionServiceTaxPercentage / 100);
            }
            let netAmount = rawNetAmount;
            let noteText = '';

            if (rawNetAmount < 0) {
                netAmount = rawNetAmount - taxAmount;
                noteText = <?= json_encode(trans('operations.note_banker_to_user')) ?>;
            } else if (rawNetAmount > 0) {
                netAmount = rawNetAmount - taxAmount;
                noteText = <?= json_encode(trans('operations.note_user_to_banker')) ?>;
            } else {
                netAmount = 0;
                noteText = <?= json_encode(trans('operations.note_zero_net')) ?>;
            }

            document.getElementById('approveEventTransactionId').value = transactionId;
            document.getElementById('approveEventOperationId').value = operationId;
            document.getElementById('approveEventBatchTransactionIds').value = txIds.join(',');
            document.getElementById('approveEventCalculatedAmount').value = Math.abs(netAmount);
            document.getElementById('approveEventReturnUrl').value = returnUrl;

            document.getElementById('approveEventInitiator').textContent = initiatorUsername;
            document.getElementById('approveEventTxCount').textContent = txIds.length.toString();
            document.getElementById('approveEventOriginalAmount').textContent = rawNetAmount.toLocaleString('it-IT');
            document.getElementById('approveEventTaxPercent').textContent = transactionServiceTaxPercentage.toFixed(1);
            document.getElementById('approveEventTaxAmount').textContent = taxAmount.toLocaleString('it-IT');
            document.getElementById('approveEventNetAmount').textContent = netAmount.toLocaleString('it-IT');
            document.getElementById('approveEventNote').textContent = noteText;
        });
    }

    // Delete transaction modal
    const deleteTransactionModal = document.getElementById('deleteTransactionModal');
    const deleteTransactionIdInput = document.getElementById('deleteTransactionId');

    if (deleteTransactionModal && deleteTransactionIdInput) {
        deleteTransactionModal.addEventListener('show.bs.modal', function(event) {
            const triggerButton = event.relatedTarget;
            const transactionId = triggerButton?.getAttribute('data-transaction-id') || '0';
            deleteTransactionIdInput.value = transactionId;
        });
    }

    // Form submit spinners
    const deleteOperationForm = document.getElementById('deleteOperationForm');
    if (deleteOperationForm) {
        deleteOperationForm.addEventListener('submit', function() {
            const btn = document.getElementById('btnConfirmDeleteOperation');
            if (btn) {
                btn.innerHTML = '<span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span> ' + <?= json_encode(trans('operations.deleting')) ?>;
                btn.disabled = true;
            }
        });
    }

    const completeEventForm = document.getElementById('completeEventForm');
    if (completeEventForm) {
        completeEventForm.addEventListener('submit', function() {
            const btn = document.getElementById('btnConfirmCompleteEvent');
            if (btn) {
                btn.innerHTML = '<span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span> ' + <?= json_encode(trans('operations.completing')) ?>;
                btn.disabled = true;
            }
        });
    }

    const deleteTransactionForm = document.getElementById('deleteTransactionForm');
    if (deleteTransactionForm) {
        deleteTransactionForm.addEventListener('submit', function() {
            const btn = document.getElementById('btnConfirmDeleteTransaction');
            if (btn) {
                btn.innerHTML = '<span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span> ' + <?= json_encode(trans('operations.deleting')) ?>;
                btn.disabled = true;
            }
        });
    }

    const approveEventForm = document.getElementById('approveEventForm');
    if (approveEventForm) {
        approveEventForm.addEventListener('submit', function() {
            const btn = document.getElementById('btnApproveEvent');
            const spinner = document.getElementById('approveEventSpinner');
            const btnText = document.getElementById('approveEventBtnText');
            if (btn && spinner && btnText) {
                spinner.style.display = 'inline-block';
                btnText.textContent = <?= json_encode(trans('operations.approving')) ?>;
                btn.disabled = true;
            }
        });
    }

    const cancelCrossOrgForm = document.getElementById('cancelCrossOrgForm');
    if (cancelCrossOrgForm) {
        cancelCrossOrgForm.addEventListener('submit', function() {
            const btn = document.getElementById('btnConfirmCancelCrossOrg');
            if (btn) {
                btn.innerHTML = '<span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span> ' + <?= json_encode(trans('operations.cancelling')) ?>;
                btn.disabled = true;
            }
        });
    }

    const cancelCrossOrgSaleForm = document.getElementById('cancelCrossOrgSaleForm');
    if (cancelCrossOrgSaleForm) {
        cancelCrossOrgSaleForm.addEventListener('submit', function() {
            const btn = document.getElementById('btnConfirmCancelCrossOrgSale');
            if (btn) {
                btn.innerHTML = '<span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span> ' + <?= json_encode(trans('operations.cancelling')) ?>;
                btn.disabled = true;
            }
        });
    }

    const confirmCrossOrgSaleForm = document.getElementById('confirmCrossOrgSaleForm');
    if (confirmCrossOrgSaleForm) {
        confirmCrossOrgSaleForm.addEventListener('submit', function() {
            const btn = document.getElementById('btnConfirmCrossOrgSale');
            if (btn) {
                btn.innerHTML = '<span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span> ' + <?= json_encode(trans('operations.completing')) ?>;
                btn.disabled = true;
            }
        });
    }
});
</script>
<?php endif; ?>