<?php

namespace App\Controller;

use App\Core\Controller;
use App\Service\AuthService;
use App\Service\CreditService;
use App\Service\NotificationService;
use App\Service\RoleService;
use App\Service\ScMembersSyncService;
use App\Service\UserService;
use App\Enum\SystemRole;

class ProfileController extends Controller
{
    private AuthService $authService;
    private RoleService $roleService;
    private CreditService $creditService;
    private UserService $userService;
    private NotificationService $notificationService;
    private ScMembersSyncService $scMembersSyncService;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->roleService = new RoleService();
        $this->creditService = new CreditService();
        $this->userService = new UserService();
        $this->notificationService = new NotificationService();
        $this->scMembersSyncService = new ScMembersSyncService();
    }

    public function index()
    {
        if (!$this->authService->isAuthenticated()) {
            $this->redirect('/login');
        }

        // --- HTMX HANDLING ---
        // Se la richiesta NON è HTMX, carichiamo solo la shell vuota con lo spinner.
        // La shell conterrà un div che triggera nuovamente questa rotta via hx-get.
        if (!$this->isHtmx()) {
            $viewUserId = 0;
            if (isset($_GET['user_id']) && function_exists('user_can') && user_can(SystemRole::ADMIN)) {
                $viewUserId = (int)$_GET['user_id'];
            }
            $this->render('user/profile_shell', [
                'pageTitle' => trans('general.home') . ' - ' . trans('profile.title'),
                'viewUserId' => $viewUserId,
            ]);
            return;
        }

        // --- HEAVY LOADING ---
        // Se siamo qui, è la richiesta HTMX di background. Eseguiamo il lavoro pesante.

        // Admin can view another user's profile via ?user_id=
        $currentUser = $this->authService->getCurrentUser();
        $targetUserId = $currentUser->id;
        $targetUser = $currentUser;
        $isAdminView = false;

        if (isset($_GET['user_id']) && function_exists('user_can') && user_can(SystemRole::ADMIN)) {
            $requestedId = (int)$_GET['user_id'];
            if ($requestedId > 0) {
                $target = $this->userService->find($requestedId);
                if ($target) {
                    $targetUserId = $requestedId;
                    $targetUser = $target;
                    $isAdminView = true;
                }
            }
        }

        $user = $targetUser;

        // Convert raw roles from DB/Discord to readable labels
        $roleLabels = [];
        foreach ($user->getRolesArray() as $roleData) {
            // Handle both formats:
            // - Object format: {"id": "123", "name": "Admin"}
            // - String format: "123" (plain role ID from Discord OAuth)
            if (is_array($roleData)) {
                $rid = $roleData['id'] ?? '';
                $rname = $roleData['name'] ?? 'Role';
            } elseif (is_string($roleData)) {
                $rid = $roleData;
                $rname = 'Role';
            } elseif (is_object($roleData)) {
                $rid = $roleData->id ?? '';
                $rname = $roleData->name ?? 'Role';
            } else {
                continue;
            }
            
            if (!$rid) continue;

             // Check if this role corresponds to a system role
             $sysRole = $this->roleService->getSystemRole((string)$rid);

             if ($sysRole) {
                if ($sysRole->value !== 'unit_role') {
                    $roleLabels[] = '<span class="badge bg-primary">' . $sysRole->label() . '</span>';
                } else {
                    $roleLabels[] = '<span class="badge bg-success">' . htmlspecialchars($rname) . '</span>';
                }
             } else {
                 // Generic Discord Role or ID
                 $roleLabels[] = '<span class="badge bg-secondary">' . htmlspecialchars($rname) . '</span>';
             }
        }

        $data = [
            'user'        => $user,
            'roleLabels'  => $roleLabels,
            'scMember'    => $this->scMembersSyncService->findByUserId($targetUserId),
            'allHandles'  => $this->scMembersSyncService->getAllHandles(),
            'isAdminView' => $isAdminView,
            'targetUserId'=> $targetUserId,
            'userLicences'=> (new \App\Service\LicenceService())->getLicencesForUser($targetUserId),
        ];

        // Ritorniamo solo la partial vista (il contenuto della card)
        $this->renderPartial('user/profile', $data);
    }

    public function updateTheme()
    {
        if (!$this->authService->isAuthenticated()) {
             http_response_code(403);
             return;
        }

        $user = $this->authService->getCurrentUser();
        $mode = $_POST['theme_mode'] ?? 'auto';

        if ($user->updateTheme($mode)) {
            // Return a success indicator or just 200 OK.
            // HTMX can just swap the button state or do nothing.
            // We return 204 No Content typically, or a checkmark.
            echo '<span class="text-success"><i class="bi bi-check-lg"></i> ' . trans('messages.saved_success') . '</span>';
        } else {
            http_response_code(400);
            echo trans('general.error');
        }
    }

    /**
     * POST /profile/sc-handle — Save the Star Citizen handle for the current user.
     *
     * The handle can be saved even if not found in the org roster (redacted/unregistered).
     * If the handle matches an organization_members row, the user_id is linked.
     */
    public function updateScHandle(): void
    {
        if (!$this->authService->isAuthenticated()) {
            $this->redirect('/login');
        }

        $currentUser = $this->authService->getCurrentUser();

        // Determine target user (admin can save handle for other users)
        $targetUserId = $currentUser->id;
        $isAdminView = false;

        $requestedId = (int)($_POST['user_id'] ?? $_GET['user_id'] ?? 0);
        if ($requestedId > 0 && $requestedId !== $currentUser->id && function_exists('user_can') && user_can(SystemRole::ADMIN)) {
            $target = $this->userService->find($requestedId);
            if ($target) {
                $targetUserId = $requestedId;
                $isAdminView = true;
            }
        }

        $handle = trim($_POST['sc_handle'] ?? '');

        // Allow clearing the handle (empty string → null)
        if ($handle === '') {
            $handle = null;
        } elseif (!preg_match('/^[a-zA-Z0-9_]{1,64}$/', $handle)) {
            $this->addFlash('danger', trans('profile.sc_handle_invalid'));
            $this->redirect($isAdminView ? '/profile?user_id=' . $targetUserId : '/profile');
        }

        if ($this->userService->updateScHandle($targetUserId, $handle)) {
            // Re-link to organization_members if a match exists
            $this->scMembersSyncService->relinkUser($targetUserId);
            $this->addFlash('success', trans('profile.sc_handle_saved'));
        } else {
            $this->addFlash('danger', trans('general.error'));
        }

        $this->redirect($isAdminView ? '/profile?user_id=' . $targetUserId : '/profile');
    }

    /**
     * POST /profile/sc-handle/refresh — Re-check the current user's handle against the org roster.
     *
     * Fetches the full roster from the SC API, upserts the matching member,
     * and re-links the user. Admins can refresh another user's handle via ?user_id=.
     */
    public function refreshScHandle(): void
    {
        if (!$this->authService->isAuthenticated()) {
            $this->redirect('/login');
        }

        $currentUser = $this->authService->getCurrentUser();

        // Determine target user (admin can refresh other users)
        $targetUserId = $currentUser->id;
        $targetUser = $currentUser;
        $isAdminView = false;

        if (isset($_GET['user_id']) && user_can(SystemRole::ADMIN)) {
            $requestedId = (int)$_GET['user_id'];
            if ($requestedId > 0) {
                $target = $this->userService->find($requestedId);
                if ($target) {
                    $targetUserId = $requestedId;
                    $targetUser = $target;
                    $isAdminView = true;
                }
            }
        }

        $member = $this->scMembersSyncService->refreshUserHandle($targetUserId);

        if ($member) {
            $this->addFlash('success', trans('profile.sc_handle_refreshed'));
        } else {
            // Handle not found in roster or API failed — still OK, the handle is saved
            $this->addFlash('info', trans('profile.sc_handle_not_found'));
        }

        if ($isAdminView) {
            $this->redirect('/profile?user_id=' . $targetUserId);
        } else {
            $this->redirect('/profile');
        }
    }

    /**
     * Full credits page for the current user (or a specific user if admin passes user_id).
     * Shows balance, pending, and full history table.
     */
    public function credits(): void
    {
        if (!$this->authService->isAuthenticated()) {
            $this->redirect('/login');
        }

        $currentUser = $this->authService->getCurrentUser();

        // Admin can view another user's credits via ?user_id=
        $targetUserId = $currentUser->id;
        $targetUser = $currentUser;
        $isAdminView = false;

        if (isset($_GET['user_id']) && function_exists('user_can') && user_can(SystemRole::ADMIN)) {
            $requestedId = (int)$_GET['user_id'];
            // if ($requestedId > 0 && $requestedId !== $currentUser->id) {
            if ($requestedId > 0) {
                $target = $this->userService->find($requestedId);
                if ($target) {
                    $targetUserId = $requestedId;
                    $targetUser = $target;
                    $isAdminView = true;
                }
            }
        }

        $balance = $this->creditService->getUserBalance($targetUserId);
        $pending = $this->creditService->getPendingBalance($targetUserId);
        $history = $this->creditService->getUserCreditHistory($targetUserId);

        // Credit source breakdown
        $eventBreakdown = $this->creditService->getEventCreditBreakdown($targetUserId);
        $totalEventCredits = $this->creditService->calculateTotalEventCredits($targetUserId);
        $totalLedgerEarned = $this->creditService->getTotalLedgerEarnedCredits($targetUserId);
        $totalSpent = $this->creditService->getTotalSpentCredits($targetUserId);

        $this->render('user/credits', [
            'pageTitle' => trans('credits.title'),
            'targetUser' => $targetUser,
            'balance' => $balance,
            'pending' => $pending,
            'history' => $history,
            'isAdminView' => $isAdminView,
            'eventBreakdown' => $eventBreakdown,
            'totalEventCredits' => $totalEventCredits,
            'totalLedgerEarned' => $totalLedgerEarned,
            'totalSpent' => $totalSpent,
        ]);
    }

    /**
     * HTMX endpoint: renders only the credits widget card (partial HTML).
     * Used by the dashboard for lazy loading.
     */
    public function creditsWidget(): void
    {
        if (!$this->authService->isAuthenticated()) {
            http_response_code(403);
            return;
        }

        // Admin can view another user's credits widget via ?user_id=
        $currentUser = $this->authService->getCurrentUser();
        $targetUserId = $currentUser->id;

        if (isset($_GET['user_id']) && function_exists('user_can') && user_can(SystemRole::ADMIN)) {
            $requestedId = (int)$_GET['user_id'];
            if ($requestedId > 0) {
                $target = $this->userService->find($requestedId);
                if ($target) {
                    $targetUserId = $requestedId;
                }
            }
        }

        $balance = $this->creditService->getUserBalance($targetUserId);
        $pending = $this->creditService->getPendingBalance($targetUserId);

        $this->renderPartial('user/credits_widget', [
            'balance' => $balance,
            'pending' => $pending,
            'viewUserId' => $targetUserId !== $currentUser->id ? $targetUserId : null,
        ]);
    }

    /**
     * Notifications settings page (/profile/notifications).
     *
     * GET  — renders the page: lists the user's push subscriptions with a
     *        delete button per row; admins also see a "clear all" button.
     * POST — handles two actions:
     *        - action=delete_own    : deletes one of the user's subscriptions
     *        - action=clear_all_own : deletes all of the user's subscriptions
     *        Admin "clear all across all users" is handled by
     *        AdminController::clearPushSubscriptions()
     *        (POST /admin/notifications/clear-subscriptions).
     */
    public function notifications(): void
    {
        if (!$this->authService->isAuthenticated()) {
            $this->redirect('/login');
        }

        $user = $this->authService->getCurrentUser();

        if ($this->isPost()) {
            $action = $_POST['action'] ?? '';

            if ($action === 'delete_own') {
                $subId = (int)($_POST['subscription_id'] ?? 0);
                if ($subId > 0) {
                    $this->notificationService->deleteUserSubscription($user->id, $subId);
                    $this->addFlash('success', trans('profile.notifications.sub_deleted'));
                }
            } elseif ($action === 'clear_all_own') {
                $count = $this->notificationService->deleteAllUserSubscriptions($user->id);
                $this->addFlash('success', trans('profile.notifications.subs_cleared', ['count' => $count]));
            }

            $this->redirect('/profile/notifications');
            return;
        }

        $subscriptions = $this->notificationService->getUserSubscriptions($user->id);
        $isAdmin = user_can(SystemRole::ADMIN);
        $totalAll = $isAdmin ? $this->notificationService->countAllSubscriptions() : 0;

        $this->render('user/notifications', [
            'pageTitle'      => trans('profile.notifications.title'),
            'subscriptions'  => $subscriptions,
            'isAdmin'        => $isAdmin,
            'totalAll'       => $totalAll,
        ]);
    }

    /**
     * Admin: adjust credits for a specific user.
     * Handles both the form display (GET) and the submission (POST).
     */
    public function adminAdjustCredits(): void
    {
        if (!$this->authService->isAuthenticated()) {
            $this->redirect('/login');
        }

        $this->requireRole(SystemRole::ADMIN);

        $userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
        $targetUser = $this->userService->find($userId);

        if (!$targetUser) {
            $this->addFlash('danger', trans('credits.adjust_error'));
            $this->redirect('/members');
        }

        if ($this->isPost()) {
            $amount = (float)($_POST['amount'] ?? 0);
            $note = trim($_POST['note'] ?? '');

            if ($amount != 0 && $note !== '') {
                $this->creditService->adjustCredits($targetUser->id, $amount, $note);
                $this->addFlash('success', trans('credits.adjust_success'));
            } else {
                $this->addFlash('danger', trans('credits.adjust_error'));
            }

            $this->redirect('/profile/credits?user_id=' . $targetUser->id);
        }

        // GET: render the adjustment form
        $balance = $this->creditService->getUserBalance($targetUser->id);

        $this->render('user/credits_adjust', [
            'pageTitle' => trans('credits.admin_adjust_title'),
            'targetUser' => $targetUser,
            'balance' => $balance,
        ]);
    }
}
