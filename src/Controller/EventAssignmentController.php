<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Enum\LocationType;
use App\Enum\SystemRole;
use App\Model\User;
use App\Service\AuthService;
use App\Service\EventAssignmentService;
use App\Service\EventService;
use App\Service\EventCategoryService;

class EventAssignmentController extends Controller
{
    private ?User $user;
    private EventAssignmentService $eventAssignmentService;
    private EventService $eventService;
    private EventCategoryService $eventCategoryService;

    public function __construct()
    {
        $auth = new AuthService();
        $this->user = $auth->getCurrentUser();

        $this->eventAssignmentService = new EventAssignmentService();
        $this->eventService = new EventService();
        $this->eventCategoryService = new EventCategoryService();

        if (!$this->user) {
            $this->redirect('/login');
            exit;
        }
    }

    private function getEventAndCheckPerms(int $eventId): array
    {
        if (!$eventId) {
            $this->addFlash('error', trans('events.messages.invalid_event_id'));
            $this->redirect('/events');
            exit;
        }

        $event = $this->eventService->getEventById($eventId);

        if (!$event) {
            $this->addFlash('error', trans('events.messages.not_found'));
            $this->redirect('/events');
            exit;
        }

        // Privileges logic inherited
        $isAdmin = user_can(SystemRole::ADMIN);
        $isCreator = ((int)$event['creator_id'] === $this->user->id);
        
        $categories = $this->eventCategoryService->getAll();
        $manageableIds = [];
        if ($isAdmin) {
            $manageableIds = array_map(fn($cat) => $cat->id, $categories);
        } else {
            foreach ($categories as $cat) {
                $catRoles = $cat->getRolesArray();
                foreach ($catRoles as $roleStr) {
                    $sysRole = SystemRole::tryFrom($roleStr);
                    if ($sysRole && user_can($sysRole)) {
                        $manageableIds[] = $cat->id;
                        break;
                    }
                }
            }
        }

        $isManager = in_array($event['category'], $manageableIds);

        if (!$isAdmin && !$isCreator && !$isManager) {
            $this->addFlash('error', trans('events.messages.no_manage_event_permission'));
            $this->redirect('/events/show?id=' . $eventId);
            exit;
        }

        return $event;
    }

    public function index(): void
    {
        $eventId = (int)($_GET['id'] ?? 0);
        $event = $this->getEventAndCheckPerms($eventId);

        $this->render('events/assignments', [
            'title' => trans('events.assignments.title') . ' - ' . $event['name'],
            'event' => $event
        ]);
    }

    public function renderList(): void
    {
        $eventId = (int)($_GET['id'] ?? 0);
        $event = $this->getEventAndCheckPerms($eventId);

        // Fetch accepted and maybe participants
        $participants = $this->eventAssignmentService->getEventParticipants($eventId);

        $pIds = array_column($participants, 'user_id');
        
        $assignmentsMap = $this->eventAssignmentService->getAssignmentsForParticipants($eventId, $pIds);
        $userVehiclesMap = $this->eventAssignmentService->getUserVehiclesForParticipants($pIds);

        // Locations
        $uexService = new \App\Service\UexService();
        $locations = $uexService->getLocations();

        require __DIR__ . '/../../templates/events/partials/assignments_list.php';
    }

    public function assignVehicle(): void
    {
        $eventId = (int)($_POST['event_id'] ?? 0);
        $userId = (int)($_POST['user_id'] ?? 0);
        $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
        $loc = $_POST['location'] ?? ''; // Format: <type>_<id>

        $this->getEventAndCheckPerms($eventId);

        if ($userId && $vehicleId && $loc) {
            $parsedLocation = LocationType::parseComposite((string)$loc, '_');
            if ($parsedLocation !== null) {
                $success = $this->eventAssignmentService->assignVehicle(
                    $eventId,
                    $userId,
                    $vehicleId,
                    $parsedLocation['type'],
                    $parsedLocation['id']
                );
                if ($success) {
                    $this->markEventNeedsSync($eventId);
                }
            }
        }

        // Reload the partial for that user row via HTMX or whole list (simplest for now)
        $_GET['id'] = $eventId;
        $this->renderList();
    }

    public function removeAssignment(): void
    {
        $eventId = (int)($_POST['event_id'] ?? 0);
        $userId = (int)($_POST['user_id'] ?? 0);

        $this->getEventAndCheckPerms($eventId);

        if ($userId) {
            $this->eventAssignmentService->removeAssignment($eventId, $userId);
            $this->markEventNeedsSync($eventId);
        }

        $_GET['id'] = $eventId;
        $this->renderList();
    }


    private function markEventNeedsSync(int $eventId): void
    {
    }

}
