<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Service\AuthService;
use App\Service\LoadoutFpsService;
use App\Service\RoleService;
use App\Enum\SystemRole;

class AdminLoadoutFpsController extends Controller
{
    private LoadoutFpsService $service;
    private AuthService $auth;
    private RoleService $roleService;

    public function __construct()
    {
        $this->service = new LoadoutFpsService();
        $this->auth = new AuthService();
        $this->roleService = new RoleService();
        
        // Ensure user is authenticated and is Admin/Captain
        if (!$this->auth->isAuthenticated()) {
            $this->redirect('/login');
        }

        if (!user_can(SystemRole::ADMIN) && !user_can(SystemRole::CAPTAIN)) {
            $this->addFlash('danger', trans('messages.access_denied'));
            $this->redirect('/loadouts');
        }
    }

    /**
     * Helper to get FPS items grouped by category
     */
    private function getFpsItems(): array
    {
        return $this->service->getFpsItems();
    }

    /**
     * Helper to get allowed unit roles for the current user to assign
     */
    private function getAllowedUnitRoles(): array
    {
        $allUnitRoles = $this->roleService->getRolesBySystemRole(SystemRole::UNIT_ROLE);
        
        if (user_can(SystemRole::ADMIN)) {
            return $allUnitRoles;
        }
        
        // For Captains, return only their own unit roles
        $userRoles = $this->auth->getCurrentUser()->getRolesArray();
        $userRoleIds = array_column($userRoles, 'id');
        if (empty($userRoleIds) && !empty($userRoles) && !is_array($userRoles[0])) {
            $userRoleIds = $userRoles; // simple array of IDs fallback
        }

        return array_filter($allUnitRoles, function($role) use ($userRoleIds) {
            return in_array($role['role_id'], $userRoleIds);
        });
    }

    /**
     * Show form to create a new loadout (Modal/HTMX)
     */
    public function create()
    {
        $unitRoles = $this->getAllowedUnitRoles();
        $fpsItems = $this->getFpsItems();
        
        $this->renderPartial('admin/loadouts_fps_form', [
            'loadout' => new \App\Model\LoadoutFps(),
            'unitRoles' => $unitRoles,
            'fpsItems' => $fpsItems,
            'isEdit' => false
        ]);
    }

    /**
     * Show form to edit an existing loadout (Modal/HTMX)
     */
    public function edit(int $id)
    {
        $loadout = $this->service->getLoadoutById($id);
        if (!$loadout) {
            http_response_code(404);
            return;
        }

        // Security check for captain
        if (!user_can(SystemRole::ADMIN)) {
            $user = $this->auth->getCurrentUser();
            
            if ((int)($loadout->creatorId ?? 0) !== $user->id) {
                $this->addFlash('danger', trans('loadouts.errors.edit_own_only'));
                $this->redirect('/loadouts');
                return;
            }
            
            $userRoles = $user->getRolesArray();
            $userRoleIds = array_column($userRoles, 'id');
            if (empty($userRoleIds) && !empty($userRoles) && !is_array($userRoles[0])) {
                $userRoleIds = $userRoles;
            }
            $intersect = array_intersect($userRoleIds ?? [], $loadout->roles ?? []);
            if (empty($intersect) && !empty($loadout->roles)) {
                $this->addFlash('danger', trans('loadouts.errors.access_denied'));
                $this->redirect('/loadouts');
                return;
            }
        }

        $unitRoles = $this->getAllowedUnitRoles();
        $fpsItems = $this->getFpsItems();
        
        $this->renderPartial('admin/loadouts_fps_form', [
            'loadout' => $loadout,
            'unitRoles' => $unitRoles,
            'fpsItems' => $fpsItems,
            'isEdit' => true
        ]);
    }

    /**
     * Save loadout (Create/Update)
     */
    public function save()
    {
        if (!$this->isPost()) {
            http_response_code(405);
            return;
        }

        $weapon_ids = array_filter(array_map('intval', $_POST['weapon_ids'] ?? []), function($val) {
            return $val > 0;
        });

        $data = [
            'id' => $_POST['id'] ?? null,
            'set_name' => trim($_POST['set_name'] ?? ''),
            'undersuit_id' => !empty($_POST['undersuit_id']) ? (int)$_POST['undersuit_id'] : null,
            'helmet_id' => !empty($_POST['helmet_id']) ? (int)$_POST['helmet_id'] : null,
            'torso_id' => !empty($_POST['torso_id']) ? (int)$_POST['torso_id'] : null,
            'arms_id' => !empty($_POST['arms_id']) ? (int)$_POST['arms_id'] : null,
            'legs_id' => !empty($_POST['legs_id']) ? (int)$_POST['legs_id'] : null,
            'backpack_id' => !empty($_POST['backpack_id']) ? (int)$_POST['backpack_id'] : null,
            'weapon_ids' => array_values($weapon_ids),
            'creator_id' => $this->auth->getCurrentUser()->id
        ];

        // role mappings
        $roles = $_POST['roles'] ?? [];

        // Check if captain trying to save roles they do not own
        if (!user_can(SystemRole::ADMIN)) {
            $allowedRoles = array_column($this->getAllowedUnitRoles(), 'role_id');
            // Remove any roles from $_POST that are not in allowedRoles
            $roles = array_intersect($roles, $allowedRoles);

            // Fetch existing loadout to keep roles the captain is not allowed to modify
            if (!empty($data['id'])) {
                $existing = $this->service->getLoadoutById((int)$data['id']);
                if ($existing) {
                    $unmodifiableRoles = array_diff($existing->roles ?? [], $allowedRoles);
                    $roles = array_unique(array_merge($roles, $unmodifiableRoles));
                }
            }
        }

        if (empty($data['set_name'])) {
            $this->addFlash('danger', trans('loadouts.errors.name_required'));
            $this->redirect('/loadouts');
        }

        try {
            $this->service->saveLoadout($data, $roles);
            $this->addFlash('success', trans('loadouts.messages.saved'));
        } catch (\Exception $e) {
            $this->addFlash('danger', trans('loadouts.errors.save_failed', ['message' => $e->getMessage()]));
        }

        $this->redirect('/loadouts');
    }

    /**
     * Delete loadout
     */
    public function delete(int $id)
    {
        if (!$this->isPost()) {
            http_response_code(405);
            return;
        }

        // Security check for captain
        if (!user_can(SystemRole::ADMIN)) {
            $user = $this->auth->getCurrentUser();
            $loadout = $this->service->getLoadoutById($id);
            
            if (!$loadout || (int)($loadout->creatorId ?? 0) !== $user->id) {
                $this->addFlash('danger', trans('loadouts.errors.delete_own_only'));
                $this->redirect('/loadouts');
                return;
            }
        }

        try {
            $this->service->deleteLoadout($id);
            $this->addFlash('success', trans('loadouts.messages.deleted'));
        } catch (\Exception $e) {
            $this->addFlash('danger', trans('loadouts.errors.delete_failed', ['message' => $e->getMessage()]));
        }
        
        $this->redirect('/loadouts');
    }
}
