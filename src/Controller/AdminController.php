<?php

namespace App\Controller;

use App\Core\Controller;
use App\Core\Database;
use App\Enum\SystemRole;
use App\Service\RoleService;
use App\Service\SystemSettingService;
use PDO;

class AdminController extends Controller
{
    private RoleService $roleService;
    private SystemSettingService $settingService;

    public function __construct()
    {
        // Enforce Admin Access
        if (!user_can(SystemRole::ADMIN)) {
            // Note: If no admin is configured yet, this locks everyone out.
            // Bootstrap logic (like Owner Bypass) is handled in RoleService::hasSystemRole
            $this->redirect('/'); 
        }
        $this->roleService = new RoleService();
        $this->settingService = new SystemSettingService();
    }

    public function index()
    {
        $this->render('admin/index', ['pageTitle' => trans('admin_dashboard.title')]);
    }

    public function logs()
    {
        // $this->requireRole(SystemRole::ADMIN); // Already enforced in __construct
        
        $page = (int)($_GET['page'] ?? 1);
        $limit = 50;
        $offset = ($page - 1) * $limit;
        
        $level = $_GET['level'] ?? null;
        $category = $_GET['category'] ?? null;
        
        $logger = new \App\Service\LoggerService();
        $logs = $logger->getLogs($limit, $offset, $level, $category);
        $totalLogs = $logger->getTotalLogs($level, $category);
        $totalPages = ceil($totalLogs / $limit);
        
        $this->render('admin/logs', [
            'logs' => $logs,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'currentLevel' => $level,
            'currentCategory' => $category,
            'pageTitle' => trans('admin_dashboard.logs_title')
        ]);
    }

    /**
     * Clear all push subscriptions (useful after domain migration or VAPID
     * key rotation — stale subscriptions bound to a previous origin/key would
     * otherwise keep delivering pushes to the wrong service worker).
     *
     * POST /admin/notifications/clear-subscriptions
     *
     * Uses DELETE FROM (not TRUNCATE) because the per-org container DB user
     * has only DML privileges (least-privilege model) — TRUNCATE requires
     * ownership/elevated privileges that the app user does not have.
     */
    public function clearPushSubscriptions()
    {
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->query("SELECT COUNT(*) FROM push_subscriptions");
        $count = (int)$stmt->fetchColumn();

        $del = $pdo->exec("DELETE FROM push_subscriptions");
        // Reset the sequence so new subscriptions start from 1
        $pdo->exec("SELECT setval('push_subscriptions_id_seq', 1, false)");

        $this->addFlash('success', trans('admin.notifications.push_cleared', ['count' => $count]));
        $this->redirect('/profile/notifications');
    }

    public function siteTheme() 
    {
        $settings = $this->settingService->getAllBranding();
        $orgTag = $this->settingService->get('org_tag', '');
        $this->render('admin/site_theme', [
            'settings' => $settings,
            'org_tag' => $orgTag,
            'pageTitle' => trans('theme.title')
        ]);
    }

    public function bankSettings()
    {
        $creditValue = $this->settingService->get('bank_credit_value', '1000');
        $taxPercentage = $this->settingService->get('bank_tax_percentage', '0');
        // $transferTaxPercentage = $this->settingService->get('bank_transfer_tax_percentage', '0.5');
        $transferTaxPercentage = $this->settingService->getTaxPercentage();
        $calculationMode = $this->settingService->get('bank_calculation_mode', '0');
        $eventAssetCreditValue = $this->settingService->get('event_asset_credit_value', '0');

        $salaryRolesString = $this->settingService->get('salary_eligible_roles', 'unit_role');
        $salaryRoles = array_filter(array_map('trim', explode(',', $salaryRolesString)));

        // Build the list of selectable roles for salary eligibility.
        // System roles (e.g. captain, banker, unit_role) are grouped into a single
        // checkbox per system_role value. Non-system Discord roles (system_role = '' or NULL)
        // are listed individually with their discord_role_id as the checkbox value.
        $allRoleConfigs = $this->roleService->getAllRoleConfigurations();
        $availableRoles = [];
        $seenSystemRoles = [];
        foreach ($allRoleConfigs as $role) {
            $systemRole = $role['system_role'] ?? '';
            if ($systemRole !== '') {
                // System role — group by system_role value (one checkbox per unique value)
                if (isset($seenSystemRoles[$systemRole])) {
                    continue;
                }
                $seenSystemRoles[$systemRole] = true;
                $enumCase = \App\Enum\SystemRole::tryFrom($systemRole);
                $availableRoles[] = [
                    'value' => $systemRole,
                    'label' => $enumCase !== null ? $enumCase->label() : ucfirst(str_replace('_', ' ', $systemRole)),
                    'is_system_role' => true,
                ];
            } else {
                // Non-system Discord role — individual checkbox using discord_role_id
                $availableRoles[] = [
                    'value' => (string)($role['discord_role_id'] ?? ''),
                    'label' => $role['discord_role_name'] ?? 'Unknown Role',
                    'is_system_role' => false,
                ];
            }
        }

        $this->render('admin/bank_settings', [
            'pageTitle' => trans('admin_settings.bank_title'),
            'credit_value' => $creditValue,
            'tax_percentage' => $taxPercentage,
            'transfer_tax_percentage' => $transferTaxPercentage,
            'calculation_mode' => $calculationMode,
            'salaryRoles' => $salaryRoles,
            'availableRoles' => $availableRoles,
            'eventAssetCreditValue' => $eventAssetCreditValue,
        ]);

    }

    public function updateBankSettings()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $logger = new \App\Service\LoggerService();

            $creditValue = trim($_POST['credit_value'] ?? '');
            if (empty($creditValue) && !empty($_POST['credit_value_visible'])) {
                $creditValue = trim(str_replace('.', '', $_POST['credit_value_visible']));
            }
            
            $taxPercentage = trim($_POST['tax_percentage'] ?? '0');
            $transferTaxPercentage = trim($_POST['transfer_tax_percentage'] ?? '0.5');
            $calculationMode = trim($_POST['calculation_mode'] ?? '0');
            $eventAssetCreditValue = trim($_POST['event_asset_credit_value'] ?? '0');

            if (!is_numeric($creditValue) || $creditValue <= 0) {
                $this->addFlash('danger', trans('admin_settings.invalid_credit_value'));
            } elseif (!is_numeric($taxPercentage) || $taxPercentage < 0 || $taxPercentage > 100) {
                $this->addFlash('danger', trans('admin_settings.invalid_tax_percentage'));
            } elseif (!is_numeric($transferTaxPercentage) || $transferTaxPercentage < 0 || $transferTaxPercentage > 100) {
                $this->addFlash('danger', trans('admin_settings.invalid_transfer_tax_percentage'));
            } elseif (!is_numeric($eventAssetCreditValue) || (float)$eventAssetCreditValue < 0) {
                $this->addFlash('danger', trans('admin_settings.invalid_event_asset_credit_value'));
            } else {
                $this->settingService->set('bank_credit_value', (string)$creditValue);
                $this->settingService->set('bank_tax_percentage', (string)$taxPercentage);
                $this->settingService->set('bank_transfer_tax_percentage', (string)$transferTaxPercentage);
                $this->settingService->set('bank_calculation_mode', $calculationMode ? '1' : '0');
                $this->settingService->set('event_asset_credit_value', (string)$eventAssetCreditValue);

                $salaryRoles = $_POST['salary_roles'] ?? [];
                $this->settingService->set('salary_eligible_roles', implode(',', $salaryRoles));

                $logger->info('ADMIN', 'Updated Bank Settings', ['credit_value' => $creditValue, 'tax_percentage' => $taxPercentage, 'transfer_tax_percentage' => $transferTaxPercentage, 'calculation_mode' => $calculationMode, 'salary_eligible_roles' => implode(',', $salaryRoles)]);
                $this->addFlash('success', trans('admin_settings.bank_settings_updated'));
            }

            $this->redirect('/admin/bank');
        }
    }

    public function saveSiteTheme()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
             $logger = new \App\Service\LoggerService();
             $keys = ['site_base_color', 'site_text_color', 'org_tag'];
             $changes = [];
             foreach ($keys as $key) {
                 if (isset($_POST[$key])) {
                     $value = trim($_POST[$key]);
                     $this->settingService->set($key, $value);
                     $changes[$key] = $value;
                 }
             }
             $logger->info('ADMIN', 'Updated Site Theme', ['changes' => $changes]);
             $_SESSION['flash'] = ['type' => 'success', 'message' => trans('messages.saved_success') ?? 'Settings saved'];
             $this->redirect('/admin/theme');
        }
    }

    /**
     * Refresh the org logo and favicon from the Star Citizen API.
     *
     * In-container equivalent of portal ProvisioningService::applyBranding().
     * Delegates to StarCitizenService::refreshBranding(), which downloads the
     * logo and writes it (plus a generated favicon) directly to public/.
     *
     * POST /admin/theme/refresh-branding  (admin-only, POST-only via $postOnlyRoutes)
     */
    public function refreshBranding()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/admin/theme');
            return;
        }

        $logger = new \App\Service\LoggerService();
        $service = new \App\Service\StarCitizenService();
        $result = $service->refreshBranding();

        $logger->info('ADMIN', 'Refreshed branding from Star Citizen', [
            'success' => $result['success'],
            'org_name' => $result['org_name'],
            'message' => $result['message'],
        ]);

        if ($result['success']) {
            if ($result['org_name'] !== '') {
                $this->addFlash('success', trans('theme.branding_refreshed', ['name' => $result['org_name']]));
            } else {
                $this->addFlash('success', trans('theme.branding_refreshed_no_name'));
            }
        } else {
            $this->addFlash('danger', trans('theme.branding_refresh_failed', ['error' => $result['message']]));
        }

        $this->redirect('/admin/theme');
    }
    public function rolesConfig()
    {
        // HTMX Handling
        if (!$this->isHtmx()) {
            $this->render('admin/roles_config_shell', ['pageTitle' => trans('roles.title')]);
            return;
        }

        // Fetch all roles, ordered by name
        $allRoles = $this->roleService->getAllRoleConfigurations();

        $licenceService = new \App\Service\LicenceService();
        $assignerRoleIds = $licenceService->getAssignerRoleIds();

        $data = [
            'roles' => $allRoles,
            'systemRoles' => SystemRole::cases(),
            'licenceAssignerRoleIds' => $assignerRoleIds,
        ];

        $this->renderPartial('admin/roles_config', $data);
    }

    public function updateRole()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/admin/roles');
        }

        // CSRF Check (Assuming basic implementation exists or skipping for MVP)

        $roleId = $_POST['role_id'] ?? '';
        $sysRoleVal = $_POST['sys_role'] ?? '';

        if (!$roleId) {
            $this->addFlash('error', trans('admin.errors.invalid_role_id'));
            $this->redirect('/admin/roles');
        }

        // Validate SystemRole
        $validRole = '';
        if ($sysRoleVal) {
            $enum = SystemRole::tryFrom($sysRoleVal);
            if ($enum) {
                $validRole = $enum->value;
            }
        }

        try {
            $roleName = $this->roleService->updateSystemRoleConfiguration($roleId, $validRole) ?? 'Unknown';

            // Licence assigner toggle (system_settings 'licence_assign_roles')
            // Pattern: hidden input 0 + checkbox 1 (unchecked checkboxes are not submitted)
            $canAssignLicences = ((int)($_POST['can_assign_licences'] ?? 0)) === 1;
            $licenceService = new \App\Service\LicenceService();
            $licenceService->setAssignerFlag($roleId, $canAssignLicences);

            $logger = new \App\Service\LoggerService();
            $logger->info('ADMIN', "Updated Role Config", [
                'role_id' => $roleId, 
                'discord_role_name' => $roleName,
                'new_system_role' => $validRole,
                'licence_assigner' => $canAssignLicences
            ]);
            $this->addFlash('success', trans('roles.flash_update'));
        } catch (\Exception $e) {
             // For ajax, we might want to return an error snippet
            $logger = new \App\Service\LoggerService();
            $logger->error('ADMIN', "Failed to update Role Config", ['error' => $e->getMessage()]);
            $this->addFlash('error', trans('admin.errors.role_update_failed', ['message' => $e->getMessage()]));
        }

        if ($this->isHtmx()) {
             // Construct the single row data again
             // Ideally fetch fresh from DB, but for speed we can mock the array if we trust the input
             // Let's refetch to be safe and consistent
             $updatedRole = $this->roleService->getRoleConfiguration($roleId);

             if ($updatedRole) {
                 $licenceService = new \App\Service\LicenceService();
                 $this->renderPartial('admin/partials/role_row', [
                     'role' => $updatedRole,
                     'systemRoles' => SystemRole::cases(),
                     'licenceAssignerRoleIds' => $licenceService->getAssignerRoleIds(),
                 ]);
             } else {
                 echo "<div class='alert alert-danger'>" . trans('admin.errors.role_not_found_after_update') . "</div>";
             }
             return; // Stop here, do not redirect
        }

        $this->redirect('/admin/roles');
    }

    public function homepageConfig()
    {
        $orgSlug = $_ENV['ORG_SLUG'] ?? '';
        $apiId = $_ENV['STAR_CITIZEN_API_ID'] ?? '';
        $lastUpdate = $this->settingService->get('home_public_last_updated', trans('admin_homepage.never'));

        $this->render('admin/homepage', [
            'pageTitle' => trans('admin_homepage.title'),
            'org_slug' => $orgSlug,
            'api_id' => $apiId,
            'last_update' => $lastUpdate
        ]);
    }

    public function updateHomepageConfig()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $responseMessage = '';
            $responseType = 'success';

            if (isset($_POST['action']) && $_POST['action'] === 'generate') {
                $orgSlug = $_ENV['ORG_SLUG'] ?? '';
                $apiId = $_ENV['STAR_CITIZEN_API_ID'] ?? '';
                
                if (empty($orgSlug) || empty($apiId)) {
                    $this->addFlash('danger', trans('admin_homepage.missing_config'));
                    return;
                }

                $service = new \App\Service\StarCitizenService();
                $template = $_POST['template'] ?? 'paper';
                if ($service->generateHomepage($template)) {
                    $responseMessage = trans('admin_homepage.success_generated');
                } else {
                    $responseType = 'danger';
                    $responseMessage = trans('admin_homepage.error_generated');
                }
            } else {
                // No other actions supported — homepage config is now env-based
                $responseMessage = trans('admin_homepage.success_saved');
            }

            // Use standard flash message (now supports HTMX via HX-Trigger header)
            $this->addFlash($responseType, $responseMessage);

            if ($this->isHtmx()) {
                // If it was a generation, update the 'Last Updated' text too via OOB.
                if (isset($_POST['action']) && $_POST['action'] === 'generate') {
                     $newDate = $this->settingService->get('home_public_last_updated', 'Just now');
                     echo "<span id='last-update-val' hx-swap-oob='true'>{$newDate}</span>";
                }
                // Stop rendering full layout. The flash message is in the header.
                exit;
            }

            $this->redirect('/admin/homepage');
        }
    }
}
