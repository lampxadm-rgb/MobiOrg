<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\EventContextTrait;
use App\Model\User;
use App\Service\AuthService;
use App\Service\EventService;
use App\Service\EventStarCommsExternalService;
use App\Service\EventSquadService;
use App\Service\StarCommsService;

/**
 * HTMX controller for the Star Comms external-org relay panel.
 *
 * Manually-registered external (non-portal) orgs participating in an
 * event's Star Comms relay: register by Discord guild ID, share the shard
 * launcher link, assign/remove members (Discord user snowflakes) on the
 * event's existing nets. Available on ANY event with Star Comms active
 * (org Premium + per-event use_starcomms toggle) — not only shared events.
 *
 * All actions render the same partial (HTMX outerHTML swap of
 * #external-orgs-container), mirroring EventSquadController::renderSquadsList.
 * Permissions: getEventAndCheckPerms (admin / creator / category-manager /
 * CAPTAIN on non-unit-role events).
 */
class EventStarCommsExternalController extends Controller
{
    use EventContextTrait;

    private ?User $user;
    private EventService $eventService;
    private EventSquadService $eventSquadService;

    public function __construct()
    {
        $auth = new AuthService();
        $this->user = $auth->getCurrentUser();

        $this->eventService = new EventService();
        $this->eventSquadService = new EventSquadService();

        if (!$this->user) {
            $this->redirect('/login');
            exit;
        }
    }

    /**
     * GET — lazy-load panel + target of every POST re-render.
     */
    public function panel(): void
    {
        $eventId = $this->getQueryInt('event_id');
        $event = $this->getEventAndCheckPerms($eventId, $this->user);
        $this->renderExternalOrgsPartial((int)$event['id']);
    }

    /**
     * POST — register an external org (guild ID + name).
     */
    public function add(): void
    {
        $eventId = $this->getQueryInt('event_id', $this->getInt('event_id'));
        $event = $this->getEventAndCheckPerms($eventId, $this->user);

        $service = new EventStarCommsExternalService();
        $result = $service->addExternalOrg(
            (int)$event['id'],
            $this->getPostString('guild_id'),
            $this->getPostString('org_name'),
            (int)$this->user->id
        );

        if ($result['ok']) {
            $this->addFlash('success', trans('events.external_orgs.added'));
        } else {
            $this->addFlash('danger', trans($result['error'] ?? 'events.external_orgs.errors.save_failed'));
        }

        $this->renderExternalOrgsPartial((int)$event['id']);
    }

    /**
     * POST — remove an external org (unassigns all its members first).
     */
    public function remove(): void
    {
        $eventId = $this->getQueryInt('event_id', $this->getInt('event_id'));
        $event = $this->getEventAndCheckPerms($eventId, $this->user);
        $orgId = $this->getInt('org_id');

        $service = new EventStarCommsExternalService();
        if ($orgId > 0 && $service->removeExternalOrg((int)$event['id'], $orgId)) {
            $this->addFlash('success', trans('events.external_orgs.removed'));
        } else {
            $this->addFlash('danger', trans('events.external_orgs.errors.not_found'));
        }

        $this->renderExternalOrgsPartial((int)$event['id']);
    }

    /**
     * POST — assign an external member to an event net.
     */
    public function assign(): void
    {
        $eventId = $this->getQueryInt('event_id', $this->getInt('event_id'));
        $event = $this->getEventAndCheckPerms($eventId, $this->user);

        $service = new EventStarCommsExternalService();
        $result = $service->assignMember(
            (int)$event['id'],
            $this->getInt('org_id'),
            $this->getPostString('discord_id'),
            $this->getPostString('net_uid'),
            (int)$this->user->id
        );

        if ($result['ok']) {
            $this->addFlash('success', trans('events.external_orgs.assigned'));
        } else {
            $this->addFlash('danger', trans($result['error'] ?? 'events.external_orgs.errors.api_failed'));
        }

        $this->renderExternalOrgsPartial((int)$event['id']);
    }

    /**
     * POST — unassign a tracked member assignment.
     */
    public function unassign(): void
    {
        $eventId = $this->getQueryInt('event_id', $this->getInt('event_id'));
        $event = $this->getEventAndCheckPerms($eventId, $this->user);
        $assignmentId = $this->getInt('assignment_id');

        $service = new EventStarCommsExternalService();
        if ($assignmentId > 0 && $service->unassignMember((int)$event['id'], $assignmentId)) {
            $this->addFlash('success', trans('events.external_orgs.unassigned'));
        } else {
            $this->addFlash('danger', trans('events.external_orgs.errors.not_found'));
        }

        $this->renderExternalOrgsPartial((int)$event['id']);
    }

    /**
     * Shared partial renderer: gathers panel data and requires the partial.
     * The partial is the HTMX response — it swaps #external-orgs-container
     * via outerHTML, so POST actions re-render the same fragment.
     */
    private function renderExternalOrgsPartial(int $eventId): void
    {
        $service = new EventStarCommsExternalService();
        $starCommsService = new StarCommsService();

        $orgs = $service->getExternalOrgs($eventId);
        $netOptions = $service->getEventNetOptions($eventId);
        $rosterOperators = $starCommsService->getRosterOperators();
        $launcher = $service->ensureLauncherLink($eventId);
        $starCommsActive = $starCommsService->isNetGenerationActive()
            && $this->eventSquadService->isEventStarCommsEnabled($eventId);
        $eventEnded = false;
        $event = $this->getEventService()->getEventById($eventId);
        if ($event && !empty($event['end_time']) && strtotime((string)$event['end_time']) <= time()) {
            $eventEnded = true;
        }

        require __DIR__ . '/../../templates/events/partials/external_orgs.php';
    }
}