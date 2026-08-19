<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Enum\SystemRole;
use App\Service\CollabClientService;
use App\Service\EventCollabService;
use App\Service\EventService;
use App\Service\LoggerService;
use App\Service\NotificationService;

/**
 * AdminCollabController — Organization collaboration management page.
 *
 * Lets the org admin configure collaboration availability (visibility,
 * shared resources), manage the friend list, and send / respond to
 * collaboration requests. All data is stored in the portal's collab_db
 * (accessed via CollabClientService → portal API); nothing is persisted in
 * the local container database except user notifications.
 *
 * Routes:
 *   GET  /admin/collaboration               — main page
 *   POST /admin/collaboration/settings       — save settings
 *   POST /admin/collaboration/friends/invite — invite a friend by slug
 *   POST /admin/collaboration/friends/respond— accept/decline invitation
 *   POST /admin/collaboration/friends/remove — remove a friend
 *   POST /admin/collaboration/requests/create — create a request
 *   POST /admin/collaboration/requests/respond — respond to a request
 *   GET  /admin/collaboration/requests/incoming-widget — HTMX partial
 */
class AdminCollabController extends Controller
{
    private CollabClientService $collab;
    private ?EventCollabService $eventCollab = null;

    public function __construct()
    {
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/login');
        }
        $this->collab = new CollabClientService();
    }

    /**
     * Lazy-get the EventCollabService client.
     */
    private function eventCollab(): EventCollabService
    {
        return $this->eventCollab ??= new EventCollabService();
    }

    /**
     * Guard: only admins may access collaboration settings.
     */
    protected function enforceAdmin(): void
    {
        if (!user_can(SystemRole::ADMIN)) {
            $this->addFlash('danger', trans('admin.errors.access_denied'));
            $this->redirect('/');
            exit;
        }
    }

    /**
     * GET /admin/collaboration — main page (settings + friends + requests).
     */
    public function index(): void
    {
        $this->enforceAdmin();

        $settings     = $this->collab->getSettings();
        $friends      = $this->collab->listFriends();
        $discovery    = $this->collab->discovery();
        $invitable    = $this->collab->invitableOrgs();
        $incoming     = $this->collab->listIncomingRequests(false);
        $outgoing     = $this->collab->listOutgoingRequests();
        $pendingCount = $this->collab->countPendingRequests();

        // Event shares
        $eventCollab   = $this->eventCollab();
        $incomingShares = $eventCollab->listIncomingEventShares(false);
        $outgoingShares = $eventCollab->listOutgoingEventShares();
        $pendingShareCount = $eventCollab->countPendingEventShares();
        $acceptedShares = $eventCollab->listAcceptedIncomingShares();

        // Star Comms Premium status for the settings checkbox gate
        $starcommsPremium = false;
        if (class_exists(\App\Service\StarCommsService::class)) {
            $starcommsPremium = (new \App\Service\StarCommsService())->isNetGenerationActive();
        }

        $this->render('admin/collaboration', [
            'pageTitle'    => trans('admin_collab.title'),
            'settings'     => $settings,
            'friends'      => $friends['friends'] ?? [],
            'discovery'    => $discovery['orgs'] ?? [],
            'invitable'    => $invitable['orgs'] ?? [],
            'incoming'     => $incoming['requests'] ?? [],
            'outgoing'     => $outgoing['requests'] ?? [],
            'pendingCount' => $pendingCount,
            'portalReachable' => $settings !== null,
            'incomingEventShares'  => $incomingShares['shares'] ?? [],
            'outgoingEventShares'  => $outgoingShares['shares'] ?? [],
            'pendingShareCount'    => $pendingShareCount,
            'acceptedEventShares'  => $acceptedShares['shares'] ?? [],
            'starcommsPremium'      => $starcommsPremium,
        ]);
    }

    /**
     * POST /admin/collaboration/settings — save collaboration settings.
     */
    public function saveSettings(): void
    {
        $this->enforceAdmin();
        if (!$this->isPost()) {
            return;
        }

        $visibility       = $this->getPostString('visibility', 'closed');
        $shareWarehouses  = isset($_POST['share_warehouses']);
        $shareTrade       = isset($_POST['share_trade']);
        $shareEvents      = isset($_POST['share_events']);
        // share_starcomms is gated by Premium on the UI (disabled checkbox).
        // If Premium is not active, force it off so a stale POST value or a
        // re-enabled checkbox (Premium dropped) cannot keep it true.
        $starcommsPremium = false;
        if (class_exists(\App\Service\StarCommsService::class)) {
            $starcommsPremium = (new \App\Service\StarCommsService())->isNetGenerationActive();
        }
        $shareStarcomms   = $starcommsPremium && isset($_POST['share_starcomms']);
        $sharedWarehouses = $_POST['shared_warehouses'] ?? [];
        $description      = $this->getPostString('description', '');

        if (!is_array($sharedWarehouses)) {
            $sharedWarehouses = [];
        }

        $logger = new LoggerService();
        $logger->info('ADMIN', 'Updated collaboration settings', [
            'visibility'        => $visibility,
            'share_warehouses'  => $shareWarehouses,
            'share_trade'       => $shareTrade,
            'share_events'      => $shareEvents,
            'share_starcomms'   => $shareStarcomms,
            'shared_warehouses' => $sharedWarehouses,
        ]);

        $result = $this->collab->updateSettings([
            'visibility'        => $visibility,
            'share_warehouses'  => $shareWarehouses,
            'share_trade'       => $shareTrade,
            'share_events'      => $shareEvents,
            'share_starcomms'   => $shareStarcomms,
            'shared_warehouses' => $sharedWarehouses,
            'description'       => $description,
        ]);

        if ($result !== null && !isset($result['error'])) {
            $this->addFlash('success', trans('admin_collab.settings_saved'));
        } else {
            $this->addFlash('danger', trans('admin_collab.settings_save_failed'));
        }

        $this->redirect('/admin/collaboration');
    }

    /**
     * POST /admin/collaboration/friends/invite — invite a friend by slug.
     */
    public function inviteFriend(): void
    {
        $this->enforceAdmin();
        if (!$this->isPost()) {
            return;
        }

        $slug = $this->getPostString('friend_slug', '');
        if ($slug === '') {
            $this->addFlash('danger', trans('admin_collab.invalid_friend_slug'));
            $this->redirect('/admin/collaboration');
        }

        $result = $this->collab->inviteFriendBySlug($slug);
        if ($result !== null && !isset($result['error'])) {
            $this->addFlash('success', trans('admin_collab.invite_sent'));
        } else {
            $msg = $result['error'] ?? trans('admin_collab.invite_failed');
            $this->addFlash('danger', $msg);
        }

        $this->redirect('/admin/collaboration');
    }

    /**
     * POST /admin/collaboration/friends/respond — accept/decline invitation.
     */
    public function respondToInvitation(): void
    {
        $this->enforceAdmin();
        if (!$this->isPost()) {
            return;
        }

        $friendOrgId = $this->getInt('friend_org_id', 0);
        $action      = $this->getPostString('action', '');

        if ($friendOrgId <= 0 || !in_array($action, ['accept', 'decline'], true)) {
            $this->addFlash('danger', trans('admin_collab.invalid_response'));
            $this->redirect('/admin/collaboration');
        }

        $result = $this->collab->respondToInvitation($friendOrgId, $action);
        if ($result !== null && !isset($result['error'])) {
            $key = $action === 'accept' ? 'admin_collab.invite_accepted' : 'admin_collab.invite_declined';
            $this->addFlash('success', trans($key));
        } else {
            $this->addFlash('danger', trans('admin_collab.invite_response_failed'));
        }

        $this->redirect('/admin/collaboration');
    }

    /**
     * POST /admin/collaboration/friends/remove — remove a friend.
     */
    public function removeFriend(): void
    {
        $this->enforceAdmin();
        if (!$this->isPost()) {
            return;
        }

        $friendOrgId = $this->getInt('friend_org_id', 0);
        if ($friendOrgId <= 0) {
            $this->addFlash('danger', trans('admin_collab.invalid_friend_org_id'));
            $this->redirect('/admin/collaboration');
        }

        $result = $this->collab->removeFriend($friendOrgId);
        if ($result !== null && !isset($result['error'])) {
            $this->addFlash('success', trans('admin_collab.friend_removed'));
        } else {
            $this->addFlash('danger', trans('admin_collab.friend_remove_failed'));
        }

        $this->redirect('/admin/collaboration');
    }

    /**
     * POST /admin/collaboration/requests/create — create a collaboration request.
     */
    public function createRequest(): void
    {
        $this->enforceAdmin();
        if (!$this->isPost()) {
            return;
        }

        $toOrgId     = $this->getInt('to_org_id', 0);
        $isBroadcast = isset($_POST['is_broadcast']) || $toOrgId === 0;
        $requestType = $this->getPostString('request_type', 'general');
        $message     = $this->getPostString('message', '');

        $data = [
            'request_type' => $requestType,
            'message'      => $message,
        ];
        // to_org_id = null signals a broadcast to the portal
        $data['to_org_id'] = $isBroadcast ? null : $toOrgId;

        $result = $this->collab->createRequest($data);
        if ($result !== null && !isset($result['error'])) {
            $this->addFlash('success', trans('admin_collab.request_sent'));
        } else {
            $msg = $result['error'] ?? trans('admin_collab.request_failed');
            $this->addFlash('danger', $msg);
        }

        $this->redirect('/admin/collaboration');
    }

    /**
     * POST /admin/collaboration/requests/respond — respond to a request.
     */
    public function respondToRequest(): void
    {
        $this->enforceAdmin();
        if (!$this->isPost()) {
            return;
        }

        $requestId = $this->getInt('request_id', 0);
        $response   = $this->getPostString('response', '');
        $message    = $this->getPostString('response_message', '');

        if ($requestId <= 0 || !in_array($response, ['accepted', 'declined'], true)) {
            $this->addFlash('danger', trans('admin_collab.invalid_response'));
            $this->redirect('/admin/collaboration');
        }

        $result = $this->collab->respondToRequest($requestId, $response, $message);
        if ($result !== null && !isset($result['error'])) {
            $key = $response === 'accepted' ? 'admin_collab.request_accepted' : 'admin_collab.request_declined';
            $this->addFlash('success', trans($key));
        } else {
            $this->addFlash('danger', trans('admin_collab.request_response_failed'));
        }

        $this->redirect('/admin/collaboration');
    }

    /**
     * GET /admin/collaboration/requests/incoming-widget — HTMX polling partial.
     *
     * Polls the portal for newly-notified requests (mark_notified=1), and for
     * each new request generates a local notification + Web Push to org admins.
     * Returns a badge partial showing the pending count.
     */
    public function incomingWidget(): void
    {
        $this->enforceAdmin();

        // Poll for newly-notified requests (portal marks notified_at atomically)
        $newRequests = $this->collab->listIncomingRequests(true);
        $newList = $newRequests['requests'] ?? [];

        if (!empty($newList)) {
            $notificationService = new NotificationService();
            foreach ($newList as $req) {
                $fromName = $req['from_org']['name'] ?? trans('admin_collab.unknown_org');
                $typeLabel = trans('admin_collab.request_type_' . ($req['request_type'] ?? 'general'));
                $link = '/admin/collaboration';
                $msg = trans('admin_collab.notification_new_request', [
                    'org' => $fromName,
                    'type' => $typeLabel,
                ]);
                $notificationService->notifyRole(SystemRole::ADMIN, $msg, $link, true);
            }
        }

        $pendingCount = $this->collab->countPendingRequests();
        $this->renderPartial('admin/_collab_widget', [
            'pendingCount' => $pendingCount,
        ]);
    }

    // -------------------------------------------------------------------------
    // Event Sharing
    // -------------------------------------------------------------------------

    /**
     * POST /admin/collaboration/events/share — create an event share.
     *
     * Body: event_id, to_org_ids[] (empty=broadcast), message
     */
    public function createEventShare(): void
    {
        $this->enforceAdmin();
        if (!$this->isPost()) {
            return;
        }

        $eventId = $this->getInt('event_id', 0);
        if ($eventId <= 0) {
            $this->addFlash('danger', trans('admin_collab.event_share_failed'));
            $this->redirect('/admin/collaboration');
        }

        $eventService = new EventService();
        $event = $eventService->getEventById($eventId);
        if ($event === null) {
            $this->addFlash('danger', trans('admin_collab.event_share_failed'));
            $this->redirect('/admin/collaboration');
        }

        $toOrgIds = $_POST['to_org_ids'] ?? [];
        if (!is_array($toOrgIds)) {
            $toOrgIds = [];
        }
        $toOrgIds = array_values(array_filter(array_map('intval', $toOrgIds), fn($v) => $v > 0));
        $isBroadcast = isset($_POST['is_broadcast']) || empty($toOrgIds);
        if ($isBroadcast) {
            $toOrgIds = [];
        }

        $message = $this->getPostString('message', '');

        // Build event_data snapshot
        $eventData = $this->buildEventDataSnapshot($event, $eventService);

        // Determine Star Comms availability. The sender does NOT auto-claim
        // host — the relay host is chosen manually by any participating org
        // (sender or recipient) that has Star Comms Premium + share_starcomms
        // enabled, via the "Claim Host" button. starcommsAvailable just marks
        // the share as "Star Comms relay is possible".
        $starcommsAvailable = false;
        $starcommsHostOrgId = null;   // stays null — no auto-host
        $starcommsHostOrgName = null;
        if (class_exists(\App\Service\StarCommsService::class)) {
            $sc = new \App\Service\StarCommsService();
            if ($sc->isNetGenerationActive()) {
                $starcommsAvailable = true;
            }
        }

        $originalEventRef = (string)$eventId;

        $result = $this->eventCollab()->createEventShare(
            $toOrgIds,
            $eventData,
            $message,
            $starcommsAvailable,
            $starcommsHostOrgId,
            $starcommsHostOrgName,
            $originalEventRef
        );

        if ($result !== null && !isset($result['error'])) {
            // Mark the original event with the collab_share_id so the event
            // page can render the cross-org participants section. Use the id
            // of the first created share (broadcast = single row with
            // to_org_id=NULL; targeted = one row per target, all sharing the
            // same original event — we store the first share id as the link).
            $shares = $result['shares'] ?? [];
            if (!empty($shares) && !empty($shares[0]['id'])) {
                $this->markEventAsSharedOriginal($eventId, (int)$shares[0]['id']);
            }
            $this->addFlash('success', trans('admin_collab.event_share_sent'));
        } else {
            $msg = $result['error'] ?? trans('admin_collab.event_share_failed');
            $this->addFlash('danger', $msg);
        }

        $this->redirect('/events/show?id=' . $eventId);
    }

    /**
     * POST /admin/collaboration/events/cancel — cancel outgoing share.
     */
    public function cancelEventShare(): void
    {
        $this->enforceAdmin();
        if (!$this->isPost()) {
            return;
        }

        $shareId = $this->getInt('share_id', 0);
        if ($shareId <= 0) {
            $this->addFlash('danger', trans('admin_collab.event_share_cancel_failed'));
            $this->redirect('/admin/collaboration');
        }

        $result = $this->eventCollab()->cancelEventShare($shareId);
        if ($result !== null && !isset($result['error'])) {
            $this->addFlash('success', trans('admin_collab.event_share_cancelled'));
        } else {
            $this->addFlash('danger', trans('admin_collab.event_share_cancel_failed'));
        }

        // Redirect back to the event show page if event_id is provided,
        // otherwise to the collaboration page.
        $eventId = $this->getInt('event_id', 0);
        if ($eventId > 0) {
            $this->redirect('/events/show?id=' . $eventId);
        }
        $this->redirect('/admin/collaboration');
    }

    /**
     * POST /admin/collaboration/events/cancel-org — cancel a single targeted
     * share for a specific recipient org (granular cancel from the event page).
     *
     * Body: share_id, to_org_id, event_id
     */
    public function cancelEventShareForOrg(): void
    {
        $this->enforceAdmin();
        if (!$this->isPost()) {
            return;
        }

        $shareId = $this->getInt('share_id', 0);
        $toOrgId = $this->getInt('to_org_id', 0);
        $eventId = $this->getInt('event_id', 0);

        if ($shareId <= 0 || $toOrgId <= 0) {
            $this->addFlash('danger', trans('admin_collab.event_share_cancel_org_failed'));
            if ($eventId > 0) {
                $this->redirect('/events/show?id=' . $eventId);
            }
            $this->redirect('/admin/collaboration');
        }

        $result = $this->eventCollab()->cancelEventShareForOrg($shareId, $toOrgId);
        if ($result !== null && !isset($result['error'])) {
            $this->addFlash('success', trans('admin_collab.event_share_cancel_org_success'));
        } else {
            $this->addFlash('danger', $result['error'] ?? trans('admin_collab.event_share_cancel_org_failed'));
        }

        if ($eventId > 0) {
            $this->redirect('/events/show?id=' . $eventId);
        }
        $this->redirect('/admin/collaboration');
    }

    /**
     * POST /admin/collaboration/events/{share_id}/accept — accept incoming share.
     *
     * Body: share_id, category_id (local category selection)
     */
    public function acceptEventShare(): void
    {
        $this->enforceAdmin();
        if (!$this->isPost()) {
            return;
        }

        $shareId = $this->getInt('share_id', 0);
        $categoryId = $this->getInt('category_id', 0);
        if ($shareId <= 0 || $categoryId <= 0) {
            $this->addFlash('danger', trans('admin_collab.event_share_accept_failed'));
            $this->redirect('/admin/collaboration');
        }

        // Resolve category name
        $eventCategoryService = new \App\Service\EventCategoryService();
        $category = $eventCategoryService->getById($categoryId);
        $categoryName = $category ? $category->category : 'Unknown';

        // Accept the share on the portal
        $result = $this->eventCollab()->acceptEventShare($shareId, $categoryName, '');
        if ($result === null || isset($result['error']) || !isset($result['event_data'])) {
            $msg = $result['error'] ?? trans('admin_collab.event_share_accept_failed');
            $this->addFlash('danger', $msg);
            $this->redirect('/admin/collaboration');
        }

        $eventData = $result['event_data'];

        // Map event_data to local event fields
        $localData = $this->mapEventDataToLocal($eventData, $categoryId);

        // Create local event
        $eventService = new EventService();
        $creatorId = (int)($_SESSION['user_id'] ?? 0);
        $localEventId = $eventService->createEvent($localData, $creatorId);

        if ($localEventId > 0) {
            // Set collab_share_id and is_shared_copy
            $this->markEventAsSharedCopy($localEventId, $shareId);

            // Push initial participant count (0 — no signups yet)
            $this->eventCollab()->updateParticipants($shareId, 0);

            // Backfill the local_event_ref on the portal so the
            // "Accepted Event Shares" card can link back to the local event.
            // (The accept call above sent an empty ref because the local id
            // did not exist yet.)
            $this->eventCollab()->updateEventShareLocalRef($shareId, 'event:' . $localEventId);

            $this->addFlash('success', trans('admin_collab.event_share_accepted'));
            $this->redirect('/events/show?id=' . $localEventId);
        } else {
            $this->addFlash('danger', trans('admin_collab.event_share_accept_failed'));
            $this->redirect('/admin/collaboration');
        }
    }

    /**
     * POST /admin/collaboration/events/{share_id}/decline — decline incoming share.
     */
    public function declineEventShare(): void
    {
        $this->enforceAdmin();
        if (!$this->isPost()) {
            return;
        }

        $shareId = $this->getInt('share_id', 0);
        if ($shareId <= 0) {
            $this->addFlash('danger', trans('admin_collab.event_share_decline_failed'));
            $this->redirect('/admin/collaboration');
        }

        $message = $this->getPostString('message', '');
        $result = $this->eventCollab()->declineEventShare($shareId, $message);
        if ($result !== null && !isset($result['error'])) {
            $this->addFlash('success', trans('admin_collab.event_share_declined'));
        } else {
            $this->addFlash('danger', trans('admin_collab.event_share_decline_failed'));
        }

        $this->redirect('/admin/collaboration');
    }

    /**
     * POST /admin/collaboration/events/{share_id}/withdraw — withdraw accepted share.
     */
    public function withdrawEventShare(): void
    {
        $this->enforceAdmin();
        if (!$this->isPost()) {
            return;
        }

        $shareId = $this->getInt('share_id', 0);
        $eventId = $this->getInt('event_id', 0);
        if ($shareId <= 0) {
            $this->addFlash('danger', trans('admin_collab.event_share_withdraw_failed'));
            $this->redirect('/admin/collaboration');
        }

        // Defense-in-depth: reject withdrawal of past/expired events. The
        // template already hides the Withdraw button when the event has ended,
        // but this server-side guard prevents direct POST attempts on expired
        // shared copies.
        if ($eventId > 0) {
            $eventService = new EventService();
            $event = $eventService->getEventById($eventId);
            if ($event !== null
                && !empty($event['end_time'])
                && strtotime((string)$event['end_time']) <= time()
            ) {
                $this->addFlash('danger', trans('admin_collab.event_share_withdraw_ended'));
                $this->redirect('/events/show?id=' . $eventId);
            }
        }

        $result = $this->eventCollab()->withdrawEventShare($shareId);
        if ($result !== null && !isset($result['error'])) {
            $this->addFlash('success', trans('admin_collab.event_share_withdrawn'));
        } else {
            $this->addFlash('danger', trans('admin_collab.event_share_withdraw_failed'));
        }

        $this->redirect('/admin/collaboration');
    }

    /**
     * GET /admin/collaboration/events/incoming-widget — HTMX polling widget.
     */
    public function eventSharesWidget(): void
    {
        $this->enforceAdmin();

        // Poll for newly-notified event shares
        $newShares = $this->eventCollab()->listIncomingEventShares(true);
        $newList = $newShares['shares'] ?? [];

        if (!empty($newList)) {
            $notificationService = new NotificationService();
            foreach ($newList as $share) {
                $fromName = $share['from_org']['name'] ?? trans('admin_collab.unknown_org');
                $title = $share['event_data']['title'] ?? '';
                $msg = trans('admin_collab.event_share_notification', [
                    'org' => $fromName,
                    'title' => $title,
                ]);
                $notificationService->notifyRole(SystemRole::ADMIN, $msg, '/admin/collaboration', true);
            }
        }

        $pendingShareCount = $this->eventCollab()->countPendingEventShares();
        $this->renderPartial('admin/_event_collab_widget', [
            'pendingShareCount' => $pendingShareCount,
        ]);
    }

    /**
     * GET /admin/collaboration/events/{share_id}/participants — HTMX partial.
     */
    public function eventShareParticipants(): void
    {
        $this->enforceAdmin();
        $shareId = $this->getInt('share_id', 0);
        if ($shareId <= 0) {
            $this->jsonResponse(['participants' => []]);
        }

        $result = $this->eventCollab()->getEventShareParticipants($shareId);
        $participants = $result['participants'] ?? [];
        $this->renderPartial('events/partials/_collab_participants', [
            'participants' => $participants,
            'shareId' => $shareId,
        ]);
    }

    /**
     * POST /admin/collaboration/events/{share_id}/sync — manual sync trigger.
     */
    public function syncEventShareData(): void
    {
        $this->enforceAdmin();
        if (!$this->isPost()) {
            return;
        }

        $shareId = $this->getInt('share_id', 0);
        $eventId = $this->getInt('event_id', 0);
        if ($shareId <= 0 || $eventId <= 0) {
            $this->addFlash('danger', trans('admin_collab.event_share_sync_failed'));
            $this->redirect('/admin/collaboration');
        }

        $eventService = new EventService();
        $event = $eventService->getEventById($eventId);
        if ($event === null) {
            $this->addFlash('danger', trans('admin_collab.event_share_sync_failed'));
            $this->redirect('/admin/collaboration');
        }

        // Fetch the share detail directly by id (works for both sender and
        // recipient, regardless of status — accepted shares are neither in
        // the pending-incoming list nor the outgoing list for the recipient).
        $detail = $this->eventCollab()->getEventShareDetail($shareId);
        $targetShare = $detail['share'] ?? null;

        if ($targetShare === null || !isset($targetShare['event_data'])) {
            $this->addFlash('danger', trans('admin_collab.event_share_sync_failed'));
            $this->redirect('/admin/collaboration');
        }

        $eventData = $targetShare['event_data'];

        // Update local event with synced data
        $this->syncLocalEventFromEventData($eventService, $eventId, $eventData, $shareId);

        $this->addFlash('success', trans('admin_collab.event_share_synced'));
        $this->redirect('/events/show?id=' . $eventId);
    }

    /**
     * POST /admin/collaboration/events/claim-host — claim Star Comms hosting
     * for a shared event. Only available to orgs with Star Comms Premium
     * (isNetGenerationActive) and share_starcomms enabled in collab settings.
     * First-come-first-served on the portal side; if the current host has
     * lost share_starcomms eligibility the claim overrides (defense-in-depth).
     */
    public function claimStarCommsHost(): void
    {
        $this->enforceAdmin();
        if (!$this->isPost()) {
            return;
        }

        $shareId = $this->getInt('share_id', 0);
        if ($shareId <= 0) {
            $this->addFlash('danger', trans('admin_collab.event_share_claim_failed'));
            $this->redirect('/admin/collaboration');
        }

        // Gate: must have Star Comms Premium active locally
        if (!class_exists(\App\Service\StarCommsService::class)) {
            $this->addFlash('danger', trans('admin_collab.starcomms_not_premium'));
            $this->redirect('/admin/collaboration');
        }
        $sc = new \App\Service\StarCommsService();
        if (!$sc->isNetGenerationActive()) {
            $this->addFlash('danger', trans('admin_collab.starcomms_not_premium'));
            $this->redirect('/admin/collaboration');
        }

        // Gate: must have share_starcomms enabled in collab settings
        $settings = $this->collab->getSettings();
        if (empty($settings['share_starcomms'])) {
            $this->addFlash('danger', trans('admin_collab.starcomms_share_disabled'));
            $this->redirect('/admin/collaboration');
        }

        $result = $this->eventCollab()->claimStarCommsHost($shareId);
        if ($result !== null && !isset($result['error'])) {
            $this->addFlash('success', trans('admin_collab.starcomms_host_claimed'));
        } else {
            $msg = $result['error'] ?? trans('admin_collab.event_share_claim_failed');
            $this->addFlash('danger', $msg);
        }

        $this->redirect('/admin/collaboration');
    }

    // -------------------------------------------------------------------------
    // Event Share helpers
    // -------------------------------------------------------------------------

    /**
     * Build a portable event_data snapshot from a local event.
     */
    private function buildEventDataSnapshot(array $event, EventService $eventService): array
    {
        $imageBase64 = null;
        if (!empty($event['image'])) {
            // image is stored as bytea — convert to base64
            $raw = $this->byteaToBinary($event['image']);
            if ($raw !== null) {
                $imageBase64 = base64_encode($raw);
            }
        }

        // Build vehicle list from assignments
        $vehicleList = $this->buildVehicleList($eventService, (int)$event['id']);

        return [
            'title'             => $event['name'] ?? '',
            'description'       => $event['description'] ?? '',
            'image_base64'      => $imageBase64,
            'start_time'        => $event['start_time'] ?? null,
            'end_time'          => $event['end_time'] ?? null,
            'location_type'     => $event['location_type'] ?? null,
            'location_name'     => $event['location_name'] ?? null,
            'vehicle_list'      => $vehicleList,
        ];
    }

    /**
     * Convert a PostgreSQL bytea value (hex format or raw) to binary string.
     */
    private function byteaToBinary($value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value)) {
            if (str_starts_with($value, '\x')) {
                return hex2bin(substr($value, 2));
            }
            return $value;
        }
        if (is_resource($value)) {
            return stream_get_contents($value);
        }
        return null;
    }

    /**
     * Build vehicle list from event assignments (vehicle names + counts, no user info).
     */
    private function buildVehicleList(EventService $eventService, int $eventId): array
    {
        $assignments = $eventService->getGeneratedAssignmentsData($eventId);
        $vehicleCounts = [];
        foreach ($assignments as $a) {
            $name = $a['vehicle_name'] ?? '';
            if ($name === '') {
                continue;
            }
            if (!isset($vehicleCounts[$name])) {
                $vehicleCounts[$name] = 0;
            }
            $vehicleCounts[$name]++;
        }
        $list = [];
        foreach ($vehicleCounts as $name => $count) {
            $list[] = ['vehicle_name' => $name, 'count' => $count];
        }
        return $list;
    }

    /**
     * Map event_data from portal to local event fields for createEvent().
     */
    private function mapEventDataToLocal(array $eventData, int $categoryId): array
    {
        // Decode image base64 to bytea hex format
        $imageBlob = null;
        if (!empty($eventData['image_base64'])) {
            $rawBytes = base64_decode($eventData['image_base64']);
            if ($rawBytes !== false) {
                $imageBlob = '\x' . bin2hex($rawBytes);
            }
        }

        // Resolve location by name
        $locationType = null;
        $locationId = null;
        if (!empty($eventData['location_name'])) {
            $resolved = $this->resolveLocationByName($eventData['location_name'], $eventData['location_type'] ?? null);
            if ($resolved !== null) {
                $locationType = $resolved['type'];
                $locationId = $resolved['id'];
            }
        }

        return [
            'name'          => $eventData['title'] ?? 'Shared Event',
            'category'      => $categoryId,
            'entity_type'   => 3, // External
            'description'   => $eventData['description'] ?? null,
            'start_time'    => $eventData['start_time'] ?? date('Y-m-d H:i:s'),
            'end_time'      => $eventData['end_time'] ?? null,
            'location_type' => $locationType,
            'location_id'   => $locationId,
            'image'         => $imageBlob,
            'sell_group'    => 0,
        ];
    }

    /**
     * Resolve a location by name, searching cities, stations, and outposts.
     *
     * @return array{type: string, id: int}|null
     */
    private function resolveLocationByName(string $name, ?string $hintType = null): ?array
    {
        $db = \App\Core\Database::getInstance()->getConnection();

        // All locations are now in the unified scw_locations table.
        // The type hint is used to filter by type_name for better matching.
        $searchOrder = $hintType
            ? [[$hintType, $this->locationTypeFilter($hintType)]]
            : [['landing_zone', 'LandingZone'], ['outpost', null]];

        foreach ($searchOrder as [$type, $typeFilter]) {
            $sql = "SELECT id FROM scw_locations WHERE name ILIKE :name";
            $params = [':name' => $name];
            if ($typeFilter !== null) {
                $sql .= " AND type_name ILIKE :type_filter";
                $params[':type_filter'] = '%' . $typeFilter . '%';
            }
            $sql .= " LIMIT 1";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                return ['type' => $type, 'id' => (int)$id];
            }
        }
        return null;
    }

    /**
     * Get the wiki type_name filter for a location type.
     */
    private function locationTypeFilter(string $type): ?string
    {
        return match ($type) {
            'landing_zone' => 'LandingZone',
            'outpost' => null,
            default => null,
        };
    }

    /**
     * Mark a local event as a shared copy.
     */
    private function markEventAsSharedCopy(int $eventId, int $shareId): void
    {
        $db = \App\Core\Database::getInstance()->getConnection();
        $stmt = $db->prepare(
            'UPDATE discord_events
             SET collab_share_id = :share_id, is_shared_copy = 1, collab_last_sync = NOW()
             WHERE id = :event_id'
        );
        $stmt->execute([':share_id' => $shareId, ':event_id' => $eventId]);
    }

    /**
     * Mark an event as the ORIGINAL sender of a collab share (is_shared_copy=0,
     * but collab_share_id set so the event page can render the cross-org
     * participants section). Idempotent — safe to call again on re-share.
     */
    private function markEventAsSharedOriginal(int $eventId, int $shareId): void
    {
        $db = \App\Core\Database::getInstance()->getConnection();
        $stmt = $db->prepare(
            'UPDATE discord_events
             SET collab_share_id = :share_id
             WHERE id = :event_id'
        );
        $stmt->execute([':share_id' => $shareId, ':event_id' => $eventId]);
    }

    /**
     * Sync local event metadata from portal event_data.
     */
    private function syncLocalEventFromEventData(EventService $eventService, int $eventId, array $eventData, int $shareId): void
    {
        $event = $eventService->getEventById($eventId);
        if ($event === null) {
            return;
        }

        // Decode image
        $imageBlob = null;
        if (!empty($eventData['image_base64'])) {
            $rawBytes = base64_decode($eventData['image_base64']);
            if ($rawBytes !== false) {
                $imageBlob = '\x' . bin2hex($rawBytes);
            }
        }

        // Resolve location
        $locationType = $event['location_type'] ?? null;
        $locationId = $event['location_id'] ?? null;
        if (!empty($eventData['location_name'])) {
            $resolved = $this->resolveLocationByName($eventData['location_name'], $eventData['location_type'] ?? null);
            if ($resolved !== null) {
                $locationType = $resolved['type'];
                $locationId = $resolved['id'];
            }
        }

        $db = \App\Core\Database::getInstance()->getConnection();
        $stmt = $db->prepare(
            'UPDATE discord_events
             SET name = :name,
                 description = :description,
                 start_time = :start_time,
                 end_time = :end_time,
                 location_type = :loc_type,
                 location_id = :loc_id,
                 image = COALESCE(:image, image),
                 collab_last_sync = NOW(),
                 needs_sync = CASE WHEN discord_event_id IS NOT NULL THEN 1 ELSE needs_sync END
             WHERE id = :id'
        );
        $stmt->execute([
            ':id'        => $eventId,
            ':name'      => $eventData['title'] ?? $event['name'],
            ':description' => $eventData['description'] ?? $event['description'],
            ':start_time' => $eventData['start_time'] ?? $event['start_time'],
            ':end_time'   => $eventData['end_time'] ?? $event['end_time'],
            ':loc_type'   => $locationType,
            ':loc_id'     => $locationId,
            ':image'      => $imageBlob,
        ]);
    }
}