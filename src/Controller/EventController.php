<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\EventContextTrait;
use App\Service\EventService;
use App\Service\EventCategoryService;
use App\Service\NotificationService;
use App\Service\EventCollabService;
use App\Service\CollabClientService;
use App\Model\User;
use App\Enum\SystemRole;

class EventController extends Controller
{
    use EventContextTrait;

    private EventService $eventService;
    private \App\Service\UserService $userService;
    private EventCategoryService $eventCategoryService;
    private ?EventCollabService $eventCollab = null;
    private ?CollabClientService $collabClient = null;
    private ?\App\Service\TransactionService $transactionService = null;
    private ?\App\Service\OperationService $operationService = null;

    public function __construct()
    {
        $this->eventService = new EventService();
        $this->userService = new \App\Service\UserService();
        $this->eventCategoryService = new EventCategoryService();
    }

    /**
     * Lazy EventCollabService getter (only instantiated when needed).
     */
    private function eventCollab(): EventCollabService
    {
        return $this->eventCollab ??= new EventCollabService();
    }

    /**
     * Lazy CollabClientService getter.
     */
    private function collabClient(): CollabClientService
    {
        return $this->collabClient ??= new CollabClientService();
    }

    /**
     * Lazy TransactionService getter (used to compute operation cash).
     */
    private function transactionService(): \App\Service\TransactionService
    {
        return $this->transactionService ??= new \App\Service\TransactionService();
    }

    /**
     * Lazy OperationService getter (used to look up the generic Sell Group operation).
     */
    private function operationService(): \App\Service\OperationService
    {
        return $this->operationService ??= new \App\Service\OperationService();
    }

    public function index(): void
    {
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/login');
        }
        $user = $this->userService->find((int)$_SESSION['user_id']);
        if (!$user) {
            $this->redirect('/login');
        }

        // Toggle eventi passati: ?past=1 mostra gli eventi già terminati (end_time < NOW())
        $isPastView = $this->getQueryInt('past', 0) === 1;
        $events = $isPastView
            ? $this->eventService->getPastEvents($user->id)
            : $this->eventService->getActiveEvents($user->id);
        
        // Filtra eventi non pubblicati (visibili solo ad admin e creatore)
        $isAdmin = user_can(SystemRole::ADMIN);
        $events = array_filter($events, function($e) use ($user, $isAdmin) {
            $isPublished = !empty($e['discord_event_id']);
            if ($isPublished) {
                return true;
            }
            return $isAdmin || (int)$e['creator_id'] === $user->id;
        });
        
        $manageableCategories = $this->getManageableCategories($user);
        $manageableIds = array_map(fn($cat) => $cat->id, $manageableCategories);

        $this->render('events/index', [
            'events' => $events,
            'title' => trans('events.title'),
            'manageableCategories' => $manageableCategories,
            'manageableIds' => $manageableIds,
            'isPastView' => $isPastView,
        ]);
    }

    public function show(): void
    {
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/login');
        }
        $user = $this->userService->find((int)$_SESSION['user_id']);
        if (!$user) {
            $this->redirect('/login');
        }

        $eventId = (int)($_GET['id'] ?? 0);
        if (!$eventId) {
            $this->redirect('/events');
        }

        $event = $this->eventService->getEventWithUserStatus($eventId, $user->id);
        if (!$event) {
            $this->redirect('/events');
            return;
        }

        // Controllo visibilità: eventi non pubblicati sono visibili solo ad admin o creatore
        $isPublished = !empty($event['discord_event_id']);
        if (!$isPublished) {
            if (!user_can(SystemRole::ADMIN) && (int)$event['creator_id'] !== $user->id) {
                $this->addFlash('danger', trans('events.messages.not_published_view'));
                $this->redirect('/events');
                return;
            }
        }

        $manageableCategories = $this->getManageableCategories($user);
        $manageableIds = array_map(fn($cat) => $cat->id, $manageableCategories);

        // $canEditEvent: full event lifecycle control (edit, delete, first-publish).
        // Restricted to administrators or the event creator — category-managers
        // and CAPTAINs cannot edit/delete/publish the event itself.
        $canEditEvent = user_can(SystemRole::ADMIN) || (int)$event['creator_id'] === $user->id;

        // $canManageEvent: squad/assignment management + "Aggiorna" (re-sync).
        // Granted to administrators, the event creator, and category-managers
        // (legacy rule).  Additionally granted to CAPTAIN role users for events
        // whose category is NOT a unit-role category — so captains can manage
        // squads, vehicle assignments, and trigger Discord/StarComms re-sync on
        // published org events.  Unit-role (personal/unit) events stay
        // exclusive to the creator/admin.
        $canManageEvent = false;
        if (in_array($event['category'], $manageableIds)) {
            if ($canEditEvent) {
                $canManageEvent = true;
            }
        }
        if (!$canManageEvent
            && user_can(SystemRole::CAPTAIN)
            && !$this->eventCategoryService->isUnitRoleCategory((int)$event['category'])
        ) {
            $canManageEvent = true;
        }

        $participants = $this->eventService->getEventParticipants($eventId);
        $hasUnsyncedChanges = $this->eventService->hasUnsyncedChanges($event);

        $squads = $this->eventService->getGeneratedSquadsData($eventId);
        $assignments = $this->eventService->getGeneratedAssignmentsData($eventId);

        // Cross-org collaboration info: if this event participates in a
        // shared event (either as the original sender or as an accepted copy),
        // fetch the share detail (from_org + participant counts per org) from
        // the portal registry so the page can render the participating-orgs
        // section under the title. The current org is filtered out of the
        // participant list. Failures (registry unreachable) → nulls → the
        // template shows a muted "unavailable" fallback.
        $collabShare       = null;
        $collabParticipants = [];
        $collabShareResponses = [];
        if (!empty($event['collab_share_id'])) {
            $ownOrgId = $this->collabClient()->getOrgId();
            $detail   = $this->eventCollab()->getEventShareDetail((int)$event['collab_share_id']);
            if ($detail !== null) {
                $collabShare        = $detail['share'] ?? null;
                $collabParticipants = $detail['participants'] ?? [];
                $collabShareResponses = $detail['responses'] ?? [];
                // Filter out the current org from the participant list — the
                // user sees the OTHER participating orgs, never their own.
                if ($ownOrgId !== null) {
                    $collabParticipants = array_values(array_filter(
                        $collabParticipants,
                        fn($p) => (int)($p['org']['id'] ?? 0) !== $ownOrgId
                    ));
                }
            }
        }

        // Event sharing gate: the Share Event button is shown only when:
        // 1. The org has event sharing enabled in collaboration settings
        // 2. The event's category is marked as shareable
        // 3. The event is not a shared copy (only originals can be shared)
        // 4. The event has not yet ended (end_time is null or in the future)
        $collabSettings  = $this->collabClient()->getSettings() ?? [];
        $eventCategory   = $this->eventCategoryService->getById((int)$event['category']);
        $isSharedCopy    = (int)($event['is_shared_copy'] ?? 0) === 1;
        $eventEnded      = $event['end_time'] !== null
            && strtotime((string)$event['end_time']) <= time();
        $eventShareable  = !$isSharedCopy
            && !$eventEnded
            && ($collabSettings['share_events'] ?? false) === true
            && ($eventCategory?->shareable ?? false) === true;

        // Existing shares for this event (for the share modal). Only loaded
        // for original events that are shareable. Returns all active share
        // rows (broadcast + targeted) with responses attached.
        $existingShares = [];
        if ($eventShareable || (!empty($event['collab_share_id']) && !$isSharedCopy)) {
            $sharesResult = $this->eventCollab()->getEventSharesForEvent((string)$eventId);
            if ($sharesResult !== null) {
                $existingShares = $sharesResult['shares'] ?? [];
            }
        }

        // Discovery orgs for the share modal (available orgs to share with).
        // Portal returns {orgs: [{org: {id, slug, name}, ...}]}, extract the list.
        $discoveryOrgs = [];
        if ($eventShareable) {
            $discoveryResult = $this->collabClient()->discovery();
            if (is_array($discoveryResult) && isset($discoveryResult['orgs'])) {
                $discoveryOrgs = $discoveryResult['orgs'];
            }
        }

        // Star Comms relay launcher URLs — if this org is NOT the host (i.e.
        // it's a partner), fetch the launcher links that the host minted for
        // this org so the show page can display "Join Star Comms" buttons.
        $starcommsLaunchers = [];
        if (!empty($event['collab_share_id'])) {
            try {
                $launcherResp = $this->eventCollab()->getStarCommsLaunchers((int)$event['collab_share_id']);
                if (is_array($launcherResp) && isset($launcherResp['launchers'])) {
                    $starcommsLaunchers = $launcherResp['launchers'];
                }
            } catch (\Throwable $e) {
                // Non-fatal — launcher URLs are optional (degraded mode)
            }
        }

        // Star Comms external (non-portal) org names — read-only badges in
        // the cross-org relay area (visible to all viewers). Cheap local DB
        // query; the management panel is lazy-loaded separately (managers
        // only, via /events/external-orgs).
        $externalOrgNames = [];
        try {
            $externalOrgNames = (new \App\Service\EventStarCommsExternalService())
                ->getExternalOrgNames((int)$eventId);
        } catch (\Throwable $e) {
            error_log('[StarComms External] getExternalOrgNames failed for event ' . $eventId . ': ' . $e->getMessage());
        }

        // Operation link + cash for the show page.
        // - If the event has a direct operation_id → use it.
        // - Else if sell_group=1 → look up the generic EVENT PENDING operation
        //   (the shared "Sell Group" operation not yet linked to any event).
        // - Else → no operation to show.
        $directOpId = (int)($event['operation_id'] ?? 0);
        $isSellGroup = (int)($event['sell_group'] ?? 0) === 1;
        $linkedOperationId = $directOpId > 0
            ? $directOpId
            : ($isSellGroup ? $this->operationService()->getGenericPendingEventOperation() : null);
        $operationCash = $linkedOperationId !== null
            ? $this->transactionService()->getOperationCashTotal($linkedOperationId)
            : null;

        $this->render('events/show', [
            'event' => $event,
            'user' => $user,
            'title' => $event['name'],
            'participants' => $participants,
            'manageableIds' => $manageableIds,
            'canManageEvent' => $canManageEvent,
            'canEditEvent' => $canEditEvent,
            'hasUnsyncedChanges' => $hasUnsyncedChanges,
            'squads' => $squads,
            'assignments' => $assignments,
            'collabShare' => $collabShare,
            'collabParticipants' => $collabParticipants,
            'collabShareResponses' => $collabShareResponses,
            'eventShareable' => $eventShareable,
            'eventCategory' => $eventCategory,
            'existingShares' => $existingShares,
            'discoveryOrgs' => $discoveryOrgs,
            'starcommsLaunchers' => $starcommsLaunchers,
            'externalOrgNames' => $externalOrgNames,
            'eventId' => $eventId,
            'eventEnded' => $eventEnded,
            'linkedOperationId' => $linkedOperationId,
            'operationCash' => $operationCash,
            'isSellGroup' => $isSellGroup,
            // Per-event Star Comms toggle state (org-level activation is
            // checked separately so the badge can distinguish "off for this
            // event" from "org has no Star Comms").
            'starCommsOrgActive' => (new \App\Service\StarCommsService())->isNetGenerationActive(),
            'useStarComms' => (int)($event['use_starcomms'] ?? 1) === 1,
        ]);
    }

    public function signup(): void
    {
        if (!isset($_SESSION['user_id'])) {
            $this->jsonResponse(['error' => trans('events.messages.unauthorized')], 401);
            return;
        }
        $user = $this->userService->find((int)$_SESSION['user_id']);
        if (!$user) {
            $this->jsonResponse(['error' => trans('events.messages.unauthorized')], 401);
            return;
        }

        $eventId = (int)($_POST['event_id'] ?? 0);
        $status = $_POST['status'] ?? '';

        if ($eventId && in_array($status, [\App\Enum\EventSubscriptionStatus::ACCEPTED->value, \App\Enum\EventSubscriptionStatus::DECLINED->value, \App\Enum\EventSubscriptionStatus::MAYBE->value, \App\Enum\EventSubscriptionStatus::REMOVED->value])) {
            $this->eventService->signupUser($eventId, $user->id, $status);
            $this->jsonResponse(['success' => true]);
        } else {
            $this->jsonResponse(['error' => trans('events.messages.invalid_data')], 400);
        }
    }

    // --- CRUD EVENTI (PRIVILEGIATI / ADMIN) ---

    public function create(): void
    {
        if (!isset($_SESSION['user_id'])) $this->redirect('/login');
        $user = $this->userService->find((int)$_SESSION['user_id']);
        
        $categories = $this->getManageableCategories($user);
        if (empty($categories)) {
            $this->addFlash('danger', trans('events.messages.no_create_permission'));
            $this->redirect('/events');
            return;
        }

        $scwService = new \App\Service\ScwService(); 
        $locations = $scwService->getLocations('event');

        $this->render('events/form', [
            'pageTitle' => trans('events.create_event'),
            'categories' => $categories,
            'locations' => $locations
        ]);
    }

    public function store(): void
    {
        if (!isset($_SESSION['user_id'])) $this->redirect('/login');
        
        if ($this->isPost()) {
            $user = $this->userService->find((int)$_SESSION['user_id']);
            $manageableIds = array_map(fn($cat) => $cat->id, $this->getManageableCategories($user));
            
            $data = $_POST;

            if (!in_array($data['category'], $manageableIds)) {
                $this->addFlash('danger', trans('events.messages.no_manage_category_permission'));
                $this->redirect('/events');
                return;
            }

            if ($this->eventCategoryService->isSellGroup((int)$data['category'])) {
                $data['sell_group'] = 1;
            }
            
            // Delegate data preparation (end_time, location, image) to service
            $data = $this->eventService->prepareEventData($data);

            try {
                $newId = $this->eventService->createEvent($data, $user->id);
                $this->addFlash('success', trans('events.messages.created_success'));
                $this->redirect('/events/show?id=' . $newId);
                return;
            } catch (\Exception $e) {
                $this->addFlash('danger', trans('events.messages.error', ['msg' => $e->getMessage()]));
            }

            $this->redirect('/events');
        }
    }

    public function edit(): void
    {
        if (!isset($_SESSION['user_id'])) $this->redirect('/login');
        
        $id = (int)($_GET['id'] ?? 0);
        $event = $this->eventService->getEventById($id);

        if (!$event) {
            $this->addFlash('danger', trans('events.messages.not_found'));
            $this->redirect('/events');
            return;
        }

        $user = $this->userService->find((int)$_SESSION['user_id']);
        $categories = $this->getManageableCategories($user);
        $manageableIds = array_map(fn($cat) => $cat->id, $categories);

        if (!in_array($event['category'], $manageableIds)) {
            $this->addFlash('danger', trans('events.messages.access_denied_event'));
            $this->redirect('/events');
            return;
        }

        if (!user_can(SystemRole::ADMIN) && (int)$event['creator_id'] !== $user->id) {
            $this->addFlash('danger', trans('events.messages.no_edit_permission'));
            $this->redirect('/events');
            return;
        }

        $scwService = new \App\Service\ScwService(); 
        $locations = $scwService->getLocations('event');

        $this->render('events/form', [
            'pageTitle' => trans('events.edit_event'),
            'categories' => $categories,
            'locations' => $locations,
            'event' => $event
        ]);
    }

    public function update(): void
    {
        if (!isset($_SESSION['user_id'])) $this->redirect('/login');
        
        $id = (int)($_GET['id'] ?? 0);
        if ($this->isPost() && $id > 0) {
            $event = $this->eventService->getEventById($id);
            $data = $_POST;

            if (!$event) {
                $this->redirect('/events');
                return;
            }

            $user = $this->userService->find((int)$_SESSION['user_id']);
            $manageableIds = array_map(fn($cat) => $cat->id, $this->getManageableCategories($user));

            // Check old category
            if (!in_array($event['category'], $manageableIds)) {
                $this->addFlash('danger', trans('events.messages.no_manage_event_permission'));
                $this->redirect('/events');
                return;
            }
            // Check new category
            if (!in_array($data['category'], $manageableIds)) {
                $this->addFlash('danger', trans('events.messages.no_move_category_permission'));
                $this->redirect('/events');
                return;
            }

            if (!user_can(SystemRole::ADMIN) && (int)$event['creator_id'] !== $user->id) {
                $this->addFlash('danger', trans('events.messages.no_edit_permission'));
                $this->redirect('/events');
                return;
            }
            
            // Delegate data preparation (end_time, location, image) to service
            $data = $this->eventService->prepareEventData($data);

            try {
                $this->eventService->updateEvent($id, $data);
                $this->addFlash('success', trans('events.messages.updated_success'));
                $this->redirect('/events/show?id=' . $id);
                return;
            } catch (\Exception $e) {
                $this->addFlash('danger', trans('events.messages.error', ['msg' => $e->getMessage()]));
            }

            $this->redirect('/events');
        }
    }


    public function delete(): void
    {
        if (!isset($_SESSION['user_id'])) $this->redirect('/login');
        
        $id = (int)($_POST['id'] ?? 0);
        if ($this->isPost() && $id > 0) {
            $event = $this->eventService->getEventById($id);

            if (!$event) {
                $this->redirect('/events');
                return;
            }

            $user = $this->userService->find((int)$_SESSION['user_id']);
            $manageableIds = array_map(fn($cat) => $cat->id, $this->getManageableCategories($user));

            if (!in_array($event['category'], $manageableIds)) {
                $this->addFlash('danger', trans('events.messages.no_delete_permission'));
                $this->redirect('/events');
                return;
            }

            if (!user_can(SystemRole::ADMIN) && (int)$event['creator_id'] !== $user->id) {
                $this->addFlash('danger', trans('events.messages.no_delete_creator_permission'));
                $this->redirect('/events');
                return;
            }

            try {
                $this->eventService->deleteEvent($id);
                $this->addFlash('success', trans('events.messages.deleted_success'));
            } catch (\Exception $e) {
                $this->addFlash('danger', trans('events.messages.error', ['msg' => $e->getMessage()]));
            }

            $this->redirect('/events');
        }
    }

    public function publish(): void
    {
        if (!isset($_SESSION['user_id'])) {
            $this->addFlash('danger', trans('events.messages.unauthorized'));
            $this->redirect('/login');
            return;
        }
        
        $id = (int)($_POST['id'] ?? 0);
        if ($this->isPost() && $id > 0) {
            $event = $this->eventService->getEventById($id);

            if (!$event) {
                $this->addFlash('danger', trans('events.messages.not_found'));
                $this->redirect('/events');
                return;
            }

            $userService = new \App\Service\UserService();
            $user = $userService->find((int)$_SESSION['user_id']);
            $manageableIds = array_map(fn($cat) => $cat->id, $this->getManageableCategories($user));

            $isCreator = (int)$event['creator_id'] === $user->id;
            $isAdmin = user_can(SystemRole::ADMIN);
            $isCategoryManager = in_array($event['category'], $manageableIds, true);
            $isAlreadyPublished = !empty($event['discord_event_id']);
            // First publication (no discord_event_id yet) is restricted to the
            // event creator or an administrator who manages the category.
            // Re-sync of an already-published event ("Aggiorna") is additionally
            // allowed for CAPTAIN role users on non-UNIT_ROLE categories — so a
            // captain can refresh squads, assignments, and StarComms nets
            // without owning the event.
            $isCaptainResync = $isAlreadyPublished
                && user_can(SystemRole::CAPTAIN)
                && !$this->eventCategoryService->isUnitRoleCategory((int)$event['category']);

            // Creator/admin always pass the category gate (they manage at least
            // via ownership/override).  A category-manager also passes.  A
            // captain doing a re-sync bypasses the category gate entirely —
            // their authority comes from the CAPTAIN role, not category config.
            $passesCategoryGate = $isAdmin || $isCreator || $isCategoryManager || $isCaptainResync;
            if (!$passesCategoryGate) {
                $this->addFlash('danger', trans('events.messages.no_manage_category_permission'));
                $this->redirect('/events');
                return;
            }

            if (!$isAdmin && !$isCreator && !$isCaptainResync) {
                $this->addFlash('danger', trans('events.messages.no_publish_permission'));
                $this->redirect('/events');
                return;
            }

            try {
                // Determine if this is the first publication (not a re-sync/update)
                $isFirstPublish = empty($event['discord_event_id']);

                // Pre-publish validation: Discord rejects scheduled events whose
                // start time is in the past or too close to "now".  Only checked
                // on first publish — re-syncing an already-published event (which
                // may be in-progress) remains permitted.
                if ($isFirstPublish) {
                    $this->eventService->validatePublishTime($event);
                }

                $this->eventService->publishEventToDiscord($id);
                $this->addFlash('success', trans('events.messages.published_success'));

                // Notify all registered users (with push) only on first publication
                if ($isFirstPublish) {
                    $message = trans('events.notifications.new_event_published', [
                        'name' => $event['name'],
                    ]);
                    $link = '/events/show?id=' . $id;
                    try {
                        $notificationService = new NotificationService();
                        $notificationService->notifyAllUsers($message, $link, true);
                    } catch (\Throwable $ne) {
                        error_log('Event publish notification failed: ' . $ne->getMessage());
                    }
                }
            } catch (\Exception $e) {
                $this->addFlash('danger', trans('events.messages.error', ['msg' => $e->getMessage()]));
            }
            $this->redirect('/events/show?id=' . $id);
        } else {
            $this->addFlash('danger', trans('events.messages.invalid_request'));
            $this->redirect('/events');
        }
    }

    /**
     * Toggle the per-event Star Comms flag (discord_events.use_starcomms).
     *
     * Permission: same management set as squads/"Aggiorna" — admin, event
     * creator, category manager, or CAPTAIN on a non-unit-role category
     * (getEventAndCheckPerms). The org-level Star Comms activation
     * (/admin/starcomms) is a prerequisite: without it there is nothing to
     * toggle, so the request is rejected with a flash.
     *
     * Immediate effect (setEventStarCommsEnabled):
     *   ON  → nets regenerated via generateStarCommsNets (idempotent)
     *   OFF → squad nets + per-event leader net archived, leaders unassigned
     *         from the permanent net, relay nets archived + host claim
     *         released for locally-hosted shared events
     *
     * Guards: the event must not have ended (end_time in the future) — the
     * attendance/presence semantics only make sense for a live event and
     * finalization reads minutes_present at end_time.
     */
    public function toggleStarcomms(): void
    {
        if (!isset($_SESSION['user_id'])) {
            $this->addFlash('danger', trans('events.messages.unauthorized'));
            $this->redirect('/login');
            return;
        }

        $eventId = (int)($_POST['id'] ?? 0);
        if ($eventId <= 0) {
            $this->addFlash('danger', trans('events.messages.invalid_request'));
            $this->redirect('/events');
            return;
        }

        $user = $this->userService->find((int)$_SESSION['user_id']);
        if (!$user) {
            $this->addFlash('danger', trans('events.messages.unauthorized'));
            $this->redirect('/login');
            return;
        }

        // Permission check (admin / creator / category-manager / CAPTAIN on
        // non-unit-role). Redirects internally on failure.
        $event = $this->getEventAndCheckPerms($eventId, $user);

        // Org-level prerequisite: Star Comms must be active org-wide.
        $starCommsService = new \App\Service\StarCommsService();
        if (!$starCommsService->isNetGenerationActive()) {
            $this->addFlash('warning', trans('events.errors.starcomms_org_disabled'));
            $this->redirect('/events/show?id=' . $eventId);
            return;
        }

        // Guard: cannot toggle an event that has already ended.
        if ($event['end_time'] !== null && strtotime((string)$event['end_time']) <= time()) {
            $this->addFlash('danger', trans('events.errors.event_ended_toggle'));
            $this->redirect('/events/show?id=' . $eventId);
            return;
        }

        // Read the current flag and flip it.
        $eventSquadService = new \App\Service\EventSquadService();
        $currentlyEnabled = $eventSquadService->isEventStarCommsEnabled($eventId);
        $newEnabled = !$currentlyEnabled;

        try {
            $result = $eventSquadService->setEventStarCommsEnabled($eventId, $newEnabled);
            if (!$result['ok']) {
                $this->addFlash('danger', trans('events.errors.starcomms_toggle_failed'));
            } else {
                if ($newEnabled) {
                    $this->addFlash('success', trans('events.starcomms_enabled_flash'));
                } else {
                    $this->addFlash('success', trans('events.starcomms_disabled_flash'));
                    // Non-fatal sweep warnings (net API failures) — the flag
                    // and DB state are consistent regardless.
                    if (!empty($result['warnings'])) {
                        $this->addFlash('warning', trans('events.starcomms_sweep_partial'));
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('[StarComms] toggleStarcomms failed for event ' . $eventId . ': ' . $e->getMessage());
            $this->addFlash('danger', trans('events.errors.starcomms_toggle_failed'));
        }

        $this->redirect('/events/show?id=' . $eventId);
    }
}
