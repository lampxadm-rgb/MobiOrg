<?php

namespace App\Controller;

use App\Core\Controller;
use App\Core\Database;
use App\Enum\SystemRole;
use PDO;

class AdminEventController extends Controller
{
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
     * Helper to get categories the user is allowed to manage based on their roles
     */
    protected function getManageableCategories()
    {
        $categories = $this->eventCategoryService->getAll();
        
        if (user_can(SystemRole::ADMIN)) {
            return $categories;
        }

        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) return [];

        $userService = new \App\Service\UserService();
        $user = $userService->find($userId);
        if (!$user) return [];

        $userRoles = $user->getRolesArray();

        $manageable = [];
        foreach ($categories as $cat) {
            $catRoles = json_decode($cat['roles'] ?? '[]', true) ?: [];
            if (!empty(array_intersect($userRoles, $catRoles))) {
                $manageable[] = $cat;
            }
        }

        return $manageable;
    }

    /**
     * Helper to check if user has access to at least one category
     */
    protected function canManageAnyEvent()
    {
        return count($this->getManageableCategories()) > 0;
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

        $this->render('admin/events_config', [
            'pageTitle' => trans('admin_events.title'),
            'categories' => $categories,
            'available_roles' => $available_roles,
            'voice_channels' => $voiceChannels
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
                'allow_remove' => isset($_POST['allow_remove']) ? 1 : 0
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

    // --- EVENT CREDITS CONFIRMATION (ADMIN ONLY) ---

    /**
     * Confirm all PENDING EVENT_CREDIT rows for a specific event.
     * Called manually by an admin after the event is fully finalized.
     */
    public function confirmCredits()
    {
        $this->enforceAdmin();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $eventId = (int)($_POST['event_id'] ?? 0);
            if ($eventId <= 0) {
                $this->addFlash('danger', trans('events.messages.invalid_data'));
                $this->redirect('/admin/events');
                return;
            }

            try {
                $eventService = new \App\Service\EventService();
                $eventService->confirmEventCredits($eventId);
                $this->addFlash('success', trans('events.messages.credits_confirmed_success'));
            } catch (\Exception $e) {
                $this->addFlash('danger', trans('events.messages.error', ['msg' => $e->getMessage()]));
            }

            $this->redirect('/admin/events');
        }
    }


}
