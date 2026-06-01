<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Service\AssetService;
use App\Service\AuthService;
use App\Service\RoleService;
use App\Service\UexService;
use App\Service\UserService;
use App\Enum\SystemRole;
use App\Enum\AssetType;

class AssetController extends Controller
{
    private AssetService $assetService;
    private AuthService $authService;
    private RoleService $roleService;
    private UexService $uexService;
    private UserService $userService;

    public function __construct()
    {
        $this->assetService = new AssetService();
        $this->authService = new AuthService();
        $this->roleService = new RoleService();
        $this->uexService = new UexService();
        $this->userService = new UserService();
    }

    private function requireAuth(): void
    {
        if (!$this->authService->isAuthenticated()) {
            http_response_code(401);
            echo "Unauthorized";
            exit;
        }
    }

    private function requireCsrfValid(): void
    {
        // Simple CSRF check for this scope since HTMX passes it in headers or we pass in POST
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (empty($token) || $token !== ($_SESSION['csrf_token'] ?? '')) {
            http_response_code(403);
            echo "Invalid CSRF Token";
            exit;
        }
    }

    private function populateAssetReferences(array $assets): array
    {
        foreach ($assets as $asset) {
            if ($asset->asset_type === AssetType::ITEM) {
                $asset->reference_item = $this->uexService->getItemById($asset->reference_id);
            } elseif ($asset->asset_type === AssetType::COMMODITY) {
                $asset->reference_item = $this->uexService->getCommodityById($asset->reference_id);
            }
            $asset->name = $asset->reference_item ? $asset->reference_item->name : 'Unknown';

            if ($asset->location_type !== null && $asset->location_id !== null) {
                $locName = $this->uexService->getLocationName($asset->location_type, $asset->location_id);
                $asset->location_name = $locName
                    ? '[' . ucfirst($asset->location_type) . '] ' . $locName
                    : ucfirst($asset->location_type) . ' #' . $asset->location_id;
            } else {
                $asset->location_name = null;
            }
        }
        return $assets;
    }

    public function index()
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();
        
        $includeEmpty = isset($_GET['include_empty']) && $_GET['include_empty'] === '1';

        // 1. Personal Assets (null role)
        $personalAssets = $this->assetService->getAssets($user->id, null, $includeEmpty);
        $personalAssets = $this->populateAssetReferences($personalAssets);
        
        $assetsData = [
             'title' => trans('assets.personal_title') ?? 'Personal Hangar',
             'assets' => $personalAssets,
             'role_context' => null,
             'include_empty' => $includeEmpty
        ];

        // Shared board snippet
        $sharedAssets = $this->assetService->getSharedAssets($includeEmpty);
        $sharedAssets = $this->populateAssetReferences($sharedAssets);

        $this->render('assets/index', [
             'assetsData' => $assetsData,
             'sharedAssets' => $sharedAssets,
             'user' => $user
        ]);
    }

    public function roleView(string $roleContext)
    {
        $this->requireAuth();
        
        $sysRole = SystemRole::tryFrom(strtolower($roleContext));
        if (!$sysRole || !user_can($sysRole)) {
            $this->addFlash('error', 'Unauthorized.');
            return $this->redirect('/assets');
        }

        $user = clone $this->authService->getCurrentUser();
        $includeEmpty = isset($_GET['include_empty']) && $_GET['include_empty'] === '1';

        $roleAssets = $this->assetService->getAssets($user->id, $sysRole->value, $includeEmpty);
        $roleAssets = $this->populateAssetReferences($roleAssets);
        
        $assetsData = [
             'title' => $sysRole->label() . ' Hangar',
             'assets' => $roleAssets,
             'role_context' => $sysRole->value,
             'include_empty' => $includeEmpty
        ];

        $this->render('assets/role_view', [
             'assetsData' => $assetsData,
             'user' => $user
        ]);
    }

    public function add()
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
             $roleContext = $_GET['role_context'] ?? null;
             // Let's get items/commodities via UexService (ideally we should use autocomplete, but a simple drop-down for now)
             $items = $this->uexService->getAllItems();
             $commodities = $this->uexService->getAllCommodities();
             $locations = $this->uexService->getLocations();

             $this->renderPartial('assets/_add_modal', [
                 'roleContext' => $roleContext,
                 'items' => $items,
                 'commodities' => $commodities,
                 'locations' => $locations
             ]);
             return;
        }

        // Handle POST submission
        $this->requireCsrfValid();
        $roleContext = $_POST['role_context'] ?? null;
        if ($roleContext === '') $roleContext = null;

        $assetType = AssetType::tryFrom($_POST['asset_type'] ?? '');
        $referenceId = (int)($_POST['reference_id'] ?? 0);
        $quantity = (float)($_POST['quantity'] ?? 1);
        
        // Enforce integer quantity for Items
        if ($assetType === AssetType::ITEM) {
            $quantity = (float)floor($quantity);
        }

        $quality = (int)($_POST['quality'] ?? 1000);
        $notes = trim($_POST['notes'] ?? '');
        
        $locationCombo = $_POST['location'] ?? null;
        $locationType = null;
        $locationId = null;

        if ($locationCombo) {
            list($locationType, $locationId) = explode('-', $locationCombo);
            $locationId = (int)$locationId;
        }

        if (!$assetType || $referenceId <= 0 || $quantity <= 0 || empty($locationType) || $locationId <= 0) {
            $this->addFlash('danger', 'Invalid data. Ensure all required fields including Location are compiled.');
            $this->redirect('/assets');
            return;
        }

        try {
            $operationService = new \App\Service\OperationService();
            $operationId = $operationService->createAssetOperation(
                $user->id,
                \App\Enum\OperationType::ASSET_ADDITION,
                \App\Enum\OperationStatus::COMPLETED,
                $notes,
                $roleContext,
                $user->id
            );

            $this->assetService->addAsset($user->id, $roleContext, $referenceId, $assetType, $quantity, $quality, $notes, $locationType, $locationId, $operationId);
            $this->addFlash('success', 'Asset added successfully.');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Error adding asset: ' . $e->getMessage());
        }

        $this->redirect('/assets');
    }

    public function request()
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $assetId = (int)($_GET['id'] ?? 0);
            $asset = $this->assetService->getAssetById($assetId);
            
            if (!$asset) {
                echo "<div class='alert alert-danger'>Asset not found.</div>";
                return;
            }

            if ($asset->asset_type === AssetType::ITEM) {
                $asset->reference_item = $this->uexService->getItemById($asset->reference_id);
            } elseif ($asset->asset_type === AssetType::COMMODITY) {
                $asset->reference_commodity = $this->uexService->getCommodityById($asset->reference_id);
            }

            require __DIR__ . '/../../templates/assets/_request_modal.php';
            return;
        }

        $this->requireCsrfValid();

        $assetId = (int)($_POST['asset_id'] ?? 0);
        $quantity = (float)($_POST['quantity'] ?? 1);
        
        $asset = $this->assetService->getAssetById($assetId);
        if ($asset && $asset->asset_type === AssetType::ITEM) {
            $quantity = (float)floor($quantity);
        }

        $note = trim($_POST['note'] ?? '');
        $requesterRoleContext = $_SESSION['active_role_context'] ?? null;
        if ($requesterRoleContext === '') $requesterRoleContext = null;

        try {
            $this->assetService->requestAsset($assetId, $user->id, $requesterRoleContext, $quantity, $note ?: null);
            $this->addFlash('success', 'Transfer request sent successfully.');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Error sending request: ' . $e->getMessage());
        }

        $this->redirect('/assets');
    }

    public function requests()
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();
        $roleContext = $_SESSION['active_role_context'] ?? null;
        if ($roleContext === '') $roleContext = null;

        $incomingRequests = $this->assetService->getIncomingRequests($user->id, $roleContext);
        $outgoingRequests = $this->assetService->getOutgoingRequests($user->id, $roleContext);

        // Pending donations visible to systemrole users
        $pendingDonations = [];
        $systemRolesList = [\App\Enum\SystemRole::STOREKEEPER, \App\Enum\SystemRole::BANKER, \App\Enum\SystemRole::CAPTAIN, \App\Enum\SystemRole::MERCHANT];
        $userSystemRoles = array_values(array_filter($systemRolesList, fn($r) => $this->roleService->hasSystemRole($user->getRolesArray(), $r)));
        $hasSystemRole = !empty($userSystemRoles);
        if ($hasSystemRole || user_can(\App\Enum\SystemRole::ADMIN)) {
            $pendingDonations = $this->assetService->getPendingDonations();
        }

            foreach ($incomingRequests as $req) {
                if ($req->asset) {
                    if ($req->asset->asset_type === AssetType::ITEM) {
                        $req->asset->reference_item = $this->uexService->getItemById($req->asset->reference_id);
                    } elseif ($req->asset->asset_type === AssetType::COMMODITY) {
                        $req->asset->reference_commodity = $this->uexService->getCommodityById($req->asset->reference_id);
                    }
                }
            }
            foreach ($outgoingRequests as $req) {
                if ($req->asset) {
                    if ($req->asset->asset_type === AssetType::ITEM) {
                        $req->asset->reference_item = $this->uexService->getItemById($req->asset->reference_id);
                    } elseif ($req->asset->asset_type === AssetType::COMMODITY) {
                        $req->asset->reference_commodity = $this->uexService->getCommodityById($req->asset->reference_id);
                    }
                }
            }
            foreach ($pendingDonations as $req) {
                if ($req->asset) {
                    if ($req->asset->asset_type === AssetType::ITEM) {
                        $req->asset->reference_item = $this->uexService->getItemById($req->asset->reference_id);
                    } elseif ($req->asset->asset_type === AssetType::COMMODITY) {
                        $req->asset->reference_commodity = $this->uexService->getCommodityById($req->asset->reference_id);
                    }
                }
            }

        $this->render('assets/requests', [
            'incomingRequests' => $incomingRequests,
            'outgoingRequests' => $outgoingRequests,
            'pendingDonations' => $pendingDonations,
            'hasSystemRole'    => $hasSystemRole,
            'userSystemRoles'  => $userSystemRoles,
            'user'             => $user,
        ]);
    }

    public function resolve()
    {
        $this->requireAuth();
        $this->requireCsrfValid();
        $user = clone $this->authService->getCurrentUser();
        
        $requestId = (int)($_POST['request_id'] ?? 0);
        $action = $_POST['action'] ?? '';
        $roleContext = $_SESSION['active_role_context'] ?? null;
        if ($roleContext === '') $roleContext = null;

        if (!in_array($action, ['approve', 'deny', 'claim', 'confirm_transfer', 'confirm_availability', 'confirm_receipt'])) {
            $this->addFlash('danger', 'Invalid action.');
            $this->redirect('/assets/requests');
        }

        try {
$locationCombo = $_POST['location'] ?? null;
        $locationType = null;
        $locationId = null;
        if ($locationCombo) {
            [$locationType, $locationIdStr] = explode('-', $locationCombo, 2);
            $locationType = $locationType ?: null;
            $locationId = isset($locationIdStr) ? ((int)$locationIdStr ?: null) : null;
        }

        if ($action === 'approve') {
            // Receiver accepts a TRANSFER_OFFER (PENDING → CLAIMED). No asset movement yet.
            $this->assetService->acceptTransferOffer($requestId, $user->id);

            } elseif ($action === 'deny') {
                // Dispatch by request type
                $db = \App\Core\Database::getInstance()->getConnection();
                $stmt = $db->prepare("SELECT request_type FROM asset_requests WHERE id = :id");
                $stmt->execute([':id' => $requestId]);
                $reqRow = $stmt->fetch(\PDO::FETCH_ASSOC);
                if ($reqRow && $reqRow['request_type'] === 'DONATION') {
                    $this->assetService->cancelDonation($requestId, $user->id);
                } elseif ($reqRow && $reqRow['request_type'] === 'TRANSFER_OFFER') {
                    $this->assetService->denyTransferOffer($requestId, $user->id);
                } else {
                    $this->assetService->resolveRequest($requestId, $user->id, $roleContext, \App\Enum\RequestStatus::DENIED, null, null, null);
                }

            } elseif ($action === 'claim') {
                // Systemrole claims a DONATION — validate and use the role posted from the form
                $claimerRole = $_POST['claimer_role'] ?? null;
                if ($claimerRole === '') $claimerRole = null;
                if (!$claimerRole) {
                    throw new \Exception('Please select a role to claim with.');
                }
                $validRole = \App\Enum\SystemRole::tryFrom($claimerRole);
                if (!$validRole || !$this->roleService->hasSystemRole($user->getRolesArray(), $validRole)) {
                    throw new \Exception('Invalid role or you do not hold that role.');
                }
                $this->assetService->claimDonation($requestId, $user->id, $claimerRole);

            } elseif ($action === 'confirm_transfer') {
                // Dispatch by request type: TRANSFER_OFFER or DONATION (both CLAIMED → APPROVED)
                $db = \App\Core\Database::getInstance()->getConnection();
                $stmt = $db->prepare("SELECT request_type FROM asset_requests WHERE id = :id");
                $stmt->execute([':id' => $requestId]);
                $reqRow = $stmt->fetch(\PDO::FETCH_ASSOC);
                if ($reqRow && $reqRow['request_type'] === 'TRANSFER_OFFER') {
                    $this->assetService->confirmTransferReceipt($requestId, $user->id, $locationType, $locationId);
                } else {
                    // DONATION: operation is looked up from the stored request record
                    $this->assetService->confirmDonationTransfer($requestId, $user->id, $locationType, $locationId);
                }

            } elseif ($action === 'confirm_availability') {
                // Owner confirms availability of a SHARED_REQUEST (PENDING → AVAILABLE)
                $this->assetService->confirmSharedAvailability($requestId, $user->id, $roleContext);

            } elseif ($action === 'confirm_receipt') {
                // Requester confirms physical receipt of a SHARED_REQUEST (AVAILABLE → APPROVED)
                $operationService = new \App\Service\OperationService();
                $operationId = $operationService->createAssetOperation(
                    $user->id,
                    \App\Enum\OperationType::ASSET_TRANSFER,
                    \App\Enum\OperationStatus::COMPLETED,
                    "Shared asset #$requestId receipt confirmed",
                    $roleContext,
                    $user->id
                );
                $this->assetService->confirmSharedReceipt($requestId, $user->id, $roleContext, $locationType, $locationId, $operationId);
            }

            $this->addFlash('success', 'Request resolved successfully.');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Error: ' . $e->getMessage());
        }

        $this->redirect('/assets/requests');
    }

    public function transfer()
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $assetId = (int)($_GET['id'] ?? 0);
            $asset = $this->assetService->getAssetById($assetId);
            
            if (!$asset || $asset->owner_id !== $user->id) {
                echo "<div class='alert alert-danger'>Asset not found or unauthorized.</div>";
                return;
            }

            $users = $this->userService->findAll();
            $roles = $this->roleService->getAllRoleConfigurations();

            // Populate reference name for modal
            if ($asset->asset_type === AssetType::ITEM) {
                $asset->reference_item = $this->uexService->getItemById($asset->reference_id);
            } elseif ($asset->asset_type === AssetType::COMMODITY) {
                $asset->reference_item = $this->uexService->getCommodityById($asset->reference_id);
            }
            $asset->name = $asset->reference_item ? $asset->reference_item->name : 'Unknown';

            $this->renderPartial('assets/_transfer_modal', [
                'asset' => $asset,
                'users' => $users,
                'roles' => $roles
            ]);
            return;
        }

        $this->requireCsrfValid();
        
        $assetId = (int)($_POST['asset_id'] ?? 0);
        $targetUserId = (int)($_POST['target_user_id'] ?? 0);
        $targetRoleContext = $_POST['target_role_context'] ?? null;
        if ($targetRoleContext === '') $targetRoleContext = null;
        
        $quantity = (float)($_POST['quantity'] ?? 1);
        
        $asset = $this->assetService->getAssetById($assetId);
        if ($asset && $asset->asset_type === AssetType::ITEM) {
            $quantity = (float)floor($quantity);
        }

        $salePrice = (int)($_POST['sale_price'] ?? 0);
        if ($salePrice <= 0) $salePrice = null;
        $notes = trim($_POST['notes'] ?? '');

        try {
            $asset = $this->assetService->getAssetById($assetId);
            $operationService = new \App\Service\OperationService();
            $operationType = $salePrice > 0 ? \App\Enum\OperationType::ASSET_TRANSFER : \App\Enum\OperationType::ASSET_DONATION;

            $operationId = $operationService->createAssetOperation(
                $user->id,
                $operationType,
                \App\Enum\OperationStatus::PENDING,
                $notes,
                $asset->role_context,
                $user->id
            );

            $this->assetService->transferAsset(
                $assetId,
                $user->id,
                $asset->role_context,
                $targetUserId,
                $targetRoleContext,
                $quantity,
                $salePrice,
                $notes,
                $operationId
            );
            $this->addFlash('success', 'Asset transferred successfully.');
        } catch (\Exception $e) {
            $this->addFlash('danger', 'Transfer failed: ' . $e->getMessage());
        }

        $this->redirect('/assets');
    }

    public function toggleShare()
    {
        $this->requireAuth();
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->requireCsrfValid();
            $assetId = (int)($_POST['asset_id'] ?? 0);
            $isShared = ($_POST['is_shared'] ?? '0') === '1';
            
            $user = $this->authService->getCurrentUser();
            // Typically shares only apply to personal assets
            $success = $this->assetService->updateAssetShareStatus($assetId, $user->id, null, $isShared);
            
            if ($success && $isShared) {
                echo '<span class="badge bg-success" style="cursor:pointer;" hx-post="/assets/share" hx-vals=\'{"asset_id": ' . $assetId . ', "is_shared": 0}\' hx-target="#share-toggle-' . $assetId . '"><i class="bi bi-people-fill me-1"></i> Shared</span>';
            } elseif ($success && !$isShared) {
                 echo '<span class="badge bg-secondary" style="cursor:pointer;" hx-post="/assets/share" hx-vals=\'{"asset_id": ' . $assetId . ', "is_shared": 1}\' hx-target="#share-toggle-' . $assetId . '"><i class="bi bi-lock-fill me-1"></i> Private</span>';
            } else {
                 echo '<span class="text-danger">Error</span>';
            }
        }
    }

    public function edit()
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();
        $assetId = (int)($_REQUEST['id'] ?? 0);
        
        $asset = $this->assetService->getAssetById($assetId);
        if (!$asset) {
            $this->addFlash('error', 'Asset not found.');
            return $this->redirect('/assets');
        }

        $isAdmin = user_can(\App\Enum\SystemRole::ADMIN);
        $isAssetOwner = false;
        if ($asset->owner_id === $user->id) {
            if ($asset->role_context === null) {
                $isAssetOwner = true;
            } else {
                $assetRole = \App\Enum\SystemRole::tryFrom($asset->role_context);
                $isAssetOwner = $assetRole && $this->roleService->hasSystemRole($user->getRolesArray(), $assetRole);
            }
        }

        if (!$isAdmin && !$isAssetOwner) {
            $this->addFlash('error', 'Unauthorized to edit this asset.');
            return $this->redirect('/assets');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->requireCsrfValid();
            $quantity = (float)($_POST['quantity'] ?? 0);
            $locationCombo = $_POST['location'] ?? null;
            $locationType = null;
            $locationId = null;
            if ($locationCombo) {
                [$locationType, $locationIdStr] = explode('-', $locationCombo, 2);
                $locationType = $locationType ?: null;
                $locationId = isset($locationIdStr) ? ((int)$locationIdStr ?: null) : null;
            }

            if ($quantity < 0) $quantity = 0;
            if ($asset->asset_type === \App\Enum\AssetType::ITEM) {
                $quantity = (int)$quantity;
            }

            try {
                $actorRole = $isAssetOwner ? $asset->role_context : null;
                $this->assetService->updateAsset($assetId, $quantity, $locationType, $locationId, $user->id, $actorRole);
                $this->addFlash('success', 'Asset updated successfully.');
            } catch (\Exception $e) {
                $this->addFlash('error', $e->getMessage());
            }
            return $this->redirect('/assets/history?id=' . $assetId);
        }

        $asset = $this->populateAssetReferences([$asset])[0];
        $locations = $this->uexService->getLocations();

        $this->renderPartial('assets/_edit_modal', [
            'asset' => $asset,
            'locations' => $locations
        ]);
    }

    public function delete()
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();
        $assetId = (int)($_REQUEST['id'] ?? 0);

        $asset = $this->assetService->getAssetById($assetId);
        if (!$asset) {
            $this->addFlash('error', 'Asset not found.');
            return $this->redirect('/assets');
        }

        $isAdmin = user_can(\App\Enum\SystemRole::ADMIN);
        $isAssetOwner = false;
        if ($asset->owner_id === $user->id) {
            if ($asset->role_context === null) {
                $isAssetOwner = true;
            } else {
                $assetRole = \App\Enum\SystemRole::tryFrom($asset->role_context);
                $isAssetOwner = $assetRole && $this->roleService->hasSystemRole($user->getRolesArray(), $assetRole);
            }
        }

        if (!$isAdmin && !$isAssetOwner) {
            $this->addFlash('error', 'Unauthorized to delete this asset.');
            return $this->redirect('/assets');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->requireCsrfValid();
            try {
                $actorRole = $isAssetOwner ? $asset->role_context : null;
                $this->assetService->deleteAsset($assetId, $user->id, $actorRole);
                $this->addFlash('success', 'Asset deleted successfully.');
                return $this->redirect('/assets');
            } catch (\Exception $e) {
                $this->addFlash('error', $e->getMessage());
                return $this->redirect('/assets/history?id=' . $assetId);
            }
        }

        $asset = $this->populateAssetReferences([$asset])[0];
        $this->renderPartial('assets/_delete_modal', [
            'asset' => $asset
        ]);
    }

    public function history()
    {
        $this->requireAuth();
        
        $assetId = (int)($_GET['id'] ?? 0);
        if ($assetId <= 0) {
            $this->addFlash('danger', 'Invalid asset ID.');
            $this->redirect('/assets');
            return;
        }

        $asset = $this->assetService->getAssetById($assetId);
        if (!$asset) {
            $this->addFlash('danger', 'Asset not found.');
            $this->redirect('/assets');
            return;
        }

        // Determine view and edit permissions
        $user = clone $this->authService->getCurrentUser();
        $isAdmin = user_can(\App\Enum\SystemRole::ADMIN);

        // Check if the current user is the actual owner of this asset (with matching role)
        $isAssetOwner = false;
        if ($asset->owner_id === $user->id) {
            if ($asset->role_context === null) {
                $isAssetOwner = true; // Personal asset
            } else {
                $assetRole = \App\Enum\SystemRole::tryFrom($asset->role_context);
                $isAssetOwner = (bool)($assetRole && $this->roleService->hasSystemRole($user->getRolesArray(), $assetRole));
            }
        }
        $canEdit = $isAdmin || $isAssetOwner;

        // canView: canEdit already covers it; additionally allow:
        // - Any systemrole member viewing assets of the same role_context (e.g. banker viewing banker hangar)
        // - Any user viewing a shared personal asset
        $canView = $canEdit || ($asset->is_shared && $asset->role_context === null);
        if (!$canView && $asset->role_context !== null) {
            $assetRole = \App\Enum\SystemRole::tryFrom($asset->role_context);
            if ($assetRole && $this->roleService->hasSystemRole($user->getRolesArray(), $assetRole)) {
                $canView = true;
            }
        }
        
        if (!$canView) {
            $this->addFlash('danger', 'Access denied.');
            $this->redirect('/assets');
            return;
        }

        $asset = $this->populateAssetReferences([$asset])[0];

        $logs = $this->assetService->getAssetLogs($assetId);

        $this->render('assets/history', [
            'pageTitle'   => trans('asset.history'),
            'asset'       => $asset,
            'logs'        => $logs,
            'canModify'   => $canEdit,
            'canTransfer' => $isAssetOwner && $asset->role_context !== null,
            'canShare'    => $isAssetOwner && $asset->role_context === null,
            'canDonate'   => $isAssetOwner && $asset->role_context === null,
        ]);
    }

    public function adminView(): void
    {
        $this->requireAuth();
        if (!user_can(\App\Enum\SystemRole::ADMIN)) {
            $this->addFlash('danger', 'Unauthorized.');
            $this->redirect('/assets');
            return;
        }

        $includeEmpty = isset($_GET['include_empty']) && $_GET['include_empty'] === '1';

        $grouped = [
            'personal'    => $this->assetService->getAllPersonalAssets($includeEmpty),
            'storekeeper' => $this->assetService->getAssetsForRoleContext('storekeeper', $includeEmpty),
            'banker'      => $this->assetService->getAssetsForRoleContext('banker', $includeEmpty),
            'captain'     => $this->assetService->getAssetsForRoleContext('captain', $includeEmpty),
            'merchant'    => $this->assetService->getAssetsForRoleContext('merchant', $includeEmpty),
        ];

        foreach ($grouped as $key => $assets) {
            $grouped[$key] = $this->populateAssetReferences($assets);
        }

        $this->render('assets/admin_view', [
            'grouped'      => $grouped,
            'includeEmpty' => $includeEmpty,
        ]);
    }

    public function shared(): void
    {
        $this->requireAuth();
        $includeEmpty = isset($_GET['include_empty']) && $_GET['include_empty'] === '1';
        $sharedAssets = $this->assetService->getSharedAssets($includeEmpty);
        $sharedAssets = $this->populateAssetReferences($sharedAssets);
        $this->render('assets/shared', [
            'sharedAssets' => $sharedAssets,
        ]);
    }

    public function donate()
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();
        $assetId = (int)($_REQUEST['id'] ?? 0);

        $asset = $this->assetService->getAssetById($assetId);
        if (!$asset) {
            echo "<div class='alert alert-danger'>Asset not found.</div>";
            return;
        }
        if ($asset->owner_id !== $user->id || $asset->role_context !== null) {
            echo "<div class='alert alert-danger'>Only your Personal assets can be donated.</div>";
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->requireCsrfValid();
            $quantity = (float)($_POST['quantity'] ?? 0);
            if ($asset->asset_type === AssetType::ITEM) {
                $quantity = (float)floor($quantity);
            }
            $notes = trim($_POST['notes'] ?? '');

            try {
                $operationService = new \App\Service\OperationService();
                $operationId = $operationService->createAssetOperation(
                    $user->id,
                    \App\Enum\OperationType::ASSET_DONATION,
                    \App\Enum\OperationStatus::PENDING,
                    $notes,
                    null,
                    $user->id
                );
                $this->assetService->donateAsset($assetId, $user->id, $quantity, $notes ?: null, $operationId);
                $this->addFlash('success', 'Donation submitted. A systemrole member will claim it soon.');
            } catch (\Exception $e) {
                $this->addFlash('danger', 'Donation failed: ' . $e->getMessage());
            }
            return $this->redirect('/assets/history?id=' . $assetId);
        }

        $asset = $this->populateAssetReferences([$asset])[0];
        $this->renderPartial('assets/_donate_modal', ['asset' => $asset]);
    }

    public function operation()
    {
        $this->requireAuth();
        $operationId = (int)($_GET['id'] ?? 0);
        if ($operationId <= 0) {
            $this->addFlash('danger', trans('assets.invalid_operation'));
            return $this->redirect('/assets');
        }
        return $this->redirect('/operation?id=' . $operationId . '&return_to=/assets/operations');
    }

    public function operations()
    {
        $this->requireAuth();
        $user = $this->authService->getCurrentUser();

        $operationService = new \App\Service\OperationService();
        $operations = $operationService->getPersonalAssetOperations($user->id);

        $this->render('assets/operations', [
            'pageTitle'  => trans('assets.operations_title'),
            'operations' => $operations,
            'roleCtx'    => null,
        ]);
    }

    public function operationsByRole(string $role)
    {
        $this->requireAuth();
        $user = $this->authService->getCurrentUser();

        $sysRole = \App\Enum\SystemRole::tryFrom($role);
        if (!$sysRole || !user_can($sysRole)) {
            http_response_code(403);
            $this->addFlash('danger', trans('general.forbidden'));
            return $this->redirect('/assets/' . $role);
        }

        $canViewAll = user_can(\App\Enum\SystemRole::ADMIN) || user_can(\App\Enum\SystemRole::STOREKEEPER);

        $operationService = new \App\Service\OperationService();
        if ($canViewAll) {
            $operations = $operationService->getRoleAssetOperations($role);
        } else {
            $operations = $operationService->getRoleAssetOperations($role, $user->id);
        }

        $this->render('assets/operations', [
            'pageTitle'  => trans('assets.operations_title'),
            'operations' => $operations,
            'roleCtx'    => $role,
        ]);
    }
}
