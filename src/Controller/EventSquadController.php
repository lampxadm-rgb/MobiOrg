<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\EventContextTrait;
use App\Enum\SystemRole;
use App\Model\User;
use App\Service\AuthService;

class EventSquadController extends Controller
{
    use EventContextTrait;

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

    public function index(): void
    {
        $eventId = (int)($_GET['id'] ?? 0);
        $event = $this->getEventAndCheckPerms($eventId, $this->user);

        $this->render('events/squads', [
            'title' => trans('events.squads.title') . ' - ' . $event['name'],
            'event' => $event
        ]);
    }

    public function renderSquadsList(): void
    {
        $eventId = (int)($_GET['id'] ?? 0);
        $event = $this->getEventAndCheckPerms($eventId, $this->user);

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

        // Star Comms: check if net generation is active (controls whether the
        // archived-nets datalist is shown in the squad creation form). The
        // per-event toggle (discord_events.use_starcomms) must also be ON —
        // an event with Star Comms disabled has no nets to reuse.
        $starCommsService = new \App\Service\StarCommsService();
        $starCommsEnabled = $starCommsService->isNetGenerationActive()
            && $this->eventSquadService->isEventStarCommsEnabled($eventId);

        // When Star Comms is active, fetch archived nets for the reuse datalist.
        // Cached in the session (5-min TTL) to avoid calling the Star Comms API
        // on every HTMX partial re-render (each member add/remove/create triggers
        // a re-render of this partial). The list changes rarely (only when nets
        // are archived), so a session-level cache is sufficient.
        $archivedNets = [];
        if ($starCommsEnabled) {
            $cacheKey = 'sc_archived_nets_' . $eventId;
            $cacheTtl = 300; // 5 minutes
            if (isset($_SESSION[$cacheKey]) && isset($_SESSION[$cacheKey . '_expiry']) && time() < $_SESSION[$cacheKey . '_expiry']) {
                $archivedNets = $_SESSION[$cacheKey];
            } else {
                $archivedNets = $this->eventSquadService->getArchivedNetsForReuse($eventId);
                $_SESSION[$cacheKey] = $archivedNets;
                $_SESSION[$cacheKey . '_expiry'] = time() + $cacheTtl;
            }
        }

        // For HTMX partial update, we don't render layout
        require __DIR__ . '/../../templates/events/partials/squads_list.php';
    }

    /**
     * HTMX endpoint: returns a <datalist> of archived Star Comms nets
     * available for reuse. Only called when Star Comms is enabled.
         */
    public function archivedNets(): void
    {
        $eventId = (int)($_GET['id'] ?? 0);
        $this->getEventAndCheckPerms($eventId, $this->user);

        $archivedNets = $this->eventSquadService->getArchivedNetsForReuse($eventId);

        header('Content-Type: text/html; charset=utf-8');
        foreach ($archivedNets as $net) {
            echo '<option data-uid="' . htmlspecialchars($net['uid'])
                . '" value="' . htmlspecialchars($net['name']) . '"></option>';
        }
    }

    public function createSquad(): void
    {
        $eventId = (int)($_POST['event_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $archiveUid = trim($_POST['starcomms_archive_uid'] ?? '');
        $this->getEventAndCheckPerms($eventId, $this->user);

        if ($name) {
            $this->eventSquadService->createSquad(
                $eventId,
                $name,
                $archiveUid !== '' ? $archiveUid : null
            );
            $this->markEventNeedsSync($eventId);
            // Invalidate the archived-nets cache for this event (the new squad
            // name should be excluded from the datalist on next render).
            unset($_SESSION['sc_archived_nets_' . $eventId], $_SESSION['sc_archived_nets_' . $eventId . '_expiry']);
        }

        $_GET['id'] = $eventId;
        $this->renderSquadsList();
    }

    public function deleteSquad(): void
    {
        $eventId = (int)($_POST['event_id'] ?? 0);
        $squadId = (int)($_POST['squad_id'] ?? 0);
        $this->getEventAndCheckPerms($eventId, $this->user);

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
        $this->getEventAndCheckPerms($eventId, $this->user);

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
        $this->getEventAndCheckPerms($eventId, $this->user);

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
        
        $this->getEventAndCheckPerms($eventId, $this->user);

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
        // Flag the event so the UI shows the "Aggiorna" (sync) button and the
        // next publish (publishEventToDiscord / refreshDiscordEventRoster)
        // regenerates published_squads_data + Star Comms nets.
        $this->eventService->markEventNeedsSync($eventId);
    }
}
