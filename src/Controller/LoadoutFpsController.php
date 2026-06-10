<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Service\AuthService;
use App\Service\LoadoutFpsService;
use App\Service\RoleService;
use App\Enum\SystemRole;
use App\Model\User;

class LoadoutFpsController extends Controller
{
    private LoadoutFpsService $service;
    private AuthService $auth;
    private RoleService $roleService;

    public function __construct()
    {
        $this->service = new LoadoutFpsService();
        $this->auth = new AuthService();
        $this->roleService = new RoleService();
        
        // Ensure user is authenticated
        if (!$this->auth->isAuthenticated()) {
            $this->redirect('/login');
        }
    }

    /**
     * Display the FPS Loadouts list for the current user
     */
    public function index()
    {
        $user = $this->auth->getCurrentUser();
        $discordRoles = $user->getRolesArray();
        $discordRoleIds = array_filter(array_map(function($r) {
            // Handle both object format {"id": "123", "name": "..."} and string format "123"
            if (is_array($r)) {
                return $r['id'] ?? null;
            } elseif (is_string($r)) {
                return $r;
            } elseif (is_object($r)) {
                return $r->id ?? null;
            }
            return null;
        }, $discordRoles));

        $isAdmin = user_can(SystemRole::ADMIN);
        $isCaptain = user_can(SystemRole::CAPTAIN);

        // Find loadouts matching user's specific Discord roles
        $myLoadouts = $this->service->getLoadoutsByRoles($discordRoleIds);
        
        // Find other loadouts NOT assigned to user's roles
        $otherLoadouts = $this->service->getLoadoutsNotForRoles($discordRoleIds);

        // Fetch mappings to display names instead of IDs
        $itemsMap = $this->service->getItemsMap();
        $rolesMap = $this->service->getRolesMap();

        // Render view
        $this->render('user/loadouts_fps', [
            'user' => $user,
            'isAdmin' => $isAdmin,
            'isCaptain' => $isCaptain,
            'myLoadouts' => $myLoadouts,
            'otherLoadouts' => $otherLoadouts,
            'itemsMap' => $itemsMap,
            'rolesMap' => $rolesMap
        ]);
    }
}
