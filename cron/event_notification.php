#!/usr/bin/env php
<?php
require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use App\Core\Database;
use App\Service\NotificationService;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->safeLoad();

$settingService = new \App\Service\SystemSettingService();
$globalTimezone = $settingService->get('timezone', 'Europe/Rome');
date_default_timezone_set($globalTimezone);

echo "[" . date('Y-m-d H:i:s') . "] Avvio controllo eventi per notifiche...\n";

$db = Database::getInstance()->getConnection();

try {
    // PostgreSQL interval query 
    $stmt = $db->query("
        SELECT e.id, e.name, c.category, c.roles, e.start_time 
        FROM discord_events e
        LEFT JOIN discord_events_category c ON e.category = c.id
        WHERE e.start_time >= NOW() + INTERVAL '30 minutes' 
          AND e.start_time < NOW() + INTERVAL '31 minutes'
        ORDER BY e.start_time ASC
    ");
    
    $events_upcoming = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    echo "Errore durante il recupero degli eventi: " . $e->getMessage() . "\n";
    exit(1);
}

if (empty($events_upcoming)) {
    echo "Nessun evento imminente trovato.\n";
    exit(0);
}

$notificationService = new NotificationService();

foreach ($events_upcoming as $ev) {
    try {
        $stmtUsers = $db->prepare("
            SELECT s.user_id, u.username
            FROM discord_event_signups s
            JOIN users u ON s.user_id = u.id
            WHERE s.event_id = :event_id AND s.status = :status
        ");
        $stmtUsers->execute([':event_id' => $ev['id'], ':status' => \App\Enum\EventSubscriptionStatus::ACCEPTED->value]);
        $signed_up_users = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        echo "Errore durante il recupero degli utenti iscritti all'evento {$ev['name']}: " . $e->getMessage() . "\n";
        continue;
    }

    if (!empty($signed_up_users)) {
        foreach ($signed_up_users as $user) {
            $user_id = (int)$user['user_id'];
            $username = $user['username'];
            $event_name = $ev['name'];
            $event_time = date('d/m/Y H:i', strtotime($ev['start_time']));
            
            // Identifica la route di notifica appropriata (migliorato)
            /*$roles = json_decode($ev['roles'] ?? '[]', true);
            if (is_array($roles) && in_array('unit_role', $roles)) {
                $notification_link = "/jobs"; // Legacy: /?sec=jobs, se c'e' una rotta diversa in futuro bastera' aggiustarla.
            } else {
                $notification_link = "/events/show?id=" . $ev['id'];
            }*/
            $notification_link = "/events/show?id=" . $ev['id'];

            $message = "Promemoria: L'evento '$event_name' (Categoria: {$ev['category']}) inizierà tra 30 minuti, alle ore $event_time. Non mancare!";
            
            // Invia notifica web e push
            $notificationService->createNotification($user_id, $message, $notification_link, true);
            
            echo "Notifica inviata all'utente $username per l'evento: $event_name\n";
        }
    } else {
        echo "Nessun utente iscritto all'evento: {$ev['name']}\n";
    }
}
