<?php
namespace App\Controller\Api;

use App\Core\Controller;
use App\Service\NotificationService;
use App\Service\AuthService;

class NotificationController extends Controller {
    private NotificationService $notificationService;
    private AuthService $authService;

    public function __construct() {
        $this->notificationService = new NotificationService();
        $this->authService = new AuthService();
    }

    public function subscribe() {
        if (!$this->authService->isAuthenticated()) {
            return $this->jsonResponse(['success' => false, 'message' => trans('api.errors.unauthorized')], 401);
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input || !isset($input['endpoint'])) {
            return $this->jsonResponse(['success' => false, 'message' => trans('api.errors.invalid_data')], 400);
        }

        $user = $this->authService->getCurrentUser();
        
        $endpoint = $input['endpoint'];
        $keys = $input['keys'] ?? [];
        $p256dh = $keys['p256dh'] ?? '';
        $auth = $keys['auth'] ?? '';

        if ($this->notificationService->saveSubscription($user->getId(), $endpoint, $p256dh, $auth)) {
            return $this->jsonResponse(['success' => true]);
        } else {
            return $this->jsonResponse(['success' => false, 'message' => trans('api.errors.subscription_failed')], 500);
        }
    }

    public function getLatest() {
        if (!$this->authService->isAuthenticated()) {
            return $this->jsonResponse(['success' => false, 'message' => trans('api.errors.unauthorized')], 401);
        }

        $user = $this->authService->getCurrentUser();
        $notifications = $this->notificationService->getUnreadNotifications($user->getId());

        // Map data to match old format if needed or define a new one
        $data = array_map(function($n) {
            return [
                'id' => $n['id'],
                'message' => $n['message'],
                'link' => $n['link'],
                'created_at' => $n['created_at'],
                'read_at' => $n['read_at']
            ];
        }, $notifications);

        return $this->jsonResponse(['success' => true, 'notifications' => $data]);
    }

    public function markRead() {
        if (!$this->authService->isAuthenticated()) {
            return $this->jsonResponse(['success' => false, 'message' => trans('api.errors.unauthorized')], 401);
        }

        $input = json_decode(file_get_contents('php://input'), true);
        $notificationId = $input['notification_id'] ?? null;

        if (!$notificationId) {
            return $this->jsonResponse(['success' => false, 'message' => trans('api.errors.invalid_id')], 400);
        }

        $user = $this->authService->getCurrentUser();
        if ($this->notificationService->markAsRead($notificationId, $user->getId())) {
            return $this->jsonResponse(['success' => true]);
        }
        
        return $this->jsonResponse(['success' => false, 'message' => trans('api.errors.could_not_mark_read')], 500);
    }

    public function markAllRead() {
        if (!$this->authService->isAuthenticated()) {
            return $this->jsonResponse(['success' => false, 'message' => trans('api.errors.unauthorized')], 401);
        }

        $user = $this->authService->getCurrentUser();
        if ($this->notificationService->markAllAsRead($user->getId())) {
            return $this->jsonResponse(['success' => true]);
        }
        
        return $this->jsonResponse(['success' => false, 'message' => trans('api.errors.could_not_mark_all_read')], 501);
    }
}
