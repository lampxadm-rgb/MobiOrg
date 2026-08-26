<?php
/**
 * @var array $listing       Portal listing data [{listing_id, org, asset_snapshot, ...}]
 * @var ?string $buyerScHandle Buyer SC in-game handle (from organization_members, null if not linked)
 */
$snap = $listing['asset_snapshot'] ?? [];
$listingId = (int)($listing['listing_id'] ?? 0);
$auecPrice = (int)($snap['auec_price'] ?? 0);
$availableQty = (float)($snap['quantity'] ?? 0);
$isItem = strtolower($snap['asset_type'] ?? 'item') === 'item';
$step = $isItem ? '1' : '0.001';
$min  = $isItem ? '1' : '0.001';
?>
<div class="modal fade" id="tradePurchaseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="/assets/trading/purchase" id="tradePurchaseForm">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="listing_id" value="<?= $listingId ?>">

                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-cart-plus me-2"></i><?= trans('assets.trading.purchase_title') ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <!-- Asset Info -->
                    <div class="mb-3">
                        <strong><?= htmlspecialchars($snap['name'] ?? '?') ?></strong>
                        <span class="badge bg-secondary ms-1"><?= strtoupper($snap['asset_type'] ?? 'ITEM') ?></span>
                    </div>
                    <div class="row mb-3">
                        <div class="col-6">
                            <small class="text-muted d-block"><?= trans('assets.trading.seller_org') ?></small>
                            <span class="badge bg-success"><?= htmlspecialchars($listing['org']['name'] ?? '?') ?></span>
                        </div>
                        <div class="col-6">
                            <small class="text-muted d-block"><?= trans('assets.trading.available_qty') ?></small>
                            <span><?= htmlspecialchars($availableQty) ?></span>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-6">
                            <small class="text-muted d-block"><?= trans('assets.trading.unit_price') ?></small>
                            <strong><?= number_format($auecPrice, 0, ',', '.') ?> aUEC</strong>
                        </div>
                        <div class="col-6">
                            <small class="text-muted d-block"><?= trans('assets.location') ?></small>
                            <span><?= htmlspecialchars($snap['location_name'] ?? '—') ?></span>
                        </div>
                    </div>

                    <hr>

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

                    <!-- Quantity -->
                    <div class="mb-3">
                        <label for="tradeQty" class="form-label"><?= trans('assets.trading.quantity') ?></label>
                        <input type="number" class="form-control" id="tradeQty" name="quantity"
                               min="<?= $min ?>" max="<?= htmlspecialchars($availableQty) ?>"
                               step="<?= $step ?>" value="1" required
                               oninput="updateTradeTotal()">
                        <small class="text-muted"><?= trans('assets.trading.max_available', ['qty' => $availableQty]) ?></small>
                    </div>

                    <!-- Payment Method -->
                    <div class="mb-3">
                        <label class="form-label"><?= trans('assets.trading.payment_method') ?></label>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="pay_auec" id="payAuec" checked onchange="updateTradeTotal()">
                            <label class="form-check-label" for="payAuec">
                                <?= trans('assets.trading.pay_auec') ?>
                            </label>
                        </div>
                    </div>

                    <!-- Total -->
                    <div class="mb-3">
                        <div class="card card-body bg-light">
                            <div class="d-flex justify-content-between">
                                <span><?= trans('assets.trading.total') ?></span>
                                <strong id="tradeTotal"><?= number_format($auecPrice, 0, ',', '.') ?> aUEC</strong>
                            </div>
                        </div>
                    </div>

                    <!-- Notes -->
                    <div class="mb-3">
                        <label for="tradeNotes" class="form-label"><?= trans('assets.trading.notes') ?></label>
                        <textarea class="form-control" id="tradeNotes" name="notes" rows="2" maxlength="500"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= trans('general.cancel') ?></button>
                    <button type="submit" class="btn btn-success">
                        <span class="spinner-grow spinner-grow-sm d-none" id="tradeSubmitSpinner"></span>
                        <i class="bi bi-cart-check me-1"></i><?= trans('assets.trading.submit_order') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function() {
    const modal = document.getElementById('tradePurchaseModal');
    if (modal) {
        new bootstrap.Modal(modal).show();
    }

    const unitPrice = <?= $auecPrice ?>;
    const qtyInput = document.getElementById('tradeQty');
    const payAuecCb = document.getElementById('payAuec');
    const totalEl = document.getElementById('tradeTotal');
    const form = document.getElementById('tradePurchaseForm');

    window.updateTradeTotal = function() {
        const qty = parseFloat(qtyInput.value) || 0;
        const payAuec = payAuecCb.checked;
        const total = payAuec ? Math.round(unitPrice * qty) : 0;
        totalEl.textContent = total.toLocaleString('it-IT') + ' aUEC';
    };

    // Spinner on submit
    if (form) {
        form.addEventListener('submit', function() {
            const spinner = document.getElementById('tradeSubmitSpinner');
            if (spinner) spinner.classList.remove('d-none');
        });
    }
})();
</script>