<?php

namespace App\Service;

use App\Model\User;
use App\Core\Database;
use App\Enum\SystemRole;

class AuthService
{
    // MVC NOTE: This service reads/writes $_SESSION, $_COOKIE, and $_SERVER directly.
    // This is a known MVC violation — services should receive context from the controller layer.
    // A full refactor (injecting a SessionManager/Request adapter) is planned for Phase 3.
    // Until then, methods that touch superglobals are marked with @mvc-violation in their docblocks.

    private Database $db;
    private DiscordService $discordService;
    private LoggerService $logger;
    private UserService $userService;

    public function __construct()
    {
        // Singleton DB access within service logic
        // Se volessimo Dependency Injection pura, lo passeremmo nel costruttore
        $this->discordService = new DiscordService();
        $this->logger = new LoggerService();
        $this->userService = new UserService();
    }


    // --- VERIFICATION ROLE CHECK ---
    /**
     * Verifica se l'utente possiede il ruolo necessario per accedere.
     * Basato su sys_lib.php function has_verification_role
     * @param array $roles Array of role objects/arrays (from Bot or DB)
     */
    public function checkVerificationOrThrow(array $roles): void
    {
        // 1. Normalize all role IDs from the $roles array (handles multiple formats)
        // - Object format: {"id": "123", "name": "Admin"}
        // - String format: "123" (plain role ID from Discord OAuth)
        // - Array format: ["id" => "123"]
        $userRoleIds = [];
        foreach ($roles as $role) {
            if (is_array($role)) {
                $rid = $role['id'] ?? '';
            } elseif (is_string($role)) {
                $rid = $role;
            } elseif (is_object($role)) {
                $rid = $role->id ?? '';
            } else {
                continue;
            }
            $userRoleIds[] = (string)$rid;
        }

        // 2. Bypass Owner & Admin (sys_lib logic) — BEFORE any DB config check,
        //    so the owner/admin can always log in even if the access role is not configured.
        if (in_array('DISCORD_OWNER', $userRoleIds, true) || in_array('DISCORD_ADMIN', $userRoleIds, true)) {
            return;
        }

        // 3. Recupera ruolo di verifica dal DB
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT discord_role_id FROM role_configurations WHERE system_role = ?");
        $stmt->execute([SystemRole::ACCESS->value]);
        $verifRoleIds = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        if (empty($verifRoleIds)) {
             // Eccezione: Nessuna configurazione = Nessun accesso
             throw new \Exception(trans('messages.no_verification_config'));
        }

        $verifRoleIdsString = array_map('strval', $verifRoleIds);

        // 4. Check if any of the user's role IDs match a configured access role
        if (!empty(array_intersect($userRoleIds, $verifRoleIdsString))) {
            return;
        }

        throw new \Exception(trans('messages.no_verification'));
    }

    // --- CLASSIC LOGIN ---
    public function loginWithPassword(string $username, string $password, bool $remember = false): bool
    {
        // 1. Input Validation
        if (empty(trim($username)) || empty($password)) {
            // Usually handled by UI, but good for API/Backend safety
            return false; 
        }

        // Validation aligned with Discord directives (UTF-8, 2-32 chars) and Legacy checks
        // Legacy used: `/^[\x20-\x7E]{3,32}$/u` (ASCII Only)
        // New: Allow full UTF-8 (for Discord Display Names) but reject Control Characters (Security)
        // Matches: 2-32 characters that are NOT Control characters.
        if (!preg_match('/^[^\p{C}]{2,32}$/u', $username)) {
            return false;
        }

        // Password validation
        // Legacy: Min 8 chars, Printable ASCII only (/^[\x20-\x7E]+$/)
        // Modernized: Min 8 chars, Printable UTF-8 (No Control Characters like null bytes, bells, backspaces)
        if (mb_strlen($password, 'UTF-8') < 8 || !preg_match('/^[^\p{C}]+$/u', $password)) {
            return false;
        }

        if ($this->isIpBlocked($_SERVER['REMOTE_ADDR'])) {
            $this->logger->warning('AUTH', "Blocked bruteforce attempt from IP: " . $_SERVER['REMOTE_ADDR'], ['result' => 'blocked']);
            throw new \Exception(trans('messages.bruteforce'));
        }

        $user = $this->userService->findByLogin($username); // Use findByLogin instead of findByUsername

        if (!$user || !password_verify($password, $user->password ?? '')) {
            $this->recordFailedLogin($_SERVER['REMOTE_ADDR']);
            $this->logger->warning('AUTH', "Failed login attempt: {$username} from IP: " . $_SERVER['REMOTE_ADDR'], ['result' => 'failure']);
            return false;
        }

        // 2. Sync with Discord & Verification Check
        try {
            $guildMember = $this->discordService->getGuildMember($user->discord_id);
            
            if (!$guildMember) {
                // User not in server (or Bot unreachable) -> Lock User
                $this->lockUser($user);
                throw new \Exception(trans('messages.not_in_server'));
            }

            // Update User Data from Live Discord Data
            $this->syncUserWithDiscordData($user, $guildMember);

            // Check Verification Role
            $roles = $guildMember['roles'] ?? [];
            // Ensure roles is array of objects or arrays as expected by checkVerificationOrThrow
            // The bot returns list of objects usually? or just IDs? 
            // BotController: $input['roles'] ... 
            // DiscordService::getGuildMember returns whatever bot returns. 
            // Usually Bot returns: { "user": {...}, "nick": "...", "roles": [{"id": "...", "name": "..."}] }
            // checkVerificationOrThrow handles ['id' => ...] or object.

            $this->checkVerificationOrThrow($roles);

            // If we are here, user is valid. Ensure unlocked.
            if ($user->locked) {
                $user->locked = false;
                $this->userService->save($user);
            }

        } catch (\Exception $e) {
            // If validation failed (e.g. checkVerificationOrThrow threw exception)
            // Lock user if it was a verification issue
            $this->lockUser($user);
            throw $e;
        }

        // Reset tentativi falliti
        $this->resetFailedLogin($_SERVER['REMOTE_ADDR']);

        // Login effettivo
        $this->loginUser($user, 'Password');

        if ($remember) {
            $this->createRememberToken($user->id);
        }

        return true;
    }

    private function lockUser(User $user)
    {
        if (!$user->locked) {
            $user->locked = true;
            $this->userService->save($user);
        }
    }

    private function syncUserWithDiscordData(User $user, array $guildMember)
    {
        // Extract data
        // Expecting structure dependent on Python Bot response.
        // Usually: user object inside guildMember? Or flattened?
        // Assuming standard Discord Guild Member structure:
        // { "user": { "username": "...", "global_name": "...", ... }, "nick": "...", "roles": [...] }
        
        $discordUser = $guildMember['user'] ?? [];
        $username = $discordUser['username'] ?? $user->discord_name; 
        $discordName = $discordUser['username'] ?? $user->discord_name;
        $displayName = $discordUser['global_name'] ?? ($discordUser['display_name'] ?? ($discordUser['username'] ?? $user->display_name));
        $nick = $guildMember['nick'] ?? null;
        
        // Priority: Nick > DisplayName > Username
        $effectiveUsername = !empty($nick) ? $nick : (!empty($displayName) ? $displayName : $discordName);
        
        $user->username = $effectiveUsername;
        $user->discord_name = $discordName;
        $user->display_name = $displayName;
        $user->discord_nick = $nick;
        
        if (isset($guildMember['roles'])) {
            $user->discord_roles = json_encode($guildMember['roles']);
        }
        
        $this->userService->save($user);
    }


    // --- REMEMBER ME LOGIC ---
    public function checkRememberMe(): bool
    {
        if ($this->isAuthenticated()) return true;

        if (isset($_COOKIE['remember_me'])) {
            $parts = explode(':', $_COOKIE['remember_me']);
            if (count($parts) === 2) {
                list($selector, $token) = $parts;
                
                $db = Database::getInstance()->getConnection();
                $stmt = $db->prepare("SELECT user_id, token, expires_at FROM user_sessions WHERE selector = ?");
                $stmt->execute([$selector]);
                $session = $stmt->fetch(\PDO::FETCH_ASSOC);

                if ($session && hash_equals($session['token'], hash('sha256', $token))) {
                    $expiresAt = strtotime($session['expires_at']);
                    if ($expiresAt > time()) {
                        // Token valido e non scaduto!
                        $user = $this->userService->find((int)$session['user_id']);
                        if ($user) {
                            $this->loginUser($user, 'Remember_Me');
                            return true;
                        }
                    }
                }
            }
            // Se arrivo qui il cookie è invalido
            $this->clearRememberToken();
        }
        return false;
    }

    public function createRememberToken(int $userId)
    {
        $selector = bin2hex(random_bytes(6)); // 12 chars
        $token = bin2hex(random_bytes(32));   // 64 chars
        $hashedToken = hash('sha256', $token);
        $expiresAt = date('Y-m-d H:i:s', time() + 86400 * 30); // 30 days

        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("INSERT INTO user_sessions (user_id, selector, token, expires_at) VALUES (?, ?, ?, ?)");
        $stmt->execute([$userId, $selector, $hashedToken, $expiresAt]);

        setcookie('remember_me', $selector . ':' . $token, [
            'expires' => time() + 86400 * 30,
            'path' => '/',
            // Fix for reverse proxy configurations (e.g. AWS/Cloudflare) + development stability
            'secure' => (isset($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https'),
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    }

    public function clearRememberToken()
    {
        if (isset($_COOKIE['remember_me'])) {
            $parts = explode(':', $_COOKIE['remember_me']);
            if (count($parts) === 2) {
                $db = Database::getInstance()->getConnection();
                $stmt = $db->prepare("DELETE FROM user_sessions WHERE selector = ?");
                $stmt->execute([$parts[0]]);
            }
            setcookie('remember_me', '', ['expires' => time() - 3600, 'path' => '/']);
        }
    }

    // --- BRUTE FORCE PROTECTION ---
    private function isIpBlocked(string $ip): bool
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT locked_until FROM login_security WHERE ip_address = ?");
        $stmt->execute([$ip]);
        $data = $stmt->fetch(\PDO::FETCH_ASSOC);

        if ($data && $data['locked_until']) {
            $lockedUntil = new \DateTime($data['locked_until']);
            if ($lockedUntil > new \DateTime()) {
                return true;
            }
        }
        return false;
    }

    private function recordFailedLogin(string $ip)
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("SELECT attempt_count FROM login_security WHERE ip_address = ?");
        $stmt->execute([$ip]);
        $data = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        $maxAttempts = 5;
        $lockoutMinutes = 15;

        if ($data) {
            $attempts = $data['attempt_count'] + 1;
            $lockedUntil = null;
            
            if ($attempts >= $maxAttempts) {
                $lockedUntil = date('Y-m-d H:i:s', strtotime("+$lockoutMinutes minutes"));
            }
            
            $upd = $db->prepare("UPDATE login_security SET attempt_count = ?, locked_until = ?, last_attempt = NOW() WHERE ip_address = ?");
            $upd->execute([$attempts, $lockedUntil, $ip]);
        } else {
            $ins = $db->prepare("INSERT INTO login_security (ip_address, attempt_count, last_attempt) VALUES (?, 1, NOW())");
            $ins->execute([$ip]);
        }
    }

    private function resetFailedLogin(string $ip)
    {
        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("DELETE FROM login_security WHERE ip_address = ?");
        $stmt->execute([$ip]);
    }

    // --- STANDARD AUTH ---
    public function loginUser(User $user, string $method = 'Classic')
    {
        if ($user->locked) { // User model has 'locked' boolean
            throw new \Exception(trans('messages.account_locked'));
        }
        
        $_SESSION['user_id'] = $user->id;
        $_SESSION['user_discord_id'] = $user->discord_id;
        $_SESSION['user_username'] = $user->username;
        $_SESSION['user_roles'] = $user->getRolesArray(); // Use helper method
        
        // Rigenera ID sessione per sicurezza
        session_regenerate_id(true);

        $this->logger->info('AUTH', "User logged in: {$user->username} via {$method}", ['result' => 'success', 'method' => $method], $user->id);
    }

    public function getCurrentUser(): ?User
    {
        if (!$this->isAuthenticated()) {
            return null;
        }
        return $this->userService->find((int)$_SESSION['user_id']);
    }

    public function isAuthenticated(): bool
    {
        return isset($_SESSION['user_id']);
    }

    public function logout()
    {
        $this->clearRememberToken();
        unset($_SESSION['user_id']);
        unset($_SESSION['user_discord_id']);
        unset($_SESSION['user_username']);
        unset($_SESSION['user_roles']);
        session_destroy();
    }

}
