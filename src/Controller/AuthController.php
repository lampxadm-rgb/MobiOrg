<?php

namespace App\Controller;

use App\Core\Controller;
use App\Service\AuthService;
use App\Service\DiscordService;
use App\Model\User;

class AuthController extends Controller
{
    private AuthService $authService;
    private DiscordService $discordService;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->discordService = new DiscordService();
    }

    // Pagina Login Combinata
    public function showLoginForm()
    {
        if ($this->authService->isAuthenticated()) {
            $this->redirect('/');
        }
        $data = ['pageTitle' => trans('general.login')];
        $this->render('user/login', $data);
    }

    // Process Classic Login
    public function processPasswordLogin()
    {
        if (!$this->isPost()) {
            $this->redirect('/login');
        }

        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        $remember = isset($_POST['remember']);

        try {
            if ($this->authService->loginWithPassword($username, $password, $remember)) {
                $this->addFlash('success', trans('messages.login') . ' ' . $username);
                $this->redirectAfterLogin();
            } else {
                $this->addFlash('danger', trans('messages.credential_err'));
                $this->redirect('/login');
            }
        } catch (\Exception $e) {
            // Es. "Account Bloccato" o "Troppi tentativi"
            $this->addFlash('danger', $e->getMessage());
            $this->redirect('/login');
        }
    }

    // Redirect a Discord
    public function login()
    {
        $url = $this->discordService->getLoginUrl();
        $this->redirect($url);
    }

    // Callback da Discord
    public function callback()
    {
        $code = $_GET['code'] ?? null;
        if (!$code) {
            $this->addFlash('danger', trans('messages.oauth_missed'));
            $this->redirect('/');
        }

        // 1. Scambia codice per token
        $tokenData = $this->discordService->exchangeCode($code);
        if (!$tokenData || !isset($tokenData['access_token'])) {
            $this->addFlash('danger', trans('messages.oauth_fail'));
            $this->redirect('/');
        }

        // 2. Ottieni dati utente
        $discordUser = $this->discordService->getUser($tokenData['access_token']);
        if (!$discordUser) {
            $this->addFlash('danger', trans('messages.oauth_fail_data'));
            $this->redirect('/');
        }

        $this->processDiscordLogin($discordUser);
    }

    // =========================================================================
    // SSO (Centralized OAuth via Portal)
    // =========================================================================

    /**
     * GET /sso/login — Redirect to the portal SSO login page.
     *
     * The portal handles Discord OAuth and redirects back to /sso/callback
     * via an auto-submitting POST form (token in body, not URL).
     */
    public function ssoLogin()
    {
        $returnTo = $_GET['return_to'] ?? '/';
        // Safety: only allow internal paths
        if ($returnTo === '' || $returnTo[0] !== '/' || str_starts_with($returnTo, '//')) {
            $returnTo = '/';
        }
        $_SESSION['redirect_after_login'] = $returnTo;

        $url = $this->discordService->getSsoLoginUrl($returnTo);
        $this->redirect($url);
    }

    /**
     * POST /sso/callback — Handle the SSO token from the portal.
     *
     * The portal renders an auto-submitting POST form that submits the token
     * to this endpoint. The token is consumed via the portal's Registry API
     * to get the Discord user identity, then the same login logic as callback()
     * is applied (find/create user, bot role sync, verification, login).
     */
    public function ssoCallback()
    {
        $token = $_POST['token'] ?? '';
        // file_put_contents('/tmp/sso_debug.log', date('Y-m-d H:i:s') . ' ssoCallback START: token=' . substr($token, 0, 20) . '... POST=' . json_encode($_POST) . "\n", FILE_APPEND);
        if ($token === '') {
            // file_put_contents('/tmp/sso_debug.log', date('Y-m-d H:i:s') . ' ssoCallback: token empty, redirect to /login' . "\n", FILE_APPEND);
            $this->addFlash('danger', trans('messages.sso_token_missing'));
            $this->redirect('/login');
        }

        // Consume the token via the portal Registry API
        $ssoData = $this->discordService->consumeSsoToken($token);
        // file_put_contents('/tmp/sso_debug.log', date('Y-m-d H:i:s') . ' ssoCallback: ssoData=' . json_encode($ssoData) . "\n", FILE_APPEND);
        if (!$ssoData || !($ssoData['discord_id'] ?? '')) {
            // file_put_contents('/tmp/sso_debug.log', date('Y-m-d H:i:s') . ' ssoCallback: ssoData invalid, redirect to /login' . "\n", FILE_APPEND);
            $this->addFlash('danger', trans('messages.sso_token_invalid'));
            $this->redirect('/login');
        }

        // Convert SSO response to the format expected by processDiscordLogin
        $discordUser = [
            'id' => $ssoData['discord_id'],
            'username' => $ssoData['username'] ?? '',
            'global_name' => $ssoData['global_name'] ?? '',
            'avatar' => $ssoData['avatar'] ?? '',
        ];

        // Use return_to from SSO data if session doesn't have it
        if (empty($_SESSION['redirect_after_login']) && !empty($ssoData['return_to'])) {
            $returnTo = $ssoData['return_to'];
            if ($returnTo !== '' && $returnTo[0] === '/' && !str_starts_with($returnTo, '//')) {
                $_SESSION['redirect_after_login'] = $returnTo;
            }
        }

        $this->processDiscordLogin($discordUser);
    }

    /**
     * Shared login logic used by both callback() (direct OAuth) and ssoCallback() (SSO).
     *
     * @param array $discordUser Discord user data {id, username, global_name, avatar, ...}
     */
    private function processDiscordLogin(array $discordUser)
    {
        // 1. Sync con Bot (Legacy check & Role Sync)
        $guildMember = $this->discordService->getGuildMember($discordUser['id']);

        // DEBUG: Log SSO login attempt
        file_put_contents('/tmp/sso_debug.log', date('Y-m-d H:i:s') . ' processDiscordLogin: discordUser=' . json_encode($discordUser) . ' guildMember=' . json_encode($guildMember) . ' botUrl=' . ($this->discordService->botUrl ?? 'N/A') . ' registerSecret=' . substr($_ENV['REGISTER_SECRET'] ?? '', 0, 10) . '...' . "\n", FILE_APPEND);

        $rolesJson = '[]';
        $nick = null;

        // 2. Cerca o Crea Utente
        $userService = new \App\Service\UserService();
        $user = $userService->findByDiscordId($discordUser['id']);
        
        $discordName = $discordUser['username'];
        // Discord API v10 uses global_name for the global display name
        $displayName = $discordUser['global_name'] ?? $discordUser['display_name'] ?? $discordUser['username'];

        if (!$user) {
            // Nuova registrazione
            $user = new User();
            $user->discord_id = (string)$discordUser['id'];
            $user->init_date = date('Y-m-d H:i:s');
        }

        // Logic: Checks if user is in server
        if (!$guildMember) {
            // Utente non presente nel server (o bot irraggiungibile)
            $user->discord_name = $discordName;
            $user->display_name = $displayName;
            $user->username = $displayName;
            $user->locked = true; 
            $userService->save($user);

            $this->addFlash('danger', trans('messages.not_in_server'));
            $this->redirect('/');
            return;
        }

        // Utente presente nel server
        $nick = $guildMember['nick'] ?? null;
        if (isset($guildMember['roles'])) {
            $rolesJson = json_encode($guildMember['roles']);
        }

        // Determine effective username based on priority: Nick > DisplayName > Username
        $effectiveUsername = !empty($nick) ? $nick : (!empty($displayName) ? $displayName : $discordName);

        // Aggiorna dati per riflettere lo stato su Discord
        $user->username = $effectiveUsername;
        $user->discord_name = $discordName;
        $user->display_name = $displayName;
        $user->discord_nick = $nick;
        $user->discord_roles = $rolesJson;

        // Check Verifica Ruolo (Solo se non è un login password già validato, ma qui siamo in OAuth)
        try {
            $rolesToCheck = json_decode($rolesJson, true) ?? [];
            $this->authService->checkVerificationOrThrow($rolesToCheck);
            
            // Se check passa, assicuriamoci che l'utente non sia bloccato
            if ($user->locked) {
                $user->locked = false;
            }

        } catch (\Exception $e) {
            // Se fallisce verifica ruolo -> Block
            $user->locked = true;
            $userService->save($user);
            
            $this->addFlash('danger', $e->getMessage());
            $this->redirect('/');
            return;
        }

        // Aggiorna dati sempre (se passato il check) e salva stato locked=false
        $userService->save($user);

        // 3. Login nel sistema
        try {
            $this->authService->loginUser($user, 'Discord');
            // Log in using remember me if we want to retain session, since Discord OAuth doesn't have a checkbox
            // Let's force it to remember
            // Wait, the user specifically mentioned "selezionato ricordami" for classic login, maybe they want RememberMe for OAuth too.
            $this->authService->createRememberToken($user->id);
            $this->addFlash('success', trans('messages.login') . ', ' . htmlspecialchars($user->display_name ?: $user->username));
        } catch (\Exception $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        $this->redirectAfterLogin();
    }

    public function logout()
    {
        $this->authService->logout();
        $this->addFlash('info', trans('messages.logout'));
        $this->redirect('/');
    }

    /**
     * Redirect to the URL the user originally requested before being sent to /login.
     * Falls back to '/' if no return-to URL is stored or if it's invalid.
     * Security: only allows internal paths (starting with '/', not '//').
     */
    private function redirectAfterLogin(): void
    {
        $returnTo = $_SESSION['redirect_after_login'] ?? '/';
        unset($_SESSION['redirect_after_login']);
        // Safety: only allow internal paths, prevent open redirect
        if ($returnTo === '' || $returnTo[0] !== '/' || str_starts_with($returnTo, '//')) {
            $returnTo = '/';
        }
        $this->redirect($returnTo);
    }
}
