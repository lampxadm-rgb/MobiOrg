<?php

namespace App\Controller;

use App\Core\Controller;
use App\Service\AuthService;
use App\Service\RoleService;
use App\Enum\SystemRole;

class ProfileController extends Controller
{
    private AuthService $authService;
    private RoleService $roleService;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->roleService = new RoleService();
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
}
