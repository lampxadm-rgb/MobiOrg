<?php
require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use App\Core\Database;

// Load Environment Variables
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->safeLoad();

// DEBUG: Abilita visualizzazione errori (Rimuovere in produzione)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Load Helpers
require_once __DIR__ . '/../src/Core/helpers.php';

// Init Session and Handle Language Switch
App\Core\AppMiddleware::startSession();

// Init Translator (After Session Start)
App\Core\Translator::init();

// Run Global Middleware (RememberMe, Security)
App\Core\AppMiddleware::run();

// Set Global Timezone
$settingService = new \App\Service\SystemSettingService();
$globalTimezone = $settingService->get('timezone', 'Europe/Rome');
date_default_timezone_set($globalTimezone);

// Basic Router (Example)
$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Simple Route Dispatcher
try {
    if ($requestUri === '/' || $requestUri === '/index.php') {
        $controller = new \App\Controller\HomeController();
        $controller->index(); // Now handles rendering entirely
    
    } elseif ($requestUri === '/login') {
        $controller = new \App\Controller\AuthController();
        $controller->showLoginForm(); // Mostra il form (Classic + Oauth)
    
    } elseif ($requestUri === '/login/oauth') {
        $controller = new \App\Controller\AuthController();
        $controller->login(); // Avvia flow Discord

    } elseif ($requestUri === '/login/password') {
        $controller = new \App\Controller\AuthController();
        $controller->processPasswordLogin();

    } elseif (strpos($requestUri, '/callback') === 0) { // Gestisce i parametri GET query string
        $controller = new \App\Controller\AuthController();
        $controller->callback();

    } elseif ($requestUri === '/logout') {
        $controller = new \App\Controller\AuthController();
        $controller->logout();

    // --- ADMIN ROUTES ---
    } elseif ($requestUri === '/admin') {
        $controller = new \App\Controller\AdminController();
        $controller->index();

    } elseif ($requestUri === '/admin/settings') {
        $controller = new \App\Controller\AdminController();
        $controller->settings();

    } elseif ($requestUri === '/admin/settings/update') {
        $controller = new \App\Controller\AdminController();
        $controller->updateSettings();
        
    } elseif ($requestUri === '/admin/bank') {
        $controller = new \App\Controller\AdminController();
        $controller->bankSettings();

    } elseif ($requestUri === '/admin/bank/update') {
        $controller = new \App\Controller\AdminController();
        $controller->updateBankSettings();

    } elseif ($requestUri === '/admin/theme') {
        $controller = new \App\Controller\AdminController();
        $controller->siteTheme();

    } elseif ($requestUri === '/admin/theme/save') {
        $controller = new \App\Controller\AdminController();
        $controller->saveSiteTheme();

    } elseif ($requestUri === '/admin/roles') {
        $controller = new \App\Controller\AdminController();
        $controller->rolesConfig();
        
    } elseif ($requestUri === '/admin/roles/update') {
        $controller = new \App\Controller\AdminController();
        $controller->updateRole();

    } elseif ($requestUri === '/admin/homepage') {
        $controller = new \App\Controller\AdminController();
        $controller->homepageConfig();

    } elseif ($requestUri === '/admin/homepage/update') {
        $controller = new \App\Controller\AdminController();
        $controller->updateHomepageConfig();

    } elseif ($requestUri === '/admin/logs') {
        $controller = new \App\Controller\AdminController();
        $controller->logs();

    } elseif ($requestUri === '/admin/uex') {
        $controller = new \App\Controller\UexAdminController();
        $controller->index();

    } elseif ($requestUri === '/admin/uex/sync') {
        $controller = new \App\Controller\UexAdminController();
        $controller->sync();

    } elseif ($requestUri === '/admin/events') {
        $controller = new \App\Controller\AdminEventController();
        $controller->index(); // Categories config

    } elseif ($requestUri === '/admin/events/save') {
        $controller = new \App\Controller\AdminEventController();
        $controller->save(); // Save Category
    
    } elseif ($requestUri === '/admin/events/delete') {
        $controller = new \App\Controller\AdminEventController();
        $controller->delete(); // Delete Category

    } elseif ($requestUri === '/admin/events/save-voice-channels') {
        $controller = new \App\Controller\AdminEventController();
        $controller->saveVoiceChannels(); // Save Voice Channels for Presence

    } elseif ($requestUri === '/admin/events/confirm-credits') {
        $controller = new \App\Controller\AdminEventController();
        $controller->confirmCredits(); // Confirm PENDING event credits

    } elseif ($requestUri === '/api/bot/sync-roles') {
        $controller = new \App\Controller\Api\BotController();
        $controller->syncRoles();
    
    } elseif ($requestUri === '/api/bot/config') {
        $controller = new \App\Controller\Api\BotController();
        $controller->getConfig();

    } elseif ($requestUri === '/api/bot/register') {
        $controller = new \App\Controller\Api\BotController();
        $controller->register();
    
    } elseif ($requestUri === '/api/bot/reset-password') {
        $controller = new \App\Controller\Api\BotController();
        $controller->resetPassword();
        
    } elseif ($requestUri === '/api/bot/user') {
        $controller = new \App\Controller\Api\BotController();
        $controller->updateUser();

    } elseif ($requestUri === '/api/bot/event-channels') {
        \App\Core\AppMiddleware::requireBotSecret();
        $controller = new \App\Controller\Api\EventApiController();
        $controller->getChannels();

    } elseif ($requestUri === '/api/bot/event-signup') {
        \App\Core\AppMiddleware::requireBotSecret();
        $controller = new \App\Controller\Api\EventApiController();
        $controller->saveSubscription();

    } elseif ($requestUri === '/api/bot/presence') {
        \App\Core\AppMiddleware::requireBotSecret();
        $controller = new \App\Controller\Api\EventApiController();
        $controller->markPresence();

    // --- API NOTIFICATIONS ---
    } elseif ($requestUri === '/api/notifications/subscribe') {
        $controller = new \App\Controller\Api\NotificationController();
        $controller->subscribe();

    } elseif ($requestUri === '/api/notifications') {
        $controller = new \App\Controller\Api\NotificationController();
        $controller->getLatest();

    } elseif ($requestUri === '/api/notifications/mark-read') {
        $controller = new \App\Controller\Api\NotificationController();
        $controller->markRead();

    } elseif ($requestUri === '/api/notifications/mark-all-read') {
        $controller = new \App\Controller\Api\NotificationController();
        $controller->markAllRead();

    } elseif ($requestUri === '/api/channels') {
        $controller = new \App\Controller\Api\EventApiController();
        $controller->getDiscordChannels();

    // --- EVENTS ROUTES ---
    } elseif ($requestUri === '/events') {
        $controller = new \App\Controller\EventController();
        $controller->index();
        
    } elseif ($requestUri === '/events/show') {
        $controller = new \App\Controller\EventController();
        $controller->show();

    } elseif ($requestUri === '/events/signup') {
        $controller = new \App\Controller\EventController();
        $controller->signup();

    } elseif ($requestUri === '/events/publish') {
        $controller = new \App\Controller\EventController();
        $controller->publish();

        } elseif (strpos($requestUri, '/events/squads') === 0) {
        $controller = new \App\Controller\EventSquadController();
        if ($requestUri === '/events/squads') $controller->index();
        elseif ($requestUri === '/events/squads/create') $controller->createSquad();
        elseif ($requestUri === '/events/squads/delete') $controller->deleteSquad();
        elseif ($requestUri === '/events/squads/member/add') $controller->addMember();
        elseif ($requestUri === '/events/squads/member/remove') $controller->removeMember();
        elseif ($requestUri === '/events/squads/member/update') $controller->updateMember();
        elseif ($requestUri === '/events/squads/list') $controller->renderSquadsList();

    } elseif (strpos($requestUri, '/events/assignments') === 0) {
        $controller = new \App\Controller\EventAssignmentController();
        if ($requestUri === '/events/assignments') $controller->index();
        elseif ($requestUri === '/events/assignments/list') $controller->renderList();
        elseif ($requestUri === '/events/assignments/assign') $controller->assignVehicle();
        elseif ($requestUri === '/events/assignments/remove') $controller->removeAssignment();

    } elseif ($requestUri === '/events/create') {
        $controller = new \App\Controller\EventController();
        $controller->create();

    } elseif ($requestUri === '/events/store') {
        $controller = new \App\Controller\EventController();
        $controller->store();

    } elseif (strpos($requestUri, '/events/edit') === 0) {
        $controller = new \App\Controller\EventController();
        $controller->edit();
        
    } elseif (strpos($requestUri, '/events/update') === 0) {
        $controller = new \App\Controller\EventController();
        $controller->update();

    } elseif ($requestUri === '/events/delete') {
        $controller = new \App\Controller\EventController();
        $controller->delete();

    // --- USER PROFILE ---
    } elseif ($requestUri === '/profile') {
        $controller = new \App\Controller\ProfileController();
        $controller->index();
        
    } elseif ($requestUri === '/profile/theme') {
        $controller = new \App\Controller\ProfileController();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $controller->updateTheme();
        } else {
             http_response_code(405);
        }

    } elseif ($requestUri === '/profile/credits') {
        $controller = new \App\Controller\ProfileController();
        $controller->credits();

    } elseif ($requestUri === '/profile/credits-widget') {
        $controller = new \App\Controller\ProfileController();
        $controller->creditsWidget();

    } elseif ($requestUri === '/admin/credits/adjust') {
        $controller = new \App\Controller\ProfileController();
        $controller->adminAdjustCredits();

    // --- VEHICLES ---
    } elseif ($requestUri === '/vehicles') {
        $service = new \App\Service\UserVehicleService();
        $auth = new \App\Service\AuthService();
        $controller = new \App\Controller\VehicleController($service, $auth);
        $controller->index();

    } elseif (preg_match('#^/vehicles/(\d+)$#', $requestUri, $matches)) {
        $service = new \App\Service\UserVehicleService();
        $auth = new \App\Service\AuthService();
        $controller = new \App\Controller\VehicleController($service, $auth);
        $controller->view((int)$matches[1]);
    } elseif ($requestUri === '/vehicles/add') {
        $service = new \App\Service\UserVehicleService();
        $auth = new \App\Service\AuthService();
        $controller = new \App\Controller\VehicleController($service, $auth);
        $controller->add();

    } elseif ($requestUri === '/vehicles/delete') {
        $service = new \App\Service\UserVehicleService();
        $auth = new \App\Service\AuthService();
        $controller = new \App\Controller\VehicleController($service, $auth);
        $controller->delete();

    } elseif ($requestUri === '/vehicles/update-loaners') {
        $service = new \App\Service\UserVehicleService();
        $auth = new \App\Service\AuthService();
        $controller = new \App\Controller\VehicleController($service, $auth);
        $controller->updateLoaners();

    // --- ASSETS ROUTES ---
    } elseif ($requestUri === '/assets') {
        $controller = new \App\Controller\AssetController();
        $controller->index();
        
    } elseif ($requestUri === '/assets/add') {
        $controller = new \App\Controller\AssetController();
        $controller->add();
        
    } elseif ($requestUri === '/assets/transfer') {
        $controller = new \App\Controller\AssetController();
        $controller->transfer();
        
    } elseif ($requestUri === '/assets/share') {
        $controller = new \App\Controller\AssetController();
        $controller->toggleShare();

    } elseif ($requestUri === '/assets/request') {
        $controller = new \App\Controller\AssetController();
        $controller->request();

    } elseif ($requestUri === '/assets/history') {
        $controller = new \App\Controller\AssetController();
        $controller->history(null);

    } elseif ($requestUri === '/assets/operation') {
        $controller = new \App\Controller\AssetController();
        $controller->operation(null);

    } elseif ($requestUri === '/assets/edit') {
        $controller = new \App\Controller\AssetController();
        $controller->edit();

    } elseif ($requestUri === '/assets/delete') {
        $controller = new \App\Controller\AssetController();
        $controller->delete();

    } elseif (preg_match('#^/assets/(storekeeper|banker|captain|merchant)/operation$#', $requestUri, $matches)) {
        $controller = new \App\Controller\AssetController();
        $controller->operation($matches[1]);

    } elseif (preg_match('#^/assets/(storekeeper|banker|captain|merchant)/history$#', $requestUri, $matches)) {
        $controller = new \App\Controller\AssetController();
        $controller->history($matches[1]);

    } elseif ($requestUri === '/assets/donate') {
        $controller = new \App\Controller\AssetController();
        $controller->donate();

    } elseif ($requestUri === '/assets/use-in-event') {
        $controller = new \App\Controller\AssetController();
        $controller->useInEvent();

    } elseif ($requestUri === '/assets/admin') {
        $controller = new \App\Controller\AssetController();
        $controller->adminView();

    } elseif ($requestUri === '/assets/admin/operation') {
        $controller = new \App\Controller\AssetController();
        $controller->operation('admin');

    } elseif ($requestUri === '/assets/admin/history') {
        $controller = new \App\Controller\AssetController();
        $controller->history('admin');

    } elseif ($requestUri === '/assets/shared') {
        $controller = new \App\Controller\AssetController();
        $controller->shared();

    } elseif ($requestUri === '/assets/org') {
        $controller = new \App\Controller\AssetController();
        $controller->orgView();

    } elseif ($requestUri === '/assets/price') {
        $controller = new \App\Controller\AssetController();
        $controller->priceEdit();

    } elseif ($requestUri === '/assets/purchase') {
        $controller = new \App\Controller\AssetController();
        $controller->purchase();

    } elseif ($requestUri === '/assets/use-in-event') {
        $controller = new \App\Controller\AssetController();
        $controller->useInEvent();

    } elseif (preg_match('#^/assets/(storekeeper|banker|captain|merchant)$#', $requestUri, $matches)) {
        $controller = new \App\Controller\AssetController();
        $controller->roleView($matches[1]);

    // --- BANK ROUTES ---
    } elseif ($requestUri === '/bank') {
        $controller = new \App\Controller\BankController();
        $controller->index();
        
    } elseif ($requestUri === '/bank/admin') {
        $controller = new \App\Controller\BankController();
        $controller->admin();
        
    } elseif ($requestUri === '/bank/admin/manage-funds') {
        $controller = new \App\Controller\BankController();
        $controller->adminAddFunds();
        
    } elseif ($requestUri === '/bank/admin/manage-funds/submit') {
        $controller = new \App\Controller\BankController();
        $controller->adminAddFundsSubmit();

    } elseif ($requestUri === '/bank/donate') {
        $controller = new \App\Controller\BankController();
        $controller->donate();

    } elseif ($requestUri === '/bank/events') {
        $controller = new \App\Controller\BankController();
        $controller->events();

    } elseif ($requestUri === '/bank/events/submit') {
        $controller = new \App\Controller\BankController();
        $controller->createEventMovement();
    
    } elseif ($requestUri === '/bank/donate/submit') {
        $controller = new \App\Controller\BankController();
        $controller->createDonation();
    
    } elseif ($requestUri === '/bank/banker') {
        $controller = new \App\Controller\BankController();
        $controller->banker();

    } elseif ($requestUri === '/bank/banker/approvals') {
        $controller = new \App\Controller\BankController();
        $controller->bankerApprovals();

    } elseif ($requestUri === '/bank/banker/transfer') {
        $controller = new \App\Controller\BankController();
        $controller->bankerTransfer();

    } elseif ($requestUri === '/bank/banker/expense') {
        $controller = new \App\Controller\BankController();
        $controller->bankerExpense();

    } elseif ($requestUri === '/bank/captain') {
        $controller = new \App\Controller\BankController();
        $controller->captain();

    } elseif ($requestUri === '/bank/captain/expense') {
        $controller = new \App\Controller\BankController();
        $controller->captainExpense();

    } elseif ($requestUri === '/bank/expense') { // Endpoint generico per expenses (usato da banker e captain)
        $controller = new \App\Controller\BankController();
        $controller->expenseSubmit();

    } elseif ($requestUri === '/bank/merchant') {
        $controller = new \App\Controller\BankController();
        $controller->merchant();

    } elseif ($requestUri === '/bank/merchant/transfer') {
        $controller = new \App\Controller\BankController();
        $controller->merchantTransfer();

    } elseif ($requestUri === '/bank/transaction/manage') { // Endpoint generico per gestione operazione (usato da admin per tutte le operazioni, e banker/captain per proprie operazioni)
        $controller = new \App\Controller\BankController();
        $controller->manageTransaction();

    } elseif ($requestUri === '/bank/transfer') { // Endpoint generico per trasferimenti (usato da banker e merchant)
        $controller = new \App\Controller\BankController();
        $controller->transferFunds();

    } elseif ($requestUri === '/bank/calculate-event-payment') {
        $controller = new \App\Controller\BankController();
        $controller->calculateEventPayment();

    } elseif ($requestUri === '/bank/create-event-payment') {
        $controller = new \App\Controller\BankController();
        $controller->createEventPayment();

    } elseif ($requestUri === '/bank/banker/salary-payment') {
        $controller = new \App\Controller\BankController();
        $controller->salaryPayment();

    } elseif ($requestUri === '/bank/banker/salary-payment/create') {
        $controller = new \App\Controller\BankController();
        $controller->createSalaryPayment();

    } elseif ($requestUri === '/bank/salary-payment') {
        /** @deprecated Use /bank/banker/salary-payment instead. Remove after 2026-09. */
        header('Location: /bank/banker/salary-payment', true, 301);
        exit;

    } elseif ($requestUri === '/bank/salary-payment/create') {
        /** @deprecated Use /bank/banker/salary-payment/create instead. Remove after 2026-09. */
        header('Location: /bank/banker/salary-payment/create', true, 301);
        exit;
    
    // --- SHOW OPERATION ---
    } elseif ($requestUri === '/bank/operation') {
        $controller = new \App\Controller\BankController();
        $controller->operation();

    } elseif (preg_match('#^/bank/(admin|banker|captain|merchant)/operation$#', $requestUri, $matches)) {
        $controller = new \App\Controller\BankController();
        $controller->operation($matches[1]);

    } elseif ($requestUri === '/operation') {
        $controller = new \App\Controller\OperationController();
        $controller->show();

    } elseif ($requestUri === '/operation/manage') {
        $controller = new \App\Controller\OperationController();
        $controller->manage();

    // --- LOADOUTS FPS ---
    } elseif ($requestUri === '/loadouts') {
        $controller = new \App\Controller\LoadoutFpsController();
        $controller->index();

    // --- ADMIN LOADOUTS FPS ---
    } elseif ($requestUri === '/admin/loadouts/create') {
        $controller = new \App\Controller\AdminLoadoutFpsController();
        $controller->create();
        
    } elseif (preg_match('#^/admin/loadouts/([0-9]+)/edit$#', $requestUri, $matches)) {
        $controller = new \App\Controller\AdminLoadoutFpsController();
        $controller->edit((int)$matches[1]);
        
    } elseif ($requestUri === '/admin/loadouts/save') {
        $controller = new \App\Controller\AdminLoadoutFpsController();
        $controller->save();
        
    } elseif (preg_match('#^/admin/loadouts/([0-9]+)/delete$#', $requestUri, $matches)) {
        $controller = new \App\Controller\AdminLoadoutFpsController();
        $controller->delete((int)$matches[1]);
        
    // --- MEMBERS ---
    } elseif ($requestUri === '/members') {
        $controller = new \App\Controller\UserController();
        $controller->index();

    } elseif ($requestUri === '/members/list') {
        $controller = new \App\Controller\UserController();
        $controller->renderList();

    } else {
        http_response_code(404);
        echo "404 Not Found";
    }

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
