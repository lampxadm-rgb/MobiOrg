<?php
/**
 * Cart review + submit modal (HTMX partial) — loaded from the DRAFT cart
 * operation detail page ("Send Order" button).
 *
 * Shows the cart items with LIVE prices (re-fetched from the portal),
 * flags stale items (listing removed / qty no longer available) so the
 * user can remove them before submitting, the order total, the payment
 * checkbox, notes and the buyer SC handle. Submitting posts to
 * /operation/manage with action=cross_org_submit.
 *
 * @var int   $operationId   Cart operation id
 * @var array $items         [{log_id, listing_id, name, asset_type, quantity, unit_price, subtotal, available_qty, live, qty_ok}]
 * @var int   $total         Total aUEC (live prices)
 * @var int   $staleItems    Count of items with problems (missing listing / qty exceeded)
 * @var ?string $buyerScHandle Buyer SC handle (display only)
 */
$canSubmit = $staleItems === 0;
?>
<div class="modal fade" id="tradeCartReviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-cart-check me-2"></i><?= trans('assets.trading.submit_cart_title') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post" action="/operation/manage" id="tradeCartSubmitForm">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="operation_id" value="<?= (int)$operationId ?>">
                <input type="hidden" name="action" value="cross_org_submit">
                <input type="hidden" name="current_url" value="<?= htmlspecialchars($returnUrl ?? ('/assets/merchant/operation?id=' . (int)$operationId)) ?>">

                <div class="modal-body">
                    <!-- Items table (LIVE prices) -->
                    <div class="table-responsive mb-3">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th><?= trans('assets.name') ?></th>
                                    <th><?= trans('assets.qty') ?></th>
                                    <th><?= trans('assets.trading.unit_price') ?></th>
                                    <th class="text-end"><?= trans('assets.trading.subtotal') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $item): ?>
                                    <tr class="<?= $item['qty_ok'] ? '' : 'table-danger' ?>">
                                        <td>
                                            <?= htmlspecialchars($item['name']) ?>
                                            <span class="badge bg-secondary ms-1"><?= strtoupper($item['asset_type']) ?></span>
                                            <?php if (!$item['live']): ?>
                                                <div class="small text-danger">
                                                    <i class="bi bi-exclamation-triangle me-1"></i><?= trans('assets.trading.cart_item_listing_gone') ?>
                                                </div>
                                            <?php elseif (!$item['qty_ok']): ?>
                                                <div class="small text-danger">
                                                    <i class="bi bi-exclamation-triangle me-1"></i>
                                                    <?= trans('assets.trading.cart_item_qty_exceeded', ['qty' => $item['available_qty']]) ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($item['quantity']) ?></td>
                                        <td><?= number_format((int)$item['unit_price'], 0, ',', '.') ?> aUEC</td>
                                        <td class="text-end"><strong><?= number_format((int)$item['subtotal'], 0, ',', '.') ?></strong> aUEC</td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($staleItems > 0): ?>
                        <div class="alert alert-danger">
                            <i class="bi bi-exclamation-triangle me-1"></i>
                            <?= trans('assets.trading.cart_stale_items', ['count' => $staleItems]) ?>
                        </div>
                    <?php endif; ?>

                    <!-- Payment Method -->
                    <div class="mb-3">
                        <label class="form-label"><?= trans('assets.trading.payment_method') ?></label>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="pay_auec" id="cartPayAuec" checked>
                            <label class="form-check-label" for="cartPayAuec">
                                <?= trans('assets.trading.pay_auec') ?>
                            </label>
                        </div>
                    </div>

                    <!-- Total -->
                    <div class="mb-3">
                        <div class="card card-body">
                            <div class="d-flex justify-content-between">
                                <span><?= trans('assets.trading.total') ?></span>
                                <strong id="cartReviewTotal"><?= number_format((int)$total, 0, ',', '.') ?> aUEC</strong>
                            </div>
                        </div>
                    </div>

                    <!-- Buyer SC Handle (read-only display) -->
                    <div class="mb-3">
                        <label class="form-label"><?= trans('assets.trading.sc_handle_buyer') ?></label>
                        <?php if ($buyerScHandle !== null && $buyerScHandle !== ''): ?>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-person-badge"></i></span>
                                <input type="text" class="form-control" value="<?= htmlspecialchars($buyerScHandle) ?>" readonly>
                            </div>
                            <small class="text-muted"><?= trans('assets.trading.sc_handle_help') ?></small>
                        <?php else: ?>
                            <div class="alert alert-warning py-2">
                                <i class="bi bi-exclamation-triangle me-1"></i>
                                <?= trans('assets.trading.sc_handle_not_linked_buyer') ?>
                                <a href="/profile" class="alert-link"><?= trans('assets.trading.sc_handle_link_here') ?></a>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Notes -->
                    <div class="mb-3">
                        <label for="cartSubmitNotes" class="form-label"><?= trans('assets.trading.notes') ?></label>
                        <textarea class="form-control" id="cartSubmitNotes" name="notes" rows="2" maxlength="500"></textarea>
                    </div>
                </div>
            </form>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= trans('app.cancel') ?></button>
                <button type="submit" form="tradeCartSubmitForm" class="btn btn-success" <?= $canSubmit ? '' : 'disabled' ?>>
                    <span class="spinner-grow spinner-grow-sm d-none" id="cartSubmitSpinner"></span>
                    <i class="bi bi-send me-1"></i><?= trans('assets.trading.submit_order') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    const modal = document.getElementById('tradeCartReviewModal');
    if (modal) {
        new bootstrap.Modal(modal).show();
    }
    const form = document.getElementById('tradeCartSubmitForm');
    const spinner = document.getElementById('cartSubmitSpinner');
    if (form) {
        form.addEventListener('submit', function() {
            if (spinner) spinner.classList.remove('d-none');
        });
    }
})();
</script>