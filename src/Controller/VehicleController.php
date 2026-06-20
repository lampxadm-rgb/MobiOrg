<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Service\UserVehicleService;
use App\Service\AuthService;
use Exception;

class VehicleController extends Controller
{
    private UserVehicleService $vehicleService;
    private AuthService $auth;

    public function __construct(UserVehicleService $vehicleService, AuthService $auth)
    {
        $this->vehicleService = $vehicleService;
        $this->auth = $auth;
        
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

        public function view(int $id): void
    {
        $user = $this->auth->getCurrentUser();
        $vehicle = $this->vehicleService->getUserVehicle($user->id, $id);
        
        if (!$vehicle) {
            $this->addFlash('error', trans('vehicles.errors.not_found'));
            $this->redirect('/vehicles');
        }

        // Check if 3D model exists
        $modelPath = null;
        $basePath = __DIR__ . '/../../public/GLBModels/Ologrammi_SC/';
        $vehicleName = $vehicle->vehicle_name;
        
        $normalizedVehicle = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $vehicleName));
        if (is_dir($basePath)) {
            $files = scandir($basePath);
            foreach ($files as $file) {
                if ($file === '.' || $file === '..') continue;
                $normalizedFile = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', pathinfo($file, PATHINFO_FILENAME)));
                if ($normalizedFile === $normalizedVehicle || str_contains($normalizedFile, $normalizedVehicle) || str_contains($normalizedVehicle, $normalizedFile)) {
                     $modelPath = '/GLBModels/Ologrammi_SC/' . $file;
                     break;
                }
            }
        }

        $this->render('user/vehicle_detail', [
            'title' => trans('vehicles.details_title'),
            'pageTitle' => htmlspecialchars($vehicle->vehicle_name),
            'vehicle' => $vehicle,
            'modelPath' => $modelPath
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
}
