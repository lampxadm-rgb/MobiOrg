<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\EventContextTrait;
use App\Enum\LocationType;
use App\Enum\SystemRole;
use App\Model\User;
use App\Service\AuthService;
use App\Service\EventAssignmentService;
use App\Service\EventService;
use App\Service\EventCategoryService;

class EventAssignmentController extends Controller
{
    use EventContextTrait;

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

    public function index(): void
    {
        $eventId = (int)($_GET['id'] ?? 0);
        $event = $this->getEventAndCheckPerms($eventId, $this->user);

        $this->render('events/assignments', [
            'title' => trans('events.assignments.title') . ' - ' . $event['name'],
            'event' => $event
        ]);
    }

    public function renderList(): void
    {
        $eventId = (int)($_GET['id'] ?? 0);
        $event = $this->getEventAndCheckPerms($eventId, $this->user);

        // Fetch accepted and maybe participants
        $participants = $this->eventAssignmentService->getEventParticipants($eventId);

        $pIds = array_column($participants, 'user_id');
        
        $assignmentsMap = $this->eventAssignmentService->getAssignmentsForParticipants($eventId, $pIds);
        $userVehiclesMap = $this->eventAssignmentService->getUserVehiclesForParticipants($pIds);

        // Locations
        $scwService = new \App\Service\ScwService();
        $locations = $scwService->getLocations('event');

        require __DIR__ . '/../../templates/events/partials/assignments_list.php';
    }

    public function assignVehicle(): void
    {
        $eventId = (int)($_POST['event_id'] ?? 0);
        $userId = (int)($_POST['user_id'] ?? 0);
        $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
        $loc = $_POST['location'] ?? ''; // Format: <type>_<id>

        $this->getEventAndCheckPerms($eventId, $this->user);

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
                    $this->pushCollabParticipantCount($eventId);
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

        $this->getEventAndCheckPerms($eventId, $this->user);

        if ($userId) {
            $this->eventAssignmentService->removeAssignment($eventId, $userId);
            $this->markEventNeedsSync($eventId);
            $this->pushCollabParticipantCount($eventId);
        }

        $_GET['id'] = $eventId;
        $this->renderList();
    }


    private function markEventNeedsSync(int $eventId): void
    {
        // Flag the event for Discord re-sync so the "Aggiorna" button appears
        // after vehicle assignment changes.  Mirrors EventSquadController.
        // Previously this was an empty stub — assignment changes never triggered
        // a needs_sync flag, so the re-sync button did not appear.
        $this->eventService->markEventNeedsSync($eventId);
    }

    /**
     * Push the updated participant count + vehicle list to the portal when
     * the event is a shared cross-org event.  Vehicle assignments change the
     * vehicle_list snapshot, so the portal/partners must be kept in sync.
     */
    private function pushCollabParticipantCount(int $eventId): void
    {
        $event = $this->eventService->getEventById($eventId);
        if ($event === null || empty($event['collab_share_id'])) {
            return;
        }
        $this->eventService->pushCollabParticipantCount($eventId, (int)$event['collab_share_id']);
    }

}
