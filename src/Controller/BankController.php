<?php

namespace App\Controller;

use App\Core\Controller;
use App\Service\AuthService;
use App\Service\TransactionService;
use App\Service\PaymentService;
use App\Enum\TransactionType;
use App\Enum\TransactionStatus;
use App\Enum\SystemRole;
use App\Service\RoleService;
use App\Service\OperationService;
use App\Service\UserService;
use App\Service\EventService;
use App\Controller\OperationController;

class BankController extends Controller
{
    private AuthService $authService;
    private TransactionService $transactionService;
    private RoleService $roleService;
    private OperationService $operationService;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->transactionService = new TransactionService();
        $this->roleService = new RoleService();
        $this->operationService = new OperationService($this->transactionService);
    }

    protected function render(string $viewPath, array $data = [], string $layout = 'layouts/bank_layout')
    {
        // Populate global bank variables
        $data['roleFunds'] = [];
        $data['detailedFunds'] = [];
        
        $showAll = false;
        $userId = null;
        if ($this->authService->isAuthenticated()) {
            $showAll = user_can(SystemRole::ADMIN) || user_can(SystemRole::BANKER);
            $userId = $this->authService->getCurrentUser()->id;
        }

        $roles = [SystemRole::BANKER, SystemRole::CAPTAIN, SystemRole::STOREKEEPER, SystemRole::MERCHANT];

        foreach ($roles as $role) {
            $rf = $role->value;
            if ($showAll) {
                $data['roleFunds'][$rf] = $this->transactionService->getRoleFunds($role);
                $data['detailedFunds'][$rf] = $this->transactionService->getFundsGroupedByUser($role);
            } elseif ($userId && user_can($role)) {
                $data['roleFunds'][$rf] = $this->transactionService->getUserRoleFunds($userId, $role);
                $data['detailedFunds'][$rf] = []; // Users only see their own total context-free
            }
        }

        parent::render($viewPath, $data, $layout);
    }

    public function index()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        $userModel = $this->authService->getCurrentUser();
        $operations = $this->operationService->getPersonalHistoryOperations($userModel->getId());

        $this->render('bank/index', [
            'user' => $userModel,
            'operations' => $operations,
        ]);
    }



    public function admin()
    {
        $this->requireRole(SystemRole::ADMIN, '/bank');
        $operations = $this->operationService->getAdminHistoryOperations();
        $this->render('bank/admin', [
            'operations' => $operations,
        ]);
    }

    /**
     * @deprecated Legacy endpoint kept for backward compatibility.
     *             History is now embedded in /bank/admin.
     */
    public function adminHistory()
    {
        $this->requireRole(SystemRole::ADMIN, '/bank');
        $operations = $this->operationService->getAdminHistoryOperations();
        $this->render('bank/history_view', [
            'pageTitle' => trans('bank.admin_history_title'),
            'cardTitle' => trans('bank.admin_history_card'),
            'operations' => $operations,
            'showRoles' => true
        ]);
    }

    public function adminAddFunds()
    {
        $this->requireRole(SystemRole::ADMIN, '/bank');
        
        $userService = new UserService();
        $users = $userService->findAll();
        
        $roleService = new RoleService();
        $eligibleRoles = [SystemRole::BANKER, SystemRole::CAPTAIN, SystemRole::MERCHANT, SystemRole::STOREKEEPER];
        $eligibleUsers = [];
        
        foreach ($users as $u) {
            $discordRoles = $u->getRolesArray();
            $userSystemRoles = [];
            foreach ($discordRoles as $dr) {
                $discordRoleId = is_array($dr) ? ($dr['id'] ?? (string)$dr) : (string)$dr;
                $sr = $roleService->getSystemRole($discordRoleId);
                if ($sr) {
                    $userSystemRoles[] = $sr;
                }
            }
            
            $matches = [];
            foreach ($userSystemRoles as $usr) {
                if (in_array($usr, $eligibleRoles, true)) {
                    $matches[] = $usr->value;
                }
            }
            $matches = array_unique($matches);
            
            if (!empty($matches)) {
                $eligibleUsers[] = [
                    'id' => $u->id,
                    'username' => $u->username,
                    'roles' => array_values($matches)
                ];
            }
        }
        
        $this->render('bank/admin_manage_funds', [
            'eligibleUsers' => $eligibleUsers
        ]);
    }

    public function adminAddFundsSubmit()
    {
        $this->requireRole(SystemRole::ADMIN, '/bank');
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $amount = floatval($_POST['amount'] ?? 0);
            if (empty($amount) && !empty($_POST['amount_visible'])) {
                $amount = floatval(str_replace('.', '', $_POST['amount_visible']));
            }
            $targetUserId = intval($_POST['target_user_id'] ?? 0);
            $targetRole = $_POST['target_role'] ?? '';
            $sign = strval($_POST['sign'] ?? '+');
            
            if ($sign !== '+' && $sign !== '-') {
                $sign = '+';
            }
            
            if ($amount <= 0 || $targetUserId <= 0 || empty($targetRole)) {
                $this->addFlash('error', trans('bank.errors.invalid_input'));
                return $this->redirect('/bank/admin/manage-funds');
            }
            
            $currentUser = $this->authService->getCurrentUser();
            $this->operationService->executeAdminAdjustment($currentUser->id ?? $currentUser['id'], $targetUserId, SystemRole::tryFrom($targetRole), $amount, $sign);
            
            $this->addFlash('success', $sign === '+' ? trans('bank.messages.funds_added') : trans('bank.messages.funds_deducted'));
            return $this->redirect('/bank/admin');
        }
        return $this->redirect('/bank/admin');
    }

    /**
     * @deprecated Legacy endpoint kept for backward compatibility.
     *             Personal dashboard content has been merged into /bank.
     */
    public function personal()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        $user = $this->authService->getCurrentUser();
        
        $this->render('bank/personal', [
            'user' => $user,
        ]);
    }

    /**
     * @deprecated Legacy endpoint kept for backward compatibility.
     *             Use /bank/donate instead.
     */
    public function personalCreate()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        return $this->redirect('/bank/donate');
    }

    public function donate()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        $user = $this->authService->getCurrentUser();

        $this->render('bank/donate', [
            'user' => $user,
        ]);
    }

    public function events()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }

        $user = $this->authService->getCurrentUser();
        $pendingEventOperations = $this->operationService->getPendingEventOperationsForUser($user->getId());
        $eventService = new EventService();
        $unassignedEvents = $eventService->getUnassignedEventsByCreatorOrParticipants($user->getId());

        $this->render('bank/events', [
            'user' => $user,
            'pendingEventOperations' => $pendingEventOperations,
            'unassignedEvents' => $unassignedEvents,
        ]);
    }

    /**
     * @deprecated Legacy endpoint kept for backward compatibility.
     *             Personal history is now embedded in /bank.
     */
    public function personalHistory()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        $user = $this->authService->getCurrentUser();

        $operations = $this->operationService->getPersonalHistoryOperations($user->getId());

        $this->render('bank/history_view', [
            'pageTitle' => trans('bank.personal_history_title'),
            'cardTitle' => trans('bank.personal_history_card'),
            'operations' => $operations,
            'showRoles' => false
        ]);
    }

    public function banker()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        if (!user_can(SystemRole::BANKER)) {
            $this->addFlash('error', trans('bank.errors.unauthorized'));
            return $this->redirect('/bank');
        }

        $operations = $this->operationService->getAllRoleContextOperations(0, false, SystemRole::BANKER);
        $pendingOperations = $this->operationService->getPendingOperationsForBanker(0, false, SystemRole::BANKER);
        $this->render('bank/banker', [
            'operations' => $operations,
            'pendingOperations' => $pendingOperations,
        ]);
    }
    
    public function bankerTransfer()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        if (!user_can(SystemRole::BANKER)) {
            $this->addFlash('error', trans('bank.errors.unauthorized'));
            return $this->redirect('/bank');
        }

        $taxPercentage = $this->transactionService->getTaxPercentage();
        $captains = $this->roleService->getUsersByRole(SystemRole::CAPTAIN);
        $merchants = $this->roleService->getUsersByRole(SystemRole::MERCHANT);

        $this->render('bank/transfer_form', [
            'backUrl' => '/bank/banker',
            'pageTitle' => trans('bank.transfer_funds_title'),
            'cardTheme' => 'info',
            'taxPercentage' => $taxPercentage,
            'transferOptions' => [
                'banker_to_captain' => trans('bank.transfer.banker_to_captain'),
                'banker_to_merchant' => trans('bank.transfer.banker_to_merchant')
            ],
            'userLists' => [
                'banker_to_captain' => $captains,
                'banker_to_merchant' => $merchants
            ],
            'hasConvertButton' => false
        ]);
    }

    public function bankerApprovals() //CONTROLLARE SE SI PUO' ELIMINARE O FUSIONARE CON bankerTransfer, visto che ora le pending sono tutte in /bank/banker
    {
        // Kept only for backward compatibility. Pending approvals are now embedded in /bank/banker.
        return $this->redirect('/bank/banker');
    }

    /**
     * @deprecated Legacy endpoint kept for backward compatibility.
     *             Banker history is now embedded in /bank/banker.
     */
    public function bankerHistory()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        if (!user_can(SystemRole::BANKER)) {
            $this->addFlash('error', trans('bank.errors.unauthorized'));
            return $this->redirect('/bank');
        }

        $operations = $this->operationService->getAllRoleContextOperations();

        $this->render('bank/history_view', [
            'pageTitle' => trans('bank.banker_history_title'),
            'cardTitle' => trans('bank.banker_history_card'),
            'operations' => $operations,
            'showRoles' => true
        ]);
    }

    public function bankerExpense()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        if (!user_can(SystemRole::BANKER)) {
            $this->addFlash('error', trans('bank.errors.unauthorized'));
            return $this->redirect('/bank');
        }

        $this->render('bank/expense_form', [
            'backUrl' => '/bank/banker',
            'submitUrl' => '/bank/expense',
            'roleContext' => SystemRole::BANKER->value,
            'roleLabel' => trans('roles.banker'),
        ]);
    }

    public function captain()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        if (!user_can(SystemRole::CAPTAIN) && !user_can(SystemRole::BANKER)) {
            $this->addFlash('error', trans('bank.errors.unauthorized'));
            return $this->redirect('/bank');
        }

        $user = $this->authService->getCurrentUser();
        $operations = $this->operationService->getRoleHistoryOperations(SystemRole::CAPTAIN->value, $user->id);
        $this->render('bank/captain', [
            'operations' => $operations,
        ]);
    }

    /**
     * @deprecated Legacy endpoint kept for backward compatibility.
     *             Captain history is now embedded in /bank/captain.
     */
    public function captainHistory()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        if (!user_can(SystemRole::CAPTAIN) && !user_can(SystemRole::BANKER)) {
            $this->addFlash('error', trans('bank.errors.unauthorized'));
            return $this->redirect('/bank');
        }

        $user = $this->authService->getCurrentUser();
        
        $operations = $this->operationService->getRoleHistoryOperations(SystemRole::CAPTAIN->value, $user->id);

        $this->render('bank/history_view', [
            'pageTitle' => trans('bank.captain_history_title'),
            'cardTitle' => trans('bank.captain_history_card'),
            'operations' => $operations,
            'showRoles' => true
        ]);
    }

    public function captainExpense()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        if (!user_can(SystemRole::CAPTAIN) && !user_can(SystemRole::BANKER)) {
            $this->addFlash('error', trans('bank.errors.unauthorized'));
            return $this->redirect('/bank');
        }

        $this->render('bank/expense_form', [
            'backUrl' => '/bank/captain',
            'submitUrl' => '/bank/expense',
            'roleContext' => SystemRole::CAPTAIN->value,
            'roleLabel' => trans('roles.captain'),
        ]);
    }

    public function expenseSubmit()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }

        if (!$this->isPost()) {
            return $this->redirect('/bank');
        }

        $roleContext = strtolower(trim((string)($_POST['role_context'] ?? '')));
        $roleEnum = null;
        $formRedirect = '/bank';
        $successRedirect = '/bank';

        if ($roleContext === SystemRole::BANKER->value) {
            if (!user_can(SystemRole::BANKER)) {
                $this->addFlash('error', trans('bank.errors.unauthorized'));
                return $this->redirect('/bank');
            }
            $roleEnum = SystemRole::BANKER;
            $formRedirect = '/bank/banker/expense';
            $successRedirect = '/bank/banker';
        } elseif ($roleContext === SystemRole::CAPTAIN->value) {
            if (!user_can(SystemRole::CAPTAIN) && !user_can(SystemRole::BANKER)) {
                $this->addFlash('error', trans('bank.errors.unauthorized'));
                return $this->redirect('/bank');
            }
            $roleEnum = SystemRole::CAPTAIN;
            $formRedirect = '/bank/captain/expense';
            $successRedirect = '/bank/captain';
        } else {
            $this->addFlash('error', trans('bank.errors.invalid_expense_context'));
            return $this->redirect('/bank');
        }

        $amount = floatval($_POST['amount'] ?? 0);
        if (empty($amount) && !empty($_POST['amount_visible'])) {
            $amount = floatval(str_replace('.', '', $_POST['amount_visible']));
        }
        $notes = trim($_POST['notes'] ?? '');

        if ($amount <= 0) {
            $this->addFlash('error', trans('bank.errors.invalid_amount'));
            return $this->redirect($formRedirect);
        }

        $user = $this->authService->getCurrentUser();
        $currentFunds = $this->transactionService->getUserRoleFunds($user->getId(), $roleEnum);
        if ($amount > $currentFunds) {
            $this->addFlash(
                'error',
                trans('bank.errors.insufficient_role_funds', ['available' => number_format($currentFunds, 0, ',', '.')])
            );
            return $this->redirect($formRedirect);
        }

        $this->operationService->createExpense($user->getId(), $roleContext, $amount, $notes);
        $this->addFlash('success', trans('bank.messages.expense_saved'));

        return $this->redirect($successRedirect);
    }


    public function merchant()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        if (!user_can(SystemRole::MERCHANT) && !user_can(SystemRole::BANKER)) {
            $this->addFlash('error', trans('bank.errors.unauthorized'));
            return $this->redirect('/bank');
        }

        $user = $this->authService->getCurrentUser();
        $operations = $this->operationService->getRoleHistoryOperations(SystemRole::MERCHANT->value, $user->id);
        $this->render('bank/merchant', [
            'operations' => $operations,
        ]);
    }

    public function merchantTransfer()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        if (!user_can(SystemRole::MERCHANT) && !user_can(SystemRole::BANKER)) {
            $this->addFlash('error', trans('bank.errors.unauthorized'));
            return $this->redirect('/bank');
        }
        
        $taxPercentage = $this->transactionService->getTaxPercentage();
        $bankers = $this->roleService->getUsersByRole(SystemRole::BANKER);

        $this->render('bank/transfer_form', [
            'backUrl' => '/bank/merchant',
            'pageTitle' => trans('bank.transfer_trade_funds_title'),
            'cardTheme' => 'success',
            'taxPercentage' => $taxPercentage,
            'transferOptions' => [
                'merchant_to_banker' => trans('bank.transfer.merchant_to_banker')
            ],
            'userLists' => [
                'merchant_to_banker' => $bankers
            ],
            'hasConvertButton' => true
        ]);
    }

    /**
     * @deprecated Legacy endpoint kept for backward compatibility.
     *             Merchant history is now embedded in /bank/merchant.
     */
    public function merchantHistory()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        if (!user_can(SystemRole::MERCHANT) && !user_can(SystemRole::BANKER)) {
            $this->addFlash('error', trans('bank.errors.unauthorized'));
            return $this->redirect('/bank');
        }

        $user = $this->authService->getCurrentUser();

        $operations = $this->operationService->getRoleHistoryOperations(SystemRole::MERCHANT->value, $user->id);

        $this->render('bank/history_view', [
            'pageTitle' => trans('bank.merchant_history_title'),
            'cardTitle' => trans('bank.merchant_history_card'),
            'operations' => $operations,
            'showRoles' => true
        ]);
    }

    public function createDonation()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        $user = $this->authService->getCurrentUser();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $amount = (int)($_POST['amount'] ?? 0);
            if (empty($amount) && !empty($_POST['amount_visible'])) {
                $amount = (int)str_replace('.', '', $_POST['amount_visible']);
            }

            $typeVal = $_POST['type'] ?? TransactionType::DONATION->value;
            $type = TransactionType::tryFrom($typeVal) ?? TransactionType::DONATION;
            $notes = $_POST['notes'] ?? null;
            
            // Standard user donations are ALWAYS pending and negative for user? Actually donations add funds to org. 
            // the legacy system had $segno = '+' for donations. 
            $sign = '+';
            
            if ($amount <= 0) {
                $this->addFlash('error', trans('bank.errors.invalid_amount'));
            } else {
                $isBanker = user_can(SystemRole::BANKER);
                if ($type === TransactionType::DONATION) {
                    $this->operationService->createUserIncome($user->getId(), $type, $amount, $notes, $isBanker);
                    if ($isBanker) {
                        $this->addFlash('success', trans('bank.messages.donation_auto_approved'));
                    } else {
                        $this->addFlash('success', trans('bank.messages.donation_pending'));
                    }
                } else if ($type === TransactionType::EVENT_PROFIT) {
                    $this->operationService->createUserIncome($user->getId(), $type, $amount, $notes);
                    $this->addFlash('success', trans('bank.messages.event_profit_pending'));
                }
                // Later handle captain/banker internal transfers
            }
        }

        return $this->redirect('/bank');
    }

    public function createEventMovement()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }

        if (!$this->isPost()) {
            return $this->redirect('/bank/events');
        }

        $user = $this->authService->getCurrentUser();
        $isBanker = user_can(SystemRole::BANKER);
        $isAdmin = user_can(SystemRole::ADMIN);
        $movementType = trim((string)($_POST['movement_type'] ?? 'profit'));
        $operationSelection = trim((string)($_POST['operation_selection'] ?? ''));
        $operationId = null;

        if ($operationSelection !== '' && $operationSelection !== 'new') {
            $operationId = (int)$operationSelection;
            if ($operationId <= 0) {
                $this->addFlash('error', trans('bank.errors.invalid_operation'));
                return $this->redirect('/bank/events');
            }
        }

        $amount = (int)($_POST['amount'] ?? 0);
        if (empty($amount) && !empty($_POST['amount_visible'])) {
            $amount = (int)str_replace('.', '', (string)$_POST['amount_visible']);
        }

        $notes = trim((string)($_POST['notes'] ?? ''));

        $transactionType = $movementType === 'outgo'
            ? TransactionType::EVENT_OUTGO
            : TransactionType::EVENT_PROFIT;

        if ($amount <= 0) {
            $this->addFlash('error', trans('bank.errors.invalid_amount'));
            return $this->redirect('/bank/events');
        }

        $eventId = !empty($_POST['event_id']) ? (int)$_POST['event_id'] : null;

        // Permission check: verify user can add transactions to this EVENT operation
        $eventService = new EventService();
        if (!$isAdmin && !$isBanker) {
            if ($operationId !== null && $operationId > 0) {
                // Adding to an existing operation — check participation
                if (!$eventService->canUserAddToEventOperation($user->getId(), $operationId)) {
                    $this->addFlash('error', trans('bank.errors.event_not_participant'));
                    return $this->redirect('/bank/events');
                }
            } elseif ($eventId !== null && $eventId > 0) {
                // Creating new operation with a specific event — check participation in that event
                if (!$eventService->isUserEventParticipant($eventId, $user->getId())) {
                    $this->addFlash('error', trans('bank.errors.event_not_participant'));
                    return $this->redirect('/bank/events');
                }
            } else {
                // Creating new operation without a specific event — check sell_group participation
                if (!$eventService->canUserAddToEventOperation($user->getId(), null)) {
                    $this->addFlash('error', trans('bank.errors.event_not_participant'));
                    return $this->redirect('/bank/events');
                }
            }
        }

        // Check acting manager role.
        // Logic:
        //   - Existing operation: inherit its manager_role/manager_user_id
        //   - Event with category roles:
        //     - UNIT_ROLE → actingManagerRole=null (Personal), managerUserId=creator
        //     - Other roles  → actingManagerRole=role, managerUserId=creator
        //   - Event with empty category (org event) → actingManagerRole=banker, managerUserId=null
        //   - No specific event (sell_group) → actingManagerRole=banker, managerUserId=null
        $actingManagerRole = null;
        $managerUserId = null;
        
        if ($operationId !== null && $operationId > 0) {
            $op = $this->operationService->getOperationById($operationId);
            if ($op) {
                if (!empty($op->manager_role)) {
                    // Inherit from existing operation (non-UNIT_ROLE).
                    // Always set the manager role for the operation context (determines who manages it),
                    // regardless of whether the current user has that role.
                    // The initiator_role_context on the transaction will be set correctly in the service
                    // based on whether the user actually has the role.
                    $actingManagerRole = $op->manager_role;
                    $managerUserId = $op->manager_user_id;
                } elseif ($op->manager_user_id !== null) {
                    // UNIT_ROLE (Personal): manager_role is NULL, inherit manager_user_id
                    $actingManagerRole = null;
                    $managerUserId = $op->manager_user_id;
                }
            }
        } elseif ($eventId !== null && $eventId > 0) {
            $ev = $eventService->getEventById($eventId);
            if ($ev) {
                $evManagerRole = null;
                if (!empty($ev['category_roles'])) {
                    $decoded = json_decode($ev['category_roles'], true);
                    if (is_array($decoded) && !empty($decoded)) {
                        $evManagerRole = strtolower(trim($decoded[0]));
                    }
                }

                if (empty($evManagerRole)) {
                    // Empty category → org event, manager is BANKER with no specific user
                    $actingManagerRole = SystemRole::BANKER->value;
                    $managerUserId = null;
                } elseif ($evManagerRole === SystemRole::UNIT_ROLE->value) {
                    // UNIT_ROLE → Personal, manager_role stays null in DB
                    $actingManagerRole = null;
                    $managerUserId = (int)$ev['creator_id'];
                } else {
                    // Other roles → manager_role is always set from the event category,
                    // but the user must have the required role to act as that role's initiator.
                    // If the user lacks the role, they can still create the transaction (as a participant)
                    // but their initiator_role_context will be null (personal context).
                    $roleEnum = SystemRole::tryFrom($evManagerRole);
                    if ($roleEnum) {
                        // Always set the manager role for the operation (determines who manages it)
                        $actingManagerRole = $evManagerRole;
                        $managerUserId = (int)$ev['creator_id'];
                    }
                }
            }
        } else {
            // Generic operation with no specific event bound (sell_group) → BANKER
            $actingManagerRole = SystemRole::BANKER->value;
            $managerUserId = null;
        }

        try {
            $createdOpId = $this->operationService->createEventMovement(
                (int)$user->getId(),
                $transactionType,
                $amount,
                $notes,
                $actingManagerRole,
                $operationId,
                $managerUserId
            );

            if ($operationId === null && $eventId !== null && $eventId > 0) {
                $eventService->assignOperationToEvent($eventId, $createdOpId);
            }

            $this->addFlash('success', trans('bank.messages.event_movement_success'));
        } catch (\Throwable $e) {
            $this->addFlash('error', trans('bank.errors.event_movement_failed') . ' ' . $e->getMessage());
        }

        return $this->redirect('/bank/events');
    }

    public function manageTransaction()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        $user = $this->authService->getCurrentUser();

        // Only Bankers can approve standard pending transactions, depending on context.
        // Or users can delete their own pending
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? '';
            $transactionId = (int)($_POST['transaction_id'] ?? 0);
                $redirectAfterAction = $_SERVER['HTTP_REFERER'] ?? '/bank';

            if ($transactionId <= 0) {
                $this->addFlash('error', trans('bank.errors.invalid_transaction'));
                return $this->redirect('/bank');
            }

            $transaction = $this->transactionService->getTransactionById($transactionId);
            if (!$transaction) {
                $this->addFlash('error', trans('bank.errors.transaction_not_found'));
                return $this->redirect('/bank');
            }

            if ($action === 'delete') {
                $isBanker = user_can(SystemRole::BANKER);
                $isPending = $transaction->status === TransactionStatus::PENDING->value;
                $isCreator = (int)($transaction->initiator_user_id ?? 0) === (int)$user->getId();

                if ($isBanker || ($isCreator && $isPending)) {
                    try {
                        $this->operationService->deleteTransactionAndOperation($transactionId);
                        $this->addFlash('success', $isBanker ? trans('bank.messages.transaction_deleted') : trans('bank.messages.transaction_cancelled'));
                    } catch (\Exception $e) {
                        $this->addFlash('error', trans('bank.errors.generic', ['message' => $e->getMessage()]));
                    }
                } else {
                    $this->addFlash('error', trans('bank.errors.unauthorized_action'));
                }
            } elseif ($action === 'approve') {
                if (user_can(SystemRole::BANKER)) {
                    $targetUserId = (int)($_POST['target_user_id'] ?? $user->getId()); 
                    try {
                        $this->operationService->approveOperationAndTransactions($transactionId, $targetUserId, SystemRole::BANKER);
                        $this->addFlash('success', trans('bank.messages.transaction_approved'));
                    } catch (\Exception $e) {
                        $this->addFlash('error', trans('bank.errors.generic', ['message' => $e->getMessage()]));
                    }
                } else {
                    $this->addFlash('error', trans('bank.errors.missing_banker_permission'));
                }
            }
        }

            return $this->redirect($redirectAfterAction);
    }

    public function transferFunds()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        
        if (!$this->isPost()) {
            return $this->redirect('/bank');
        }

        $userModel = $this->authService->getCurrentUser();
        $initiatorId = $userModel->id;
        
        $type = $_POST['transfer_type'] ?? '';
        $amount = (int)($_POST['amount'] ?? 0);
        if (empty($amount) && !empty($_POST['amount_visible'])) {
            $amount = (int)str_replace('.', '', $_POST['amount_visible']);
        }
        $notes = $_POST['notes'] ?? '';
        $targetUserId = isset($_POST['target_user_id']) ? (int)$_POST['target_user_id'] : null;
        $actionType = $_POST['action_type'] ?? 'transfer';
        $successUrl = trim((string)($_POST['backUrl'] ?? ''));
        if ($successUrl === '') {
            if (user_can(SystemRole::BANKER)) {
                $successUrl = '/bank/banker';
            } elseif (user_can(SystemRole::MERCHANT)) {
                $successUrl = '/bank/merchant';
            } else {
                $successUrl = '/bank';
            }
        }

        $errorUrl = '';
        if (!empty($_SERVER['HTTP_REFERER'])) {
            $errorUrl = (string)parse_url((string)$_SERVER['HTTP_REFERER'], PHP_URL_PATH);
        }
        
        $allowedTransferPages = ['/bank/banker/transfer', '/bank/merchant/transfer'];
        if (!in_array($errorUrl, $allowedTransferPages, true)) {
            if (user_can(SystemRole::MERCHANT) && !user_can(SystemRole::BANKER)) {
                $errorUrl = '/bank/merchant/transfer';
            } elseif (user_can(SystemRole::BANKER)) {
                $errorUrl = '/bank/banker/transfer';
            } else {
                $errorUrl = '/bank';
            }
        }
        
        if ($amount <= 0) {
            $this->addFlash('error', trans('bank.errors.invalid_transfer_amount'));
            return $this->redirect($errorUrl);
        }
        
        if (!$targetUserId) {
            $this->addFlash('error', trans('bank.errors.no_target_user'));
            return $this->redirect($errorUrl);
        }

        try {
            $fromRole = null;
            $toRole = null;

            if ($type === 'banker_to_captain') {
                if (!user_can(SystemRole::BANKER)) {
                    throw new \Exception(trans('bank.errors.missing_banker_permission'));
                }
                $fromRole = SystemRole::BANKER;
                $toRole = SystemRole::CAPTAIN;
            } elseif ($type === 'banker_to_merchant') {
                if (!user_can(SystemRole::BANKER)) {
                    throw new \Exception(trans('bank.errors.missing_banker_permission'));
                }
                $fromRole = SystemRole::BANKER;
                $toRole = SystemRole::MERCHANT;
            } elseif ($type === 'merchant_to_banker') {
                if (!user_can(SystemRole::MERCHANT)) {
                    throw new \Exception(trans('bank.errors.missing_merchant_permission'));
                }
                $fromRole = SystemRole::MERCHANT;
                $toRole = SystemRole::BANKER;
            } else {
                throw new \Exception(trans('bank.errors.invalid_transfer_type'));
            }

            // Calculate Tax
            $taxPercentage = $this->transactionService->getTaxPercentage();
            $taxFattore = ($taxPercentage / 100);
            $taxAmount = (int)round($amount * $taxFattore);

            if ($actionType === 'convert') {
                $incomeAmount = $amount - $taxAmount;
                $expenseAmount = $amount;
            } else {
                $incomeAmount = $amount;
                $expenseAmount = $amount + $taxAmount;
            }

            // Check if fromRole has enough funds
            $currentFunds = $this->transactionService->getUserRoleFunds($initiatorId, $fromRole);
            if ($expenseAmount > $currentFunds) {
                throw new \Exception(trans('bank.errors.insufficient_funds_detail', [
                    'role' => $fromRole->value,
                    'required' => number_format($expenseAmount, 0, ',', '.'),
                    'tax' => number_format($taxAmount, 0, ',', '.'),
                    'available' => number_format($currentFunds, 0, ',', '.'),
                ]));
            }

            $this->operationService->executeTransfer($initiatorId, $fromRole, $toRole, $incomeAmount, $expenseAmount, $targetUserId, $notes);
            $this->addFlash('success', trans('bank.messages.transfer_completed'));
            return $this->redirect($successUrl);
            
        } catch (\Exception $e) {
            $this->addFlash('error', trans('bank.errors.transfer_failed', ['message' => $e->getMessage()]));
            return $this->redirect($errorUrl);
        }
    }

    /**
     * GET /bank/calculate-event-payment?operation_id=X
     * HTMX partial — calculates and previews event payment distribution.
     */
    public function calculateEventPayment()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }

        $operationId = (int)($_GET['operation_id'] ?? 0);
        if ($operationId <= 0) {
            $this->addFlash('error', trans('bank.errors.invalid_operation'));
            return $this->redirect('/bank');
        }

        // Permission: BANKER/ADMIN fast-path, otherwise the current operation manager
        if (!user_can(SystemRole::BANKER) && !user_can(SystemRole::ADMIN)) {
            $viewer = $this->authService->getCurrentUser();
            $operation = $this->operationService->getOperationById($operationId);
            $isManager = $operation !== null
                && (int)($operation->manager_user_id ?? 0) === (int)$viewer->getId();
            if (!$isManager) {
                $this->addFlash('error', trans('bank.errors.unauthorized'));
                return $this->redirect('/bank');
            }
        }

        $paymentService = new PaymentService();

        // Check if a payment operation already exists for this EVENT operation
        $existingPaymentId = $paymentService->getExistingPaymentOperationId($operationId);
        if ($existingPaymentId !== null) {
            $this->addFlash('info', trans('operations.payment_already_exists'));
            // Preserve role context from referer
            $refererPath = (string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
            $operationPath = '/bank/operation';
            if (preg_match('#^/bank/(admin|banker|captain|merchant)/operation#', $refererPath, $roleMatch)) {
                $operationPath = '/bank/' . $roleMatch[1] . '/operation';
            }
            return $this->redirect($operationPath . '?id=' . $existingPaymentId);
        }

        $calculation = $paymentService->calculateEventPayment($operationId);

        if (isset($calculation['error'])) {
            $errorKey = match ($calculation['error']) {
                'operation_not_found' => 'bank.errors.invalid_operation',
                'no_events' => 'operations.no_events',
                'zero_amount' => 'bank.errors.invalid_amount',
                'insufficient_participants' => 'operations.single_participant',
                default => 'bank.errors.invalid_operation',
            };
            $this->addFlash('error', trans($errorKey));
            // Preserve role context from referer
            $refererPath = (string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
            $operationPath = '/bank/operation';
            if (preg_match('#^/bank/(admin|banker|captain|merchant)/operation#', $refererPath, $roleMatch)) {
                $operationPath = '/bank/' . $roleMatch[1] . '/operation';
            }
            return $this->redirect($operationPath . '?id=' . $operationId);
        }

        // Derive operation path from referer to preserve role context
        $refererPath = (string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
        $operationPath = '/bank/operation';
        if (preg_match('#^/bank/(admin|banker|captain|merchant)/operation#', $refererPath, $roleMatch)) {
            $operationPath = '/bank/' . $roleMatch[1] . '/operation';
        }

        $this->renderPartial('bank/payment_calculation', [
            'calculation' => $calculation,
            'operationId' => $operationId,
            'operationPath' => $operationPath,
            'hasPendingTransactions' => $paymentService->hasPendingTransactions($operationId),
            'hasPendingAssetLogs' => $paymentService->hasPendingAssetLogs($operationId),
        ]);
    }

    /**
     * POST /bank/create-event-payment
     * Creates an EVENT_PAYMENT operation from the calculation.
     */
    public function createEventPayment()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }

        if (!$this->isPost()) {
            return $this->redirect('/bank');
        }

        $operationId = (int)($_POST['operation_id'] ?? 0);
        if ($operationId <= 0) {
            $this->addFlash('error', trans('bank.errors.invalid_operation'));
            return $this->redirect('/bank');
        }

        // Permission: BANKER/ADMIN fast-path, otherwise the current operation manager
        if (!user_can(SystemRole::BANKER) && !user_can(SystemRole::ADMIN)) {
            $viewer = $this->authService->getCurrentUser();
            $operation = $this->operationService->getOperationById($operationId);
            $isManager = $operation !== null
                && (int)($operation->manager_user_id ?? 0) === (int)$viewer->getId();
            if (!$isManager) {
                $this->addFlash('error', trans('bank.errors.unauthorized'));
                return $this->redirect('/bank');
            }
        }

        // Derive role-aware operation path from form field, falling back to referer
        $operationPath = '/bank/operation';
        $postedPath = trim((string)($_POST['operation_path'] ?? ''));
        if ($postedPath !== '' && preg_match('#^/bank/(admin|banker|captain|merchant)/operation$#', $postedPath)) {
            $operationPath = $postedPath;
        } else {
            $refererPath = (string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
            if (preg_match('#^/bank/(admin|banker|captain|merchant)/operation#', $refererPath, $roleMatch)) {
                $operationPath = '/bank/' . $roleMatch[1] . '/operation';
            }
        }

        // Re-calculate (never trust stored calculations)
        $paymentService = new PaymentService();
        $calculation = $paymentService->calculateEventPayment($operationId);

        if (isset($calculation['error'])) {
            $errorKey = match ($calculation['error']) {
                'operation_not_found' => 'bank.errors.invalid_operation',
                'no_events' => 'operations.no_events',
                'zero_amount' => 'bank.errors.invalid_amount',
                'insufficient_participants' => 'operations.single_participant',
                default => 'bank.errors.invalid_operation',
            };
            $this->addFlash('error', trans($errorKey));
            return $this->redirect($operationPath . '?id=' . $operationId);
        }

        // Defense in depth: block payment creation if there are pending transactions
        if ($paymentService->hasPendingTransactions($operationId)) {
            $this->addFlash('error', trans('operations.payment_pending_transactions'));
            return $this->redirect($operationPath . '?id=' . $operationId);
        }

        $user = $this->authService->getCurrentUser();
        $newOperationId = $paymentService->createEventPaymentOperation((int)$user->getId(), $calculation, $operationId);

        $this->addFlash('success', trans('operations.event_payment_created'));
        // Preserve role context — use the already-derived operationPath
        return $this->redirect($operationPath . '?id=' . $newOperationId);
    }

    /**
     * GET /bank/banker/salary-payment
     * Shows the salary payment form.
     */
    public function salaryPayment()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        if (!user_can(SystemRole::BANKER)) {
            $this->addFlash('error', trans('bank.errors.unauthorized'));
            return $this->redirect('/bank');
        }

        $user = $this->authService->getCurrentUser();
        $bankerBalance = $this->transactionService->getUserRoleFunds($user->getId(), SystemRole::BANKER);

        $paymentService = new PaymentService();
        $salaryRolesString = $paymentService->getSalaryEligibleRolesString();

        $this->render('bank/salary_payment', [
            'bankerBalance' => $bankerBalance,
            'salaryRolesString' => $salaryRolesString,
        ]);
    }

    /**
     * POST /bank/banker/salary-payment/create
     * Creates a SALARY_PAYMENT operation.
     */
    public function createSalaryPayment()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        if (!user_can(SystemRole::BANKER)) {
            $this->addFlash('error', trans('bank.errors.unauthorized'));
            return $this->redirect('/bank');
        }

        if (!$this->isPost()) {
            return $this->redirect('/bank/banker/salary-payment');
        }

        $amount = (float)($_POST['amount'] ?? 0);
        if (empty($amount) && !empty($_POST['amount_visible'])) {
            $amount = (float)str_replace('.', '', (string)$_POST['amount_visible']);
        }

        if ($amount <= 0) {
            $this->addFlash('error', trans('bank.errors.invalid_amount'));
            return $this->redirect('/bank/banker/salary-payment');
        }

        $user = $this->authService->getCurrentUser();
        $bankerBalance = $this->transactionService->getUserRoleFunds($user->getId(), SystemRole::BANKER);

        if ($amount > $bankerBalance) {
            $this->addFlash('error', trans('operations.insufficient_balance'));
            return $this->redirect('/bank/banker/salary-payment');
        }

        $paymentService = new PaymentService();
        $calculation = $paymentService->calculateSalaryPayment($amount, (int)$user->getId());

        if (isset($calculation['error'])) {
            $errorKey = match ($calculation['error']) {
                'zero_amount' => 'bank.errors.invalid_amount',
                'no_eligible_users' => 'operations.no_eligible_users',
                default => 'bank.errors.invalid_amount',
            };
            $this->addFlash('error', trans($errorKey));
            return $this->redirect('/bank/banker/salary-payment');
        }

        $newOperationId = $paymentService->createSalaryPaymentOperation((int)$user->getId(), $amount, $calculation);

        $this->addFlash('success', trans('operations.salary_payment_created'));
        // Preserve role context — salary payment is always created by banker, redirect to banker operation view
        return $this->redirect('/bank/banker/operation?id=' . $newOperationId);
    }

    /**
     * Show operation detail in bank context.
     * Validates role access for role-specific URLs, then forwards to OperationController::show().
     * URL patterns:
     *   /bank/operation?id=X          — personal context (no role validation)
     *   /bank/admin/operation?id=X    — admin context (requires ADMIN role)
     *   /bank/banker/operation?id=X   — banker context (requires BANKER role)
     *   /bank/captain/operation?id=X  — captain context (requires CAPTAIN role)
     *   /bank/merchant/operation?id=X — merchant context (requires MERCHANT role)
     */
    public function operation(?string $roleContext = null)
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        $operationId = (int)($_GET['id'] ?? 0);
        if ($operationId <= 0) {
            $this->addFlash('error', trans('bank.errors.invalid_operation_id'));
            $redirectUrl = $roleContext ? '/bank/' . $roleContext : '/bank';
            return $this->redirect($redirectUrl);
        }
        // Validate role access
        if ($roleContext !== null) {
            $requiredRole = match($roleContext) {
                SystemRole::ADMIN->value => SystemRole::ADMIN,
                SystemRole::BANKER->value => SystemRole::BANKER,
                SystemRole::CAPTAIN->value => SystemRole::CAPTAIN,
                SystemRole::MERCHANT->value => SystemRole::MERCHANT,
                default => null
            };
            if ($requiredRole !== null && !user_can($requiredRole)) {
                $this->addFlash('error', trans('bank.errors.unauthorized'));
                return $this->redirect('/bank');
            }
        }
        // Derive back URL from current path
        $currentPath = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
        $backUrl = str_ends_with($currentPath, '/operation')
            ? substr($currentPath, 0, -strlen('/operation'))
            : ($roleContext ? '/bank/' . $roleContext : '/bank');
        if (empty($backUrl) || $backUrl === '') {
            $backUrl = '/bank';
        }
        $_GET['return_to'] = $backUrl;
        // Forward to OperationController — keeps the browser URL at /bank/.../operation
        $opController = new OperationController();
        $opController->show();
    }
}
