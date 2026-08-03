<?php
require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use App\Core\Database;
use App\Service\NotificationService;
use App\Model\User;

// Load Environment Variables
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->safeLoad();

// Load Helpers (for config() function)
require_once __DIR__ . '/../src/Core/helpers.php';

// Init Session
App\Core\AppMiddleware::startSession();

$message = "";

if (isset($_POST['send_test']) && isset($_SESSION['user_id'])) {
    
    try {
        $notificationService = new \App\Service\NotificationService();
        $userId = (int)$_SESSION['user_id'];
        
        // Force send a web push
        $notificationService->createNotification(
            $userId, 
            "Questa è una notifica di test dal nuovo sistema!", 
            "/test_push.php", 
            true // sendWebPush = true
        );
        $message = "Notifica inviata! Controlla il tuo dispositivo.";
    } catch (Exception $e) {
        $message = "Errore: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Test Push New</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="container mt-5">
    <h1>Test Notifiche Push (Nuovo Sistema)</h1>
    
    <?php if (!isset($_SESSION['user_id'])): ?>
        <div class="alert alert-warning">Devi effettuare il login per testare le notifiche. <a href="/login">Login</a></div>
    <?php else: ?>

        <p>Premi il pulsante per inviarti una notifica di prova.</p>
        
        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <form method="post">
            <button type="submit" name="send_test" class="btn btn-primary">Invia Notifica di Test</button>
        </form>
    <?php endif; ?>
    
    <br>
    <a href="/" class="btn btn-secondary">Torna alla Home</a>
</body>
</html>
