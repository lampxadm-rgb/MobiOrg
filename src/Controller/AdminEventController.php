<?php

namespace App\Controller;

use App\Core\Controller;
use App\Core\Database;
use App\Core\EventContextTrait;
use App\Enum\SystemRole;
use PDO;

class AdminEventController extends Controller
{
    use EventContextTrait;

    private \App\Service\EventCategoryService $eventCategoryService;
    private \App\Service\SystemSettingService $settingService;

    public function __construct()
    {
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/login');
        }
        
        $this->eventCategoryService = new \App\Service\EventCategoryService();
        $this->settingService = new \App\Service\SystemSettingService();

        // We do not enforce strictly ADMIN here, because users who have
        // discord roles matching a category can also access event management.
        // We will enforce the specific permissions within the methods.
    }

    /**
     * Override to provide getManageableCategories() without an explicit User argument.
     * Delegates to the trait method with the current session user.
     */
    protected function getManageableCategoriesForCurrentUser(): array
    {
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) return [];

        $userService = new \App\Service\UserService();
        $user = $userService->find((int)$userId);
        if (!$user) return [];

        return $this->getManageableCategories($user);
    }

    /**
     * Helper to check if user has access to at least one category
     */
    protected function canManageAnyEvent()
    {
        return count($this->getManageableCategoriesForCurrentUser()) > 0;
    }

    protected function enforceAdmin()
    {
        if (!user_can(SystemRole::ADMIN)) {
            $this->addFlash('danger', trans('admin.errors.access_denied'));
            $this->redirect('/');
            exit;
        }
    }

    protected function enforceEventManagement()
    {
        if (!$this->canManageAnyEvent()) {
            $this->addFlash('danger', trans('admin.errors.access_denied'));
            $this->redirect('/');
            exit;
        }
    }


    // --- EVENT CATEGORY CONFIG (ADMIN ONLY) ---

    public function index()
    {
        $this->enforceAdmin();

        $categories = $this->eventCategoryService->getAll();
        
        // Fetch Roles for the selection list
        $available_roles = $this->eventCategoryService->getAvailableRolesForConfig();

        // Fetch saved voice channels for presence monitoring
        $voiceChannelsStr = $this->settingService->get('presence_voice_channels', '');
        $voiceChannels = $voiceChannelsStr ? json_decode($voiceChannelsStr, true) : [];
        if (!is_array($voiceChannels)) {
            $voiceChannels = [];
        }

        // Fetch bot event config settings
        $botConfig = [
            'event_presence' => (float)$this->settingService->get('event_presence', '50'),
            'event_check_interval' => (int)$this->settingService->get('event_check_interval', '60'),
            'events_cleanup_interval' => (int)$this->settingService->get('events_cleanup_interval', '300'),
            'event_cleanup_delay_hours' => (float)$this->settingService->get('event_cleanup_delay_hours', '24'),
        ];

        $this->render('admin/events_config', [
            'pageTitle' => trans('admin_events.title'),
            'categories' => $categories,
            'available_roles' => $available_roles,
            'voice_channels' => $voiceChannels,
            'bot_config' => $botConfig,
        ]);
    }

    public function save()
    {
        $this->enforceAdmin();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $action = $_POST['action'] ?? '';
            $id = (int)($_POST['id'] ?? 0);
            
            $category_name = trim($_POST['category'] ?? '');
            $channel_id = trim($_POST['channel_id'] ?? '');
            $credits = floatval($_POST['credits'] ?? 0);
            $sell_group = floatval($_POST['sell_group'] ?? 0);
            $percentage = floatval($_POST['percentage'] ?? 0);
            
            // Roles handling
            $selected_roles = $_POST['roles'] ?? [];
            if (!is_array($selected_roles)) {
                $selected_roles = [];
            }
            $roles_json = json_encode(array_values($selected_roles));

            if (empty($category_name) || empty($channel_id)) {
                $this->addFlash('danger', trans('app.flash_fill_required'));
                $this->redirect('/admin/events');
                return;
            }

            $data = [
                'category' => $category_name,
                'roles' => $roles_json,
                'channel_id' => $channel_id,
                'credits' => $credits,
                'sell_group' => $sell_group,
                'percentage' => $percentage,
                'allow_join' => isset($_POST['allow_join']) ? 1 : 0,
                'allow_maybe' => isset($_POST['allow_maybe']) ? 1 : 0,
                'allow_decline' => isset($_POST['allow_decline']) ? 1 : 0,
                'allow_remove' => isset($_POST['allow_remove']) ? 1 : 0,
                'shareable' => isset($_POST['shareable']) ? 1 : 0
            ];

            try {
                if ($action === 'add_category') {
                    $this->eventCategoryService->create($data);
                    $this->addFlash('success', trans('admin_events.category_added_success'));
                } elseif ($action === 'edit_category' && $id > 0) {
                    $this->eventCategoryService->update($id, $data);
                    $this->addFlash('success', trans('admin_events.category_updated_success'));
                }
            } catch (\Exception $e) {
                $this->addFlash('danger', trans('admin_events.errors.database_error', ['message' => $e->getMessage()]));
            }

            $this->redirect('/admin/events');
        }
    }

    public function delete()
    {
        $this->enforceAdmin();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                try {
                    $this->eventCategoryService->delete($id);
                    $this->addFlash('success', trans('admin_events.category_deleted_success'));
                } catch (\Exception $e) {
                    $this->addFlash('danger', trans('admin_events.errors.delete_failed', ['message' => $e->getMessage()]));
                }
            }
            $this->redirect('/admin/events');
        }
    }

    // --- VOICE CHANNELS CONFIG (ADMIN ONLY) ---

    public function saveVoiceChannels()
    {
        $this->enforceAdmin();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $voiceChannels = $_POST['voice_channels'] ?? [];
            if (!is_array($voiceChannels)) {
                $voiceChannels = [];
            }

            // Sanitize: ensure all values are strings of numeric IDs
            $voiceChannels = array_values(array_filter($voiceChannels, fn($id) => is_string($id) && ctype_digit($id)));

            $this->settingService->set('presence_voice_channels', json_encode($voiceChannels));

            $logger = new \App\Service\LoggerService();
            $logger->info('ADMIN', 'Updated voice channels for presence monitoring', ['count' => count($voiceChannels)]);

            $this->addFlash('success', trans('admin_events.voice_channels_saved_success'));
            $this->redirect('/admin/events');
        }
    }

    // --- BOT EVENT CONFIG (ADMIN ONLY) ---

    public function saveBotConfig()
    {
        $this->enforceAdmin();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $eventPresence = max(0, min(100, (float)($_POST['event_presence'] ?? 50)));
            $eventCheckInterval = max(10, (int)($_POST['event_check_interval'] ?? 60));
            $eventsCleanupInterval = max(10, (int)($_POST['events_cleanup_interval'] ?? 300));
            $eventCleanupDelayHours = max(0, (float)($_POST['event_cleanup_delay_hours'] ?? 24));

            $this->settingService->set('event_presence', (string)$eventPresence);
            $this->settingService->set('event_check_interval', (string)$eventCheckInterval);
            $this->settingService->set('events_cleanup_interval', (string)$eventsCleanupInterval);
            $this->settingService->set('event_cleanup_delay_hours', (string)$eventCleanupDelayHours);

            $logger = new \App\Service\LoggerService();
            $logger->info('ADMIN', 'Updated bot event config', [
                'event_presence' => $eventPresence,
                'event_check_interval' => $eventCheckInterval,
                'events_cleanup_interval' => $eventsCleanupInterval,
                'event_cleanup_delay_hours' => $eventCleanupDelayHours,
            ]);

            $this->addFlash('success', trans('admin_events.bot_config_saved_success'));
            $this->redirect('/admin/events');
        }
    }

}
