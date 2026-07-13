<?php

namespace App\Core;

/**
 * Middleware base: Gestisce l'avvio sessione, "Remember Me" e i controlli di sicurezza globali
 */
class AppMiddleware
{
    public static function startSession()
    {
        // 1. Sessione sicura
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'secure' => (isset($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https'),
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
            session_start();
        }

        // Genera token CSRF globale per la sessione se non esistente
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        // Gestione Cambio Lingua
        if (isset($_GET['lang'])) {
            $lang = $_GET['lang'];
            if (in_array($lang, ['en', 'it'])) {
                $_SESSION['lang'] = $lang;
            }
        }
    }

    public static function run()
    {
        self::startSession();

        // Controllo CSRF globale per le richieste POST
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
            // Escludi le rotte dell'API interna usata dal Bot (usano X-BOT-SECRET e verificano la porta)
            // Escludi /sso/callback (il token SSO one-time è la protezione CSRF)
            if (!str_starts_with($uri, '/api/bot/') && $uri !== '/sso/callback') {
                
                                $headers = getallheaders();
                $headerToken = '';
                foreach ($headers as $k => $v) {
                    if (strtolower($k) === 'x-csrf-token') {
                        $headerToken = $v;
                        break;
                    }
                }
                if (!$headerToken) {
                    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
                }

                $token = $_POST['csrf_token'] ?? $headerToken;
                
                if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
                    http_response_code(403);
                    die('CSRF token validation failed.');
                }
            }
        }

        // 2. Controllo "Remember Me" (se non autenticato)
        if (!isset($_SESSION['user_id'])) {
            $auth = new \App\Service\AuthService();
            $auth->checkRememberMe();
        }

        // 3. Controllo Account Bloccato in tempo reale ed aggiornamento privilegi (se autenticato)
        if (isset($_SESSION['user_id'])) {
            // Leggiamo dal DB per avere sempre i dati aggiornati in tempo reale (come nel vecchio sito)
            $userService = new \App\Service\UserService();
            $user = $userService->find($_SESSION['user_id']);
            
            if ($user) {
                if ($user->locked) {
                    // Logout forzato
                    $auth = new \App\Service\AuthService();
                    $auth->logout();
                    
                    // Feedback
                    $_SESSION['flash'] = [
                    'type' => 'danger',
                    'message' => trans('messages.accountLocked')
                    ];
                    
                    header("Location: /login");
                    exit;
                }
                
                // Aggiorna i dati in sessione per riflettere le modifiche fatte dal bot tramite API
                $_SESSION['user_discord_id'] = $user->discord_id;
                $_SESSION['user_username'] = $user->username;
                $_SESSION['user_roles'] = $user->getRolesArray();
                // Assicuriamoci che anche il tema (se gestito) o altri campi siano aggiornati se necessario
                if (isset($user->theme_mode)) {
                    $_SESSION['theme_mode'] = $user->theme_mode;
                }
            } else {
                // Utente non trovato nel DB, forziamo il logout
                $auth = new \App\Service\AuthService();
                $auth->logout();
                header("Location: /login");
                exit;
            }

            // 4. Check Bot Availability (Integrity Check)
            // Allows logout to escape the offline state
            $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
            
            if ($path !== '/logout') {
                $lastCheckTime = $_SESSION['bot_health_ts'] ?? 0;
                $isReachable = $_SESSION['bot_health_status'] ?? null;
                
                // Cache check implementation (5 seconds)
                if ($isReachable === null || (time() - $lastCheckTime > 5)) {
                    $discordService = new \App\Service\DiscordService();
                    $isReachable = $discordService->isBotReachable();
                    
                    $_SESSION['bot_health_status'] = $isReachable;
                    $_SESSION['bot_health_ts'] = time();
                }
                
                if (!$isReachable) {
                    // Bot is unreachable, block access for logged-in users
                    http_response_code(503);
                    require dirname(__DIR__, 2) . '/templates/offline.php';
                    exit;
                }
            }
        }
    }

    /**
     * Require Bot Secret (for API Bot -> Website)
     */
    public static function requireBotSecret()
    {
        // Security Check: Only allow localhost (configurable via DISCORD_BOT_HOST)
        $allowedHosts = ['127.0.0.1', '::1'];
        if (!empty($_ENV['DISCORD_BOT_HOST'])) {
            // $allowedHosts[] = $_ENV['DISCORD_BOT_HOST'];
            $botHost = $_ENV['DISCORD_BOT_HOST'];
            // Se è già un IP, aggiungilo direttamente; altrimenti risolvi il nome DNS
            // (es. nel setup container DISCORD_BOT_HOST='bot' → IP del container sulla rete dsc-net)
            if (!filter_var($botHost, FILTER_VALIDATE_IP)) {
                $resolved = @gethostbyname($botHost);
                if ($resolved && $resolved !== $botHost) {
                    $allowedHosts[] = $resolved;
                }
            } else {
                $allowedHosts[] = $botHost;
            }
        }
        if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', $allowedHosts, true)) {
            http_response_code(403);
            echo json_encode(['error' => 'Forbidden: Localhost only']);
            exit;
        }

        $headers = getallheaders();
        // Fallback for case-insensitivity on some servers
        $receivedSecret = $headers['X-BOT-SECRET'] ?? ($headers['X-Bot-Secret'] ?? ($_POST['secret'] ?? null));
        
        // Se assente, cerca nel JSON input (retrocompatibilità parziale con alcuni webhook)
        if (!$receivedSecret) {
            $input = json_decode(file_get_contents('php://input'), true);
            if (is_array($input) && isset($input['secret'])) {
                $receivedSecret = $input['secret'];
            }
        }

        $env_secret = $_ENV['REGISTER_SECRET'] ?? ($_ENV['BOT_REGISTER_SECRET'] ?? '');

        if (empty($env_secret) || $receivedSecret !== $env_secret) {
            http_response_code(401);
            echo json_encode(['error' => 'Unauthorized: Invalid Secret']);
            exit;
        }
    }
}
