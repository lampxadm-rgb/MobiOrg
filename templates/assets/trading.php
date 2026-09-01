<?php
/**
 * @var App\Model\User|null $user
 * @var array $listings       Portal trade listings [{listing_id, org, asset_ref, asset_snapshot, updated_at}]
 * @var array $outgoingOrders Portal outgoing orders [{id, buyer_org, seller_org, items[], asset_snapshot, quantity, auec_unit_price, status, buyer_local_op_id, buyer_op_status, ...}]
 * @var array $draftCarts     Buyer's DRAFT carts [{operation_id, seller_org_id, seller_org_name, item_count, total_auec, updated_at}]
 * @var bool $isMerchant      Whether the current user can purchase (MERCHANT role)
 */
use App\Enum\SystemRole;

$_currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/assets/trading';
$_currentPathFull = $_SERVER['REQUEST_URI'] ?? '/assets/trading';

// Portal order status badge map (the seller-side order lifecycle)
$portalStatusBadgeMap = [
    'pending'          => 'bg-warning text-dark',
    'approved'         => 'bg-info text-dark',
    'receipt_confirmed'=> 'bg-primary',
    'auec_confirmed'   => 'bg-info text-dark',
    'completed'        => 'bg-success',
    'cancelled'        => 'bg-secondary',
    'denied'           => 'bg-danger',
];

// Local operation status badge map (the buyer's CROSS_ORG_PURCHASE operation)
$opStatusBadgeMap = [
    'DRAFT'     => 'bg-secondary',
    'PENDING'   => 'bg-warning text-dark',
    'COMPLETED' => 'bg-success',
    'CANCELLED' => 'bg-secondary',
];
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
                                <th><?= trans('common.type') ?></th>
                                <th><?= trans('assets.qty') ?></th>
                                <th><?= trans('assets.quality') ?></th>
                                <th><?= trans('assets.trading.price_auec') ?></th>
                                <th><?= trans('assets.location') ?></th>
                                <th class="text-end"><?= trans('common.actions') ?></th>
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
                                                    hx-get="/assets/trading/cart-add?listing_id=<?= (int)$listing['listing_id'] ?>"
                                                    hx-target="#trade-modal-container"
                                                    hx-swap="innerHTML">
                                                <i class="bi bi-cart-plus"></i> <?= trans('assets.trading.add_to_cart') ?>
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
            <?php if (!empty($draftCarts)): ?>
                <div class="card mb-3">
                    <div class="card-header">
                        <i class="bi bi-cart3 me-1"></i><?= trans('assets.trading.draft_carts_title') ?>
                        <span class="badge bg-warning text-dark ms-1"><?= count($draftCarts) ?></span>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th><?= trans('assets.trading.seller_org') ?></th>
                                        <th><?= trans('assets.trading.items_count') ?></th>
                                        <th><?= trans('assets.trading.total') ?></th>
                                        <th><?= trans('common.actions') ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($draftCarts as $cart): ?>
                                        <tr>
                                            <td><span class="badge bg-success"><?= htmlspecialchars($cart['seller_org_name'] ?? '?') ?></span></td>
                                            <td><span class="badge bg-primary"><?= (int)$cart['item_count'] ?></span></td>
                                            <td><strong><?= number_format((int)$cart['total_auec'], 0, ',', '.') ?></strong> aUEC</td>
                                            <td class="text-end">
                                                <a href="/assets/merchant/operation?id=<?= (int)$cart['operation_id'] ?>"
                                                   class="btn btn-sm btn-warning">
                                                    <i class="bi bi-pencil-square me-1"></i><?= trans('assets.trading.review_cart') ?>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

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
                                <th><?= trans('assets.trading.op_status') ?></th>
                                <th><?= trans('assets.trading.portal_status') ?></th>
                                <th class="text-end"><?= trans('common.actions') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($outgoingOrders as $order): ?>
                                <?php
                                $orderItems = $order['items'] ?? [];
                                $isMultiItem = count($orderItems) > 1;
                                $snap = $order['asset_snapshot'] ?? [];
                                // Display name: single item → asset name; multi item → "N items" + first name
                                $displayName = htmlspecialchars($snap['name'] ?? trans('assets.unknown'));
                                if ($isMultiItem) {
                                    $displayName = '<span class="badge bg-primary me-1">' . count($orderItems) . '</span>' . $displayName;
                                }
                                // Display qty: single item → ordered qty; multi item → sum of item quantities
                                $displayQty = $order['quantity'] ?? 0;
                                if ($isMultiItem) {
                                    $qtySum = 0;
                                    $priceSum = 0;
                                    foreach ($orderItems as $oi) {
                                        $qtySum += (float)($oi['quantity'] ?? 0);
                                        $priceSum += (int)round((int)($oi['unit_price'] ?? 0) * (float)($oi['quantity'] ?? 0));
                                    }
                                    $displayQty = $qtySum;
                                } else {
                                    $priceSum = (int)($order['auec_unit_price'] ?? 0) * (float)($order['quantity'] ?? 0);
                                }
                                $portalStatus = $order['status'] ?? 'pending';
                                $portalBadge = $portalStatusBadgeMap[$portalStatus] ?? 'bg-secondary';
                                $buyerOpId = (int)($order['buyer_local_op_id'] ?? 0);
                                $opStatus = $order['buyer_op_status'] ?? null;
                                $opBadge = $opStatus !== null ? ($opStatusBadgeMap[$opStatus] ?? 'bg-secondary') : 'bg-secondary';
                                ?>
                                <tr>
                                    <td><span class="badge bg-success"><?= htmlspecialchars($order['seller_org']['name'] ?? '?') ?></span></td>
                                    <td><?= $displayName ?></td>
                                    <td><?= htmlspecialchars($displayQty) ?></td>
                                    <td><?= number_format((int)$priceSum, 0, ',', '.') ?> aUEC</td>
                                    <td>
                                        <?php if (!empty($order['seller_sc_handle'])): ?>
                                            <i class="bi bi-person-badge me-1"></i><?= htmlspecialchars($order['seller_sc_handle']) ?>
                                        <?php else: ?>
                                            <span class="text-muted"><?= trans('assets.trading.sc_handle_pending_seller') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($opStatus !== null): ?>
                                            <span class="badge <?= $opBadge ?>"><?= trans('operations.status.' . strtolower($opStatus)) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= $portalBadge ?>"><?= trans('assets.trade_status.' . $portalStatus) ?></span>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($buyerOpId > 0): ?>
                                            <a href="/assets/merchant/operation?id=<?= $buyerOpId ?>"
                                               class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-folder2-open me-1"></i><?= trans('assets.trading.view_operation') ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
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