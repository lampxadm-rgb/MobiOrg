<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Enum\SystemRole;
use App\Model\User;
use App\Service\AuthService;

class EventSquadController extends Controller
{
    private ?User $user;
    private \App\Service\EventSquadService $eventSquadService;
    private \App\Service\EventService $eventService;
    private \App\Service\EventCategoryService $eventCategoryService;
    private \App\Service\RoleService $roleService;

    public function __construct()
    {
        $auth = new AuthService();
        $this->user = $auth->getCurrentUser();

        $this->eventSquadService = new \App\Service\EventSquadService();
        $this->eventService = new \App\Service\EventService();
        $this->eventCategoryService = new \App\Service\EventCategoryService();
        $this->roleService = new \App\Service\RoleService();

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

        $this->render('events/squads', [
            'title' => trans('events.squads.title') . ' - ' . $event['name'],
            'event' => $event
        ]);
    }

    public function renderSquadsList(): void
    {
        $eventId = (int)($_GET['id'] ?? 0);
        $event = $this->getEventAndCheckPerms($eventId);

        // Fetch all squads
        $squads = $this->eventSquadService->getSquadsForEvent($eventId);

        // Fetch squad members
        $squadMembers = $this->eventSquadService->getSquadMembers($squads);

        // Fetch unassigned accepted/maybe participants
        $unassignedTmp = $this->eventSquadService->getUnassignedParticipantsForEvent($eventId, $squadMembers);

        // Process unit roles and captain status
        $unitRolesList = $this->roleService->getRolesBySystemRole(SystemRole::UNIT_ROLE);
        $captainRolesList = $this->roleService->getRolesBySystemRole(SystemRole::CAPTAIN);
        
        $unitIdsToNames = [];
        foreach ($unitRolesList as $r) {
            $unitIdsToNames[$r['role_id']] = $r['name'];
        }
        $captainIds = array_column($captainRolesList, 'role_id');

        $getRoleInitials = function(string $roleName): string {
            $roleName = trim($roleName);
            if ($roleName === '') return '';
            $parts = preg_split('/\s+/u', $roleName, -1, PREG_SPLIT_NO_EMPTY);
            if (!$parts) return '';
            $letters = [];
            foreach ($parts as $p) {
                $p = trim($p);
                if ($p !== '') {
                    $letters[] = mb_substr($p, 0, 1);
                }
            }
            return mb_strtoupper(implode('', $letters));
        };

        $unassigned = [];
        foreach ($unassignedTmp as $p) {
            $rolesArr = json_decode($p['discord_roles'], true);
            $p['is_captain'] = false;
            $p['unit_initials'] = [];
            $p['unit_names'] = [];

            if (is_array($rolesArr)) {
                foreach ($rolesArr as $r) {
                    // Handle both object format {"id": "123", "name": "..."} and string format "123"
                    if (is_array($r)) {
                        $rid = $r['id'] ?? '';
                    } elseif (is_string($r)) {
                        $rid = $r;
                    } elseif (is_object($r)) {
                        $rid = $r->id ?? '';
                    } else {
                        continue;
                    }
                    if (!$rid) continue;

                    if (in_array($rid, $captainIds)) {
                        $p['is_captain'] = true;
                    }

                    if (isset($unitIdsToNames[$rid])) {
                        $rname = $unitIdsToNames[$rid];
                        $p['unit_names'][] = $rname;
                        $p['unit_initials'][] = $getRoleInitials($rname);
                    }
                }
            }
            $unassigned[] = $p;
        }

        // Fetch Loadouts for dropdowns
        $loadoutService = new \App\Service\LoadoutFpsService();
        $loadoutObjects = $loadoutService->getAllLoadouts();
        $loadouts = [];
        foreach ($loadoutObjects as $lo) {
            $loadouts[] = ['id' => $lo->id, 'name' => $lo->name];
        }

        // For HTMX partial update, we don't render layout
        require __DIR__ . '/../../templates/events/partials/squads_list.php';
    }

    public function createSquad(): void
    {
        $eventId = (int)($_POST['event_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $this->getEventAndCheckPerms($eventId);

        if ($name) {
            $this->eventSquadService->createSquad($eventId, $name);
            // set needs_squad_sync or something? We'll just redirect to the list.
            $this->markEventNeedsSync($eventId);
        }

        $_GET['id'] = $eventId;
        $this->renderSquadsList();
    }

    public function deleteSquad(): void
    {
        $eventId = (int)($_POST['event_id'] ?? 0);
        $squadId = (int)($_POST['squad_id'] ?? 0);
        $this->getEventAndCheckPerms($eventId);

        if ($squadId) {
            $this->eventSquadService->deleteSquad($eventId, $squadId);
            $this->markEventNeedsSync($eventId);
        }

        $_GET['id'] = $eventId;
        $this->renderSquadsList();
    }

    public function addMember(): void
    {
        $eventId = (int)($_POST['event_id'] ?? 0);
        $squadId = (int)($_POST['squad_id'] ?? 0);
        $userId = (int)($_POST['user_id'] ?? 0);
        $this->getEventAndCheckPerms($eventId);

        if ($squadId && $userId) {
            $success = $this->eventSquadService->addMember($eventId, $squadId, $userId);
            if ($success) {
                $this->markEventNeedsSync($eventId);
            }
        }

        $_GET['id'] = $eventId;
        $this->renderSquadsList();
    }

    public function removeMember(): void
    {
        $eventId = (int)($_POST['event_id'] ?? 0);
        $squadId = (int)($_POST['squad_id'] ?? 0);
        $userId = (int)($_POST['user_id'] ?? 0);
        $this->getEventAndCheckPerms($eventId);

        if ($squadId && $userId) {
            $this->eventSquadService->removeMember($squadId, $userId);
            $this->markEventNeedsSync($eventId);
        }

        $_GET['id'] = $eventId;
        $this->renderSquadsList();
    }

    public function updateMember(): void
    {
        $eventId = (int)($_POST['event_id'] ?? 0);
        $squadId = (int)($_POST['squad_id'] ?? 0);
        $userId = (int)($_POST['user_id'] ?? 0);
        $setId = !empty($_POST['set_id']) ? (int)$_POST['set_id'] : null;
        $isLeader = !empty($_POST['is_leader']) ? 1 : 0;
        
        $this->getEventAndCheckPerms($eventId);

        if ($squadId && $userId) {
            $success = $this->eventSquadService->updateMember($eventId, $squadId, $userId, $setId, $isLeader);
            if ($success) {
                $this->markEventNeedsSync($eventId);
            }
        }

        // Se è un input change ajax veloce, potremmo restituire HTTP 200 vuoto.
        // Ma facciamo reload della lista per semplicità.
        $_GET['id'] = $eventId;
        $this->renderSquadsList();
    }

    private function markEventNeedsSync(int $eventId): void
    {
    }
}
