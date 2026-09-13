<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Service\UserVehicleService;
use App\Service\AuthService;
use App\Service\VehicleLoadoutService;
use Exception;

class VehicleController extends Controller
{
    private UserVehicleService $vehicleService;
    private AuthService $auth;
    private VehicleLoadoutService $loadoutService;

    public function __construct(
        UserVehicleService $vehicleService,
        AuthService $auth,
        ?VehicleLoadoutService $loadoutService = null
    ) {
        $this->vehicleService = $vehicleService;
        $this->auth = $auth;
        $this->loadoutService = $loadoutService ?? new VehicleLoadoutService();

        if (!$this->auth->isAuthenticated()) {
            $this->redirect('/login');
        }
    }

    public function index(): void
    {
        $user = $this->auth->getCurrentUser();
        $vehicles = $this->vehicleService->getUserVehicles($user->id);
        $allVehicles = $this->vehicleService->getAllVehicles();
        
        $this->render('user/vehicles', [
            'title' => trans('vehicles.my_fleet'),
            'pageTitle' => trans('vehicles.title'),
            'vehicles' => $vehicles,
            'allVehicles' => $allVehicles
        ]);
    }

    /**
     * Org fleet page (/vehicles/fleet): all users' vehicles grouped by
     * vehicle. Visible to every authenticated user (same policy as /members);
     * the router-level auth guard covers guests and the constructor re-checks
     * as defense-in-depth. Pledge rows are always shown; the loaners/ingame
     * GET params toggle the other two row types (checkbox filters, default on).
     */
    public function fleet(): void
    {
        $showLoaners = $this->getQuery('loaners', '1') !== '0';
        $showInGame = $this->getQuery('ingame', '1') !== '0';
        $fleet = $this->vehicleService->getFleetGroupedByVehicle($showLoaners, $showInGame);

        $this->render('user/fleet', [
            'title' => trans('vehicles.fleet'),
            'pageTitle' => trans('vehicles.fleet'),
            'fleet' => $fleet,
            'showLoaners' => $showLoaners,
            'showInGame' => $showInGame,
        ]);
    }

        public function view(int $id): void
    {
        $user = $this->auth->getCurrentUser();
        $vehicle = $this->vehicleService->getUserVehicle($user->id, $id);
        
        if (!$vehicle) {
            $this->addFlash('error', trans('vehicles.errors.not_found'));
            $this->redirect('/vehicles');
        }

        $this->render('user/vehicle_detail', [
            'title' => trans('vehicles.details_title'),
            'pageTitle' => htmlspecialchars($vehicle->vehicle_name),
            'vehicle' => $vehicle,
            'scwVehicleId' => $vehicle->scw_vehicle_id ?? $vehicle->vehicle_id,
            'userVehicleId' => $vehicle->id,
        ]);
    }

    public function add(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/vehicles');
        }
        
        $user = $this->auth->getCurrentUser();
        $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
        $isPledge = isset($_POST['pledge']) ? true : false;
        
        if ($vehicleId <= 0) {
            $this->addFlash('error', trans('vehicles.errors.invalid_selection'));
            $this->redirect('/vehicles');
        }
        
        try {
            $this->vehicleService->addVehicle($user->id, $vehicleId, $isPledge);
            $this->addFlash('success', trans('vehicles.messages.added'));
        } catch (Exception $e) {
            $this->addFlash('error', trans('vehicles.errors.add_failed', ['message' => $e->getMessage()]));
        }
        
        $this->redirect('/vehicles');
    }

    public function delete(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/vehicles');
        }
        
        $user = $this->auth->getCurrentUser();
        $userVehicleId = (int)($_POST['user_vehicle_id'] ?? 0);
        
        if ($userVehicleId <= 0) {
            $this->addFlash('error', trans('vehicles.errors.invalid_selection'));
            $this->redirect('/vehicles');
        }
        
        try {
            $this->vehicleService->removeVehicle($user->id, $userVehicleId);
            $this->addFlash('success', trans('vehicles.messages.removed'));
        } catch (Exception $e) {
            $this->addFlash('error', trans('vehicles.errors.remove_failed', ['message' => $e->getMessage()]));
        }
        
        $this->redirect('/vehicles');
    }

    public function updateLoaners(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/vehicles');
        }
        
        $user = $this->auth->getCurrentUser();
        
        try {
            $this->vehicleService->updateLoaners($user->id);
            $this->addFlash('success', trans('vehicles.messages.loaners_updated'));
        } catch (Exception $e) {
            $this->addFlash('error', trans('vehicles.errors.loaners_update_failed', ['message' => $e->getMessage()]));
        }
        
        $this->redirect('/vehicles');
    }

    /**
     * HTMX partial: render the loadout list + selector for a vehicle.
     *
     * @param int $id scw_vehicles.id (NOT users_vehicles.id)
     */
    public function loadouts(int $id): void
    {
        $user = $this->auth->getCurrentUser();
        $userVehicleId = $this->getQueryInt('uvid', 0);

        $loadouts = [];
        $selectedLoadoutId = null;
        $selectedErkulUrl = '';
        $selectedLoadoutName = '';
        $selectedIsOwner = false;
        if ($userVehicleId > 0) {
            $loadouts = $this->loadoutService->getLoadoutsForVehicleWithOwnership($id, $user->id);
            $selectedLoadoutId = $this->loadoutService->getSelectedLoadoutId($userVehicleId);
            if ($selectedLoadoutId !== null) {
                foreach ($loadouts as $lo) {
                    if ($lo['id'] === $selectedLoadoutId) {
                        $selectedErkulUrl = $lo['erkul_url'];
                        $selectedLoadoutName = $lo['name'];
                        $selectedIsOwner = $lo['is_owner'];
                        break;
                    }
                }
            }
        }

        $this->renderPartial('user/partials/vehicle_loadouts', [
            'scwVehicleId'       => $id,
            'userVehicleId'      => $userVehicleId,
            'loadouts'           => $loadouts,
            'selectedLoadoutId'  => $selectedLoadoutId,
            'selectedErkulUrl'   => $selectedErkulUrl,
            'selectedLoadoutName'=> $selectedLoadoutName,
            'selectedIsOwner'    => $selectedIsOwner,
            'isAdmin'            => user_can(\App\Enum\SystemRole::ADMIN),
        ]);
    }

    /**
     * POST: create a new loadout for the current user.
     *
     * Params: vehicle_id, name, erkul_url
     */
    public function saveLoadout(): void
    {
        $user = $this->auth->getCurrentUser();
        $vehicleId = $this->getInt('vehicle_id', 0);
        $name = $this->getPost('name', '');
        $erkulUrl = $this->getPost('erkul_url', '');

        if ($vehicleId <= 0) {
            $this->jsonResponse(['ok' => false, 'error' => trans('vehicles.loadout_errors.invalid_vehicle')], 400);
            return;
        }

        try {
            $id = $this->loadoutService->saveLoadout($vehicleId, $user->id, $name, $erkulUrl);
            $this->jsonResponse(['ok' => true, 'id' => $id, 'message' => trans('vehicles.loadout_saved')]);
        } catch (\InvalidArgumentException $e) {
            $this->jsonResponse(['ok' => false, 'error' => trans('vehicles.loadout_errors.' . $e->getMessage(), ['default' => $e->getMessage()])], 400);
        } catch (Exception $e) {
            $this->jsonResponse(['ok' => false, 'error' => trans('vehicles.loadout_errors.save_failed')], 500);
        }
    }

    /**
     * POST: update an existing loadout's name and Erkul URL (owner only).
     *
     * Params: loadout_id, name, erkul_url
     */
    public function updateLoadout(): void
    {
        $user = $this->auth->getCurrentUser();
        $loadoutId = $this->getInt('loadout_id', 0);
        $name = $this->getPost('name', '');
        $erkulUrl = $this->getPost('erkul_url', '');

        if ($loadoutId <= 0) {
            $this->jsonResponse(['ok' => false, 'error' => trans('vehicles.loadout_errors.not_found')], 400);
            return;
        }

        try {
            $this->loadoutService->updateLoadout($loadoutId, $user->id, $name, $erkulUrl);
            $this->jsonResponse(['ok' => true, 'message' => trans('vehicles.loadout_saved')]);
        } catch (\InvalidArgumentException $e) {
            $this->jsonResponse(['ok' => false, 'error' => trans('vehicles.loadout_errors.' . $e->getMessage(), ['default' => $e->getMessage()])], 403);
        } catch (Exception $e) {
            $this->jsonResponse(['ok' => false, 'error' => trans('vehicles.loadout_errors.save_failed')], 500);
        }
    }

    /**
     * POST: copy a loadout with a new name (anyone can copy any loadout).
     *
     * Params: source_loadout_id, new_name
     */
    public function saveAsLoadout(): void
    {
        $user = $this->auth->getCurrentUser();
        $sourceId = $this->getInt('source_loadout_id', 0);
        $newName = $this->getPost('new_name', '');

        if ($sourceId <= 0) {
            $this->jsonResponse(['ok' => false, 'error' => trans('vehicles.loadout_errors.not_found')], 400);
            return;
        }

        try {
            $id = $this->loadoutService->saveAs($sourceId, $user->id, $newName);
            $this->jsonResponse(['ok' => true, 'id' => $id, 'message' => trans('vehicles.loadout_saved_as', ['name' => $newName])]);
        } catch (\InvalidArgumentException $e) {
            $this->jsonResponse(['ok' => false, 'error' => trans('vehicles.loadout_errors.' . $e->getMessage(), ['default' => $e->getMessage()])], 400);
        } catch (Exception $e) {
            $this->jsonResponse(['ok' => false, 'error' => trans('vehicles.loadout_errors.save_failed')], 500);
        }
    }

    /**
     * POST: select a loadout for a user-vehicle instance.
     *
     * Params: user_vehicle_id, loadout_id (0 = clear → default)
     */
    public function selectLoadout(): void
    {
        $user = $this->auth->getCurrentUser();
        $userVehicleId = $this->getInt('user_vehicle_id', 0);
        $loadoutId = $this->getInt('loadout_id', 0);

        if ($userVehicleId <= 0) {
            $this->jsonResponse(['ok' => false, 'error' => trans('vehicles.loadout_errors.invalid_vehicle')], 400);
            return;
        }

        // Verify the user-vehicle belongs to the current user
        $uv = $this->vehicleService->getUserVehicle($user->id, $userVehicleId);
        if (!$uv) {
            $this->jsonResponse(['ok' => false, 'error' => trans('vehicles.loadout_errors.invalid_vehicle')], 403);
            return;
        }

        if ($loadoutId > 0) {
            $this->loadoutService->selectLoadout($userVehicleId, $loadoutId);
            $this->jsonResponse(['ok' => true, 'message' => trans('vehicles.loadout_selected')]);
        } else {
            $this->loadoutService->clearSelection($userVehicleId);
            $this->jsonResponse(['ok' => true, 'message' => trans('vehicles.loadout_cleared')]);
        }
    }

    /**
     * POST: delete a loadout (owner only).
     *
     * Params: loadout_id
     */
    public function deleteLoadout(): void
    {
        $user = $this->auth->getCurrentUser();
        $loadoutId = $this->getInt('loadout_id', 0);

        if ($loadoutId <= 0) {
            $this->jsonResponse(['ok' => false, 'error' => trans('vehicles.loadout_errors.not_found')], 400);
            return;
        }

        $isAdmin = user_can(\App\Enum\SystemRole::ADMIN);
        try {
            $this->loadoutService->deleteLoadout($loadoutId, $user->id, $isAdmin);
            $this->jsonResponse(['ok' => true, 'message' => trans('vehicles.loadout_deleted')]);
        } catch (\InvalidArgumentException $e) {
            $this->jsonResponse(['ok' => false, 'error' => trans('vehicles.loadout_errors.' . $e->getMessage(), ['default' => $e->getMessage()])], 403);
        } catch (Exception $e) {
            $this->jsonResponse(['ok' => false, 'error' => trans('vehicles.loadout_errors.delete_failed')], 500);
        }
    }
}
