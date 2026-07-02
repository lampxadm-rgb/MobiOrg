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
use App\Service\OperationService;

class OperationController extends Controller
{
    private AuthService $authService;
    private OperationService $operationService;
    private LoggerService $logger;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->operationService = new OperationService();
        $this->logger = new LoggerService();
    }

    private function getOperationContext(int $operationId, $viewer)
    {
        $canViewAll = user_can(SystemRole::ADMIN) || user_can(SystemRole::BANKER);

        $viewerRoles = [];
        foreach (\App\Enum\SystemRole::cases() as $role) {
            if (user_can($role)) {
                $viewerRoles[] = $role->value;
            }
        }
        $detail = $this->operationService->getOperationDetailForViewer($operationId, $viewer->id, $canViewAll, $viewerRoles);
        if ($detail === null) {
            return null;
        }

        $eventService = new \App\Service\EventService();
        $relatedEvents = [];
        $sellGroupEvents = [];
        $unassignedEvents = [];
        
        // --- Permissions and Context Setup ---
        $operation = $detail['operation'];
        $permissions = [
            'is_admin' => user_can(SystemRole::ADMIN),
            'is_banker' => user_can(SystemRole::BANKER),
            'can_manage' => false,
            'can_delete' => false,
            'manager_role' => $operation->manager_role,
            'manager_username' => $operation->manager_username,
            'manager_user_id' => $operation->manager_user_id,
            'is_pending_op' => ($operation->status === OperationStatus::PENDING->value),
            'is_event_op' => ($operation->type === \App\Enum\OperationType::EVENT->value),
            'is_asset_op'  => in_array($operation->type, \App\Enum\OperationType::getAssetTypes(), true),
            'can_manage_asset' => false,
        ];

        // 1) Fetch Related events for UI (if any)
        if ($permissions['is_event_op']) {
            $relatedEvents = $eventService->getEventsByOperationId($operationId);
            $sellGroupEvents = $eventService->getEventsBySellGroup();
            
            if ($permissions['is_admin'] || $permissions['is_banker']) {
                $unassignedEvents = $eventService->getAllUnassignedEvents();
            } else {
                $unassignedEvents = $eventService->getUnassignedEventsByCreatorOrParticipants($viewer->id);
            }
        }

        // 2) Apply Manage / Delete Rules
        if ($permissions['is_admin']) {
            $permissions['can_delete'] = true;
        }

        if ($permissions['manager_role'] !== SystemRole::BANKER->value) {
            // DEPT EVENT RULE or PERSONAL (UNIT_ROLE): Managed by the Event Creator
            // using the role dictated by EventCategory. NULL manager_role = UNIT_ROLE/Personal.
            $effectiveRole = $permissions['manager_role'] ?? SystemRole::UNIT_ROLE->value;
            $reqRole = \App\Enum\SystemRole::tryFrom($effectiveRole);
            if ($viewer->id === $permissions['manager_user_id'] && $reqRole && user_can($reqRole)) {
                $permissions['can_manage'] = true;
                if ($permissions['is_pending_op']) {
                    $permissions['can_delete'] = true; // Manager can delete pending operations
                }
            } elseif ($viewer->id === $permissions['manager_user_id'] && $permissions['is_event_op']) {
                // Event creator/manager without the expected role (e.g. a BANKER managing
                // a UNIT_ROLE/Personal event) — still grant manage for the event operation
                $permissions['can_manage'] = true;
                if ($permissions['is_pending_op']) {
                    $permissions['can_delete'] = true;
                }
            }
        } else {
            // ORG OR NON-EVENT RULE: Managed by Bankers
            if ($permissions['is_banker']) {
                if ($permissions['manager_user_id']) {
                    if ($viewer->id === $permissions['manager_user_id']) {
                        $permissions['can_manage'] = true;
                    }
                } else {
                    $permissions['can_manage'] = true;
                }

                if ($permissions['can_manage'] && $permissions['is_pending_op']) {
                    $permissions['can_delete'] = true;
                }
            }
        }
        // Asset-operation permissions (only for PENDING asset ops)
        if ($permissions['is_asset_op'] && $permissions['is_pending_op']) {
            if (user_can(SystemRole::ADMIN)) {
                $permissions['can_manage_asset'] = true;
            } else {
                foreach (($detail['asset_logs'] ?? []) as $al) {
                    if ((int)($al->initiator_id ?? 0) === (int)$viewer->id
                        || (int)($al->target_id   ?? 0) === (int)$viewer->id) {
                        $permissions['can_manage_asset'] = true;
                        break;
                    }
                }
                // Operation creator can always manage their own pending asset ops
                if (!$permissions['can_manage_asset']
                    && (int)($operation->created_by ?? 0) === (int)$viewer->id) {
                    $permissions['can_manage_asset'] = true;
                }
                // Operation manager (can_manage) can also manage asset logs
                // (e.g., EVENT operation manager confirming EVENT_USE asset requests)
                if (!$permissions['can_manage_asset'] && $permissions['can_manage']) {
                    $permissions['can_manage_asset'] = true;
                }
            }
        }

        // Banker-targeted transaction permissions:
        // A BANKER can approve/delete PENDING transactions targeted at the BANKER role
        // (e.g., org tax incoming transactions in EVENT_PAYMENT/SALARY_PAYMENT operations
        // managed by a non-banker role like CAPTAIN).
        $permissions['can_manage_as_target_banker'] = false;
        $permissions['can_delete_as_target_banker'] = false;
        if ($permissions['is_banker'] && $permissions['is_pending_op']) {
            foreach (($detail['transactions'] ?? []) as $tx) {
                if (
                    (string)($tx->status ?? '') === TransactionStatus::PENDING->value
                    && (string)($tx->target_role_context ?? '') === SystemRole::BANKER->value
                    && ($tx->target_user_id === null || $tx->target_user_id === 0)
                ) {
                    $permissions['can_manage_as_target_banker'] = true;
                    $permissions['can_delete_as_target_banker'] = true;
                    break;
                }
            }
        }

        // Change-manager permission: EVENT operations managed by the current user
        // (can_manage) OR by an admin, with no completed movements.
        $permissions['can_change_manager'] = false;
        if ($permissions['is_event_op'] && ($permissions['can_manage'] || $permissions['is_admin'])) {
            $permissions['can_change_manager'] = !$this->operationService->hasCompletedMovements($operationId);
        }

        return [
            'detail' => $detail,
            'relatedEvents' => $relatedEvents,
            'sellGroupEvents' => $sellGroupEvents,
            'unassignedEvents' => $unassignedEvents,
            'permissions' => $permissions
        ];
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
        $context = $this->getOperationContext($operationId, $viewer);

        if ($context === null) {
            $this->addFlash('error', trans('operations.errors.not_found'));
            return $this->redirect('/bank');
        }

        // Always render the unified template with ALL data
        $this->render('operation/detail', [
            'operation'        => $context['detail']['operation'],
            'transactions'     => $context['detail']['transactions'],
            'assetLogs'        => $context['detail']['asset_logs'] ?? [],
            'creditMovements'  => $context['detail']['credit_movements'] ?? [],
            'relatedEvents'    => $context['relatedEvents'],
            'sellGroupEvents'  => $context['sellGroupEvents'],
            'unassignedEvents' => $context['unassignedEvents'],
            'permissions'      => $context['permissions'],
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

        $context = $this->getOperationContext($operationId, $admin);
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

                $operationDeleted = $this->operationService->deleteTransactionFromOperation($operationId, $transactionId);
                $this->logger->info('ADMIN', 'Transaction deleted from operation by manager', [
                    'operation_id' => $operationId,
                    'transaction_id' => $transactionId,
                    'operation_deleted' => $operationDeleted,
                ], $adminId ?: null);
                $this->addFlash('success', trans('operations.messages.transaction_deleted'));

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

                $this->operationService->approveOperationAndTransactions($transactionId, $targetUserId, $targetRole, $calculatedAmount);
                
                $this->logger->info('BANKER', 'Transaction approved', [
                    'operation_id' => $operationId,
                    'transaction_id' => $transactionId,
                    'target_user_id' => $targetUserId,
                    'target_role' => $targetRole ? $targetRole->value : 'PERSONAL',
                ], $adminId ?: null);
                
                $this->addFlash('success', trans('operations.messages.transaction_approved'));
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
                        $assetService->acceptTransferOfferByOperation($operationId, $adminId);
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
                        break;

                    case 'asset_cancel_event_use':
                        // Cancel by the log initiator — sets status to CANCELLED
                        $assetLogId = (int)($_POST['asset_log_id'] ?? 0);
                        if ($assetLogId <= 0) {
                            throw new \RuntimeException(trans('assets.errors.invalid_id'));
                        }
                        $assetService->cancelEventAssetUse($operationId, $adminId, $assetLogId);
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
