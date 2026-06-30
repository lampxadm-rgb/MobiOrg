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

    public function siteTheme() 
    {
        $settings = $this->settingService->getAllBranding();
        $this->render('admin/site_theme', ['settings' => $settings, 'pageTitle' => trans('theme.title')]);
    }

    public function settings()
    {
        $timezone = $this->settingService->get('timezone', 'Europe/Rome');
        $orgSid = $this->settingService->get('org_sid', '');
        $orgTag = $this->settingService->get('org_tag', '');
        $apiId = $this->settingService->get('star_citizen_api_id', '');
        $handle = $this->settingService->get('star_citizen_handle', '');

        $this->render('admin/settings', [
            'pageTitle' => trans('admin_settings.title'),
            'timezone' => $timezone,
            'org_sid' => $orgSid,
            'org_tag' => $orgTag,
            'api_id' => $apiId,
            'handle' => $handle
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

    public function updateSettings()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $logger = new \App\Service\LoggerService();
            $settingType = $_POST['setting_type'] ?? '';

            if ($settingType === 'timezone') {
                $tz = $_POST['timezone'] ?? 'Europe/Rome';
                if (in_array($tz, \DateTimeZone::listIdentifiers())) {
                    $this->settingService->set('timezone', $tz);
                    $logger->info('ADMIN', 'Updated System Timezone', ['timezone' => $tz]);
                    $this->addFlash('success', trans('admin_settings.timezone_updated'));
                } else {
                    $this->addFlash('danger', trans('admin_settings.invalid_timezone'));
                }
            } 
            elseif ($settingType === 'api') {
                $apiId = trim($_POST['api_id'] ?? '');
                $handle = trim($_POST['handle'] ?? '');
                
                $this->settingService->set('star_citizen_handle', $handle);
                $this->settingService->set('star_citizen_api_id', $apiId);
                $orgSid = '';

                if (!empty($handle) && !empty($apiId)) {
                    $client = new \GuzzleHttp\Client(['base_uri' => 'https://api.starcitizen-api.com/', 'timeout' => 15.0]);
                    try {
                        $response = $client->get("{$apiId}/v1/auto/user/{$handle}");
                        $body = (string) $response->getBody();
                        $decoded = json_decode($body, true);

                        if (isset($decoded['success']) && $decoded['success'] == 1 && !empty($decoded['data']['organization']['sid'])) {
                            $orgData = $decoded['data']['organization'];
                            $orgSid = $orgData['sid'];
                            
                            // Image Download Logic
                            $orgImage = $orgData['image'] ?? '';
                            if (!empty($orgImage)) {
                                $imgUrl = $orgImage;
                                if (strpos($imgUrl, '/') === 0) {
                                    $imgUrl = 'https://robertsspaceindustries.com' . $imgUrl;
                                }

                                try {
                                    // Use a new client without base_uri for the image
                                    $imgClient = new \GuzzleHttp\Client(['timeout' => 15.0]);
                                    $imgResponse = $imgClient->get($imgUrl);
                                    
                                    if ($imgResponse->getStatusCode() === 200) {
                                        $ext = pathinfo(parse_url($imgUrl, PHP_URL_PATH), PATHINFO_EXTENSION);
                                        $ext = strtolower($ext) ?: 'jpg';
                                        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'])) {
                                            $ext = 'jpg';
                                        }
                                        
                                        $uploadDir = __DIR__ . '/../../public/uploads/org';
                                        if (!is_dir($uploadDir)) {
                                            mkdir($uploadDir, 0775, true);
                                        }
                                        
                                        $filename = 'org_logo_' . strtolower($orgSid) . '.' . $ext;
                                        $localPath = $uploadDir . '/' . $filename;
                                        
                                        file_put_contents($localPath, $imgResponse->getBody());
                                        $orgImage = '/uploads/org/' . $filename;
                                        
                                        // Generazione favicon.ico (32x32)
                                        if (in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                                            $imgString = file_get_contents($localPath);
                                            $sourceImage = @imagecreatefromstring($imgString);
                                            if ($sourceImage !== false) {
                                                $favicon = imagecreatetruecolor(32, 32);
                                                imagealphablending($favicon, false);
                                                imagesavealpha($favicon, true);
                                                $transparent = imagecolorallocatealpha($favicon, 255, 255, 255, 127);
                                                imagefilledrectangle($favicon, 0, 0, 32, 32, $transparent);
                                                
                                                $width = imagesx($sourceImage);
                                                $height = imagesy($sourceImage);
                                                
                                                imagecopyresampled($favicon, $sourceImage, 0, 0, 0, 0, 32, 32, $width, $height);
                                                imagepng($favicon, __DIR__ . '/../../public/favicon.ico');
                                                imagedestroy($favicon);
                                                imagedestroy($sourceImage);
                                            }
                                        }
                                    }
                                } catch (\Exception $e) {
                                    $logger->warning('ADMIN', 'Impossibile scaricare immagine org: ' . $e->getMessage());
                                    // Keep original URL if download fails
                                }
                            }
                            
                            $this->settingService->set('org_sid', $orgSid);
                            $this->settingService->set('org_name', $orgData['name'] ?? '');
                            $this->settingService->set('org_image', $orgImage);
                            $this->settingService->set('org_rank', $orgData['rank'] ?? '');
                            $this->settingService->set('org_stars', (string)($orgData['stars'] ?? ''));

                            $this->addFlash('success', trans('admin_settings.api_saved_with_sid', ['sid' => $orgSid]));
                        } else {
                            $this->settingService->set('org_sid', '');
                            $this->settingService->set('org_name', '');
                            $this->settingService->set('org_image', '');
                            $this->settingService->set('org_rank', '');
                            $this->settingService->set('org_stars', '');
                            $this->addFlash('danger', trans('admin_settings.api_partial_invalid'));
                        }
                    } catch (\Exception $e) {
                        $this->settingService->set('org_sid', '');
                        $this->settingService->set('org_name', '');
                        $this->settingService->set('org_image', '');
                        $this->settingService->set('org_rank', '');
                        $this->settingService->set('org_stars', '');
                        $this->addFlash('danger', trans('admin_settings.api_saved_local_failed', ['message' => $e->getMessage()]));
                    }
                } else {
                    $this->settingService->set('org_sid', '');
                    $this->settingService->set('org_name', '');
                    $this->settingService->set('org_image', '');
                    $this->settingService->set('org_rank', '');
                    $this->settingService->set('org_stars', '');
                    $this->addFlash('success', trans('admin_settings.api_incomplete_reset'));
                }
            } 
            elseif ($settingType === 'tag') {
                $orgTag = trim($_POST['org_tag'] ?? '');
                $this->settingService->set('org_tag', $orgTag);
                $this->addFlash('success', trans('admin_settings.org_tag_updated'));
            }

            if ($this->isHtmx()) {
                // Clear flash to prevent it from showing again on normal refresh
                if (isset($_SESSION['flash'])) {
                    unset($_SESSION['flash']);
                }

                if ($settingType === 'api') {
                    $orgSid = $this->settingService->get('org_sid', '');
                    $displaySid = $orgSid ?: trans('admin_settings.no_sid_configured');
                    echo '<div id="org_sid" class="fw-bold text-success fs-5" hx-swap-oob="true">' . htmlspecialchars($displaySid) . '</div>';
                }
                return;
            }

            $this->redirect('/admin/settings');
        }
    }

    public function saveSiteTheme()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
             $logger = new \App\Service\LoggerService();
             $keys = ['site_base_color', 'site_text_color'];
             $changes = [];
             foreach ($keys as $key) {
                 if (isset($_POST[$key])) {
                     $this->settingService->set($key, $_POST[$key]);
                     $changes[$key] = $_POST[$key];
                 }
             }
             $logger->info('ADMIN', 'Updated Site Theme', ['changes' => $changes]);
             $_SESSION['flash'] = ['type' => 'success', 'message' => trans('messages.saved_success') ?? 'Settings saved'];
             $this->redirect('/admin/theme');
        }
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

        $data = [
            'roles' => $allRoles,
            'systemRoles' => SystemRole::cases()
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

            $logger = new \App\Service\LoggerService();
            $logger->info('ADMIN', "Updated Role Config", [
                'role_id' => $roleId, 
                'discord_role_name' => $roleName,
                'new_system_role' => $validRole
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
             $stmt = $db->prepare("SELECT * FROM role_configurations WHERE discord_role_id = ?");
             $stmt->execute([$roleId]);
             $updatedRole = $stmt->fetch(PDO::FETCH_ASSOC);

             if ($updatedRole) {
                 $this->renderPartial('admin/partials/role_row', [
                     'role' => $updatedRole,
                     'systemRoles' => SystemRole::cases()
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
        $orgSid = $this->settingService->get('org_sid', '');
        $apiId = $this->settingService->get('star_citizen_api_id', '');
        $lastUpdate = $this->settingService->get('home_public_last_updated', trans('admin_homepage.never'));

        $this->render('admin/homepage', [
            'pageTitle' => trans('admin_homepage.title'),
            'org_sid' => $orgSid,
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
                $orgSid = $this->settingService->get('org_sid', '');
                $apiId = $this->settingService->get('star_citizen_api_id', '');
                
                if (empty($orgSid) || empty($apiId)) {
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
                // Save Settings
                if (isset($_POST['org_sid'])) $this->settingService->set('org_sid', $_POST['org_sid']);
                if (isset($_POST['api_id'])) $this->settingService->set('star_citizen_api_id', $_POST['api_id']);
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
