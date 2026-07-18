<?php

namespace App\Controller;

use App\Core\Controller;
use App\Service\AuthService;
use App\Service\CreditService;
use App\Service\RoleService;
use App\Service\UserService;
use App\Enum\SystemRole;

class ProfileController extends Controller
{
    private AuthService $authService;
    private RoleService $roleService;
    private CreditService $creditService;
    private UserService $userService;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->roleService = new RoleService();
        $this->creditService = new CreditService();
        $this->userService = new UserService();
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
            $this->render('user/profile_shell', ['pageTitle' => trans('general.home') . ' - ' . trans('profile.title')]);
            return;
        }

        // --- HEAVY LOADING ---
        // Se siamo qui, è la richiesta HTMX di background. Eseguiamo il lavoro pesante.

        $user = $this->authService->getCurrentUser();
        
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
            'user' => $user,
            'roleLabels' => $roleLabels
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

        $user = $this->authService->getCurrentUser();
        $balance = $this->creditService->getUserBalance($user->id);
        $pending = $this->creditService->getPendingBalance($user->id);

        $this->renderPartial('user/credits_widget', [
            'balance' => $balance,
            'pending' => $pending,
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
