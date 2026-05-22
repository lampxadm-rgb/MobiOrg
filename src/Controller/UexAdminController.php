<?php

namespace App\Controller;

use App\Core\Controller;
use App\Enum\SystemRole;
use App\Service\UexService;

class UexAdminController extends Controller
{
    private UexService $uexService;

    public function __construct()
    {
        // Enforce Admin Access
        if (!user_can(SystemRole::ADMIN)) {
            $this->redirect('/'); 
        }
        $this->uexService = new UexService();
    }

    public function index()
    {
        $stats = $this->uexService->getSystemStats();
        $categoriesNames = $this->uexService->getCategoriesNames();

        $this->render('admin/uex_config', [
            'pageTitle' => trans('admin_uex.title'),
            'stats' => $stats,
            'categoriesNames' => $categoriesNames
        ]);
    }

    public function sync()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return $this->jsonResponse(['success' => false, 'message' => trans('error.invalid_method') ?? 'Invalid method'], 405);
        }

        @set_time_limit(300);

        $endpoint_key = $_POST['endpoint'] ?? '';
        $params = $_POST['params'] ?? [];

        try {
            $result = $this->uexService->syncEndpoint($endpoint_key, $params);
            return $this->jsonResponse(['success' => true, 'message' => $result['message']]);
        } catch (\Exception $e) {
            return $this->jsonResponse(['success' => false, 'message' => $e->getMessage()]);
        }
    }
}
