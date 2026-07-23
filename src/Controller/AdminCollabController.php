<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Enum\SystemRole;
use App\Service\CollabClientService;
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

    public function __construct()
    {
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/login');
        }
        $this->collab = new CollabClientService();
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
        $incoming     = $this->collab->listIncomingRequests(false);
        $outgoing     = $this->collab->listOutgoingRequests();
        $pendingCount = $this->collab->countPendingRequests();

        $this->render('admin/collaboration', [
            'pageTitle'    => trans('admin_collab.title'),
            'settings'     => $settings,
            'friends'      => $friends['friends'] ?? [],
            'discovery'    => $discovery['orgs'] ?? [],
            'incoming'     => $incoming['requests'] ?? [],
            'outgoing'     => $outgoing['requests'] ?? [],
            'pendingCount' => $pendingCount,
            'portalReachable' => $settings !== null,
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
            'shared_warehouses' => $sharedWarehouses,
        ]);

        $result = $this->collab->updateSettings([
            'visibility'        => $visibility,
            'share_warehouses'  => $shareWarehouses,
            'share_trade'       => $shareTrade,
            'share_events'      => $shareEvents,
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
}