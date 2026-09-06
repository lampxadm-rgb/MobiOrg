<?php
/**
 * Seller approve modal for a multi-item cross-org order (HTMX partial).
 *
 * Loaded by the incoming-orders widget Approve button via
 * GET /assets/trade-approve-modal. Lists each order item with a confirmed
 * quantity input (default = ordered qty, max = min(ordered qty, local
 * available stack)). Items with no local asset are flagged — the approval
 * is all-or-nothing (approveCrossOrgSale fails if any item cannot be
 * resolved).
 *
 * Submits to POST /assets/trade-manage (action=approve) with parallel
 * item_id[] + confirmed_quantity[] arrays.
 *
 * @var array $order Portal order [{id, buyer_org, items[], notes, status, ...}]
 * @var array $items [{id, name, asset_type, ordered_qty, unit_price, local_qty, local_asset}]
 */
$hasUnresolvable = false;
foreach ($items as $item) {
    if (!$item['local_asset']) {
        $hasUnresolvable = true;
        break;
    }
}
?>
<div class="modal fade" id="tradeApproveModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-check2-circle me-2"></i><?= trans('assets.trading.approve_order_title') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post" action="/assets/trade-manage" id="tradeApproveMultiForm">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="action" value="approve">
                <input type="hidden" name="portal_order_id" value="<?= (int)$order['id'] ?>">
                <input type="hidden" name="return_to" value="/assets/merchant">

                <div class="modal-body">
                    <div class="mb-3">
                        <small class="text-muted d-block"><?= trans('assets.trading.buyer_org') ?></small>
                        <span class="badge bg-success"><?= htmlspecialchars($order['buyer_org']['name'] ?? '?') ?></span>
                        <?php if (!empty($order['buyer_sc_handle'])): ?>
                            <span class="ms-2"><i class="bi bi-person-badge me-1"></i><?= htmlspecialchars($order['buyer_sc_handle']) ?></span>
                        <?php endif; ?>
                    </div>

                    <!-- Per-item confirmed quantities -->
                    <div class="table-responsive mb-3">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th><?= trans('assets.name') ?></th>
                                    <th><?= trans('assets.trading.ordered_qty') ?></th>
                                    <th><?= trans('assets.trading.local_available') ?></th>
                                    <th><?= trans('assets.trading.price_auec') ?></th>
                                    <th><?= trans('assets.trading.confirmed_qty') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $item): ?>
                                    <?php
                                    $maxQty = min((float)$item['ordered_qty'], (float)$item['local_qty']);
                                    $isItem = strtolower($item['asset_type'] ?? 'item') === 'item';
                                    $step = $isItem ? '1' : '0.001';
                                    ?>
                                    <tr class="<?= $item['local_asset'] ? '' : 'table-danger' ?>">
                                        <td>
                                            <?= htmlspecialchars($item['name']) ?>
                                            <span class="badge bg-secondary ms-1"><?= strtoupper($item['asset_type']) ?></span>
                                            <?php if (!$item['local_asset']): ?>
                                                <div class="small text-danger">
                                                    <i class="bi bi-exclamation-triangle me-1"></i><?= trans('assets.trading.no_local_asset') ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($item['ordered_qty']) ?></td>
                                        <td><?= $item['local_asset'] ? htmlspecialchars($item['local_qty']) : '—' ?></td>
                                        <td><?= number_format((int)$item['unit_price'], 0, ',', '.') ?> aUEC</td>
                                        <td style="min-width: 110px;">
                                            <?php if ($item['local_asset'] && $maxQty > 0): ?>
                                                <input type="number" class="form-control form-control-sm"
                                                       name="item_id[]" value="<?= (int)$item['id'] ?>" hidden>
                                                <input type="number" class="form-control form-control-sm"
                                                       name="confirmed_quantity[]"
                                                       min="<?= $isItem ? '1' : '0.001' ?>"
                                                       max="<?= htmlspecialchars((string)$maxQty) ?>"
                                                       step="<?= $step ?>"
                                                       value="<?= htmlspecialchars((string)$maxQty) ?>"
                                                       data-unit-price="<?= (int)$item['unit_price'] ?>"
                                                       oninput="updateApproveTotal()" required>
                                            <?php else: ?>
                                                <input type="number" name="item_id[]" value="<?= (int)$item['id'] ?>" hidden>
                                                <input type="number" name="confirmed_quantity[]" value="0" hidden>
                                                <span class="text-danger">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($hasUnresolvable): ?>
                        <div class="alert alert-danger">
                            <i class="bi bi-exclamation-triangle me-1"></i>
                            <?= trans('assets.trading.approve_blocked_missing_asset') ?>
                        </div>
                    <?php endif; ?>

                    <!-- Order notes (buyer) -->
                    <?php if (!empty($order['notes'])): ?>
                        <div class="mb-3">
                            <small class="text-muted d-block"><?= trans('assets.trading.notes') ?></small>
                            <?= htmlspecialchars($order['notes']) ?>
                        </div>
                    <?php endif; ?>

                    <!-- Total preview -->
                    <div class="mb-3">
                        <div class="card card-body">
                            <div class="d-flex justify-content-between">
                                <span><?= trans('assets.trading.total') ?></span>
                                <strong id="tradeApproveTotal">— aUEC</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= trans('app.cancel') ?></button>
                <button type="submit" form="tradeApproveMultiForm" class="btn btn-success" <?= $hasUnresolvable ? 'disabled' : '' ?>>
                    <span class="spinner-grow spinner-grow-sm d-none" id="tradeApproveSpinner"></span>
                    <i class="bi bi-check2 me-1"></i><?= trans('assets.trading.approve') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    const modal = document.getElementById('tradeApproveModal');
    if (modal) {
        new bootstrap.Modal(modal).show();
        // Remove the modal from the DOM when hidden (it's injected by HTMX)
        modal.addEventListener('hidden.bs.modal', function() {
            const backdrop = document.querySelector('.modal-backdrop');
            if (backdrop) backdrop.remove();
            modal.remove();
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('overflow');
            document.body.style.removeProperty('padding-right');
        });
    }

    window.updateApproveTotal = function() {
        const inputs = document.querySelectorAll('#tradeApproveMultiForm input[name="confirmed_quantity[]"]:not([hidden])');
        let total = 0;
        inputs.forEach(function(input) {
            const qty = parseFloat(input.value) || 0;
            const price = parseInt(input.dataset.unitPrice || '0', 10);
            total += Math.round(qty * price);
        });
        const totalEl = document.getElementById('tradeApproveTotal');
        if (totalEl) {
            totalEl.textContent = new Intl.NumberFormat('it-IT').format(total) + ' aUEC';
        }
    };
    window.updateApproveTotal();

    const form = document.getElementById('tradeApproveMultiForm');
    const spinner = document.getElementById('tradeApproveSpinner');
    if (form) {
        form.addEventListener('submit', function() {
            if (spinner) spinner.classList.remove('d-none');
        });
    }
})();
</script>