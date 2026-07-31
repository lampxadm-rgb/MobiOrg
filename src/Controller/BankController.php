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
use App\Service\NotificationService;
use App\Controller\OperationController;
use App\Core\ReturnPathResolver;

class BankController extends Controller
{
    use ReturnPathResolver;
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
        $emptyPendingOperations = $this->operationService->getEmptyPendingOperations(null);
        $operations = array_merge($operations, $emptyPendingOperations);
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

        $this->renderPartial('bank/_manage_funds_modal', [
            'returnPath'    => $this->deriveReturnPath('/bank'),
            'eligibleUsers' => $this->getEligibleFundsUsers(),
        ]);
    }

    /**
     * Build the list of users holding at least one eligible role account.
     * Shared by adminAddFunds() (GET) and adminAddFundsSubmit() (error re-render).
     */
    private function getEligibleFundsUsers(): array
    {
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
                    'roles' => array_values($matches),
                ];
            }
        }

        return $eligibleUsers;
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
                $this->renderPartial('bank/_manage_funds_modal', [
                    'returnPath'    => $this->resolveReturnPath('/bank'),
                    'eligibleUsers' => $this->getEligibleFundsUsers(),
                    'error'         => trans('bank.errors.invalid_input'),
                    'oldSign'       => $sign,
                    'oldTargetUserId' => $targetUserId,
                    'oldTargetRole' => $targetRole,
                ]);
                return;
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

        $this->renderPartial('bank/_donate_modal', [
            'returnPath' => $this->deriveReturnPath('/bank'),
        ]);
    }

    public function events()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }

        $this->renderPartial('bank/_events_modal', [
            'returnPath'               => $this->deriveReturnPath('/bank'),
            'pendingEventOperations'   => $this->getPendingEventOperationsForCurrentUser(),
            'unassignedEvents'         => $this->getUnassignedEventsForCurrentUser(),
        ]);
    }

    /**
     * Fetch pending EVENT operations for the current user (shared by GET + error re-render).
     */
    private function getPendingEventOperationsForCurrentUser(): array
    {
        $user = $this->authService->getCurrentUser();
        return $this->operationService->getPendingEventOperationsForUser($user->getId());
    }

    /**
     * Fetch unassigned events for the current user (shared by GET + error re-render).
     */
    private function getUnassignedEventsForCurrentUser(): array
    {
        $user = $this->authService->getCurrentUser();
        $eventService = new EventService();
        return $eventService->getUnassignedEventsByCreatorOrParticipants($user->getId());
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
        $this->requireRoleOrFlash(SystemRole::BANKER, '/bank', trans('bank.errors.unauthorized'));

        $operations = $this->operationService->getAllRoleContextOperations(0, false, SystemRole::BANKER);
        $pendingOperations = $this->operationService->getPendingOperationsForBanker(0, false, SystemRole::BANKER);
        $emptyPendingOperations = $this->operationService->getEmptyPendingOperations(SystemRole::BANKER);
        $pendingOperations = array_merge($pendingOperations, $emptyPendingOperations);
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
        $this->requireRoleOrFlash(SystemRole::BANKER, '/bank', trans('bank.errors.unauthorized'));

        $this->renderPartial('bank/_transfer_modal', $this->buildBankerTransferConfig());
    }

    /**
     * Build the transfer modal config for the banker variant (shared by GET + error re-render).
     */
    private function buildBankerTransferConfig(): array
    {
        $taxPercentage = $this->transactionService->getTaxPercentage();
        $captains = $this->roleService->getUsersByRole(SystemRole::CAPTAIN);
        $merchants = $this->roleService->getUsersByRole(SystemRole::MERCHANT);

        return [
            'returnPath'    => $this->deriveReturnPath('/bank'),
            'cardTheme'     => 'info',
            'pageTitle'     => trans('bank.transfer_funds_title'),
            'taxPercentage' => $taxPercentage,
            'transferOptions' => [
                'banker_to_captain'  => trans('bank.transfer.banker_to_captain'),
                'banker_to_merchant' => trans('bank.transfer.banker_to_merchant'),
            ],
            'userLists' => [
                'banker_to_captain'  => $captains,
                'banker_to_merchant' => $merchants,
            ],
            'hasConvertButton' => false,
        ];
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
        $this->requireRoleOrFlash(SystemRole::BANKER, '/bank', trans('bank.errors.unauthorized'));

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
        $this->requireRoleOrFlash(SystemRole::BANKER, '/bank', trans('bank.errors.unauthorized'));

        $this->renderPartial('bank/_expense_modal', [
            'returnPath'  => $this->deriveReturnPath('/bank'),
            'roleContext' => SystemRole::BANKER->value,
            'roleLabel'   => trans('roles.banker'),
        ]);
    }

    public function captain()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        $this->requireAnyRole([SystemRole::CAPTAIN, SystemRole::BANKER], '/bank', trans('bank.errors.unauthorized'));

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
        $this->requireAnyRole([SystemRole::CAPTAIN, SystemRole::BANKER], '/bank', trans('bank.errors.unauthorized'));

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
        $this->requireAnyRole([SystemRole::CAPTAIN, SystemRole::BANKER], '/bank', trans('bank.errors.unauthorized'));

        $this->renderPartial('bank/_expense_modal', [
            'returnPath'  => $this->deriveReturnPath('/bank'),
            'roleContext' => SystemRole::CAPTAIN->value,
            'roleLabel'   => trans('roles.captain'),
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
        $roleLabel = '';
        $successRedirect = '/bank';

        if ($roleContext === SystemRole::BANKER->value) {
            if (!user_can(SystemRole::BANKER)) {
                $this->addFlash('error', trans('bank.errors.unauthorized'));
                return $this->redirect('/bank');
            }
            $roleEnum = SystemRole::BANKER;
            $roleLabel = trans('roles.banker');
            $successRedirect = '/bank/banker';
        } elseif ($roleContext === SystemRole::CAPTAIN->value) {
            if (!user_can(SystemRole::CAPTAIN) && !user_can(SystemRole::BANKER)) {
                $this->addFlash('error', trans('bank.errors.unauthorized'));
                return $this->redirect('/bank');
            }
            $roleEnum = SystemRole::CAPTAIN;
            $roleLabel = trans('roles.captain');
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
            $this->renderPartial('bank/_expense_modal', [
                'returnPath'  => $this->resolveReturnPath('/bank'),
                'roleContext' => $roleContext,
                'roleLabel'   => $roleLabel,
                'error'       => trans('bank.errors.invalid_amount'),
                'oldNotes'    => $notes,
            ]);
            return;
        }

        $user = $this->authService->getCurrentUser();
        $currentFunds = $this->transactionService->getUserRoleFunds($user->getId(), $roleEnum);
        if ($amount > $currentFunds) {
            $this->renderPartial('bank/_expense_modal', [
                'returnPath'  => $this->resolveReturnPath('/bank'),
                'roleContext' => $roleContext,
                'roleLabel'   => $roleLabel,
                'error'       => trans('bank.errors.insufficient_role_funds', ['available' => number_format($currentFunds, 0, ',', '.')]),
                'oldNotes'    => $notes,
            ]);
            return;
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
        $this->requireAnyRole([SystemRole::MERCHANT, SystemRole::BANKER], '/bank', trans('bank.errors.unauthorized'));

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
        $this->requireAnyRole([SystemRole::MERCHANT, SystemRole::BANKER], '/bank', trans('bank.errors.unauthorized'));

        $this->renderPartial('bank/_transfer_modal', $this->buildMerchantTransferConfig());
    }

    /**
     * Build the transfer modal config for the merchant variant (shared by GET + error re-render).
     */
    private function buildMerchantTransferConfig(): array
    {
        $taxPercentage = $this->transactionService->getTaxPercentage();
        $bankers = $this->roleService->getUsersByRole(SystemRole::BANKER);

        return [
            'returnPath'    => $this->deriveReturnPath('/bank'),
            'cardTheme'     => 'success',
            'pageTitle'     => trans('bank.transfer_trade_funds_title'),
            'taxPercentage' => $taxPercentage,
            'transferOptions' => [
                'merchant_to_banker' => trans('bank.transfer.merchant_to_banker'),
            ],
            'userLists' => [
                'merchant_to_banker' => $bankers,
            ],
            'hasConvertButton' => true,
        ];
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
        $this->requireAnyRole([SystemRole::MERCHANT, SystemRole::BANKER], '/bank', trans('bank.errors.unauthorized'));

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
                $this->renderPartial('bank/_donate_modal', [
                    'returnPath' => $this->resolveReturnPath('/bank'),
                    'error'      => trans('bank.errors.invalid_amount'),
                    'oldNotes'   => $notes,
                ]);
                return;
            }

            $isBanker = user_can(SystemRole::BANKER);
            if ($type === TransactionType::DONATION) {
                $operationId = $this->operationService->createUserIncome($user->getId(), $type, $amount, $notes, $isBanker);
                if ($isBanker) {
                    $this->addFlash('success', trans('bank.messages.donation_auto_approved'));
                } else {
                    $this->addFlash('success', trans('bank.messages.donation_pending'));
                    // Notify all BANKER users (with push) that a donation is awaiting confirmation
                    $displayName = $user->display_name ?: $user->username;
                    $message = trans('bank.notifications.donation_received', [
                        'user'   => $displayName,
                        'amount' => number_format((float)$amount),
                    ]);
                    $link = '/bank/banker/operation?id=' . $operationId;
                    try {
                        $notificationService = new NotificationService();
                        $notificationService->notifyRole(SystemRole::BANKER, $message, $link, true);
                    } catch (\Throwable $ne) {
                        error_log('Donation notification failed: ' . $ne->getMessage());
                    }
                }
            } else if ($type === TransactionType::EVENT_PROFIT) {
                $this->operationService->createUserIncome($user->getId(), $type, $amount, $notes);
                $this->addFlash('success', trans('bank.messages.event_profit_pending'));
            }
            // Later handle captain/banker internal transfers
        }

        return $this->redirect($this->resolveReturnPath('/bank'));
    }

    public function createEventMovement()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }

        if (!$this->isPost()) {
            return $this->redirect('/bank');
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
                $this->renderPartial('bank/_events_modal', [
                    'returnPath'             => $this->resolveReturnPath('/bank'),
                    'pendingEventOperations' => $this->getPendingEventOperationsForCurrentUser(),
                    'unassignedEvents'       => $this->getUnassignedEventsForCurrentUser(),
                    'error'                  => trans('bank.errors.invalid_operation'),
                ]);
                return;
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
            $this->renderPartial('bank/_events_modal', [
                'returnPath'             => $this->resolveReturnPath('/bank'),
                'pendingEventOperations' => $this->getPendingEventOperationsForCurrentUser(),
                'unassignedEvents'       => $this->getUnassignedEventsForCurrentUser(),
                'error'                  => trans('bank.errors.invalid_amount'),
            ]);
            return;
        }

        $eventId = !empty($_POST['event_id']) ? (int)$_POST['event_id'] : null;

        // Permission check: verify user can add transactions to this EVENT operation
        $eventService = new EventService();
        if (!$isAdmin && !$isBanker) {
            if ($operationId !== null && $operationId > 0) {
                // Adding to an existing operation — check participation
                if (!$eventService->canUserAddToEventOperation($user->getId(), $operationId)) {
                    $this->renderPartial('bank/_events_modal', [
                        'returnPath'             => $this->resolveReturnPath('/bank'),
                        'pendingEventOperations' => $this->getPendingEventOperationsForCurrentUser(),
                        'unassignedEvents'       => $this->getUnassignedEventsForCurrentUser(),
                        'error'                  => trans('bank.errors.event_not_participant'),
                    ]);
                    return;
                }
            } elseif ($eventId !== null && $eventId > 0) {
                // Creating new operation with a specific event — check participation in that event
                if (!$eventService->isUserEventParticipant($eventId, $user->getId())) {
                    $this->renderPartial('bank/_events_modal', [
                        'returnPath'             => $this->resolveReturnPath('/bank'),
                        'pendingEventOperations' => $this->getPendingEventOperationsForCurrentUser(),
                        'unassignedEvents'       => $this->getUnassignedEventsForCurrentUser(),
                        'error'                  => trans('bank.errors.event_not_participant'),
                    ]);
                    return;
                }
            } else {
                // Creating new operation without a specific event — check sell_group participation
                if (!$eventService->canUserAddToEventOperation($user->getId(), null)) {
                    $this->renderPartial('bank/_events_modal', [
                        'returnPath'             => $this->resolveReturnPath('/bank'),
                        'pendingEventOperations' => $this->getPendingEventOperationsForCurrentUser(),
                        'unassignedEvents'       => $this->getUnassignedEventsForCurrentUser(),
                        'error'                  => trans('bank.errors.event_not_participant'),
                    ]);
                    return;
                }
            }
        }

        // Delegate manager-role resolution to service (Phase 2 follow-up)
        $managerRole = $this->operationService->resolveEventManagerRole($operationId, $eventId);
        $actingManagerRole = $managerRole['actingManagerRole'];
        $managerUserId = $managerRole['managerUserId'];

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
            $this->renderPartial('bank/_events_modal', [
                'returnPath'             => $this->resolveReturnPath('/bank'),
                'pendingEventOperations' => $this->getPendingEventOperationsForCurrentUser(),
                'unassignedEvents'       => $this->getUnassignedEventsForCurrentUser(),
                'error'                  => trans('bank.errors.event_movement_failed') . ' ' . $e->getMessage(),
            ]);
            return;
        }

        return $this->redirect($this->resolveReturnPath('/bank'));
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

        // Determine which transfer variant to re-render on error, based on transfer_type prefix
        $isMerchantVariant = str_starts_with($type, 'merchant_to_');
        $transferConfig = $isMerchantVariant
            ? $this->buildMerchantTransferConfig()
            : $this->buildBankerTransferConfig();
        $transferConfig['returnPath'] = $this->resolveReturnPath('/bank');

        if ($amount <= 0) {
            $transferConfig['error'] = trans('bank.errors.invalid_transfer_amount');
            $transferConfig['oldNotes'] = $notes;
            $transferConfig['oldTransferType'] = $type;
            $transferConfig['oldTargetUserId'] = $targetUserId;
            $this->renderPartial('bank/_transfer_modal', $transferConfig);
            return;
        }

        if (!$targetUserId) {
            $transferConfig['error'] = trans('bank.errors.no_target_user');
            $transferConfig['oldNotes'] = $notes;
            $transferConfig['oldTransferType'] = $type;
            $this->renderPartial('bank/_transfer_modal', $transferConfig);
            return;
        }

        $successUrl = $this->resolveReturnPath('/bank');
        if ($successUrl === '/bank') {
            // Fallback when return_path is the default — prefer role dashboard
            if (user_can(SystemRole::BANKER)) {
                $successUrl = '/bank/banker';
            } elseif (user_can(SystemRole::MERCHANT)) {
                $successUrl = '/bank/merchant';
            }
        }

        try {
            $this->operationService->resolveAndExecuteTransfer(
                $initiatorId,
                $type,
                $amount,
                $actionType,
                $targetUserId,
                $notes
            );
            $this->addFlash('success', trans('bank.messages.transfer_completed'));
            return $this->redirect($successUrl);

        } catch (\Exception $e) {
            $transferConfig['error'] = trans('bank.errors.transfer_failed', ['message' => $e->getMessage()]);
            $transferConfig['oldNotes'] = $notes;
            $transferConfig['oldTransferType'] = $type;
            $transferConfig['oldTargetUserId'] = $targetUserId;
            $this->renderPartial('bank/_transfer_modal', $transferConfig);
            return;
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
        $this->requireRoleOrFlash(SystemRole::BANKER, '/bank', trans('bank.errors.unauthorized'));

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
     * GET /bank/banker/salary-payment/preview  (HTMX partial)
     * Calculates the salary distribution and renders a preview partial.
     * Supports an "exclude" query parameter (comma-separated user IDs) so the banker
     * can remove users from the list and recalculate the distribution.
     */
    public function calculateSalaryPaymentPreview()
    {
        if (!$this->authService->isAuthenticated()) {
            return $this->redirect('/');
        }
        $this->requireRoleOrFlash(SystemRole::BANKER, '/bank', trans('bank.errors.unauthorized'));

        $amount = (float)($_GET['amount'] ?? 0);
        if ($amount <= 0) {
            // No valid amount yet — render an empty hint partial
            $this->renderPartial('bank/salary_payment_preview', [
                'calculation' => null,
                'excludeIds' => [],
                'excludeString' => '',
            ]);
            return;
        }

        $user = $this->authService->getCurrentUser();
        $bankerBalance = $this->transactionService->getUserRoleFunds($user->getId(), SystemRole::BANKER);

        // Parse excluded user IDs from query string (comma-separated)
        $excludeRaw = (string)($_GET['exclude'] ?? '');
        $excludeIds = [];
        if ($excludeRaw !== '') {
            foreach (explode(',', $excludeRaw) as $exId) {
                $exId = (int)trim($exId);
                if ($exId > 0) {
                    $excludeIds[$exId] = $exId;
                }
            }
        }

        $paymentService = new PaymentService();
        $calculation = $paymentService->calculateSalaryPayment($amount, (int)$user->getId(), array_values($excludeIds));

        if (isset($calculation['error'])) {
            // Render the partial with the error so it shows inside the preview area
            $this->renderPartial('bank/salary_payment_preview', [
                'calculation' => $calculation, // contains ['error' => ...]
                'excludeIds' => array_values($excludeIds),
                'excludeString' => implode(',', array_keys($excludeIds)),
            ]);
            return;
        }

        // Check if the amount exceeds the banker balance
        $insufficientBalance = ($calculation['total_amount'] > $bankerBalance);

        $this->renderPartial('bank/salary_payment_preview', [
            'calculation' => $calculation,
            'excludeIds' => array_values($excludeIds),
            'excludeString' => implode(',', array_keys($excludeIds)),
            'bankerBalance' => $bankerBalance,
            'insufficientBalance' => $insufficientBalance,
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
        $this->requireRoleOrFlash(SystemRole::BANKER, '/bank', trans('bank.errors.unauthorized'));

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

        // Parse excluded user IDs (users removed by the banker during preview)
        $excludeRaw = (string)($_POST['exclude'] ?? '');
        $excludedUserIds = [];
        if ($excludeRaw !== '') {
            foreach (explode(',', $excludeRaw) as $exId) {
                $exId = (int)trim($exId);
                if ($exId > 0) {
                    $excludedUserIds[$exId] = $exId;
                }
            }
        }

        $calculation = $paymentService->calculateSalaryPayment($amount, (int)$user->getId(), array_values($excludedUserIds));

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
