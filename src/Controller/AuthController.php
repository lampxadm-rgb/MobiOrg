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

        // 2b. Sync con Bot (Legacy check & Role Sync)
        $guildMember = $this->discordService->getGuildMember($discordUser['id']);
        $rolesJson = '[]';
        $nick = null;

        // 3. Cerca o Crea Utente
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

        // 4. Login nel sistema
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
