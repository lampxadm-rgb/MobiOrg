<?php
/**
 * @var App\Model\User|null $user
 * @var array $listings       Portal trade listings [{listing_id, org, asset_ref, asset_snapshot, updated_at}]
 * @var array $outgoingOrders Portal outgoing orders [{id, listing_id, buyer_org, seller_org, asset_snapshot, quantity, auec_unit_price, pay_with_credits, pay_with_auec, notes, status, buyer_sc_handle, seller_sc_handle, ...}]
 * @var bool $isMerchant      Whether the current user can purchase (MERCHANT role)
 */
use App\Enum\SystemRole;

$_currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/assets/trading';

$statusBadgeMap = [
    'pending'          => 'bg-warning text-dark',
    'approved'         => 'bg-info text-dark',
    'receipt_confirmed'=> 'bg-primary',
    'completed'        => 'bg-success',
    'cancelled'        => 'bg-secondary',
    'denied'           => 'bg-danger',
];

// Asset-context locations for the confirm-receipt location autocomplete
$assetLocations = (new \App\Service\ScwService())->getLocations('asset');
?>
<div class="container-fluid p-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <a href="/assets" class="btn btn-outline-secondary me-2"><i class="bi bi-arrow-left"></i> <?= trans('general.back') ?></a>
            <h2 class="text-success m-0 d-inline-block align-middle"><i class="bi bi-arrow-left-right me-2"></i><?= trans('assets.trading.title') ?></h2>
        </div>
    </div>

    <!-- Tabs -->
    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#browse" type="button">
                <i class="bi bi-shop-window me-1"></i><?= trans('assets.trading.browse') ?>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#outgoing" type="button">
                <i class="bi bi-box-arrow-up me-1"></i><?= trans('assets.trading.outgoing_orders') ?>
                <?php if (!empty($outgoingOrders)): ?>
                    <span class="badge bg-primary ms-1"><?= count($outgoingOrders) ?></span>
                <?php endif; ?>
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- Browse Tab -->
        <div class="tab-pane fade show active" id="browse" role="tabpanel">
            <?php if (empty($listings)): ?>
                <div class="alert alert-info">
                    <i class="bi bi-info-circle me-1"></i><?= trans('assets.trading.no_listings') ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th><?= trans('assets.trading.org') ?></th>
                                <th><?= trans('assets.name') ?></th>
                                <th><?= trans('assets.type') ?></th>
                                <th><?= trans('assets.qty') ?></th>
                                <th><?= trans('assets.quality') ?></th>
                                <th><?= trans('assets.trading.price_auec') ?></th>
                                <th><?= trans('assets.location') ?></th>
                                <th class="text-end"><?= trans('general.actions') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($listings as $listing): ?>
                                <?php $snap = $listing['asset_snapshot'] ?? []; ?>
                                <tr>
                                    <td>
                                        <span class="badge bg-success"><?= htmlspecialchars($listing['org']['name'] ?? '?') ?></span>
                                    </td>
                                    <td><?= htmlspecialchars($snap['name'] ?? trans('assets.unknown')) ?></td>
                                    <td>
                                        <?php $type = strtoupper($snap['asset_type'] ?? 'ITEM'); ?>
                                        <span class="badge bg-secondary"><?= $type ?></span>
                                    </td>
                                    <td><?= htmlspecialchars($snap['quantity'] ?? 0) ?></td>
                                    <td><?= htmlspecialchars($snap['quality'] ?? 1000) ?></td>
                                    <td><strong><?= number_format((int)($snap['auec_price'] ?? 0), 0, ',', '.') ?></strong> aUEC</td>
                                    <td><?= htmlspecialchars($snap['location_name'] ?? '—') ?></td>
                                    <td class="text-end">
                                        <?php if ($isMerchant): ?>
                                            <button class="btn btn-sm btn-success"
                                                    hx-get="/assets/trading/purchase?listing_id=<?= (int)$listing['listing_id'] ?>"
                                                    hx-target="#trade-modal-container"
                                                    hx-swap="innerHTML">
                                                <i class="bi bi-cart-plus"></i> <?= trans('assets.trading.request_purchase') ?>
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted small"><?= trans('assets.trading.merchant_only') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Outgoing Orders Tab -->
        <div class="tab-pane fade" id="outgoing" role="tabpanel">
            <?php if (empty($outgoingOrders)): ?>
                <div class="alert alert-info">
                    <i class="bi bi-info-circle me-1"></i><?= trans('assets.trading.no_outgoing_orders') ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th><?= trans('assets.trading.seller_org') ?></th>
                                <th><?= trans('assets.name') ?></th>
                                <th><?= trans('assets.qty') ?></th>
                                <th><?= trans('assets.trading.price_auec') ?></th>
                                <th><?= trans('assets.trading.sc_handle_seller') ?></th>
                                <th><?= trans('assets.trading.status') ?></th>
                                <th class="text-end"><?= trans('general.actions') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($outgoingOrders as $order): ?>
                                <?php
                                $snap = $order['asset_snapshot'] ?? [];
                                $status = $order['status'] ?? 'pending';
                                $badgeClass = $statusBadgeMap[$status] ?? 'bg-secondary';
                                $canCancel = in_array($status, ['pending', 'approved'], true);
                                $canConfirmReceipt = $status === 'approved';
                                ?>
                                <tr>
                                    <td><span class="badge bg-success"><?= htmlspecialchars($order['seller_org']['name'] ?? '?') ?></span></td>
                                    <td><?= htmlspecialchars($snap['name'] ?? trans('assets.unknown')) ?></td>
                                    <td><?= htmlspecialchars($order['quantity'] ?? 0) ?></td>
                                    <td><?= number_format((int)($order['auec_unit_price'] ?? 0) * (float)($order['quantity'] ?? 0), 0, ',', '.') ?> aUEC</td>
                                    <td>
                                        <?php if (!empty($order['seller_sc_handle'])): ?>
                                            <i class="bi bi-person-badge me-1"></i><?= htmlspecialchars($order['seller_sc_handle']) ?>
                                        <?php else: ?>
                                            <span class="text-muted"><?= trans('assets.trading.sc_handle_pending_seller') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge <?= $badgeClass ?>"><?= trans('assets.trade_status.' . $status) ?></span></td>
                                    <td class="text-end">
                                        <?php if ($canConfirmReceipt): ?>
                                            <form method="post" action="/assets/trade-manage" class="d-inline-flex gap-2 align-items-center flex-wrap">
                                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                                <input type="hidden" name="action" value="confirm_receipt">
                                                <input type="hidden" name="portal_order_id" value="<?= (int)$order['id'] ?>">
                                                <input type="hidden" name="return_to" value="<?= htmlspecialchars($_currentPath) ?>">
                                                <div class="position-relative autocomplete-wrap" style="min-width: 180px;">
                                                    <input type="text" class="form-control form-control-sm autocomplete-input loc-autocomplete-input"
                                                           id="loc_search_cr_<?= (int)$order['id'] ?>"
                                                           placeholder="<?= trans('assets.search_location') ?>" autocomplete="off"
                                                           data-dropdown="#loc_dropdown_cr_<?= (int)$order['id'] ?>"
                                                           data-hidden="#loc_hidden_cr_<?= (int)$order['id'] ?>">
                                                    <input type="hidden" name="location" id="loc_hidden_cr_<?= (int)$order['id'] ?>" value="">
                                                    <div class="dropdown-menu autocomplete-dropdown" id="loc_dropdown_cr_<?= (int)$order['id'] ?>"
                                                         style="max-height: 250px; overflow-y: auto;">
                                                        <?php foreach ($assetLocations as $loc): ?>
                                                            <?php $locLabel = \App\Service\ScwService::formatLocationLabel($loc['name'], $loc['parent_name'] ?? ''); ?>
                                                            <a href="#" class="dropdown-item autocomplete-option py-1"
                                                               data-id="<?= htmlspecialchars($loc['type'] . '-' . $loc['id']) ?>"
                                                               data-name="<?= htmlspecialchars($locLabel) ?>">
                                                                <?= htmlspecialchars($locLabel) ?>
                                                            </a>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                                <button type="submit" class="btn btn-sm btn-primary"
                                                        onclick="return confirm('<?= trans('assets.trading.confirm_receipt_confirm') ?>')">
                                                    <i class="bi bi-check-circle"></i> <?= trans('assets.trading.confirm_receipt') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($canCancel): ?>
                                            <form method="post" action="/assets/trade-manage" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                                <input type="hidden" name="action" value="cancel">
                                                <input type="hidden" name="portal_order_id" value="<?= (int)$order['id'] ?>">
                                                <input type="hidden" name="return_to" value="<?= htmlspecialchars($_currentPath) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger"
                                                        onclick="return confirm('<?= trans('assets.trading.cancel_confirm') ?>')">
                                                    <i class="bi bi-x-circle"></i> <?= trans('general.cancel') ?>
                                                </button>
                                            </form>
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

<!-- Modal container for HTMX-loaded purchase modal -->
<div id="trade-modal-container"></div>

<script>
document.querySelectorAll('.loc-autocomplete-input').forEach(function(input) {
    var ddSelector = input.getAttribute('data-dropdown');
    var hiddenSelector = input.getAttribute('data-hidden');
    var dropdown = document.querySelector(ddSelector);
    var hiddenInput = document.querySelector(hiddenSelector);
    if (!dropdown || !hiddenInput) return;
    var options = dropdown.querySelectorAll('.autocomplete-option');
    var justSelected = false;

    function filterAndShow() {
        if (justSelected) { justSelected = false; return; }
        var val = (input.value || '').toLowerCase().trim();
        options.forEach(function(opt) {
            var name = (opt.getAttribute('data-name') || '').toLowerCase();
            opt.style.display = name.indexOf(val) !== -1 ? '' : 'none';
        });
        var rect = input.getBoundingClientRect();
        dropdown.style.position = 'fixed';
        dropdown.style.top = rect.bottom + 'px';
        dropdown.style.left = rect.left + 'px';
        dropdown.style.width = rect.width + 'px';
        dropdown.style.zIndex = '1060';
        dropdown.classList.add('show');
    }
    function hideDropdown() { dropdown.classList.remove('show'); }

    function hideOnScroll(e) {
        if (dropdown.contains(e.target)) return;
        hideDropdown();
    }
    window.addEventListener('scroll', hideOnScroll, true);
    window.addEventListener('resize', hideDropdown);

    input.addEventListener('focus', filterAndShow);
    input.addEventListener('click', filterAndShow);
    input.addEventListener('input', filterAndShow);
    input.addEventListener('input', function() {
        var currentText = input.value.trim();
        var matched = false;
        options.forEach(function(opt) {
            if (opt.getAttribute('data-name') === currentText) { matched = true; }
        });
        if (!matched) { hiddenInput.value = ''; }
    });

    options.forEach(function(opt) {
        opt.addEventListener('click', function(e) {
            e.preventDefault();
            input.value = opt.getAttribute('data-name');
            hiddenInput.value = opt.getAttribute('data-id');
            justSelected = true;
            hideDropdown();
            input.focus();
        });
    });

    document.addEventListener('click', function(e) {
        if (!input.contains(e.target) && !dropdown.contains(e.target)) hideDropdown();
    });

    input.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') { hideDropdown(); }
        else if (e.key === 'Enter') {
            var firstVisible = null;
            options.forEach(function(opt) {
                if (opt.style.display !== 'none' && !firstVisible) firstVisible = opt;
            });
            if (firstVisible && dropdown.classList.contains('show')) {
                e.preventDefault();
                firstVisible.click();
            }
        }
    });
});
</script>