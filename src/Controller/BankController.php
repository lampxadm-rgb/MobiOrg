<?php

namespace App\Controller;

use App\Core\Controller;
use App\Service\AuthService;
use App\Service\TransactionService;
use App\Enum\TransactionType;
use App\Enum\TransactionStatus;
use App\Enum\SystemRole;

class BankController extends Controller
{
    private AuthService $authService;
    private TransactionService $transactionService;
    private \App\Service\RoleService $roleService;
    private \App\Service\OperationService $operationService;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->transactionService = new TransactionService();
        $this->roleService = new \App\Service\RoleService();
        $this->operationService = new \App\Service\OperationService($this->transactionService);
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
            'pageTitle' => 'All Operations (Admin View)',
            'cardTitle' => 'Global Operation Log',
            'operations' => $operations,
            'showRoles' => true
        ]);
    }

    public function adminAddFunds()
    {
        $this->requireRole(SystemRole::ADMIN, '/bank');
        
        $userService = new \App\Service\UserService();
        $users = $userService->findAll();
        
        $roleService = new \App\Service\RoleService();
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
                $this->addFlash('error', 'Invalid input data.');
                return $this->redirect('/bank/admin/manage-funds');
            }
            
            $currentUser = $this->authService->getCurrentUser();
            $this->operationService->executeAdminAdjustment($currentUser->id ?? $currentUser['id'], $targetUserId, SystemRole::tryFrom($targetRole), $amount, $sign);
            
            $actionWord = $sign === '+' ? 'added' : 'deducted';
            $this->addFlash('success', "Funds {$actionWord} successfully.");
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
        $eventService = new \App\Service\EventService();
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
            'pageTitle' => 'User Operation History',
            'cardTitle' => 'User Operations',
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
            $this->addFlash('error', 'Unauthorized.');
            return $this->redirect('/bank');
        }

        $operations = $this->operationService->getAllRoleContextOperations();
        $pendingOperations = $this->operationService->getPendingOperationsForBanker();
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
            $this->addFlash('error', 'Unauthorized.');
            return $this->redirect('/bank');
        }

        $taxPercentage = $this->transactionService->getTaxPercentage();
        $captains = $this->roleService->getUsersByRole(SystemRole::CAPTAIN);
        $merchants = $this->roleService->getUsersByRole(SystemRole::MERCHANT);

        $this->render('bank/transfer_form', [
            'backUrl' => '/bank/banker',
            'pageTitle' => 'Transfer Funds',
            'cardTheme' => 'info',
            'taxPercentage' => $taxPercentage,
            'transferOptions' => [
                'banker_to_captain' => 'Banker to Captain',
                'banker_to_merchant' => 'Banker to Merchant'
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
            $this->addFlash('error', 'Unauthorized.');
            return $this->redirect('/bank');
        }

        $operations = $this->operationService->getAllRoleContextOperations();

        $this->render('bank/history_view', [
            'pageTitle' => 'Banker History',
            'cardTitle' => 'Banker Role Operations',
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
            $this->addFlash('error', 'Unauthorized.');
            return $this->redirect('/bank');
        }

        $this->render('bank/expense_form', [
            'backUrl' => '/bank/banker',
            'submitUrl' => '/bank/expense',
            'roleContext' => 'banker',
            'roleLabel' => 'Banker',
        ]);
    }

    public function captain()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        if (!user_can(SystemRole::CAPTAIN) && !user_can(SystemRole::BANKER)) {
            $this->addFlash('error', 'Unauthorized.');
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
            $this->addFlash('error', 'Unauthorized.');
            return $this->redirect('/bank');
        }

        $user = $this->authService->getCurrentUser();
        
        $operations = $this->operationService->getRoleHistoryOperations(SystemRole::CAPTAIN->value, $user->id);

        $this->render('bank/history_view', [
            'pageTitle' => 'Captain History',
            'cardTitle' => 'Captain Role Operations',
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
            $this->addFlash('error', 'Unauthorized.');
            return $this->redirect('/bank');
        }

        $this->render('bank/expense_form', [
            'backUrl' => '/bank/captain',
            'submitUrl' => '/bank/expense',
            'roleContext' => 'captain',
            'roleLabel' => 'Captain',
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

        if ($roleContext === 'banker') {
            if (!user_can(SystemRole::BANKER)) {
                $this->addFlash('error', 'Unauthorized.');
                return $this->redirect('/bank');
            }
            $roleEnum = SystemRole::BANKER;
            $formRedirect = '/bank/banker/expense';
            $successRedirect = '/bank/banker';
        } elseif ($roleContext === 'captain') {
            if (!user_can(SystemRole::CAPTAIN) && !user_can(SystemRole::BANKER)) {
                $this->addFlash('error', 'Unauthorized.');
                return $this->redirect('/bank');
            }
            $roleEnum = SystemRole::CAPTAIN;
            $formRedirect = '/bank/captain/expense';
            $successRedirect = '/bank/captain';
        } else {
            $this->addFlash('error', 'Invalid expense context.');
            return $this->redirect('/bank');
        }

        $amount = floatval($_POST['amount'] ?? 0);
        if (empty($amount) && !empty($_POST['amount_visible'])) {
            $amount = floatval(str_replace('.', '', $_POST['amount_visible']));
        }
        $notes = trim($_POST['notes'] ?? '');

        if ($amount <= 0) {
            $this->addFlash('error', 'Invalid amount.');
            return $this->redirect($formRedirect);
        }

        $user = $this->authService->getCurrentUser();
        $currentFunds = $this->transactionService->getUserRoleFunds($user->getId(), $roleEnum);
        if ($amount > $currentFunds) {
            $this->addFlash(
                'error',
                'Insufficient funds for this role. Available: ' . number_format($currentFunds, 0, ',', '.') . ' aUEC.'
            );
            return $this->redirect($formRedirect);
        }

        $this->operationService->createExpense($user->getId(), $roleContext, $amount, $notes);
        $this->addFlash('success', 'Expense log saved successfully.');

        return $this->redirect($successRedirect);
    }


    public function merchant()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        if (!user_can(SystemRole::MERCHANT) && !user_can(SystemRole::BANKER)) {
            $this->addFlash('error', 'Unauthorized.');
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
            $this->addFlash('error', 'Unauthorized.');
            return $this->redirect('/bank');
        }
        
        $taxPercentage = $this->transactionService->getTaxPercentage();
        $bankers = $this->roleService->getUsersByRole(SystemRole::BANKER);

        $this->render('bank/transfer_form', [
            'backUrl' => '/bank/merchant',
            'pageTitle' => 'Transfer Trade Funds',
            'cardTheme' => 'success',
            'taxPercentage' => $taxPercentage,
            'transferOptions' => [
                'merchant_to_banker' => 'Merchant to Banker'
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
            $this->addFlash('error', 'Unauthorized.');
            return $this->redirect('/bank');
        }

        $user = $this->authService->getCurrentUser();

        $operations = $this->operationService->getRoleHistoryOperations(SystemRole::MERCHANT->value, $user->id);

        $this->render('bank/history_view', [
            'pageTitle' => 'Merchant History',
            'cardTitle' => 'Merchant Role Operations',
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
                $this->addFlash('error', 'Invalid amount.');
            } else {
                $isBanker = user_can(SystemRole::BANKER);
                if ($type === TransactionType::DONATION) {
                    $this->operationService->createUserIncome($user->getId(), $type, $amount, $notes, $isBanker);
                    if ($isBanker) {
                        $this->addFlash('success', 'Donation auto-approved successfully.');
                    } else {
                        $this->addFlash('success', 'Donation submitted and waiting for confirmation.');
                    }
                } else if ($type === TransactionType::EVENT_PROFIT) {
                    $this->operationService->createUserIncome($user->getId(), $type, $amount, $notes);
                    $this->addFlash('success', 'Event profit submitted and waiting for confirmation.');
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
        $eventService = new \App\Service\EventService();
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
        $actingManagerRole = null;
        $managerUserId = null;
        
        if ($operationId !== null && $operationId > 0) {
            $op = $this->operationService->getOperationById($operationId);
            if ($op && $op->manager_user_id === $user->getId() && !empty($op->manager_role) && $op->manager_role !== SystemRole::UNIT_ROLE->value) {
                // Determine if user has the actual role they are registered as manager for
                $roleEnum = SystemRole::tryFrom($op->manager_role);
                if ($roleEnum && user_can($roleEnum)) {
                    $actingManagerRole = $op->manager_role;
                }
            }
        } elseif ($eventId !== null && $eventId > 0) {
            $ev = $eventService->getEventById($eventId);
            if ($ev && (int)$ev['creator_id'] === $user->getId()) {
                $evManagerRole = null;
                if (!empty($ev['category_roles'])) {
                    $decoded = json_decode($ev['category_roles'], true);
                    if (is_array($decoded) && !empty($decoded)) {
                        $evManagerRole = strtolower(trim($decoded[0]));
                    }
                }
                if ($evManagerRole && $evManagerRole !== SystemRole::UNIT_ROLE->value) {
                    $roleEnum = SystemRole::tryFrom($evManagerRole);
                    if ($roleEnum && user_can($roleEnum)) {
                        $actingManagerRole = $evManagerRole;
                    }
                }
            }
        } else {
            // Generic operation with no specific event bound. 
            if (user_can(SystemRole::BANKER)) {
                $actingManagerRole = SystemRole::BANKER->value;
            }
        }

        try {
            $createdOpId = $this->operationService->createEventMovement(
                (int)$user->getId(),
                $transactionType,
                $amount,
                $notes,
                $actingManagerRole,
                $operationId
            );

            if ($operationId === null && $eventId !== null && $eventId > 0) {
                $eventService->assignOperationToEvent($eventId, $createdOpId);
            }

            $this->addFlash('success', trans('bank.messages.event_movement_success'));
        } catch (\Throwable $e) {
            $this->addFlash('error', trans('bank.errors.event_movement_failed') . ' ' . $e->getMessage());
        }

        return $this->redirect('/bank');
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
                $this->addFlash('error', 'Invalid transaction.');
                return $this->redirect('/bank');
            }

            $transaction = $this->transactionService->getTransactionById($transactionId);
            if (!$transaction) {
                $this->addFlash('error', 'Transaction not found.');
                return $this->redirect('/bank');
            }

            if ($action === 'delete') {
                $isBanker = user_can(SystemRole::BANKER);
                $isPending = $transaction->status === TransactionStatus::PENDING->value;
                $isCreator = (int)($transaction->initiator_user_id ?? 0) === (int)$user->getId();

                if ($isBanker || ($isCreator && $isPending)) {
                    try {
                        $this->operationService->deleteTransactionAndOperation($transactionId);
                        $this->addFlash('success', $isBanker ? 'Transaction deleted.' : 'Transaction cancelled.');
                            if ($isCreator && $isPending && !$isBanker) {
                                $redirectAfterAction = '/bank';
                            }
                    } catch (\Exception $e) {
                        $this->addFlash('error', 'Error: ' . $e->getMessage());
                    }
                } else {
                    $this->addFlash('error', 'Unauthorized action.');
                }
            } elseif ($action === 'approve') {
                if (user_can(SystemRole::BANKER)) {
                    $targetUserId = (int)($_POST['target_user_id'] ?? $user->getId()); 
                    try {
                        $this->operationService->approveOperationAndTransactions($transactionId, $targetUserId, SystemRole::BANKER);
                        $this->addFlash('success', 'Transaction approved.');
                    } catch (\Exception $e) {
                        $this->addFlash('error', 'Error: ' . $e->getMessage());
                    }
                } else {
                    $this->addFlash('error', 'Missing Banker permission.');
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
            $this->addFlash('error', 'Invalid transfer amount.');
            return $this->redirect($errorUrl);
        }
        
        if (!$targetUserId) {
            $this->addFlash('error', 'You must select a target user.');
            return $this->redirect($errorUrl);
        }

        try {
            $fromRole = null;
            $toRole = null;

            if ($type === 'banker_to_captain') {
                if (!user_can(SystemRole::BANKER)) {
                    throw new \Exception('Missing Banker permission.');
                }
                $fromRole = SystemRole::BANKER;
                $toRole = SystemRole::CAPTAIN;
            } elseif ($type === 'banker_to_merchant') {
                if (!user_can(SystemRole::BANKER)) {
                    throw new \Exception('Missing Banker permission.');
                }
                $fromRole = SystemRole::BANKER;
                $toRole = SystemRole::MERCHANT;
            } elseif ($type === 'merchant_to_banker') {
                if (!user_can(SystemRole::MERCHANT)) {
                    throw new \Exception('Missing Merchant permission.');
                }
                $fromRole = SystemRole::MERCHANT;
                $toRole = SystemRole::BANKER;
            } else {
                throw new \Exception('Invalid transfer type.');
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
                throw new \Exception("Insufficient funds. Your personal {$fromRole->value} account needs " . number_format($expenseAmount, 0, ',', '.') . " aUEC (including " . number_format($taxAmount, 0, ',', '.') . " tax). Available: " . number_format($currentFunds, 0, ',', '.') . " aUEC.");
            }

            $this->operationService->executeTransfer($initiatorId, $fromRole, $toRole, $incomeAmount, $expenseAmount, $targetUserId, $notes);
            $this->addFlash('success', 'Transfer completed successfully.');
            return $this->redirect($successUrl);
            
        } catch (\Exception $e) {
            $this->addFlash('error', 'Transfer failed: ' . $e->getMessage());
            return $this->redirect($errorUrl);
        }
    }
}
