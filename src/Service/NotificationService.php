<?php
namespace App\Service;

use App\Core\Database;
use App\Service\RoleService;
use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

class NotificationService {
    private \PDO $pdo;
    private ?WebPush $webPush = null;

    public function __construct() {
        $this->pdo = Database::getInstance()->getConnection();
    }

    private function getWebPush(): ?WebPush {
        if ($this->webPush === null && !empty($_ENV['VAPID_PUBLIC_KEY']) && !empty($_ENV['VAPID_PRIVATE_KEY'])) {
            $auth = [
                'VAPID' => [
                    'subject' => $_ENV['WEB_PUSH_MAIL'] ?? 'mailto:admin@example.com',
                    'publicKey' => $_ENV['VAPID_PUBLIC_KEY'],
                    'privateKey' => $_ENV['VAPID_PRIVATE_KEY'],
                ],
            ];
            $this->webPush = new WebPush($auth);
        }
        return $this->webPush;
    }

    public function saveSubscription(int $userId, string $endpoint, string $p256dh, string $auth): bool {
        try {
            // Check if exists
            $stmt = $this->pdo->prepare("SELECT id FROM push_subscriptions WHERE endpoint = ?");
            $stmt->execute([$endpoint]);
            if ($stmt->fetch()) {
                // Update user_id AND keys (keys can be refreshed by the browser)
                $update = $this->pdo->prepare("UPDATE push_subscriptions SET user_id = ?, p256dh = ?, auth = ? WHERE endpoint = ?");
                return $update->execute([$userId, $p256dh, $auth, $endpoint]);
            } else {
                $insert = $this->pdo->prepare("INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth) VALUES (?, ?, ?, ?)");
                return $insert->execute([$userId, $endpoint, $p256dh, $auth]);
            }
        } catch (\Exception $e) {
            error_log("Error saving subscription: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get all push subscriptions for a user (for the notifications settings page).
     *
     * @return array<int, array{id: int, endpoint: string, created_at: string}>
     */
    public function getUserSubscriptions(int $userId): array {
        $stmt = $this->pdo->prepare("
            SELECT id, endpoint, created_at
            FROM push_subscriptions
            WHERE user_id = ?
            ORDER BY created_at DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Delete a single push subscription owned by a specific user.
     * The user can only delete their own subscriptions (user_id check prevents
     * deleting another user's subscription by guessing the id).
     *
     * @return bool True if a row was deleted, false if not found/owned.
     */
    public function deleteUserSubscription(int $userId, int $subscriptionId): bool {
        $stmt = $this->pdo->prepare("
            DELETE FROM push_subscriptions
            WHERE id = ? AND user_id = ?
        ");
        $stmt->execute([$subscriptionId, $userId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Delete all push subscriptions for a user.
     *
     * @return int Number of rows deleted.
     */
    public function deleteAllUserSubscriptions(int $userId): int {
        $stmt = $this->pdo->prepare("DELETE FROM push_subscriptions WHERE user_id = ?");
        $stmt->execute([$userId]);
        return $stmt->rowCount();
    }

    /**
     * Count total push subscriptions across all users (admin stat).
     */
    public function countAllSubscriptions(): int {
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM push_subscriptions");
        return (int)$stmt->fetchColumn();
    }

    public function getUnreadNotifications(int $userId): array {
        $stmt = $this->pdo->prepare("
            SELECT * FROM notifications 
            WHERE user_id = ? AND read_at IS NULL 
            ORDER BY created_at DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function markAsRead(int $notificationId, int $userId): bool {
        $stmt = $this->pdo->prepare("UPDATE notifications SET read_at = NOW() WHERE id = ? AND user_id = ?");
        return $stmt->execute([$notificationId, $userId]);
    }

    public function markAllAsRead(int $userId): bool {
        $stmt = $this->pdo->prepare("UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL");
        return $stmt->execute([$userId]);
    }

    public function createNotification(int $userId, string $message, string $link = '#', bool $sendPush = false): bool {
        try {
            // 1. Save to DB
            $stmt = $this->pdo->prepare("
                INSERT INTO notifications (user_id, message, link, created_at) 
                VALUES (?, ?, ?, NOW())
            ");
            $saved = $stmt->execute([$userId, $message, $link]);
            
            if ($saved && $sendPush) {
                $this->sendWebPushToUser($userId, $message, $link);
            }
            return $saved;
        } catch (\Exception $e) {
            error_log("Error creating notification: " . $e->getMessage());
            return false;
        }
    }

    public function sendWebPushToUser(int $userId, string $message, string $link): void {
        $webPush = $this->getWebPush();
        if (!$webPush) return;

        $stmt = $this->pdo->prepare("SELECT * FROM push_subscriptions WHERE user_id = ?");
        $stmt->execute([$userId]);
        $subscriptions = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        if (empty($subscriptions)) return;

        // Absolute URL: ensures the notification opens on the correct
        // org subdomain even if a stale service worker from another origin
        // delivers the push. config('app.url') = "https://{BASE_DOMAIN}".
        $baseUrl = rtrim((string) config('app.url', ''), '/');
        $absoluteUrl = $baseUrl . '/' . ltrim($link, '/');

        // Use the org name (e.g. "Baia Dei Porci") as the push title,
        // not the slug (app.tag).
        $pushTitle = config('app.name', 'DSC') ?: 'DSC';

        $payload = json_encode([
            'title' => $pushTitle,
            'body'  => $message,
            'url'   => $absoluteUrl,
            'icon'  => '/favicon.ico'
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        foreach ($subscriptions as $sub) {
            $subscription = Subscription::create([
                'endpoint' => $sub['endpoint'],
                'publicKey' => $sub['p256dh'],
                'authToken' => $sub['auth'],
            ]);

            $webPush->queueNotification($subscription, $payload);
        }

        foreach ($webPush->flush() as $report) {
            $endpoint = $report->getRequest()->getUri()->__toString();
            if (!$report->isSuccess()) {
                error_log("Message failed to send for subscription {$endpoint}: {$report->getReason()}");
                if ($report->isSubscriptionExpired()) {
                    $del = $this->pdo->prepare("DELETE FROM push_subscriptions WHERE endpoint = ?");
                    $del->execute([$endpoint]);
                }
            }
        }
    }

    public function notifyAllUsers(string $message, string $link, bool $sendPush = false): int {
        // Query users directly
        $stmt = $this->pdo->query("SELECT id FROM users WHERE locked = false");
        $count = 0;
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $this->createNotification((int)$row['id'], $message, $link, $sendPush);
            $count++;
        }
        return $count;
    }

    public function notifyRole(\App\Enum\SystemRole $role, string $message, string $link, bool $sendPush = false): int {
        $roleService = new RoleService();
        $userIds = $roleService->getUsersByRole($role);
        
        $count = 0;
        foreach ($userIds as $userId) {
            // Ensure userId is integer
            if ($this->createNotification((int)$userId, $message, $link, $sendPush)) {
                $count++;
            }
        }
        return $count;
    }

}