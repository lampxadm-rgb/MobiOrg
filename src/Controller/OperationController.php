<?php

namespace App\Controller;

use App\Core\Controller;
use App\Enum\AssetRequestType;
use App\Enum\AssetStatus;
use App\Enum\OperationStatus;
use App\Enum\SystemRole;
use App\Enum\TransactionStatus;
use App\Service\AuthService;
use App\Service\LoggerService;
use App\Service\NotificationService;
use App\Service\OperationService;
use App\Service\TransactionService;
use App\Enum\TransactionType;

class OperationController extends Controller
{
    private AuthService $authService;
    private OperationService $operationService;
    private LoggerService $logger;
    private NotificationService $notificationService;
    private TransactionService $transactionService;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->operationService = new OperationService();
        $this->logger = new LoggerService();
        $this->notificationService = new NotificationService();
        $this->transactionService = new TransactionService();
    }

    public function show()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }

        $operationId = (int)($_GET['id'] ?? 0);
        if ($operationId <= 0) {
            $this->addFlash('error', trans('operations.errors.invalid_id'));
            return $this->redirect('/bank');
        }

        $viewer = $this->authService->getCurrentUser();
        $context = $this->operationService->getOperationContext($operationId, $viewer);

        if ($context === null) {
            $this->addFlash('error', trans('operations.errors.not_found'));
            return $this->redirect('/bank');
        }

        // Read the return-path query param so the detail page "back" button
        // returns to the referring page (e.g. an event show page, the trading
        // outgoing-orders tab, etc.). The Operations domain uses the
        // `return_to` GET param (per the ReturnPathResolver convention in
        // copilot-instructions §8). The legacy `from` param is still accepted
        // as a fallback for older links. Validated against open-redirect: must
        // start with a single leading slash. When absent, the template falls
        // back to its path-derived backUrl logic (for /assets/{role}/operation
        // and /bank/{role}/operation).
        //
        // IMPORTANT: the return path is used ONLY for the back button. It must
        // NOT influence the view-context ($viewContext) used to decide which
        // workflow action buttons render — that is always derived from the
        // current request path in the template. Previously the `from` param was
        // also consumed by detail.php to set $backUrl, which (when non-null)
        // skipped the path-based $viewContext derivation and left it null,
        // causing role-gated buttons to render inconsistently depending on the
        // referrer. Using `return_to` (read here, passed as $backUrl) plus the
        // template fix below decouples the two concerns.
        $returnParam = trim((string)($_GET['return_to'] ?? ''));
        if ($returnParam === '') {
            $returnParam = trim((string)($_GET['from'] ?? ''));
        }
        $backUrl = null;
        if ($returnParam !== '' && $returnParam[0] === '/' && !str_starts_with($returnParam, '//')) {
            $backUrl = $returnParam;
        }

        // Always render the unified template with ALL data
        $operation = $context['detail']['operation'];

        // For CROSS_ORG_PURCHASE / CROSS_ORG_SALE operations, fetch the portal
        // order data so the detail page can show Cancel / Confirm Receipt
        // actions (buyer) and the asset snapshot (name + quality) for asset
        // logs whose asset_id is NULL (the asset lives in another org's DB).
        // DRAFT carts (not yet submitted) have no portal order — the detail
        // page renders the cart UI instead (remove items / edit qty / submit).
        $portalOrder = null;
        $isDraftCart = false;
        $cartItems = [];
        $isCrossOrgOp = $operation->type === \App\Enum\OperationType::CROSS_ORG_PURCHASE->value
            || $operation->type === \App\Enum\OperationType::CROSS_ORG_SALE->value;
        $isDraftCart = $isCrossOrgOp
            && $operation->type === \App\Enum\OperationType::CROSS_ORG_PURCHASE->value
            && $operation->status === \App\Enum\OperationStatus::DRAFT->value;
        if ($isCrossOrgOp && !$isDraftCart && (int)($operation->portal_order_id ?? 0) > 0) {
            try {
                $tradeService = new \App\Service\TradeCollabService();
                $portalOrder = $tradeService->getOrder((int)$operation->portal_order_id);
            } catch (\Throwable $e) {
                // Best-effort — if portal is unreachable, no action buttons shown
                $portalOrder = null;
            }
        }

        // Extract the cross-org asset snapshot (name + quality) so the asset
        // logs partial can display them for logs with no local asset_id.
        // For DRAFT carts the per-log item_data carries the name (handled in
        // the asset_logs partial) — the order-level snapshot stays null.
        $crossOrgAssetName    = null;
        $crossOrgAssetQuality = null;
        $crossOrgAssetType    = null;
        if ($portalOrder !== null) {
            $snapshot = $portalOrder['asset_snapshot'] ?? [];
            if (is_array($snapshot)) {
                $crossOrgAssetName    = (string)($snapshot['name'] ?? '') ?: null;
                $crossOrgAssetQuality = isset($snapshot['quality']) ? (int)$snapshot['quality'] : null;
                $crossOrgAssetType    = (string)($snapshot['asset_type'] ?? '') ?: null;
            }
        }

        // DRAFT cart: load the cart items (BUY logs with item_data) for the
        // cart UI (editable qty table + submit button).
        if ($isDraftCart) {
            $assetServiceDraft = new \App\Service\AssetService();
            $cartItems = $assetServiceDraft->getCartItems($operation->id);
        }

        // Seller-side asset deduction + operation completion:
        // - When portal = 'receipt_confirmed' (buyer confirmed receipt, seller
        //   hasn't confirmed aUEC yet) OR 'completed' (both done): deduct the
        //   sold asset quantity + update the SELL asset_log to COMPLETED (via
        //   confirmCrossOrgSaleReceipt()). Asset and transaction are independent.
        // - When portal = 'completed' (both confirmations done): complete the
        //   seller's CROSS_ORG_SALE operation (via confirmCrossOrgSaleCompletion()).
        // Both also run in cron/trade_orders_sync.php for offline sellers.
        $saleReceiptProcessed = false;
        $saleAutoCompleted = false;
        if ($portalOrder !== null
            && $operation->type === \App\Enum\OperationType::CROSS_ORG_SALE->value
            && $operation->status === \App\Enum\OperationStatus::PENDING->value
        ) {
            $portalStatus = ($portalOrder['status'] ?? '');
            $assetService = new \App\Service\AssetService();

            // Deduct asset + update SELL log to COMPLETED when buyer confirmed
            // receipt (portal = 'receipt_confirmed' or 'completed').
            if (in_array($portalStatus, ['receipt_confirmed', 'completed'], true)) {
                try {
                    $assetService->confirmCrossOrgSaleReceipt($operation->id, $viewer->id);
                    $saleReceiptProcessed = true;
                } catch (\Throwable $e) {
                    error_log('Cross-org sale receipt (asset deduction) failed for op ' . $operation->id . ': ' . $e->getMessage());
                }
            }

            // Complete the operation only when both confirmations are done
            // (portal = 'completed').
            if ($portalStatus === 'completed') {
                try {
                    $assetService->confirmCrossOrgSaleCompletion($operation->id, $viewer->id);
                    $saleAutoCompleted = true;
                } catch (\Throwable $e) {
                    error_log('Cross-org sale auto-completion failed for op ' . $operation->id . ': ' . $e->getMessage());
                }
            }
        }

        if ($saleAutoCompleted) {
            $this->addFlash('success', trans('operations.messages.cross_org_sale_auto_completed'));
            // Refresh the operation object so the rendered page shows COMPLETED
            $operation->status = \App\Enum\OperationStatus::COMPLETED->value;
            // Re-fetch the context so the rendered page reflects the new state
            $context = $this->operationService->getOperationContext($operation->id, $viewer);
        } elseif ($saleReceiptProcessed) {
            // Re-fetch the context so the rendered page reflects the new state
            $context = $this->operationService->getOperationContext($operation->id, $viewer);
        }

        // Buyer-side aUEC transaction confirmation: when the seller has
        // confirmed aUEC receipt (portal status = 'auec_confirmed' or
        // 'completed'), and the buyer's local CROSS_ORG_PURCHASE operation is
        // still PENDING, confirm the PENDING ASSET_PURCHASE transaction (add
        // tax + confirm to COMPLETED). The operation stays PENDING if the BUY
        // log is still PENDING (buyer hasn't confirmed receipt yet). Also runs
        // in AssetController::trading() + cron/trade_orders_sync.php.
        $purchaseTxConfirmed = false;
        if ($portalOrder !== null
            && in_array(($portalOrder['status'] ?? ''), ['auec_confirmed', 'completed'], true)
            && $operation->type === \App\Enum\OperationType::CROSS_ORG_PURCHASE->value
            && $operation->status === \App\Enum\OperationStatus::PENDING->value
        ) {
            try {
                $assetService = new \App\Service\AssetService();
                $assetService->confirmCrossOrgPurchaseCompletion($operation->id, $viewer->id);
                $purchaseTxConfirmed = true;
            } catch (\Throwable $e) {
                // Best-effort — don't crash the page if confirmation fails
                error_log('Cross-org purchase tx confirmation failed for op ' . $operation->id . ': ' . $e->getMessage());
            }
        }

        if ($purchaseTxConfirmed) {
            // Re-fetch the context so the rendered page reflects the new state
            $context = $this->operationService->getOperationContext($operation->id, $viewer);
            $operation = $context['detail']['operation'];
        }

        $this->render('operation/detail', [
            'operation'             => $operation,
            'transactions'          => $context['detail']['transactions'],
            'assetLogs'             => $context['detail']['asset_logs'] ?? [],
            'creditMovements'       => $context['detail']['credit_movements'] ?? [],
            'relatedEvents'         => $context['relatedEvents'],
            'sellGroupEvents'       => $context['sellGroupEvents'],
            'unassignedEvents'      => $context['unassignedEvents'],
            'permissions'           => $context['permissions'],
            'backUrl'               => $backUrl,
            'portalOrder'           => $portalOrder,
            'crossOrgAssetName'     => $crossOrgAssetName,
            'crossOrgAssetQuality'  => $crossOrgAssetQuality,
            'crossOrgAssetType'     => $crossOrgAssetType,
            'isDraftCart'           => $isDraftCart,
            'cartItems'             => $cartItems,
        ]);
    }

    public function manage()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }

        if (!$this->isPost()) {
            return $this->redirect('/bank');
        }

        $admin = $this->authService->getCurrentUser();
        $adminId = (int)($admin->id ?? 0);

        $action = trim((string)($_POST['action'] ?? ''));
        $operationId = (int)($_POST['operation_id'] ?? 0);
        $transactionId = (int)($_POST['transaction_id'] ?? 0);
        $returnUrlRaw = trim((string)($_POST['return_url'] ?? '/bank'));
        $returnUrlPath = (string)parse_url($returnUrlRaw, PHP_URL_PATH);
        $returnUrl = $returnUrlPath !== '' ? $returnUrlPath : '/bank';

        if ($returnUrl === '/operation/manage' || strncmp($returnUrl, '/', 1) !== 0) {
            $returnUrl = '/bank';
        }
        
        $currentUrlRaw = trim((string)($_POST['current_url'] ?? '/operation?id=' . $operationId));
        $currentUrl = (strncmp($currentUrlRaw, '/', 1) === 0) ? $currentUrlRaw : '/operation?id=' . $operationId;

        if ($operationId <= 0) {
            $this->addFlash('error', trans('operations.errors.invalid_id'));
            return $this->redirect('/bank');
        }

        $context = $this->operationService->getOperationContext($operationId, $admin);
        if ($context === null) {
            $this->addFlash('error', trans('operations.errors.not_found'));
            return $this->redirect('/bank');
        }
        $permissions = $context['permissions'];

        try {
            if ($action === 'delete_operation') {
                if (!$permissions['can_delete']) {
                    throw new \RuntimeException(trans('operations.errors.unauthorized'));
                }
                
                $this->operationService->deleteOperationWithTransactions($operationId);
                $this->logger->info('ADMIN', 'Operation deleted by manager', [
                    'operation_id' => $operationId,
                ], $adminId ?: null);
                $this->addFlash('success', trans('operations.messages.deleted'));
                return $this->redirect($returnUrl);
            }

            if ($action === 'delete_transaction') {
                // Check if this is a BANKER deleting a banker-targeted transaction
                $isBankerTargetDelete = false;
                if ($permissions['can_delete_as_target_banker'] && !$permissions['can_delete'] && $transactionId > 0) {
                    $txService = new \App\Service\TransactionService();
                    $tx = $txService->getTransactionById($transactionId);
                    if ($tx
                        && (string)($tx->status ?? '') === TransactionStatus::PENDING->value
                        && (string)($tx->target_role_context ?? '') === SystemRole::BANKER->value
                        && ($tx->target_user_id === null || $tx->target_user_id === 0)
                    ) {
                        $isBankerTargetDelete = true;
                    }
                }

                if (!$permissions['can_delete'] && !$isBankerTargetDelete) {
                    throw new \RuntimeException(trans('operations.errors.unauthorized'));
                }
                
                if ($transactionId <= 0) {
                    $this->addFlash('error', trans('operations.errors.invalid_transaction_id'));
                    return $this->redirect('/operation?id=' . $operationId);
                }

                // Retrieve transaction BEFORE deletion so we can notify the initiator
                $txBeforeDelete = $this->transactionService->getTransactionById($transactionId);

                $operationDeleted = $this->operationService->deleteTransactionFromOperation($operationId, $transactionId);
                $this->logger->info('ADMIN', 'Transaction deleted from operation by manager', [
                    'operation_id' => $operationId,
                    'transaction_id' => $transactionId,
                    'operation_deleted' => $operationDeleted,
                ], $adminId ?: null);
                $this->addFlash('success', trans('operations.messages.transaction_deleted'));

                // Notify the donation initiator that their donation was rejected (no push)
                if ($txBeforeDelete !== null
                    && $txBeforeDelete->transaction_type === TransactionType::DONATION->value
                    && $txBeforeDelete->initiator_user_id !== null
                    && (int)$txBeforeDelete->initiator_user_id !== $adminId
                ) {
                    $initiatorId = (int)$txBeforeDelete->initiator_user_id;
                    $message = trans('bank.notifications.donation_rejected', [
                        'amount' => number_format((float)$txBeforeDelete->amount),
                    ]);
                    try {
                        $this->notificationService->createNotification($initiatorId, $message, '/bank', false);
                    } catch (\Throwable $ne) {
                        error_log('Donation rejection notification failed: ' . $ne->getMessage());
                    }
                }

                if ($operationDeleted) {
                    $this->addFlash('success', trans('operations.messages.operation_auto_removed'));
                    return $this->redirect($returnUrl);
                }

                return $this->redirect($currentUrl);
            }

            if ($action === 'delete_asset_log') {
                // Admin-only: delete a single asset_log record from the operation
                if (!$permissions['is_admin']) {
                    throw new \RuntimeException(trans('operations.errors.unauthorized_delete_record'));
                }

                $assetLogId = (int)($_POST['asset_log_id'] ?? 0);
                if ($assetLogId <= 0) {
                    $this->addFlash('error', trans('operations.errors.invalid_asset_log_id'));
                    return $this->redirect($currentUrl);
                }

                $assetService = new \App\Service\AssetService();
                $assetService->deleteAssetLog($assetLogId);

                // Purge the operation if it is now empty (no movements left)
                $operationDeleted = $this->operationService->purgeOperationIfEmpty($operationId);

                $this->logger->info('ADMIN', 'Asset log deleted from operation by admin', [
                    'operation_id' => $operationId,
                    'asset_log_id' => $assetLogId,
                    'operation_deleted' => $operationDeleted,
                ], $adminId ?: null);
                $this->addFlash('success', trans('operations.messages.asset_log_deleted'));

                if ($operationDeleted) {
                    $this->addFlash('success', trans('operations.messages.operation_auto_removed'));
                    return $this->redirect($returnUrl);
                }

                return $this->redirect($currentUrl);
            }

            if ($action === 'delete_credit') {
                // Admin-only: delete a single user_credits record from the operation
                if (!$permissions['is_admin']) {
                    throw new \RuntimeException(trans('operations.errors.unauthorized_delete_record'));
                }

                $creditId = (int)($_POST['credit_id'] ?? 0);
                if ($creditId <= 0) {
                    $this->addFlash('error', trans('operations.errors.invalid_credit_id'));
                    return $this->redirect($currentUrl);
                }

                $creditService = new \App\Service\CreditService();
                $creditService->deleteCredit($creditId);

                // Purge the operation if it is now empty (no movements left)
                $operationDeleted = $this->operationService->purgeOperationIfEmpty($operationId);

                $this->logger->info('ADMIN', 'Credit movement deleted from operation by admin', [
                    'operation_id' => $operationId,
                    'credit_id' => $creditId,
                    'operation_deleted' => $operationDeleted,
                ], $adminId ?: null);
                $this->addFlash('success', trans('operations.messages.credit_deleted'));

                if ($operationDeleted) {
                    $this->addFlash('success', trans('operations.messages.operation_auto_removed'));
                    return $this->redirect($returnUrl);
                }

                return $this->redirect($currentUrl);
            }

            if ($action === 'approve_transaction') {
                // Check if this is a BANKER approving a banker-targeted transaction
                // (e.g., org tax incoming transaction in EVENT_PAYMENT managed by CAPTAIN)
                $isBankerTargetApproval = false;
                if ($permissions['can_manage_as_target_banker'] && !$permissions['can_manage'] && $transactionId > 0) {
                    // Verify the specific transaction is indeed banker-targeted
                    $txService = new \App\Service\TransactionService();
                    $tx = $txService->getTransactionById($transactionId);
                    if ($tx
                        && (string)($tx->status ?? '') === TransactionStatus::PENDING->value
                        && (string)($tx->target_role_context ?? '') === SystemRole::BANKER->value
                        && ($tx->target_user_id === null || $tx->target_user_id === 0)
                    ) {
                        $isBankerTargetApproval = true;
                    }
                }

                if (!$permissions['can_manage'] && !$isBankerTargetApproval) {
                    throw new \RuntimeException(trans('operations.errors.unauthorized_approve'));
                }
                
                if ($transactionId <= 0) {
                    $this->addFlash('error', trans('operations.errors.invalid_transaction_id'));
                    return $this->redirect($currentUrl);
                }

                // BANKER approving a banker-targeted transaction: set target_user_id to the banker
                if ($isBankerTargetApproval) {
                    $targetRole = SystemRole::BANKER;
                    $targetUserId = $adminId;
                } elseif ($permissions['is_event_op']) {
                    $targetRoleStr = $permissions['manager_role'];
                    // NULL manager_role means UNIT_ROLE/Personal — no target role for approval
                    $targetRole = ($targetRoleStr === null) ? null : SystemRole::tryFrom($targetRoleStr);
                    $targetUserId = $permissions['manager_user_id'] ?: $adminId;
                } else {
                    // Default: target_role is BANKER (enum value is lowercase 'banker')
                    $targetRoleStr = trim((string)($_POST['target_role'] ?? 'banker'));
                    $targetRole = SystemRole::tryFrom($targetRoleStr);
                    
                    if (!$targetRole) {
                        $this->addFlash('error', trans('operations.errors.invalid_target_role'));
                        return $this->redirect($currentUrl);
                    }

                    // Default: target_user is the current banker (adminId)
                    $targetUserStr = trim((string)($_POST['target_user'] ?? ''));
                    $targetUserId = $adminId; // Default to current banker
                    
                    if (!empty($targetUserStr)) {
                        $targetUserId = (int)$targetUserStr;
                        if ($targetUserId <= 0) {
                            $userService = new \App\Service\UserService();
                            $targetUser = $userService->findByUsername($targetUserStr);
                            if ($targetUser) {
                                $targetUserId = $targetUser->id;
                            } else {
                                $this->addFlash('error', trans('operations.errors.target_user_not_found'));
                                return $this->redirect($currentUrl);
                            }
                        }
                    }
                }

                $batchTransactionIdsRaw = trim((string)($_POST['batch_transaction_ids'] ?? ''));
                if ($batchTransactionIdsRaw !== '') {
                    $batchIds = array_values(array_unique(array_filter(
                        array_map('intval', explode(',', $batchTransactionIdsRaw)),
                        static fn(int $v): bool => $v > 0
                    )));

                    if (count($batchIds) > 1) {
                        $approvedCount = $this->operationService->approveEventTransactionsBatch(
                            $operationId,
                            $batchIds,
                            $targetUserId,
                            $targetRole
                        );

                        $this->logger->info('BANKER', 'Event transactions approved in batch', [
                            'operation_id' => $operationId,
                            'transaction_ids' => $batchIds,
                            'approved_count' => $approvedCount,
                            'target_user_id' => $targetUserId,
                            'target_role' => $targetRole ? $targetRole->value : 'PERSONAL',
                        ], $adminId ?: null);

                        $this->addFlash('success', trans('operations.messages.batch_approved', ['count' => $approvedCount]));
                        return $this->redirect($currentUrl);
                    }
                }

                // Handle calculated_amount for single EVENT transaction
                $calculatedAmount = (int)($_POST['calculated_amount'] ?? 0);

                // Retrieve transaction BEFORE approval so we can notify the initiator
                $txBeforeApprove = $this->transactionService->getTransactionById($transactionId);

                $this->operationService->approveOperationAndTransactions($transactionId, $targetUserId, $targetRole, $calculatedAmount);

                $this->logger->info('BANKER', 'Transaction approved', [
                    'operation_id' => $operationId,
                    'transaction_id' => $transactionId,
                    'target_user_id' => $targetUserId,
                    'target_role' => $targetRole ? $targetRole->value : 'PERSONAL',
                ], $adminId ?: null);

                $this->addFlash('success', trans('operations.messages.transaction_approved'));

                // Notify the donation initiator that their donation was approved (no push)
                if ($txBeforeApprove !== null
                    && $txBeforeApprove->transaction_type === TransactionType::DONATION->value
                    && $txBeforeApprove->initiator_user_id !== null
                    && (int)$txBeforeApprove->initiator_user_id !== $adminId
                ) {
                    $initiatorId = (int)$txBeforeApprove->initiator_user_id;
                    $message = trans('bank.notifications.donation_approved', [
                        'amount' => number_format((float)$txBeforeApprove->amount),
                    ]);
                    $link = '/bank/operation?id=' . $operationId;
                    try {
                        $this->notificationService->createNotification($initiatorId, $message, $link, false);
                    } catch (\Throwable $ne) {
                        error_log('Donation approval notification failed: ' . $ne->getMessage());
                    }
                }

                return $this->redirect($currentUrl);
            }

            if ($action === 'link_event') {
                if (!$permissions['can_manage']) {
                    throw new \RuntimeException(trans('operations.errors.unauthorized_link'));
                }
                
                $eventId = (int)($_POST['event_id'] ?? 0);
                if ($eventId <= 0) {
                    $this->addFlash('error', trans('operations.errors.invalid_event'));
                    return $this->redirect($currentUrl);
                }

                $eventService = new \App\Service\EventService();
                $eventService->assignOperationToEvent($eventId, $operationId);
                
                $this->logger->info('ADMIN', 'Linked event to operation', [
                    'operation_id' => $operationId,
                    'event_id' => $eventId,
                ], $adminId ?: null);
                
                $this->addFlash('success', trans('operations.messages.event_linked'));
                return $this->redirect($currentUrl);
            }

            if ($action === 'unlink_event') {
                if (!$permissions['can_manage']) {
                    throw new \RuntimeException(trans('operations.errors.unauthorized_unlink'));
                }
                
                $eventId = (int)($_POST['event_id'] ?? 0);
                if ($eventId <= 0) {
                    $this->addFlash('error', trans('operations.errors.invalid_event'));
                    return $this->redirect($currentUrl);
                }

                $eventService = new \App\Service\EventService();
                $eventService->unassignOperationFromEvent($eventId);

                $this->logger->info('ADMIN', 'Unlinked event from operation', [
                    'operation_id' => $operationId,
                    'event_id' => $eventId,
                ], $adminId ?: null);
                
                $this->addFlash('success', trans('operations.messages.event_unlinked'));
                return $this->redirect($currentUrl);
            }

            // ----------------------------------------------------------------
            // Asset workflow actions
            // ----------------------------------------------------------------
            if (str_starts_with($action, 'asset_')) {
                if (!($permissions['can_manage_asset'] ?? false)) {
                    throw new \RuntimeException(trans('operations.errors.unauthorized_asset_manage'));
                }

                // Location from POST (used by confirm_transfer / confirm_receipt_shared)
                $locationCombo = trim((string)($_POST['location'] ?? ''));
                $locationType  = null;
                $locationId    = null;
                if ($locationCombo !== '') {
                    [$lType, $lIdStr] = array_pad(explode('-', $locationCombo, 2), 2, '');
                    $locationType = $lType  ?: null;
                    $locationId   = $lIdStr !== '' ? ((int)$lIdStr ?: null) : null;
                }

                // Validate location for receipt confirmation actions
                // (backend will default to source asset location if null, but we prefer explicit selection)
                $requiresLocation = in_array($action, ['asset_confirm_transfer', 'asset_confirm_receipt_shared', 'asset_confirm_receipt_purchase'], true);
                $useImmediately = isset($_POST['use_immediately']) && $_POST['use_immediately'] === '1';
                if ($requiresLocation && !$useImmediately && ($locationType === null || $locationId === null)) {
                    // Allow through — backend will default to source asset location
                    // but log a warning for visibility
                }

                $assetService = new \App\Service\AssetService();

                switch ($action) {
                    case 'asset_accept_transfer':
                        $assetService->acceptTransferWithLocation($operationId, $adminId, $locationType, $locationId);
                        break;

                    case 'asset_cancel_transfer':
                        $latestLog = $assetService->getLatestWorkflowLog($operationId);
                        if (!$latestLog || $latestLog['request_type'] !== AssetRequestType::TRANSFER_OFFER->value) {
                            throw new \RuntimeException(trans('assets.errors.cannot_cancel_transfer'));
                        }
                        if ($latestLog['status'] === AssetStatus::COMPLETED->value) {
                            throw new \RuntimeException(trans('assets.errors.cannot_cancel_completed'));
                        }
                        // Only the initiator (sender) can cancel
                        $firstLog = $assetService->getFirstWorkflowLog($operationId, AssetRequestType::TRANSFER_OFFER);
                        if (!$firstLog || (int)$firstLog['initiator_id'] !== $adminId) {
                            throw new \RuntimeException(trans('assets.errors.sender_only_cancel'));
                        }
                        $assetService->denyWorkflowByOperation($operationId, $adminId);
                        break;

                    case 'asset_deny':
                        $assetService->denyWorkflowByOperation($operationId, $adminId);
                        break;

                    case 'asset_confirm_transfer':
                        $assetService->confirmTransferReceiptByOperation($operationId, $adminId, $locationType, $locationId);
                        break;

                    case 'asset_cancel_donation':
                        $latestLog = $assetService->getLatestWorkflowLog($operationId);
                        if (!$latestLog || $latestLog['request_type'] !== AssetRequestType::DONATION->value) {
                            throw new \RuntimeException(trans('assets.errors.cannot_cancel_donation'));
                        }
                        if ($latestLog['status'] === AssetStatus::COMPLETED->value) {
                            throw new \RuntimeException(trans('assets.errors.cannot_cancel_completed_donation'));
                        }
                        // Only the original donor (first log initiator) can cancel
                        $firstLog = $assetService->getFirstWorkflowLog($operationId, AssetRequestType::DONATION);
                        if (!$firstLog || (int)$firstLog['initiator_id'] !== $adminId) {
                            throw new \RuntimeException(trans('assets.errors.donor_only_cancel'));
                        }
                        $assetService->denyWorkflowByOperation($operationId, $adminId);
                        break;

                    case 'asset_claim_donation':
                        $claimerRoleRaw = trim((string)($_POST['claimer_role'] ?? ''));
                        $claimerRole    = $claimerRoleRaw !== '' ? strtolower($claimerRoleRaw) : null;
                        if ($claimerRole !== null) {
                            $sysRole = \App\Enum\SystemRole::tryFrom($claimerRole);
                            if (!$sysRole || !user_can($sysRole)) {
                                throw new \RuntimeException(trans('assets.errors.invalid_role_not_held'));
                            }
                        }
                        $assetService->claimDonationByOperation($operationId, $adminId, $claimerRole);
                        break;

                    case 'asset_cancel_claim':
                        $latestLog = $assetService->getLatestWorkflowLog($operationId);
                        if (!$latestLog || $latestLog['request_type'] !== AssetRequestType::DONATION->value || $latestLog['status'] !== AssetStatus::CLAIMED->value) {
                            throw new \RuntimeException(trans('assets.errors.no_claim_to_cancel'));
                        }
                        $assetService->cancelClaimByOperation($operationId, $adminId);
                        break;

                    case 'asset_confirm_availability':
                        $activeRole = trim((string)($_POST['role_context'] ?? ''));
                        $ownerRole  = $activeRole !== '' ? strtolower($activeRole) : null;
                        $confirmedQty = isset($_POST['confirmed_quantity']) && $_POST['confirmed_quantity'] !== '' ? (float)$_POST['confirmed_quantity'] : null;
                        $assetService->confirmSharedAvailabilityByOperation($operationId, $adminId, $ownerRole, $confirmedQty);
                        break;

                    case 'asset_update_request_quantity':
                        $newQuantity = (float)($_POST['quantity'] ?? 0);
                        if ($newQuantity <= 0) {
                            throw new \RuntimeException(trans('assets.errors.quantity_positive'));
                        }
                        $assetService->updateSharedRequestQuantity($operationId, $adminId, null, $newQuantity);
                        break;

                    case 'asset_cancel_shared_request':
                        $latestLog = $assetService->getLatestWorkflowLog($operationId);
                        if (!$latestLog || $latestLog['request_type'] !== AssetRequestType::SHARED_REQUEST->value) {
                            throw new \RuntimeException(trans('assets.errors.not_shared_request'));
                        }
                        $firstLog = $assetService->getFirstWorkflowLog($operationId, AssetRequestType::SHARED_REQUEST);
                        // Determine if the current user is the requester or the owner
                        $firstInitiatorRole = $firstLog['initiator_role_context'] ?? null;
                        $firstTargetRole = $firstLog['target_role_context'] ?? null;
                        if ((int)$firstLog['initiator_id'] === $adminId) {
                            $assetService->cancelSharedRequestByRequester($operationId, $adminId, $firstInitiatorRole === '' ? null : $firstInitiatorRole);
                        } else {
                            $assetService->cancelSharedRequestByOwner($operationId, $adminId, $firstTargetRole === '' ? null : $firstTargetRole);
                        }
                        break;

                    case 'asset_confirm_receipt_shared':
                        $activeRole    = trim((string)($_POST['role_context'] ?? ''));
                        $requesterRole = $activeRole !== '' ? strtolower($activeRole) : null;
                        $useImmediately = isset($_POST['use_immediately']) && $_POST['use_immediately'] === '1';
                        $assetService->confirmSharedReceiptByOperation($operationId, $adminId, $requesterRole, $useImmediately, $locationType, $locationId);
                        break;

                    // ── ASSET PURCHASE workflow actions ──
                    case 'asset_approve_purchase':
                        $confirmedQty = (float)($_POST['confirmed_quantity'] ?? 0);
                        $auecPrice = isset($_POST['auec_price']) && $_POST['auec_price'] !== '' ? (int)$_POST['auec_price'] : null;
                        $creditsPrice = isset($_POST['credits_price']) && $_POST['credits_price'] !== '' ? (int)$_POST['credits_price'] : null;
                        $purchaseNotes = trim((string)($_POST['notes'] ?? ''));
                        $assetService->approvePurchaseByOwner($operationId, $adminId, $confirmedQty, $auecPrice, $creditsPrice, $purchaseNotes !== '' ? $purchaseNotes : null);
                        break;

                    case 'asset_confirm_receipt_purchase':
                        $useImmediately = isset($_POST['use_immediately']) && $_POST['use_immediately'] === '1';
                        $assetService->confirmPurchaseReceipt($operationId, $adminId, $useImmediately, $locationType, $locationId);
                        break;

                    case 'asset_cancel_purchase':
                        $latestLog = $assetService->getLatestWorkflowLog($operationId);
                        if (!$latestLog || $latestLog['request_type'] !== AssetRequestType::PURCHASE->value) {
                            throw new \RuntimeException(trans('assets.errors.not_purchase'));
                        }
                        $firstLog = $assetService->getFirstWorkflowLog($operationId, AssetRequestType::PURCHASE);
                        if ((int)$firstLog['initiator_id'] === $adminId) {
                            $assetService->cancelPurchaseByRequester($operationId, $adminId);
                        } else {
                            $assetService->cancelPurchaseByOwner($operationId, $adminId);
                        }
                        break;

                    // ── EVENT_USE workflow actions ──
                    // These require can_manage (operation manager), not just can_manage_asset
                    case 'asset_confirm_event_use':
                        if (!($permissions['can_manage'] ?? false)) {
                            throw new \RuntimeException(trans('operations.errors.unauthorized'));
                        }
                        $assetLogId = (int)($_POST['asset_log_id'] ?? 0);
                        if ($assetLogId <= 0) {
                            throw new \RuntimeException(trans('assets.errors.invalid_id'));
                        }
                        $assetService->confirmEventAssetUse($operationId, $adminId, $assetLogId);
                        break;

                    case 'asset_deny_event_use':
                        // Deny by manager — requires can_manage
                        if (!($permissions['can_manage'] ?? false)) {
                            throw new \RuntimeException(trans('operations.errors.unauthorized'));
                        }
                        $assetLogId = (int)($_POST['asset_log_id'] ?? 0);
                        if ($assetLogId <= 0) {
                            throw new \RuntimeException(trans('assets.errors.invalid_id'));
                        }
                        $assetService->denyEventAssetUse($operationId, $adminId, $assetLogId);
                        // The asset_log is deleted; if the operation had no other
                        // movements it is also deleted. Redirect to list in that case.
                        if ($this->operationService->getOperationById($operationId) === null) {
                            $this->addFlash('success', trans('operations.messages.operation_auto_removed'));
                            return $this->redirect($returnUrl);
                        }
                        break;

                    case 'asset_cancel_event_use':
                        // Cancel by the log initiator — deletes the asset_log
                        $assetLogId = (int)($_POST['asset_log_id'] ?? 0);
                        if ($assetLogId <= 0) {
                            throw new \RuntimeException(trans('assets.errors.invalid_id'));
                        }
                        $assetService->cancelEventAssetUse($operationId, $adminId, $assetLogId);
                        // The asset_log is deleted; if the operation had no other
                        // movements it is also deleted. Redirect to list in that case.
                        if ($this->operationService->getOperationById($operationId) === null) {
                            $this->addFlash('success', trans('operations.messages.operation_auto_removed'));
                            return $this->redirect($returnUrl);
                        }
                        break;

                    default:
                        throw new \RuntimeException(trans('assets.errors.unknown_action', ['action' => $action]));
                }

                $this->logger->info('ASSET', 'Asset workflow action executed', [
                    'action'       => $action,
                    'operation_id' => $operationId,
                ], $adminId ?: null);

                $this->addFlash('success', trans('assets.action_success'));
                return $this->redirect($currentUrl);
            }

            // --- Cross-Org Trading cart actions (buyer side, DRAFT carts) ---
            // These act on CROSS_ORG_PURCHASE operations in DRAFT status
            // (before the order is submitted to the portal). Ownership is
            // enforced strictly: only the operation creator (cart owner).
            if ($action === 'cross_org_cart_remove'
                || $action === 'cross_org_cart_update_qty'
                || $action === 'cross_org_submit') {
                $operation = $context['detail']['operation'];
                if ($operation->type !== \App\Enum\OperationType::CROSS_ORG_PURCHASE->value) {
                    throw new \RuntimeException(trans('operations.errors.cross_org_not_purchase'));
                }
                if ($operation->status !== \App\Enum\OperationStatus::DRAFT->value) {
                    throw new \RuntimeException(trans('assets.errors.cross_org_not_draft'));
                }
                if ((int)$operation->created_by !== $adminId) {
                    throw new \RuntimeException(trans('assets.errors.cross_org_not_authorized'));
                }

                $crossOrgAssetService = new \App\Service\AssetService();

                if ($action === 'cross_org_cart_remove') {
                    $logId = (int)($_POST['log_id'] ?? 0);
                    if ($logId <= 0) {
                        throw new \RuntimeException(trans('assets.errors.cross_org_item_not_found'));
                    }
                    $crossOrgAssetService->removeCartItem($logId, $adminId);
                    $this->logger->info('ASSET', 'Cross-org cart item removed', [
                        'operation_id' => $operationId,
                        'log_id'       => $logId,
                    ], $adminId ?: null);
                    $this->addFlash('success', trans('assets.trading.cart_item_removed'));
                    // The cart may have been deleted (empty) — redirect to list
                    $checkStmt = \App\Core\Database::getInstance()->getConnection()
                        ->prepare('SELECT status FROM operations WHERE id = :id');
                    $checkStmt->execute([':id' => $operationId]);
                    $stillExists = $checkStmt->fetchColumn();
                    if ($stillExists === false) {
                        return $this->redirect('/assets/trading');
                    }
                    return $this->redirect($currentUrl);
                }

                if ($action === 'cross_org_cart_update_qty') {
                    $logId = (int)($_POST['log_id'] ?? 0);
                    $quantity = (float)($_POST['quantity'] ?? 0);
                    if ($logId <= 0) {
                        throw new \RuntimeException(trans('assets.errors.cross_org_item_not_found'));
                    }
                    $crossOrgAssetService->updateCartItemQty($logId, $adminId, $quantity);
                    $this->logger->info('ASSET', 'Cross-org cart item quantity updated', [
                        'operation_id' => $operationId,
                        'log_id'       => $logId,
                        'quantity'     => $quantity,
                    ], $adminId ?: null);
                    $this->addFlash('success', trans('assets.trading.cart_item_updated'));
                    return $this->redirect($currentUrl);
                }

                // cross_org_submit — send the cart to the seller org
                if ($action === 'cross_org_submit') {
                    $payWithAuec = isset($_POST['pay_auec']);
                    $payWithCredits = isset($_POST['pay_credits']);
                    $notes = trim((string)($_POST['notes'] ?? ''));

                    // Resolve buyer SC handle: organization_members.handle first,
                    // fallback to users.sc_handle
                    $scMembersSync = new \App\Service\ScMembersSyncService();
                    $buyerScHandle = $scMembersSync->resolveHandle($adminId);

                    $crossOrgAssetService->submitCart(
                        $operationId,
                        $adminId,
                        $payWithCredits,
                        $payWithAuec,
                        $notes !== '' ? $notes : null,
                        $buyerScHandle
                    );

                    $this->logger->info('ASSET', 'Cross-org cart submitted', [
                        'operation_id' => $operationId,
                    ], $adminId ?: null);

                    $this->addFlash('success', trans('assets.trading.order_created'));
                    return $this->redirect($currentUrl);
                }
            }

            // --- Cross-Org Trading actions (buyer side) ---
            if ($action === 'cross_org_cancel') {
                if (!$permissions['can_manage_asset']) {
                    throw new \RuntimeException(trans('operations.errors.unauthorized'));
                }
                $operation = $context['detail']['operation'];
                if ($operation->type !== \App\Enum\OperationType::CROSS_ORG_PURCHASE->value) {
                    throw new \RuntimeException(trans('operations.errors.cross_org_not_purchase'));
                }
                if (!$permissions['is_pending_op']) {
                    throw new \RuntimeException(trans('operations.errors.not_pending'));
                }

                $portalOrderId = (int)($operation->portal_order_id ?? 0);
                if ($portalOrderId <= 0) {
                    throw new \RuntimeException(trans('assets.errors.cross_org_order_not_found'));
                }

                // Cancel the local operation
                $crossOrgAssetService = new \App\Service\AssetService();
                $crossOrgAssetService->cancelCrossOrgPurchase($operationId, $adminId);

                // Update the portal order status
                try {
                    $tradeService = new \App\Service\TradeCollabService();
                    $tradeService->updateOrderStatus($portalOrderId, 'cancelled');
                } catch (\Throwable $e) {
                    // Best-effort portal update — local op is already cancelled
                }

                $this->logger->info('ASSET', 'Cross-org purchase cancelled', [
                    'operation_id'    => $operationId,
                    'portal_order_id' => $portalOrderId,
                ], $adminId ?: null);

                $this->addFlash('success', trans('operations.messages.cross_org_cancelled'));
                // Operation is CANCELLED — redirect to return URL (list page)
                return $this->redirect($returnUrl);
            }

            if ($action === 'cross_org_confirm_receipt') {
                if (!$permissions['can_manage_asset']) {
                    throw new \RuntimeException(trans('operations.errors.unauthorized'));
                }
                $operation = $context['detail']['operation'];
                if ($operation->type !== \App\Enum\OperationType::CROSS_ORG_PURCHASE->value) {
                    throw new \RuntimeException(trans('operations.errors.cross_org_not_purchase'));
                }
                if (!$permissions['is_pending_op']) {
                    throw new \RuntimeException(trans('operations.errors.not_pending'));
                }

                $portalOrderId = (int)($operation->portal_order_id ?? 0);
                if ($portalOrderId <= 0) {
                    throw new \RuntimeException(trans('assets.errors.cross_org_order_not_found'));
                }

                // Fetch the portal order to get the asset snapshot + verify status
                $tradeService = new \App\Service\TradeCollabService();
                $order = $tradeService->getOrder($portalOrderId);
                if ($order === null || isset($order['error'])) {
                    throw new \RuntimeException(trans('assets.errors.cross_org_order_not_found'));
                }

                $orderStatus = trim((string)($order['status'] ?? ''));
                if (!in_array($orderStatus, ['approved', 'auec_confirmed'], true)) {
                    throw new \RuntimeException(trans('assets.errors.cross_org_not_approved'));
                }

                $assetSnapshot = $order['asset_snapshot'] ?? [];
                $portalItems = $order['items'] ?? [];

                // Parse optional location (composite "{type}-{id}") — applied
                // to ALL items (single confirmation, single location)
                $locationInput = trim((string)($_POST['location'] ?? ''));
                $locationType = null;
                $locationId = null;
                if ($locationInput !== '') {
                    $parsed = \App\Enum\LocationType::parseComposite($locationInput, '-');
                    if ($parsed !== null) {
                        $locationType = $parsed['type'];
                        $locationId = $parsed['id'];
                    }
                }

                // Confirm receipt — creates a local asset per item + updates
                // each BUY log. The PENDING ASSET_PURCHASE transaction stays
                // PENDING and the operation stays PENDING — the aUEC
                // transaction is confirmed later when the portal order
                // reaches 'completed' (both confirmations done) via
                // confirmCrossOrgPurchaseCompletion().
                $crossOrgAssetService = new \App\Service\AssetService();
                $orderNotes = trim((string)($order['notes'] ?? ''));
                $crossOrgAssetService->confirmCrossOrgReceipt(
                    $operationId,
                    $adminId,
                    $assetSnapshot,
                    $locationType,
                    $locationId,
                    (float)($order['quantity'] ?? null),
                    $orderNotes !== '' ? $orderNotes : null,
                    count($portalItems) > 0 ? $portalItems : null
                );

                // Notify the portal that the buyer has confirmed receipt.
                // The portal sets buyer_receipt_confirmed=true and determines
                // the final status: 'completed' if the seller already confirmed
                // aUEC, otherwise 'receipt_confirmed'.
                try {
                    $tradeService->confirmOrderReceipt($portalOrderId);
                } catch (\Throwable $e) {
                    // Best-effort portal update — local receipt is already confirmed
                }

                $this->logger->info('ASSET', 'Cross-org purchase receipt confirmed', [
                    'operation_id'    => $operationId,
                    'portal_order_id' => $portalOrderId,
                ], $adminId ?: null);

                $this->addFlash('success', trans('operations.messages.cross_org_receipt_confirmed'));
                return $this->redirect($currentUrl);
            }

            // --- Cross-Org Trading action (seller side) ---
            if ($action === 'cross_org_cancel_sale') {
                if (!$permissions['can_manage_asset']) {
                    throw new \RuntimeException(trans('operations.errors.unauthorized'));
                }
                $operation = $context['detail']['operation'];
                if ($operation->type !== \App\Enum\OperationType::CROSS_ORG_SALE->value) {
                    throw new \RuntimeException(trans('operations.errors.cross_org_not_sale'));
                }
                if (!$permissions['is_pending_op']) {
                    throw new \RuntimeException(trans('operations.errors.not_pending'));
                }

                $portalOrderId = (int)($operation->portal_order_id ?? 0);
                if ($portalOrderId <= 0) {
                    throw new \RuntimeException(trans('assets.errors.cross_org_order_not_found'));
                }

                // Cancel the local sale operation (deletes PENDING CROSS_ORG_SALE bank_transaction if exists)
                $crossOrgAssetService = new \App\Service\AssetService();
                $crossOrgAssetService->cancelCrossOrgSale($operationId, $adminId);

                // Update the portal order status
                try {
                    $tradeService = new \App\Service\TradeCollabService();
                    $tradeService->updateOrderStatus($portalOrderId, 'cancelled');
                } catch (\Throwable $e) {
                    // Best-effort portal update — local op is already cancelled
                }

                $this->logger->info('ASSET', 'Cross-org sale cancelled', [
                    'operation_id'    => $operationId,
                    'portal_order_id' => $portalOrderId,
                ], $adminId ?: null);

                $this->addFlash('success', trans('operations.messages.cross_org_sale_cancelled'));
                // Operation is CANCELLED — redirect to return URL (list page)
                return $this->redirect($returnUrl);
            }

            // --- Cross-Org Trading action (seller side: manual dispatch) ---
            if ($action === 'cross_org_confirm_sale') {
                if (!$permissions['can_manage_asset']) {
                    throw new \RuntimeException(trans('operations.errors.unauthorized'));
                }
                $operation = $context['detail']['operation'];
                if ($operation->type !== \App\Enum\OperationType::CROSS_ORG_SALE->value) {
                    throw new \RuntimeException(trans('operations.errors.cross_org_not_sale'));
                }
                if (!$permissions['is_pending_op']) {
                    throw new \RuntimeException(trans('operations.errors.not_pending'));
                }

                $portalOrderId = (int)($operation->portal_order_id ?? 0);
                if ($portalOrderId <= 0) {
                    throw new \RuntimeException(trans('assets.errors.cross_org_order_not_found'));
                }

                // Fetch the portal order to verify it's in a valid state for
                // aUEC confirmation. The seller can confirm aUEC when the
                // order is 'approved' (buyer hasn't confirmed receipt yet) OR
                // 'receipt_confirmed' (buyer has already confirmed receipt).
                // The two confirmations are independent — either can happen first.
                $tradeService = new \App\Service\TradeCollabService();
                $order = $tradeService->getOrder($portalOrderId);
                if ($order === null || isset($order['error'])) {
                    throw new \RuntimeException(trans('assets.errors.cross_org_order_not_found'));
                }

                $orderStatus = trim((string)($order['status'] ?? ''));
                if (!in_array($orderStatus, ['approved', 'receipt_confirmed'], true)) {
                    throw new \RuntimeException(trans('operations.errors.cross_org_not_receipt_confirmed'));
                }

                // Confirm aUEC receipt — deducts asset, confirms PENDING
                // CROSS_ORG_SALE transaction. The operation stays PENDING
                // until the portal order reaches 'completed' (both seller
                // confirmed aUEC AND buyer confirmed receipt), at which point
                // confirmCrossOrgSaleCompletion() auto-completes it
                // (page-load detection + cron).
                $crossOrgAssetService = new \App\Service\AssetService();
                $crossOrgAssetService->confirmCrossOrgSaleDispatch($operationId, $adminId);

                // Notify the portal that the seller has confirmed aUEC receipt.
                // The portal sets seller_auec_confirmed=true and determines
                // the final status: 'completed' if the buyer already confirmed
                // receipt, otherwise 'auec_confirmed'. When the status becomes
                // 'completed', the buyer's container auto-completes its PENDING
                // ASSET_PURCHASE transaction (cron + page-load detection).
                try {
                    $tradeService->confirmOrderAuec($portalOrderId);
                } catch (\Throwable $e) {
                    // Best-effort portal update — local dispatch is already done
                }

                $this->logger->info('ASSET', 'Cross-org sale aUEC receipt confirmed (manual)', [
                    'operation_id'    => $operationId,
                    'portal_order_id' => $portalOrderId,
                ], $adminId ?: null);

                $this->addFlash('success', trans('operations.messages.cross_org_sale_confirmed'));
                return $this->redirect($currentUrl);
            }

            if ($action === 'confirm_payout') {
                // Check if this is a BANKER confirming a banker-targeted payout transaction
                $isBankerTargetPayout = false;
                if ($permissions['can_manage_as_target_banker'] && !$permissions['can_manage'] && $transactionId > 0) {
                    $txService = new \App\Service\TransactionService();
                    $tx = $txService->getTransactionById($transactionId);
                    if ($tx
                        && (string)($tx->status ?? '') === TransactionStatus::PENDING->value
                        && (string)($tx->target_role_context ?? '') === SystemRole::BANKER->value
                        && ($tx->target_user_id === null || $tx->target_user_id === 0)
                    ) {
                        $isBankerTargetPayout = true;
                    }
                }

                if (!$permissions['can_manage'] && !$isBankerTargetPayout) {
                    throw new \RuntimeException(trans('operations.errors.unauthorized_confirm_payout'));
                }

                $payoutTransactionId = (int)($_POST['transaction_id'] ?? 0);
                if ($payoutTransactionId <= 0) {
                    $this->addFlash('error', trans('operations.invalid_transaction'));
                    return $this->redirect($currentUrl);
                }

                try {
                    $paymentService = new \App\Service\PaymentService();
                    $paymentService->confirmPayout($payoutTransactionId, $adminId);
                    $this->addFlash('success', trans('operations.payout_confirmed'));
                } catch (\RuntimeException $e) {
                    $this->addFlash('error', $e->getMessage());
                }

                return $this->redirect($currentUrl);
            }

            if ($action === 'change_manager') {
                // Only the current operation manager (can_manage) or admin can change the manager.
                // Admins always have can_delete; for EVENT ops the manager has can_manage.
                if (!$permissions['can_manage'] && !$permissions['is_admin']) {
                    throw new \RuntimeException(trans('operations.errors.unauthorized'));
                }

                // Only EVENT operations allow manager change
                if (!$permissions['is_event_op']) {
                    throw new \RuntimeException(trans('operations.change_manager_event_only'));
                }

                $newManagerRole = trim((string)($_POST['new_manager_role'] ?? ''));
                $newManagerRole = $newManagerRole !== '' ? $newManagerRole : null;

                $newManagerUserIdRaw = trim((string)($_POST['new_manager_user_id'] ?? ''));
                $newManagerUserId = $newManagerUserIdRaw !== '' ? (int)$newManagerUserIdRaw : null;

                // Return path validation (project convention §8)
                $returnPath = trim((string)($_POST['return_path'] ?? ''));
                if (!str_starts_with($returnPath, '/operation')) {
                    $returnPath = '/operation?id=' . $operationId;
                }

                try {
                    $this->operationService->changeOperationManager(
                        $operationId,
                        $newManagerRole,
                        $newManagerUserId,
                        $adminId
                    );

                    $this->logger->info('ADMIN', 'Operation manager changed', [
                        'operation_id' => $operationId,
                        'new_manager_role' => $newManagerRole,
                        'new_manager_user_id' => $newManagerUserId,
                    ], $adminId ?: null);

                    $this->addFlash('success', trans('operations.change_manager_success'));
                } catch (\Throwable $e) {
                    $this->addFlash('error', $e->getMessage());
                }

                return $this->redirect($returnPath);
            }

            if ($action === 'complete_event') {
                // Only the assigned operation manager can manually complete an event.
                // Unlike change_manager, admin-only (without can_manage) is NOT sufficient.
                if (!$permissions['can_manage']) {
                    throw new \RuntimeException(trans('operations.errors.complete_event_not_allowed'));
                }

                if (!$permissions['is_event_op']) {
                    throw new \RuntimeException(trans('operations.change_manager_event_only'));
                }

                try {
                    $this->operationService->completeEventOperation($operationId);

                    $this->logger->info('ADMIN', 'Event operation completed manually', [
                        'operation_id' => $operationId,
                    ], $adminId ?: null);

                    $this->addFlash('success', trans('operations.messages.event_completed'));
                } catch (\Throwable $e) {
                    $this->addFlash('error', $e->getMessage());
                }

                return $this->redirect($currentUrl);
            }

            $this->logger->warning('ADMIN', 'Invalid operation manage action', [
                'action' => $action,
                'operation_id' => $operationId,
                'transaction_id' => $transactionId,
            ], $adminId ?: null);
            $this->addFlash('error', trans('operations.errors.invalid_action'));
            return $this->redirect($currentUrl);
        } catch (\Throwable $e) {
            $this->logger->error('ADMIN', 'Operation manage action failed', [
                'action' => $action,
                'operation_id' => $operationId,
                'transaction_id' => $transactionId,
                'error' => $e->getMessage(),
            ], $adminId ?: null);
            $this->addFlash('error', trans('operations.errors.manage_failed', ['message' => $e->getMessage()]));
            return $this->redirect($currentUrl);
        }
    }
}
