<?php

namespace App\Controller\Api;

use App\Core\Controller;
use App\Service\RoleService;

class BotController extends Controller
{
    private RoleService $roleService;
    private \App\Service\LoggerService $logger;
    private \App\Service\UserService $userService;

    public function __construct()
    {
        $this->roleService = new RoleService();
        $this->logger = new \App\Service\LoggerService();
        $this->userService = new \App\Service\UserService();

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
            $this->jsonResponse(['error' => trans('api.errors.forbidden_localhost_only')], 403);
            exit;
        }

        // Security Check: Shared Secret in Header
        $envSecret = $_ENV['REGISTER_SECRET'] ?? '';
        if (!empty($envSecret)) {
            $headers = getallheaders();
            $receivedSecret = $headers['X-BOT-SECRET'] ?? ($headers['X-Bot-Secret'] ?? '');
            
            if ($receivedSecret !== $envSecret) {
                $this->jsonResponse(['error' => trans('api.errors.unauthorized_invalid_secret')], 401);
                exit;
            }
        }
    }

    public function syncRoles()
    {
        // 1. Get JSON Payload
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input || !isset($input['roles'])) {
            $this->logger->warning('API', 'Invalid SyncRoles payload', ['input' => $input]);
            return $this->jsonResponse(['error' => trans('api.errors.invalid_json_payload'), 'debug' => $input], 400);
        }

        // 3. Sync (full reconciliation: upsert + prune of roles deleted on Discord)
        try {
            $result = $this->roleService->syncDiscordRoles($input['roles']);
            $this->logger->info('API', 'SyncRoles success', [
                'count' => $result['synced'],
                'pruned' => $result['pruned'],
            ]);
            return $this->jsonResponse([
                'status' => 'ok',
                'count' => $result['synced'],
                'pruned' => $result['pruned'],
            ]);
        } catch (\Exception $e) {
            $this->logger->error('API', 'SyncRoles failed', ['error' => $e->getMessage()]);
            return $this->jsonResponse(['error' => $e->getMessage()], 500);
        }
    }

    public function getConfig()
    {
        try {
            // Get Verification Role ID (mapped to SystemRole::ACCESS)
            $verificationRoleId = $this->roleService->getDiscordRoleId(\App\Enum\SystemRole::ACCESS);

            // Get configured voice channels for presence monitoring
            $settingService = new \App\Service\SystemSettingService();
            $voiceChannelsStr = $settingService->get('presence_voice_channels', '');
            $voiceChannels = $voiceChannelsStr ? json_decode($voiceChannelsStr, true) : [];
            if (!is_array($voiceChannels)) {
                $voiceChannels = [];
            }

            return $this->jsonResponse([
                'verification_role_id' => $verificationRoleId,
                'presence_voice_channels' => $voiceChannels,
                'org_tag' => config('app.tag', 'DSC'),
                'site_url' => config('app.url', ''),
                'event_presence' => (float)$settingService->get('event_presence', '50'),
                'event_check_interval' => (int)$settingService->get('event_check_interval', '60'),
                'events_cleanup_interval' => (int)$settingService->get('events_cleanup_interval', '300'),
                'event_cleanup_delay_hours' => (float)$settingService->get('event_cleanup_delay_hours', '24'),
                // Star Comms — tells the bot whether to skip voice presence monitoring.
                'starcomms_enabled' => (bool)$settingService->get('starcomms_enabled', '0'),
                'starcomms_presence_source' => (string)$settingService->get('starcomms_presence_source', 'starcomms'),
            ]);
        } catch (\Exception $e) {
            return $this->jsonResponse(['error' => $e->getMessage()], 500);
        }
    }

    public function testConnection()
    {
        try {
            $db = \App\Core\Database::getInstance();
            $pdo = $db->getConnection();

            // Test DB with a simple query
            $stmt = $pdo->query('SELECT COUNT(*) FROM users');
            $userCount = (int)$stmt->fetchColumn();

            return $this->jsonResponse([
                'status' => 'ok',
                'database' => 'connected',
                'user_count' => $userCount,
            ]);
        } catch (\Exception $e) {
            return $this->jsonResponse([
                'status' => 'error',
                'database' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateUser()
    {
        // 1. Get JSON Payload
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input || !isset($input['discord_id'])) {
            return $this->jsonResponse(['error' => trans('api.errors.invalid_json_or_missing_discord_id')], 400);
        }

        // 3. Find User
        $user = $this->userService->findByDiscordId((string)$input['discord_id']);
        
        if (!$user) {
            // User not found. Bot might send sync for users not registered on site.
            // Returning 404 is standard.
            return $this->jsonResponse(['error' => trans('api.errors.user_not_found')], 404);
        }

        // 4. Handle Lock (if reason is present) — user left/kicked/banned
        if (!empty($input['reason'])) {
            $user->locked = true;
            $user->discord_roles = '[]';
            $this->userService->save($user);
            return $this->jsonResponse(['locked' => true, 'roles_cleared' => true, 'id' => $user->id]);
        }

        // 5. Handle Sync (if roles are present)
        $updated = false;
        if (isset($input['roles'])) {
            $roles = $input['roles'];
            $inputUser = $input; // The payload top level contains name, nick etc
            
            // Re-calculate effective username
            $discordName = $inputUser['name'] ?? $user->discord_name;
            $displayName = $inputUser['display_name'] ?? $user->display_name;
            $nick = $inputUser['nick'] ?? $user->discord_nick;
            
            $effectiveUsername = !empty($nick) ? $nick : (!empty($displayName) ? $displayName : $discordName);
            
            $user->username = $effectiveUsername;
            $user->discord_name = $discordName;
            $user->display_name = $displayName;
            $user->discord_nick = $nick;
            $user->discord_roles = json_encode($roles);
            
            // Check verification role to possibly unlock
            try {
                $authService = new \App\Service\AuthService();
                $authService->checkVerificationOrThrow($roles);
                
                // If check passes, and user was locked, we UNLOCK them
                if ($user->locked) {
                    $user->locked = false;
                }
            } catch (\Exception $e) {
                // If check fails, ensure they are locked
                $user->locked = true;
            }

            $this->userService->save($user);
            $updated = true;
        }

        return $this->jsonResponse(['updated' => $updated, 'id' => $user->id]);
    }

    private function generatePassword(int $length = 12): string 
    {
        return bin2hex(random_bytes($length / 2));
    }

    public function register()
    {
        if (!$this->isPost()) {
            $this->jsonResponse(['error' => trans('api.errors.method_not_allowed')], 405);
        }

        $json = file_get_contents('php://input');
        $data = json_decode($json, true);

        if (!$data || !isset($data['discord_id']) || !isset($data['name'])) {
            $this->jsonResponse(['error' => trans('api.errors.invalid_payload')], 400);
        }

        // 1. Check User
        $user = $this->userService->findByDiscordId((string)$data['discord_id']);
        if (!$user) {
            $user = new \App\Model\User();
            $user->discord_id = (string)$data['discord_id'];
        }

        // 2. Map Payload
        $user->username = $data['nick'] ?: ($data['display_name'] ?: $data['name']);
        $user->discord_name = $data['name'];
        $user->display_name = $data['display_name'] ?? $data['name'];
        $user->discord_nick = $data['nick'] ?? null;
        
        // 3. Generate Password (if new or requested)
        $rawPassword = $this->generatePassword(10);
        $user->password = password_hash($rawPassword, PASSWORD_DEFAULT);
        
        // 4. Roles
        if (isset($data['roles'])) {
            $user->discord_roles = is_array($data['roles']) ? json_encode($data['roles']) : $data['roles'];
        }

        // 5. Save & Return
        if ($this->userService->save($user)) {
            return $this->jsonResponse([
                'status' => 'ok', 
                'user_id' => $user->id,
                'username' => $user->username,
                'password' => $rawPassword
            ]);
        } else {
            return $this->jsonResponse(['error' => trans('api.errors.database_save_failed')], 500);
        }
    }

    public function resetPassword()
    {
        if (!$this->isPost()) {
            $this->jsonResponse(['error' => trans('api.errors.method_not_allowed')], 405);
        }

        $json = file_get_contents('php://input');
        $data = json_decode($json, true);

        if (!isset($data['discord_id'])) {
            $this->jsonResponse(['error' => trans('api.errors.missing_discord_id')], 400);
        }

        $user = $this->userService->findByDiscordId((string)$data['discord_id']);
        if (!$user) {
             return $this->jsonResponse(['error' => trans('api.errors.user_not_found')], 404);
        }

        $rawPassword = $this->generatePassword(10);
        $user->password = password_hash($rawPassword, PASSWORD_DEFAULT);
        
        if ($this->userService->save($user)) {
            return $this->jsonResponse([
                'status' => 'ok',
                'username' => $user->username,
                'password' => $rawPassword
            ]);
        } else {
            return $this->jsonResponse(['error' => trans('api.errors.database_save_failed')], 500);
        }
    }

    public function status()
    {

        return $this->jsonResponse([
            'status' => 'online',
            'version' => '2.0.0',
            'timestamp' => time()
        ]);
    }
}
