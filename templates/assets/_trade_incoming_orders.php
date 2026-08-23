<?php
/**
 * @var array $orders Portal incoming trade orders [{id, listing_id, buyer_org, seller_org, asset_snapshot, quantity, auec_unit_price, pay_with_credits, pay_with_auec, notes, status, buyer_sc_handle, seller_sc_handle, ...}]
 */
// This partial is loaded via HTMX from /assets/trade-incoming-widget, so
// $_SERVER['REQUEST_URI'] would resolve to the widget URL — not the parent page.
// The widget only appears on the merchant role view, so hardcode the return path.
$_currentPath = '/assets/merchant';

$statusBadgeMap = [
    'pending'          => 'bg-warning text-dark',
    'approved'         => 'bg-info text-dark',
    'receipt_confirmed'=> 'bg-primary',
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
                            $snap = $order['asset_snapshot'] ?? [];
                            $status = $order['status'] ?? 'pending';
                            $badgeClass = $statusBadgeMap[$status] ?? 'bg-secondary';
                            $canApprove = $status === 'pending';
                            $canDeny = $status === 'pending';
                            $canCancel = $status === 'approved';
                            $canConfirmDispatch = $status === 'receipt_confirmed';
                            $orderTotal = (int)($order['auec_unit_price'] ?? 0) * (float)($order['quantity'] ?? 0);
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
                                <td><?= htmlspecialchars($snap['name'] ?? trans('assets.unknown')) ?></td>
                                <td><?= htmlspecialchars($order['quantity'] ?? 0) ?></td>
                                <td><?= number_format($orderTotal, 0, ',', '.') ?> aUEC</td>
                                <td><span class="badge <?= $badgeClass ?>"><?= trans('assets.trade_status.' . $status) ?></span></td>
                                <td class="text-end">
                                    <?php if ($canApprove): ?>
                                        <form method="post" action="/assets/trade-manage" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                            <input type="hidden" name="action" value="approve">
                                            <input type="hidden" name="portal_order_id" value="<?= (int)$order['id'] ?>">
                                            <input type="hidden" name="confirmed_quantity" value="<?= htmlspecialchars($order['quantity'] ?? 0) ?>">
                                            <input type="hidden" name="return_to" value="<?= htmlspecialchars($_currentPath) ?>">
                                            <button type="submit" class="btn btn-sm btn-success"
                                                    onclick="return confirm('<?= trans('assets.trading.approve_confirm') ?>')">
                                                <i class="bi bi-check-circle"></i> <?= trans('assets.trading.approve') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canDeny): ?>
                                        <form method="post" action="/assets/trade-manage" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                            <input type="hidden" name="action" value="deny">
                                            <input type="hidden" name="portal_order_id" value="<?= (int)$order['id'] ?>">
                                            <input type="hidden" name="return_to" value="<?= htmlspecialchars($_currentPath) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                                    onclick="return confirm('<?= trans('assets.trading.deny_confirm') ?>')">
                                                <i class="bi bi-x-circle"></i> <?= trans('assets.deny') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canCancel): ?>
                                        <form method="post" action="/assets/trade-manage" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                            <input type="hidden" name="action" value="cancel">
                                            <input type="hidden" name="portal_order_id" value="<?= (int)$order['id'] ?>">
                                            <input type="hidden" name="return_to" value="<?= htmlspecialchars($_currentPath) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary"
                                                    onclick="return confirm('<?= trans('assets.trading.cancel_confirm') ?>')">
                                                <i class="bi bi-x-circle"></i> <?= trans('general.cancel') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canConfirmDispatch): ?>
                                        <form method="post" action="/assets/trade-manage" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                            <input type="hidden" name="action" value="confirm_dispatch">
                                            <input type="hidden" name="portal_order_id" value="<?= (int)$order['id'] ?>">
                                            <input type="hidden" name="return_to" value="<?= htmlspecialchars($_currentPath) ?>">
                                            <button type="submit" class="btn btn-sm btn-success"
                                                    onclick="return confirm('<?= trans('assets.trading.dispatch_confirm') ?>')">
                                                <i class="bi bi-truck"></i> <?= trans('assets.trading.confirm_dispatch') ?>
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