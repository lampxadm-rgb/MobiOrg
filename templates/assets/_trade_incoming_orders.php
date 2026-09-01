<?php
/**
 * @var array $orders Portal incoming trade orders [{id, buyer_org, seller_org, items[], asset_snapshot, quantity, auec_unit_price, notes, status, buyer_sc_handle, seller_sc_handle, ...}]
 */
// This partial is loaded via HTMX from /assets/trade-incoming-widget, so
// $_SERVER['REQUEST_URI'] would resolve to the widget URL — not the parent page.
// The widget only appears on the merchant role view, so hardcode the return path.
$_currentPath = '/assets/merchant';

$statusBadgeMap = [
    'pending'          => 'bg-warning text-dark',
    'approved'         => 'bg-info text-dark',
    'receipt_confirmed'=> 'bg-primary',
    'auec_confirmed'   => 'bg-info text-dark',
    'completed'        => 'bg-success',
    'cancelled'        => 'bg-secondary',
    'denied'           => 'bg-danger',
];
?>
<div class="card mb-4" id="trade-incoming-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-arrow-down-left me-1"></i><?= trans('assets.trading.incoming_orders') ?></span>
        <?php if (!empty($orders)): ?>
            <span class="badge bg-danger"><?= count($orders) ?></span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (empty($orders)): ?>
            <p class="text-muted mb-0"><i class="bi bi-info-circle me-1"></i><?= trans('assets.trading.no_incoming_orders') ?></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th><?= trans('assets.trading.buyer_org') ?></th>
                            <th><?= trans('assets.trading.sc_handle_buyer') ?></th>
                            <th><?= trans('assets.name') ?></th>
                            <th><?= trans('assets.qty') ?></th>
                            <th><?= trans('assets.trading.price_auec') ?></th>
                            <th><?= trans('assets.trading.status') ?></th>
                            <th class="text-end"><?= trans('common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $order): ?>
                            <?php
                            $orderItems = $order['items'] ?? [];
                            $isMulti = count($orderItems) > 1;
                            $snap = $order['asset_snapshot'] ?? [];
                            $status = $order['status'] ?? 'pending';
                            $badgeClass = $statusBadgeMap[$status] ?? 'bg-secondary';
                            $canApprove = $status === 'pending';
                            $canDeny = $status === 'pending';
                            $canCancel = $status === 'approved';
                            // Multi-item: item count badge + summed qty/total;
                            // single-item: legacy fields
                            $displayName = htmlspecialchars($snap['name'] ?? trans('assets.unknown'));
                            if ($isMulti) {
                                $displayName = '<span class="badge bg-primary me-1">' . count($orderItems) . '</span>' . $displayName;
                                $qtySum = 0.0;
                                $orderTotal = 0;
                                foreach ($orderItems as $oi) {
                                    $qtySum += (float)($oi['quantity'] ?? 0);
                                    $orderTotal += (int)round((int)($oi['unit_price'] ?? 0) * (float)($oi['quantity'] ?? 0));
                                }
                            } else {
                                $qtySum = (float)($order['quantity'] ?? 0);
                                $orderTotal = (int)($order['auec_unit_price'] ?? 0) * (float)($order['quantity'] ?? 0);
                            }
                            ?>
                            <tr>
                                <td><span class="badge bg-primary"><?= htmlspecialchars($order['buyer_org']['name'] ?? '?') ?></span></td>
                                <td>
                                    <?php if (!empty($order['buyer_sc_handle'])): ?>
                                        <i class="bi bi-person-badge me-1"></i><?= htmlspecialchars($order['buyer_sc_handle']) ?>
                                    <?php else: ?>
                                        <span class="text-muted"><?= trans('assets.trading.sc_handle_not_linked') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $displayName ?></td>
                                <td><?= htmlspecialchars((string)$qtySum) ?></td>
                                <td><?= number_format($orderTotal, 0, ',', '.') ?> aUEC</td>
                                <td><span class="badge <?= $badgeClass ?>"><?= trans('assets.trade_status.' . $status) ?></span></td>
                                <td class="text-end">
                                    <?php if ($canApprove): ?>
                                        <button type="button" class="btn btn-sm btn-success"
                                                hx-get="/assets/trade-approve-modal?portal_order_id=<?= (int)$order['id'] ?>"
                                                hx-target="#trade-approve-modal-container"
                                                hx-swap="innerHTML">
                                            <i class="bi bi-check-circle"></i> <?= trans('assets.trading.approve') ?>
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($canDeny): ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal" data-bs-target="#tradeDenyModal"
                                                data-portal-order-id="<?= (int)$order['id'] ?>">
                                            <i class="bi bi-x-circle"></i> <?= trans('assets.deny') ?>
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($canCancel): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                                data-bs-toggle="modal" data-bs-target="#tradeCancelModal"
                                                data-portal-order-id="<?= (int)$order['id'] ?>">
                                            <i class="bi bi-x-circle"></i> <?= trans('app.cancel') ?>
                                        </button>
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
<?php // The approve-modal HTMX container (#trade-approve-modal-container) lives in the
      // PARENT page (role_view.php) so the 60s widget refresh doesn't destroy it. ?>