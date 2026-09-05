<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Service\AuthService;
use App\Service\CreditService;
use App\Service\DiscordService;
use App\Service\ScMembersSyncService;
use App\Service\UserService;
use App\Enum\SystemRole;

/**
 * Controller for the Organization Members page.
 * Lists all registered website users and unregistered Discord guild members.
 */
class UserController extends Controller
{
    private AuthService $auth;
    private UserService $userService;
    private DiscordService $discordService;
    private CreditService $creditService;
    private ScMembersSyncService $scMembersSyncService;

    public function __construct()
    {
        $this->auth = new AuthService();
        $this->userService = new UserService();
        $this->discordService = new DiscordService();
        $this->creditService = new CreditService();
        $this->scMembersSyncService = new ScMembersSyncService();

        if (!$this->auth->isAuthenticated()) {
            $this->redirect('/login');
        }
    }

    /**
     * Renders the page shell with an HTMX lazy-loading placeholder.
     * The actual member list is fetched asynchronously via /members/list.
     */
    public function index(): void
    {
        $this->render('members/index', [
            'pageTitle' => trans('members.title'),
        ]);
    }

    /**
     * HTMX endpoint: returns the HTML table fragment with all members.
     * Merges registered users with Discord guild members.
     */
    public function renderList(): void
    {
        $registeredUsers = $this->userService->findAll();
        $discordMembers = $this->discordService->getGuildMembers();
        $botReachable = !empty($discordMembers) || $this->discordService->isBotReachable();

        // Build a map of registered users keyed by discord_id (string)
        $registeredByDiscordId = [];
        foreach ($registeredUsers as $user) {
            if (!empty($user->discord_id)) {
                $registeredByDiscordId[(string)$user->discord_id] = $user;
            }
        }

        // Build a set of Discord member IDs (as strings)
        $discordIds = [];
        foreach ($discordMembers as $dm) {
            $id = (string)($dm['id'] ?? '');
            if ($id !== '') {
                $discordIds[$id] = true;
            }
        }

        $registeredRows = [];
        $unregisteredRows = [];

        // 1) Process Discord members: match to registered users or mark as unregistered
        foreach ($discordMembers as $dm) {
            $discordId = (string)($dm['id'] ?? '');
            $dmName = $dm['name'] ?? '';
            $dmDisplayName = $dm['display_name'] ?? null;
            $dmNick = $dm['nick'] ?? null;
            $dmRoles = $dm['roles'] ?? [];
            $dmIsOwner = $dm['is_owner'] ?? false;

            if (isset($registeredByDiscordId[$discordId])) {
                $user = $registeredByDiscordId[$discordId];
                $registeredRows[] = [
                    'user' => $user,
                    'discord_member' => $dm,
                    'discord_name' => $dmName,
                    'discord_display_name' => $dmDisplayName,
                    'discord_nick' => $dmNick,
                    'discord_roles' => $dmRoles,
                    'is_owner' => $dmIsOwner,
                    'in_discord' => true,
                ];
                unset($registeredByDiscordId[$discordId]);
            } else {
                $unregisteredRows[] = [
                    'user' => null,
                    'discord_member' => $dm,
                    'discord_name' => $dmName,
                    'discord_display_name' => $dmDisplayName,
                    'discord_nick' => $dmNick,
                    'discord_roles' => $dmRoles,
                    'is_owner' => $dmIsOwner,
                    'in_discord' => true,
                ];
            }
        }

        // 2) Registered users whose discord_id is NOT in the Discord member list (left the server)
        foreach ($registeredByDiscordId as $user) {
            $rolesArr = json_decode($user->discord_roles ?? '[]', true);
            $registeredRows[] = [
                'user' => $user,
                'discord_member' => null,
                'discord_name' => $user->discord_name,
                'discord_display_name' => $user->display_name,
                'discord_nick' => $user->discord_nick,
                'discord_roles' => is_array($rolesArr) ? $rolesArr : [],
                'is_owner' => false,
                'in_discord' => false,
            ];
        }

        // Sort registered rows alphabetically by username
        usort($registeredRows, function ($a, $b) {
            return strcasecmp($a['user']->username, $b['user']->username);
        });

        // Sort unregistered rows alphabetically by Discord name
        usort($unregisteredRows, function ($a, $b) {
            return strcasecmp($a['discord_name'] ?? '', $b['discord_name'] ?? '');
        });

        // Compute credit balances for registered users
        $creditBalances = [];
        foreach ($registeredRows as $row) {
            $uid = $row['user']->id;
            $creditBalances[$uid] = $this->creditService->getUserBalance($uid);
        }

        // Batch driving licences for registered users (icons column)
        $licencesByUser = (new \App\Service\LicenceService())->getLicencesForUsers(
            array_map(fn($row) => (int)$row['user']->id, $registeredRows)
        );

        // Check if current user is admin (for adjust link)
        $isAdmin = function_exists('user_can') && user_can(SystemRole::ADMIN);

        $this->renderPartial('members/list', [
            'registeredRows'   => $registeredRows,
            'unregisteredRows' => $unregisteredRows,
            'botReachable'      => $botReachable,
            'creditBalances'    => $creditBalances,
            'isAdmin'           => $isAdmin,
            'licencesByUser'    => $licencesByUser,
        ]);
    }

    /**
     * POST /members/sync-roster — Admin-only: sync the full org roster from the SC API.
     * Triggers ScMembersSyncService::syncAll() and re-links all users.
     */
    public function syncRoster(): void
    {
        if (!function_exists('user_can') || !user_can(SystemRole::ADMIN)) {
            $this->addFlash('danger', trans('messages.unauthorized'));
            $this->redirect('/members');
        }

        $count = $this->scMembersSyncService->syncAll();

        if ($count > 0) {
            $this->addFlash('success', trans('members.sync_roster_success', ['count' => $count]));
        } else {
            $this->addFlash('danger', trans('members.sync_roster_failed'));
        }

        $this->redirect('/members');
    }
}