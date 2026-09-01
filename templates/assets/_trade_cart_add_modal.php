<?php
/**
 * Add-to-cart modal for a cross-org listing (HTMX partial).
 *
 * Only the quantity is collected here — the item is added to the buyer's
 * DRAFT cart for the seller org (one cart per org). Payment method, notes
 * and SC handle are collected at cart review/submit time
 * (see _trade_cart_review.php).
 *
 * @var array $listing Portal listing data [{listing_id, org, asset_snapshot, ...}]
 */
$snap = $listing['asset_snapshot'] ?? [];
$listingId = (int)($listing['listing_id'] ?? 0);
$auecPrice = (int)($snap['auec_price'] ?? 0);
$availableQty = (float)($snap['quantity'] ?? 0);
$isItem = strtolower($snap['asset_type'] ?? 'item') === 'item';
$step = $isItem ? '1' : '0.001';
$min  = $isItem ? '1' : '0.001';
?>
<div class="modal fade" id="tradeCartAddModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="/assets/trading/cart-add" id="tradeCartAddForm">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="listing_id" value="<?= $listingId ?>">

                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-cart-plus me-2"></i><?= trans('assets.trading.add_to_cart_title') ?></h5>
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

                    <!-- Quantity -->
                    <div class="mb-3">
                        <label for="tradeCartQty" class="form-label"><?= trans('assets.trading.quantity') ?></label>
                        <input type="number" class="form-control" id="tradeCartQty" name="quantity"
                               min="<?= $min ?>" max="<?= htmlspecialchars($availableQty) ?>"
                               step="<?= $step ?>" value="<?= $isItem ? '1' : $min ?>" required
                               oninput="updateCartAddTotal()">
                        <small class="text-muted"><?= trans('assets.trading.max_available', ['qty' => $availableQty]) ?></small>
                    </div>

                    <!-- Subtotal preview -->
                    <div class="mb-3">
                        <div class="card card-body bg-light">
                            <div class="d-flex justify-content-between">
                                <span><?= trans('assets.trading.subtotal') ?></span>
                                <strong id="cartAddTotal"><?= number_format($isItem ? $auecPrice : 0, 0, ',', '.') ?> aUEC</strong>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-info py-2 mb-0">
                        <i class="bi bi-info-circle me-1"></i><?= trans('assets.trading.cart_add_help') ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= trans('app.cancel') ?></button>
                    <button type="submit" class="btn btn-success">
                        <span class="spinner-grow spinner-grow-sm d-none" id="cartAddSubmitSpinner"></span>
                        <i class="bi bi-cart-plus me-1"></i><?= trans('assets.trading.add_to_cart') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function() {
    const modal = document.getElementById('tradeCartAddModal');
    if (modal) {
        new bootstrap.Modal(modal).show();
    }

    const unitPrice = <?= $auecPrice ?>;
    const qtyInput = document.getElementById('tradeCartQty');
    const totalEl = document.getElementById('cartAddTotal');
    const form = document.getElementById('tradeCartAddForm');
    const spinner = document.getElementById('cartAddSubmitSpinner');

    window.updateCartAddTotal = function() {
        if (!qtyInput || !totalEl) return;
        const qty = parseFloat(qtyInput.value) || 0;
        totalEl.textContent = new Intl.NumberFormat('it-IT').format(Math.round(unitPrice * qty)) + ' aUEC';
    };

    if (form) {
        form.addEventListener('submit', function() {
            if (spinner) spinner.classList.remove('d-none');
        });
    }
})();
</script>