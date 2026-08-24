<?php
/**
 * @var App\Model\User|null $user
 * @var array $assetsData
 * @var array $pendingOperations  Rows from asset_logs (PENDING) involving this role
 * @var bool $isSquadView  Whether this is a squad view (UNIT_ROLE user viewing Captain hangar)
 * @var array|null $squadCaptainInfo  Captain user data for squad view
 */
use App\Enum\SystemRole;

$isSquadView = $isSquadView ?? false;
$squadCaptainInfo = $squadCaptainInfo ?? null;

// Determine colors based on context
$roleColorMapping = [
    SystemRole::STOREKEEPER->value => 'danger',
    SystemRole::BANKER->value => 'info',
    SystemRole::CAPTAIN->value => 'warning',
    SystemRole::MERCHANT->value => 'success',
];
$color = $roleColorMapping[strtolower($assetsData['role_context'])] ?? 'primary';
$roleCtx = $assetsData['role_context'];
$_currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/assets/' . htmlspecialchars($roleCtx);
$asset_add_url = $isSquadView ? null : '/assets/add?role_context=' . htmlspecialchars($roleCtx) . '&from=' . urlencode($_currentPath);
$pendingOperations = $pendingOperations ?? [];
?>
<div class="container-fluid p-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <a href="/assets" class="btn btn-outline-secondary me-2"><i class="bi bi-arrow-left"></i> <?= trans('general.back') ?></a>
            <h2 class="text-<?= $color ?> m-0 d-inline-block align-middle"><i class="bi bi-box-seam me-2"></i><?= htmlspecialchars($assetsData['title']) ?></h2>
        </div>
    </div>

    <?php
    $linkBase = '/assets/' . htmlspecialchars($roleCtx) . '/operation';
    require __DIR__ . '/_pending_operations.php';
    ?>

    <?php // Cross-org trading: incoming orders widget (MERCHANT only) ?>
    <?php if (strtolower($roleCtx) === SystemRole::MERCHANT->value): ?>
        <div id="trade-incoming-widget"
             hx-get="/assets/trade-incoming-widget"
             hx-trigger="load, every 60s"
             hx-swap="innerHTML">
            <div class="text-center py-3">
                <span class="spinner-grow spinner-grow-sm text-success"></span>
                <span class="text-muted ms-1"><?= trans('assets.trading.loading_incoming') ?></span>
            </div>
        </div>

        <?php // Cross-org trade confirmation modals (persist in parent DOM — partial refreshes every 60s) ?>

        <!-- Approve Order Modal -->
        <div class="modal fade" id="tradeApproveModal" tabindex="-1" aria-labelledby="tradeApproveModalLabel" aria-hidden="true" data-bs-backdrop="static">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="tradeApproveModalLabel"><?= trans('assets.trading.approve') ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
                    </div>
                    <div class="modal-body">
                        <?= trans('assets.trading.approve_confirm') ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                        <form method="post" action="/assets/trade-manage" class="d-inline" id="tradeApproveForm">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                            <input type="hidden" name="action" value="approve">
                            <input type="hidden" name="portal_order_id" value="0">
                            <input type="hidden" name="confirmed_quantity" value="0">
                            <input type="hidden" name="return_to" value="/assets/merchant">
                            <button type="submit" class="btn btn-success"><?= trans('assets.trading.approve') ?></button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Deny Order Modal -->
        <div class="modal fade" id="tradeDenyModal" tabindex="-1" aria-labelledby="tradeDenyModalLabel" aria-hidden="true" data-bs-backdrop="static">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="tradeDenyModalLabel"><?= trans('assets.deny') ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
                    </div>
                    <div class="modal-body">
                        <?= trans('assets.trading.deny_confirm') ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                        <form method="post" action="/assets/trade-manage" class="d-inline" id="tradeDenyForm">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                            <input type="hidden" name="action" value="deny">
                            <input type="hidden" name="portal_order_id" value="0">
                            <input type="hidden" name="return_to" value="/assets/merchant">
                            <button type="submit" class="btn btn-danger"><?= trans('assets.deny') ?></button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Cancel Order Modal -->
        <div class="modal fade" id="tradeCancelModal" tabindex="-1" aria-labelledby="tradeCancelModalLabel" aria-hidden="true" data-bs-backdrop="static">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="tradeCancelModalLabel"><?= trans('general.cancel') ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
                    </div>
                    <div class="modal-body">
                        <?= trans('assets.trading.cancel_confirm') ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                        <form method="post" action="/assets/trade-manage" class="d-inline" id="tradeCancelForm">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                            <input type="hidden" name="action" value="cancel">
                            <input type="hidden" name="portal_order_id" value="0">
                            <input type="hidden" name="return_to" value="/assets/merchant">
                            <button type="submit" class="btn btn-outline-secondary"><?= trans('general.cancel') ?></button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            ['tradeApproveModal', 'tradeDenyModal', 'tradeCancelModal'].forEach(function(modalId) {
                const modal = document.getElementById(modalId);
                if (!modal) return;
                modal.addEventListener('show.bs.modal', function(event) {
                    const triggerButton = event.relatedTarget;
                    if (!triggerButton) return;
                    const portalOrderId = triggerButton.getAttribute('data-portal-order-id') || '0';
                    const confirmedQty = triggerButton.getAttribute('data-confirmed-quantity') || '0';
                    modal.querySelector('input[name="portal_order_id"]').value = portalOrderId;
                    const qtyInput = modal.querySelector('input[name="confirmed_quantity"]');
                    if (qtyInput) qtyInput.value = confirmedQty;
                });
            });
        });
        </script>
    <?php endif; ?>

    <!-- Role Hangar Table -->
    <?php require __DIR__ . '/_hangar_table.php'; ?>

</div>
