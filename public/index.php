<?php
require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use App\Core\Database;

// Load Environment Variables
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->safeLoad();

// Debug: mostra gli errori nell'output SOLO se APP_DEBUG=true (dev).
// In produzione (container) il debug resta OFF: un warning nel body della
// risposta (es. 302) viene intercettato da ModSecurity CRS sull'host che
// sostituisce la risposta con 403. Gli errori vanno comunque nell'error log.
$appDebug = filter_var((string)($_ENV['APP_DEBUG'] ?? 'false'), FILTER_VALIDATE_BOOLEAN);
ini_set('display_errors', $appDebug ? '1' : '0');
ini_set('display_startup_errors', $appDebug ? '1' : '0');
error_reporting(E_ALL); // log sempre attivo; il display solo in debug

// Load Helpers
require_once __DIR__ . '/../src/Core/helpers.php';

// Init Session and Handle Language Switch
App\Core\AppMiddleware::startSession();

// Init Translator (After Session Start)
App\Core\Translator::init();

// Run Global Middleware (RememberMe, Security)
App\Core\AppMiddleware::run();

// Set Global Timezone
// Sourced exclusively from $_ENV['TIMEZONE'] (container .env); no longer read from system_settings.
$globalTimezone = $_ENV['TIMEZONE'];
date_default_timezone_set($globalTimezone);

// Basic Router (Example)
// parse_url() can return null for the path component on malformed REQUEST_URI
// (e.g. "///", "http://", "?only=query") sent by scanners/probes. Coerce to '/'
// so downstream string functions (pathinfo, str_starts_with, etc.) never fatal.
$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// --- HTTP Method Guard: centralizziamo le rotte POST-only ---
// Se una rotta state-changing riceve GET (o altro), rispondiamo 405 Method Not Allowed.
// Le rotte dinamiche (con parametri regex) sono elencate con il loro prefisso.
$postOnlyRoutes = [
    // Auth
    '/login/password',
    // SSO (token submitted via POST form from portal)
    '/sso/callback',
    // Admin settings
    // '/admin/settings/update',  ← removed (API config moved to portal)
    '/admin/bank/update',
    '/admin/theme/save',
    '/admin/theme/refresh-branding',
    '/admin/roles/update',
    '/admin/homepage/update',
    '/admin/events/save',
    '/admin/events/delete',
    '/admin/events/save-voice-channels',
    //'/admin/credits/adjust',
    '/admin/loadouts/save',
    // Events
    '/events/signup',
    '/events/publish',
    '/events/store',
    '/events/delete',
    '/events/toggle-starcomms',
    '/events/squads/create',
    '/events/squads/delete',
    '/events/squads/member/add',
    '/events/squads/member/remove',
    '/events/squads/member/update',
    '/events/external-orgs/add',
    '/events/external-orgs/remove',
    '/events/external-orgs/assign',
    '/events/external-orgs/unassign',
    '/events/assignments/assign',
    '/events/assignments/remove',
    // Profile
    '/profile/theme',
    '/profile/sc-handle',
    '/profile/sc-handle/refresh',
    // Vehicles
    '/vehicles/add',
    '/vehicles/delete',
    '/vehicles/update-loaners',
    // Assets (state-changing — POST-only endpoints, no GET form-render)
    '/assets/share',
    '/assets/trade-manage',
    // Bank (state-changing submit endpoints)
    '/bank/admin/manage-funds/submit',
    '/bank/events/submit',
    '/bank/donate/submit',
    '/bank/expense',
    '/bank/transaction/manage',
    '/bank/transfer',
    '/bank/create-event-payment',
    '/bank/banker/salary-payment/create',
    // Operations
    '/operation/manage',
    // Licences (state-changing)
    '/licences/create',
    '/licences/update',
    '/licences/delete',
    '/licences/assign',
    '/licences/revoke',
    // API Notifications (state-changing)
    '/api/notifications/subscribe',
    '/api/notifications/mark-read',
    '/api/notifications/mark-all-read',
    // Members (admin state-changing)
    '/members/sync-roster',
];

// Rotte POST-only dinamiche (regex => true). Controllate con preg_match.
$postOnlyPatterns = [
    '#^/admin/loadouts/([0-9]+)/delete$#',
];

if ($requestMethod !== 'POST') {
    if (in_array($requestUri, $postOnlyRoutes, true)) {
        http_response_code(405);
        header('Allow: POST');
        echo '405 Method Not Allowed';
        exit;
    }
    foreach ($postOnlyPatterns as $pattern) {
        if (preg_match($pattern, $requestUri)) {
            http_response_code(405);
            header('Allow: POST');
            echo '405 Method Not Allowed';
            exit;
        }
    }
}

// --- DI Container ---
$container = new \App\Core\Container();

// Service registrations (singletons — shared within a single request)
// The lazy getters in AssetService/OperationService prevent circular dependency
// by only instantiating on first use.
$container->set(\App\Service\TransactionService::class, fn($c) => new \App\Service\TransactionService());
$container->set(\App\Service\UserService::class, fn($c) => new \App\Service\UserService());
$container->set(\App\Service\CreditService::class, fn($c) => new \App\Service\CreditService());
$container->set(\App\Service\AssetService::class, fn($c) => new \App\Service\AssetService(
    $c->get(\App\Service\CreditService::class)
));
$container->set(\App\Service\OperationService::class, fn($c) => new \App\Service\OperationService(
    $c->get(\App\Service\TransactionService::class),
    $c->get(\App\Service\UserService::class),
    $c->get(\App\Service\AssetService::class),
    $c->get(\App\Service\CreditService::class)
));
$container->set(\App\Service\EventService::class, fn($c) => new \App\Service\EventService());
$container->set(\App\Service\AuthService::class, fn($c) => new \App\Service\AuthService());
$container->set(\App\Service\SystemSettingService::class, fn($c) => new \App\Service\SystemSettingService());
$container->set(\App\Service\BackupService::class, fn($c) => new \App\Service\BackupService());
$container->set(\App\Service\WipeService::class, fn($c) => new \App\Service\WipeService(
    $c->get(\App\Service\BackupService::class),
    $c->get(\App\Service\CreditService::class)
));

// VehicleController needs constructor DI (the only controller with DI for now)
$container->set(\App\Controller\VehicleController::class, fn($c) => new \App\Controller\VehicleController(
    new \App\Service\UserVehicleService(),
    $c->get(\App\Service\AuthService::class),
    new \App\Service\VehicleLoadoutService()
), false); // false = not shared (new instance per request)

// AdminWipeController needs constructor DI for WipeService + BackupService + SystemSettingService
$container->set(\App\Controller\AdminWipeController::class, fn($c) => new \App\Controller\AdminWipeController(
    $c->get(\App\Service\WipeService::class),
    $c->get(\App\Service\BackupService::class),
    $c->get(\App\Service\SystemSettingService::class)
), false); // false = not shared (new instance per request)

// StarCommsService (singleton — shares the Guzzle client + roster cache across a request)
$container->set(\App\Service\StarCommsService::class, fn($c) => new \App\Service\StarCommsService());

// --- Route Table ---
// Each route: 'METHOD /path' => [Controller::class, 'method', $paramExtract]
// For static routes, $paramExtract is null.
// For dynamic routes, it's a closure that receives $matches and returns array of args.
// Routes are grouped by domain for readability.

$routes = [
    // --- HOME ---
    'GET /'              => [\App\Controller\HomeController::class, 'index'],
    'GET /index.php'     => [\App\Controller\HomeController::class, 'index'],

    // --- STAR COMMS LAUNCH PAGE (auth required) ---
    // Discord embeds can't link starcomms:// directly; this HTTP endpoint
    // serves an HTML page that launches the starcomms:// URI passed in ?uri=.
    // Requires authentication — guests are redirected to /login; the redirect
    // after login resumes here (query string preserved via REQUEST_URI).
    'GET /sc-launch'     => [\App\Controller\HomeController::class, 'scLaunch'],

    // --- AUTH ---
    'GET /login'         => [\App\Controller\AuthController::class, 'showLoginForm'],
    'GET /login/oauth'   => [\App\Controller\AuthController::class, 'login'],
    'POST /login/password' => [\App\Controller\AuthController::class, 'processPasswordLogin'],
    'GET /callback'      => [\App\Controller\AuthController::class, 'callback'],
    'GET /logout'        => [\App\Controller\AuthController::class, 'logout'],

    // --- SSO (Centralized OAuth via Portal) ---
    'GET /sso/login'     => [\App\Controller\AuthController::class, 'ssoLogin'],
    'POST /sso/callback' => [\App\Controller\AuthController::class, 'ssoCallback'],

    // --- ADMIN ---
    'GET /admin'                  => [\App\Controller\AdminController::class, 'index'],
    'GET /admin/bank'             => [\App\Controller\AdminController::class, 'bankSettings'],
    'POST /admin/bank/update'     => [\App\Controller\AdminController::class, 'updateBankSettings'],
    'GET /admin/theme'            => [\App\Controller\AdminController::class, 'siteTheme'],
    'POST /admin/theme/save'      => [\App\Controller\AdminController::class, 'saveSiteTheme'],
    'POST /admin/theme/refresh-branding' => [\App\Controller\AdminController::class, 'refreshBranding'],
    'GET /admin/roles'            => [\App\Controller\AdminController::class, 'rolesConfig'],
    'POST /admin/roles/update'    => [\App\Controller\AdminController::class, 'updateRole'],
    'GET /admin/homepage'         => [\App\Controller\AdminController::class, 'homepageConfig'],
    'POST /admin/homepage/update' => [\App\Controller\AdminController::class, 'updateHomepageConfig'],
    'GET /admin/logs'             => [\App\Controller\AdminController::class, 'logs'],
    'POST /admin/notifications/clear-subscriptions' => [\App\Controller\AdminController::class, 'clearPushSubscriptions'],

    // --- ADMIN: EVENTS ---
    'GET /admin/events'                   => [\App\Controller\AdminEventController::class, 'index'],
    'POST /admin/events/save'             => [\App\Controller\AdminEventController::class, 'save'],
    'POST /admin/events/delete'           => [\App\Controller\AdminEventController::class, 'delete'],
    'POST /admin/events/save-voice-channels' => [\App\Controller\AdminEventController::class, 'saveVoiceChannels'],
    'POST /admin/events/save-bot-config'     => [\App\Controller\AdminEventController::class, 'saveBotConfig'],

    // --- ADMIN: CREDITS ---
    'GET /admin/credits/adjust'  => [\App\Controller\ProfileController::class, 'adminAdjustCredits'],
    'POST /admin/credits/adjust' => [\App\Controller\ProfileController::class, 'adminAdjustCredits'],

    // --- ADMIN: WIPE & PERIODIC CLOSE ---
    'GET /admin/wipe'                  => [\App\Controller\AdminWipeController::class, 'index'],
    'GET /admin/wipe/preview'          => [\App\Controller\AdminWipeController::class, 'preview'],
    'POST /admin/wipe/execute'          => [\App\Controller\AdminWipeController::class, 'execute'],
    'GET /admin/wipe/backups'          => [\App\Controller\AdminWipeController::class, 'backups'],
    'GET /admin/wipe/backups/view'     => [\App\Controller\AdminWipeController::class, 'backupView'],
    'GET /admin/wipe/backups/browse'   => [\App\Controller\AdminWipeController::class, 'browseArchive'],
    'POST /admin/wipe/schedule'         => [\App\Controller\AdminWipeController::class, 'updateSchedule'],

    // --- ADMIN: STAR COMMS ---
    'GET /admin/starcomms'        => [\App\Controller\AdminStarCommsController::class, 'index'],
    'POST /admin/starcomms/save'  => [\App\Controller\AdminStarCommsController::class, 'save'],
    'POST /admin/starcomms/test'  => [\App\Controller\AdminStarCommsController::class, 'test'],
    'POST /admin/starcomms/rename-leader-net' => [\App\Controller\AdminStarCommsController::class, 'renameLeaderNet'],

    // --- ADMIN: COLLABORATION (org-to-org collaboration via portal) ---
    'GET /admin/collaboration'                  => [\App\Controller\AdminCollabController::class, 'index'],
    'POST /admin/collaboration/settings'        => [\App\Controller\AdminCollabController::class, 'saveSettings'],
    'POST /admin/collaboration/friends/invite'   => [\App\Controller\AdminCollabController::class, 'inviteFriend'],
    'POST /admin/collaboration/friends/respond'  => [\App\Controller\AdminCollabController::class, 'respondToInvitation'],
    'POST /admin/collaboration/friends/remove'   => [\App\Controller\AdminCollabController::class, 'removeFriend'],
    'POST /admin/collaboration/requests/create'  => [\App\Controller\AdminCollabController::class, 'createRequest'],
    'POST /admin/collaboration/requests/respond' => [\App\Controller\AdminCollabController::class, 'respondToRequest'],
    'GET /admin/collaboration/requests/incoming-widget' => [\App\Controller\AdminCollabController::class, 'incomingWidget'],
    // Event sharing
    'POST /admin/collaboration/events/share'     => [\App\Controller\AdminCollabController::class, 'createEventShare'],
    'POST /admin/collaboration/events/cancel'     => [\App\Controller\AdminCollabController::class, 'cancelEventShare'],
    'POST /admin/collaboration/events/cancel-org' => [\App\Controller\AdminCollabController::class, 'cancelEventShareForOrg'],
    'POST /admin/collaboration/events/accept'     => [\App\Controller\AdminCollabController::class, 'acceptEventShare'],
    'POST /admin/collaboration/events/decline'    => [\App\Controller\AdminCollabController::class, 'declineEventShare'],
    'POST /admin/collaboration/events/withdraw'   => [\App\Controller\AdminCollabController::class, 'withdrawEventShare'],
    'POST /admin/collaboration/events/claim-host' => [\App\Controller\AdminCollabController::class, 'claimStarCommsHost'],
    'POST /admin/collaboration/events/sync'       => [\App\Controller\AdminCollabController::class, 'syncEventShareData'],
    'GET /admin/collaboration/events/incoming-widget' => [\App\Controller\AdminCollabController::class, 'eventSharesWidget'],
    'GET /admin/collaboration/events/participants'     => [\App\Controller\AdminCollabController::class, 'eventShareParticipants'],

    // --- API: BOT (no CSRF, IP/secret auth) ---
    'POST /api/bot/sync-roles'      => [\App\Controller\Api\BotController::class, 'syncRoles'],
    'GET /api/bot/config'           => [\App\Controller\Api\BotController::class, 'getConfig'],
    'POST /api/bot/register'        => [\App\Controller\Api\BotController::class, 'register'],
    'POST /api/bot/reset-password'  => [\App\Controller\Api\BotController::class, 'resetPassword'],
    'POST /api/bot/user'            => [\App\Controller\Api\BotController::class, 'updateUser'],
    'POST /api/bot/test'            => [\App\Controller\Api\BotController::class, 'testConnection'],
    // Bot-secured endpoints (requireBotSecret called inline in route)
    'GET /api/bot/event-channels'   => [\App\Controller\Api\EventApiController::class, 'getChannels'],
    'POST /api/bot/event-channels'  => [\App\Controller\Api\EventApiController::class, 'getChannels'],
    'POST /api/bot/event-signup'    => [\App\Controller\Api\EventApiController::class, 'saveSubscription'],
    'POST /api/bot/event-collab-info' => [\App\Controller\Api\EventApiController::class, 'getCollabInfo'],
    'POST /api/bot/presence'        => [\App\Controller\Api\EventApiController::class, 'markPresence'],

    // --- API: NOTIFICATIONS ---
    'POST /api/notifications/subscribe'   => [\App\Controller\Api\NotificationController::class, 'subscribe'],
    'GET /api/notifications'              => [\App\Controller\Api\NotificationController::class, 'getLatest'],
    'POST /api/notifications/mark-read'   => [\App\Controller\Api\NotificationController::class, 'markRead'],
    'POST /api/notifications/mark-all-read' => [\App\Controller\Api\NotificationController::class, 'markAllRead'],
    'GET /api/sc/check-handle'             => [\App\Controller\Api\StarCitizenController::class, 'checkHandle'],

    // --- API: CHANNELS ---
    'GET /api/channels' => [\App\Controller\Api\EventApiController::class, 'getDiscordChannels'],

    // --- EVENTS ---
    'GET /events'        => [\App\Controller\EventController::class, 'index'],
    'GET /events/show'   => [\App\Controller\EventController::class, 'show'],
    'POST /events/signup' => [\App\Controller\EventController::class, 'signup'],
    'POST /events/publish' => [\App\Controller\EventController::class, 'publish'],
    'POST /events/toggle-starcomms' => [\App\Controller\EventController::class, 'toggleStarcomms'],
    'GET /events/create' => [\App\Controller\EventController::class, 'create'],
    'POST /events/store' => [\App\Controller\EventController::class, 'store'],
    'GET /events/edit'   => [\App\Controller\EventController::class, 'edit'],
    'POST /events/update' => [\App\Controller\EventController::class, 'update'],
    'POST /events/delete' => [\App\Controller\EventController::class, 'delete'],

    // --- EVENTS: SQUADS ---
    'GET /events/squads'              => [\App\Controller\EventSquadController::class, 'index'],
    'POST /events/squads/create'      => [\App\Controller\EventSquadController::class, 'createSquad'],
    'POST /events/squads/delete'      => [\App\Controller\EventSquadController::class, 'deleteSquad'],
    'POST /events/squads/member/add'    => [\App\Controller\EventSquadController::class, 'addMember'],
    'POST /events/squads/member/remove' => [\App\Controller\EventSquadController::class, 'removeMember'],
    'POST /events/squads/member/update' => [\App\Controller\EventSquadController::class, 'updateMember'],
    'GET /events/squads/list'         => [\App\Controller\EventSquadController::class, 'renderSquadsList'],
    'GET /events/squads/archived-nets' => [\App\Controller\EventSquadController::class, 'archivedNets'],
    'GET /events/external-orgs'       => [\App\Controller\EventStarCommsExternalController::class, 'panel'],
    'POST /events/external-orgs/add'   => [\App\Controller\EventStarCommsExternalController::class, 'add'],
    'POST /events/external-orgs/remove' => [\App\Controller\EventStarCommsExternalController::class, 'remove'],
    'POST /events/external-orgs/assign' => [\App\Controller\EventStarCommsExternalController::class, 'assign'],
    'POST /events/external-orgs/unassign' => [\App\Controller\EventStarCommsExternalController::class, 'unassign'],

    // --- EVENTS: ASSIGNMENTS ---
    'GET /events/assignments'         => [\App\Controller\EventAssignmentController::class, 'index'],
    'GET /events/assignments/list'    => [\App\Controller\EventAssignmentController::class, 'renderList'],
    'POST /events/assignments/assign'   => [\App\Controller\EventAssignmentController::class, 'assignVehicle'],
    'POST /events/assignments/remove'   => [\App\Controller\EventAssignmentController::class, 'removeAssignment'],

    // --- PROFILE ---
    'GET /profile'             => [\App\Controller\ProfileController::class, 'index'],
    'POST /profile/theme'      => [\App\Controller\ProfileController::class, 'updateTheme'],
    'POST /profile/sc-handle'         => [\App\Controller\ProfileController::class, 'updateScHandle'],
    'POST /profile/sc-handle/refresh' => [\App\Controller\ProfileController::class, 'refreshScHandle'],
    'GET /profile/credits'     => [\App\Controller\ProfileController::class, 'credits'],
    'GET /profile/credits-widget' => [\App\Controller\ProfileController::class, 'creditsWidget'],
    'GET /profile/notifications'  => [\App\Controller\ProfileController::class, 'notifications'],
    'POST /profile/notifications' => [\App\Controller\ProfileController::class, 'notifications'],

    // --- VEHICLES (DI controller) ---
    'GET /vehicles'                 => [\App\Controller\VehicleController::class, 'index'],
    'GET /vehicles/fleet'           => [\App\Controller\VehicleController::class, 'fleet'],
    'POST /vehicles/add'            => [\App\Controller\VehicleController::class, 'add'],
    'POST /vehicles/delete'         => [\App\Controller\VehicleController::class, 'delete'],
    'POST /vehicles/update-loaners' => [\App\Controller\VehicleController::class, 'updateLoaners'],
    'POST /vehicles/loadouts/save'    => [\App\Controller\VehicleController::class, 'saveLoadout'],
    'POST /vehicles/loadouts/update'  => [\App\Controller\VehicleController::class, 'updateLoadout'],
    'POST /vehicles/loadouts/save-as' => [\App\Controller\VehicleController::class, 'saveAsLoadout'],
    'POST /vehicles/loadouts/select'  => [\App\Controller\VehicleController::class, 'selectLoadout'],
    'POST /vehicles/loadouts/delete'  => [\App\Controller\VehicleController::class, 'deleteLoadout'],

    // --- ASSETS ---
    'GET /assets'               => [\App\Controller\AssetController::class, 'index'],
    'GET /assets/add'           => [\App\Controller\AssetController::class, 'add'],
    'POST /assets/add'          => [\App\Controller\AssetController::class, 'add'],
    'GET /assets/transfer'      => [\App\Controller\AssetController::class, 'transfer'],
    'POST /assets/transfer'     => [\App\Controller\AssetController::class, 'transfer'],
    'GET /assets/transfer-roles' => [\App\Controller\AssetController::class, 'transferRoles'],
    'POST /assets/share'        => [\App\Controller\AssetController::class, 'toggleShare'],
    'GET /assets/request'       => [\App\Controller\AssetController::class, 'request'],
    'POST /assets/request'      => [\App\Controller\AssetController::class, 'request'],
    'GET /assets/history'       => [\App\Controller\AssetController::class, 'history'],
    'GET /assets/operation'     => [\App\Controller\AssetController::class, 'operation'],
    'GET /assets/edit'          => [\App\Controller\AssetController::class, 'edit'],
    'POST /assets/edit'         => [\App\Controller\AssetController::class, 'edit'],
    'GET /assets/delete'        => [\App\Controller\AssetController::class, 'delete'],
    'POST /assets/delete'       => [\App\Controller\AssetController::class, 'delete'],
    'POST /assets/delete-log'   => [\App\Controller\AssetController::class, 'deleteLog'],
    'GET /assets/donate'        => [\App\Controller\AssetController::class, 'donate'],
    'POST /assets/donate'       => [\App\Controller\AssetController::class, 'donate'],
    'GET /assets/use-in-event'  => [\App\Controller\AssetController::class, 'useInEvent'],
    'POST /assets/use-in-event' => [\App\Controller\AssetController::class, 'useInEvent'],
    'GET /assets/admin'         => [\App\Controller\AssetController::class, 'adminView'],
    'GET /assets/shared'        => [\App\Controller\AssetController::class, 'shared'],
    'GET /assets/org'           => [\App\Controller\AssetController::class, 'orgView'],
    'GET /assets/price'         => [\App\Controller\AssetController::class, 'priceEdit'],
    'POST /assets/price'        => [\App\Controller\AssetController::class, 'priceEdit'],
    'GET /assets/merchant-price' => [\App\Controller\AssetController::class, 'merchantPriceEdit'],
    'POST /assets/merchant-price' => [\App\Controller\AssetController::class, 'merchantPriceEdit'],
    'GET /assets/purchase'      => [\App\Controller\AssetController::class, 'purchase'],
    'POST /assets/purchase'     => [\App\Controller\AssetController::class, 'purchase'],

    // --- ASSETS: Cross-Org Trading ---
    'GET /assets/trading'                 => [\App\Controller\AssetController::class, 'trading'],
    'GET /assets/trading/cart-add'        => [\App\Controller\AssetController::class, 'cartAdd'],
    'POST /assets/trading/cart-add'       => [\App\Controller\AssetController::class, 'cartAdd'],
    'GET /assets/trading/cart-review'     => [\App\Controller\AssetController::class, 'cartReview'],
    'GET /assets/trade-approve-modal'     => [\App\Controller\AssetController::class, 'tradeApproveModal'],
    'POST /assets/trade-manage'           => [\App\Controller\AssetController::class, 'tradeManage'],
    'GET /assets/trade-incoming-widget'   => [\App\Controller\AssetController::class, 'tradeIncomingWidget'],

    // --- BANK ---
    'GET /bank'                           => [\App\Controller\BankController::class, 'index'],
    'GET /bank/admin'                     => [\App\Controller\BankController::class, 'admin'],
    'GET /bank/admin/manage-funds'        => [\App\Controller\BankController::class, 'adminAddFunds'],
    'POST /bank/admin/manage-funds/submit' => [\App\Controller\BankController::class, 'adminAddFundsSubmit'],
    'GET /bank/donate'                    => [\App\Controller\BankController::class, 'donate'],
    'GET /bank/events'                    => [\App\Controller\BankController::class, 'events'],
    'POST /bank/events/submit'            => [\App\Controller\BankController::class, 'createEventMovement'],
    'POST /bank/donate/submit'            => [\App\Controller\BankController::class, 'createDonation'],
    'GET /bank/banker'                    => [\App\Controller\BankController::class, 'banker'],
    'GET /bank/banker/approvals'          => [\App\Controller\BankController::class, 'bankerApprovals'],
    'GET /bank/banker/transfer'           => [\App\Controller\BankController::class, 'bankerTransfer'],
    'GET /bank/banker/expense'            => [\App\Controller\BankController::class, 'bankerExpense'],
    'GET /bank/captain'                   => [\App\Controller\BankController::class, 'captain'],
    'GET /bank/captain/expense'           => [\App\Controller\BankController::class, 'captainExpense'],
    'POST /bank/expense'                  => [\App\Controller\BankController::class, 'expenseSubmit'],
    'GET /bank/merchant'                  => [\App\Controller\BankController::class, 'merchant'],
    'GET /bank/merchant/transfer'         => [\App\Controller\BankController::class, 'merchantTransfer'],
    'POST /bank/transaction/manage'       => [\App\Controller\BankController::class, 'manageTransaction'],
    'POST /bank/transfer'                 => [\App\Controller\BankController::class, 'transferFunds'],
    'GET /bank/calculate-event-payment'  => [\App\Controller\BankController::class, 'calculateEventPayment'],
    'POST /bank/create-event-payment'     => [\App\Controller\BankController::class, 'createEventPayment'],
    'GET /bank/banker/salary-payment'          => [\App\Controller\BankController::class, 'salaryPayment'],
    'GET /bank/banker/salary-payment/preview'  => [\App\Controller\BankController::class, 'calculateSalaryPaymentPreview'],
    'POST /bank/banker/salary-payment/create'  => [\App\Controller\BankController::class, 'createSalaryPayment'],
    'GET /bank/operation'                 => [\App\Controller\BankController::class, 'operation'],

    // --- OPERATIONS ---
    'GET /operation'          => [\App\Controller\OperationController::class, 'show'],
    'POST /operation/manage'  => [\App\Controller\OperationController::class, 'manage'],

    // --- LOADOUTS ---
    'GET /loadouts'              => [\App\Controller\LoadoutFpsController::class, 'index'],
    'GET /admin/loadouts/create' => [\App\Controller\AdminLoadoutFpsController::class, 'create'],
    'POST /admin/loadouts/save'  => [\App\Controller\AdminLoadoutFpsController::class, 'save'],

    // --- MEMBERS ---
    'GET /members'           => [\App\Controller\UserController::class, 'index'],
    'GET /members/list'      => [\App\Controller\UserController::class, 'renderList'],
    'POST /members/sync-roster' => [\App\Controller\UserController::class, 'syncRoster'],

    // --- LICENCES (vehicle driving licences) ---
    'GET /licences'            => [\App\Controller\LicenceController::class, 'index'],
    'POST /licences/create'    => [\App\Controller\LicenceController::class, 'create'],
    'POST /licences/update'    => [\App\Controller\LicenceController::class, 'update'],
    'POST /licences/delete'    => [\App\Controller\LicenceController::class, 'delete'],
    'GET /licences/preview'   => [\App\Controller\LicenceController::class, 'previewVehicles'],
    'POST /licences/assign'    => [\App\Controller\LicenceController::class, 'assign'],
    'POST /licences/revoke'    => [\App\Controller\LicenceController::class, 'revoke'],
    'GET /licences/holders'   => [\App\Controller\LicenceController::class, 'holders'],
];

// Dynamic routes (regex-based): pattern => [Controller::class, 'method', paramMapClosure]
$dynamicRoutes = [
    // Vehicles: /vehicles/{id}
    '#^GET /vehicles/(\d+)$#' => [
        \App\Controller\VehicleController::class, 'view',
        fn($m) => [(int)$m[1]],
    ],
    // Vehicles loadouts partial: /vehicles/{id}/loadouts (HTMX)
    '#^GET /vehicles/(\d+)/loadouts$#' => [
        \App\Controller\VehicleController::class, 'loadouts',
        fn($m) => [(int)$m[1]],
    ],
    // Admin loadouts: /admin/loadouts/{id}/edit
    '#^GET /admin/loadouts/([0-9]+)/edit$#' => [
        \App\Controller\AdminLoadoutFpsController::class, 'edit',
        fn($m) => [(int)$m[1]],
    ],
    // Admin loadouts: /admin/loadouts/{id}/delete
    '#^POST /admin/loadouts/([0-9]+)/delete$#' => [
        \App\Controller\AdminLoadoutFpsController::class, 'delete',
        fn($m) => [(int)$m[1]],
    ],
    // Assets role views: /assets/{storekeeper|banker|captain|merchant}
    '#^GET /assets/(storekeeper|banker|captain|merchant)$#' => [
        \App\Controller\AssetController::class, 'roleView',
        fn($m) => [$m[1]],
    ],
    // Assets role operation: /assets/{role}/operation
    '#^GET /assets/(storekeeper|banker|captain|merchant)/operation$#' => [
        \App\Controller\AssetController::class, 'operation',
        fn($m) => [$m[1]],
    ],
    // Assets role history: /assets/{role}/history
    '#^GET /assets/(storekeeper|banker|captain|merchant)/history$#' => [
        \App\Controller\AssetController::class, 'history',
        fn($m) => [$m[1]],
    ],
    // Assets admin operation/history — pass 'admin' explicitly so the
    // navigation context is preserved (links stay under /assets/admin/*).
    // Without this, history() derives roleContext from the asset owner and
    // operation links point to /assets/{ownerRole}/operation instead of
    // /assets/admin/operation.
    '#^GET /assets/admin/operation$#' => [
        \App\Controller\AssetController::class, 'operation',
        fn($m) => ['admin'],
    ],
    '#^GET /assets/admin/history$#' => [
        \App\Controller\AssetController::class, 'history',
        fn($m) => ['admin'],
    ],
    // Bank role operation: /bank/{admin|banker|captain|merchant}/operation
    '#^GET /bank/(admin|banker|captain|merchant)/operation$#' => [
        \App\Controller\BankController::class, 'operation',
        fn($m) => [$m[1]],
    ],
];

// Deprecated routes (301 redirect)
$deprecatedRoutes = [
    'GET /bank/salary-payment'         => '/bank/banker/salary-payment',
    'GET /bank/salary-payment/create'  => '/bank/banker/salary-payment/create',
];

// --- Public routes (no auth required) ---
// Guests can access these without being redirected to /login.
$publicRoutes = [
    'GET /',
    'GET /index.php',
    // Note: /sc-launch requires auth — guests are redirected to /login
    //        (redirect_after_login preserves the ?uri= query string).
    // Auth
    'GET /login',
    'GET /login/oauth',
    'POST /login/password',
    'GET /callback',
    'GET /logout',
    // SSO (centralized OAuth via portal — token is the CSRF protection)
    'GET /sso/login',
    'POST /sso/callback',
    // Bot API (uses IP + secret auth, not session)
    'POST /api/bot/sync-roles',
    'GET /api/bot/config',
    'POST /api/bot/register',
    'POST /api/bot/reset-password',
    'POST /api/bot/user',
    'POST /api/bot/test',
    'GET /api/bot/event-channels',
    'POST /api/bot/event-channels',
    'POST /api/bot/event-signup',
    'POST /api/bot/presence',
];

// Regex patterns for public dynamic routes (prefixes)
$publicRoutePatterns = [
    '#^POST /api/bot/#',
];

/**
 * Centralized authentication guard.
 * If the user is not logged in and the route is not public,
 * save the requested URL for post-login resume and redirect to /login.
 * HTMX-aware: emits HX-Redirect header instead of Location for HTMX requests.
 */
function requireAuthOrRedirect(string $routeKey, string $requestUri): void
{
    // Public route? → allow
    global $publicRoutes, $publicRoutePatterns;
    if (in_array($routeKey, $publicRoutes, true)) {
        return;
    }
    foreach ($publicRoutePatterns as $pattern) {
        if (preg_match($pattern, $routeKey)) {
            return;
        }
    }
    // Authenticated? → allow
    if (isset($_SESSION['user_id'])) {
        return;
    }
    // Not authenticated → save return URL and redirect to /login
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '/';
    $_SESSION['flash'] = [
        'type' => 'info',
        'message' => trans('messages.login_required'),
    ];
    if (isset($_SERVER['HTTP_HX_REQUEST'])) {
        http_response_code(200);
        header('HX-Redirect: /login');
    } else {
        header('Location: /login');
    }
    exit;
}

// --- Route Dispatcher ---
$routeKey = $requestMethod . ' ' . $requestUri;

// Bot API port guard: only serve /api/bot/* on the configured local port.
// Requests from the public internet (e.g. port 443) fall through to the 404 handler.
$skipBotRoutes = str_starts_with($requestUri, '/api/bot/')
    && (int)($_SERVER['SERVER_PORT'] ?? 0) !== (int)($_ENV['PORTAL_PORT'] ?? 0);

try {
    // 1. Check deprecated routes first
    if (!$skipBotRoutes && isset($deprecatedRoutes[$routeKey])) {
        header('Location: ' . $deprecatedRoutes[$routeKey], true, 301);
        exit;
    }

    // 2. Check static route table
    if (!$skipBotRoutes && isset($routes[$routeKey])) {
        // Auth guard: redirect guests to /login (with return-to)
        requireAuthOrRedirect($routeKey, $requestUri);

        [$controllerClass, $method] = $routes[$routeKey];
        
        // Special pre-dispatch hooks
        if (str_starts_with($requestUri, '/api/bot/event-')) {
            \App\Core\AppMiddleware::requireBotSecret();
        }
        
        // Resolve controller via container (or direct instantiation)
        if ($container->has($controllerClass)) {
            $controller = $container->get($controllerClass);
        } else {
            $controller = new $controllerClass();
        }
        $controller->$method();
        exit;
    }

    // 3. Check dynamic routes (regex)
    if (!$skipBotRoutes) {
        foreach ($dynamicRoutes as $pattern => $routeInfo) {
            if (preg_match($pattern, $routeKey, $matches)) {
                // Auth guard: redirect guests to /login (with return-to)
                requireAuthOrRedirect($routeKey, $requestUri);

                [$controllerClass, $method, $paramMap] = $routeInfo;
                $args = $paramMap($matches);
                
                if ($container->has($controllerClass)) {
                    $controller = $container->get($controllerClass);
                } else {
                    $controller = new $controllerClass();
                }
                $controller->$method(...$args);
                exit;
            }
        }
    }

    // 4. Fallback: check if route exists without method prefix (for backward compat
    //    with routes that used strpos matching, e.g. /callback, /events/edit?id=X)
    //    These are already in the static table with GET, so this is mainly a safety net.
    
    // 5. 404 Not Found — redirect logged-in users to / with flash, guests to /login
    if (isset($_SESSION['user_id'])) {
        $_SESSION['flash'] = [
            'type' => 'warning',
            'message' => trans('messages.page_not_found'),
        ];
        if (isset($_SERVER['HTTP_HX_REQUEST'])) {
            http_response_code(200);
            header('HX-Redirect: /');
        } else {
            header('Location: /');
        }
        exit;
    }
    // Guest hitting a 404: treat like any other protected route
    requireAuthOrRedirect($routeKey, $requestUri);
    http_response_code(404);
    echo "404 Not Found";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
