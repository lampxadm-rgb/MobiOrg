<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\ReturnPathResolver;
use App\Service\AssetService;
use App\Service\AuthService;
use App\Service\RoleService;
use App\Service\ScwService;
use App\Service\UserService;
use App\Enum\SystemRole;
use App\Enum\AssetType;

class AssetController extends Controller
{
    use ReturnPathResolver;

    private AssetService $assetService;
    private AuthService $authService;
    private RoleService $roleService;
    private ScwService $scwService;
    private UserService $userService;

    public function __construct()
    {
        $this->assetService = new AssetService();
        $this->authService = new AuthService();
        $this->roleService = new RoleService();
        $this->scwService = new ScwService();
        $this->userService = new UserService();
    }

    private function requireAuth(): void
    {
        if (!$this->authService->isAuthenticated()) {
            // Defense-in-depth: the router-level auth guard should catch this first.
            // If we ever get here, redirect to /login with flash instead of a bare 401 page.
            $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '/';
            $_SESSION['flash'] = [
                'type' => 'info',
                'message' => trans('messages.login_required'),
            ];
            $this->redirect('/login');
        }
    }

    private function populateAssetReferences(array $assets): array
    {
        foreach ($assets as $asset) {
            if ($asset->asset_type === AssetType::ITEM) {
                $asset->reference_item = $this->scwService->getItemById($asset->reference_id);
            } elseif ($asset->asset_type === AssetType::COMMODITY) {
                $asset->reference_item = $this->scwService->getCommodityById($asset->reference_id);
            }
            $asset->name = $asset->reference_item ? $asset->reference_item->name : trans('assets.unknown');

            if ($asset->location_type !== null && $asset->location_id !== null) {
                $locLabel = $this->scwService->getLocationLabel($asset->location_type, $asset->location_id);
                if ($locLabel) {
                    $asset->location_name = $locLabel;
                } else {
                    $asset->location_name = ucfirst($asset->location_type) . ' #' . $asset->location_id;
                }
            } else {
                $asset->location_name = null;
            }
        }
        return $assets;
    }

    /**
     * Best-effort push of merchant listings to the portal.
     * Called after merchant price changes. Only pushes if share_trade is enabled.
     * Never throws — failures are logged but don't break the user flow.
     */
    private function pushTradeListingsIfEnabled(): void
    {
        try {
            $collabClient = new \App\Service\CollabClientService();
            $settings = $collabClient->getSettings();
            if ($settings === null || empty($settings['share_trade'])) {
                return;
            }
            $listings = $this->assetService->buildMerchantListingSnapshot();
            $tradeService = new \App\Service\TradeCollabService();
            $tradeService->pushListings($listings);
        } catch (\Throwable $e) {
            error_log('[Trade] pushTradeListingsIfEnabled failed: ' . $e->getMessage());
        }
    }

    private function populateOperationLocationNames(array $operations): array
    {
        foreach ($operations as &$op) {
            $locationType = $op['location_type'] ?? null;
            $locationId = $op['location_id'] ?? null;
            if ($locationType !== null && $locationId !== null) {
                $locLabel = $this->scwService->getLocationLabel($locationType, (int)$locationId);
                if ($locLabel) {
                    $op['location_name'] = $locLabel;
                } else {
                    $op['location_name'] = ucfirst($locationType) . ' #' . $locationId;
                }
            } else {
                $op['location_name'] = null;
            }
        }
        unset($op);
        return $operations;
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
             'title' => trans('assets.personal_title'),
             'assets' => $personalAssets,
             'role_context' => null,
             'include_empty' => $includeEmpty
        ];

        // Shared board — exclude current user's own assets
        $sharedAssets = $this->assetService->getSharedAssets($includeEmpty, $user->id);
        $sharedAssets = $this->populateAssetReferences($sharedAssets);

        $pendingOperations = $this->assetService->getPendingOperationsForPersonal($user->id);
        $pendingOperations = $this->populateOperationLocationNames($pendingOperations);

        $this->render('assets/index', [
             'assetsData' => $assetsData,
             'sharedAssets' => $sharedAssets,
             'pendingOperations' => $pendingOperations,
             'user' => $user
        ]);
    }

    public function roleView(string $roleContext)
    {
        $this->requireAuth();

        $sysRole = SystemRole::tryFrom(strtolower($roleContext));
        $isSquadView = false;
        $squadCaptainInfo = null;

        // Standard access: user has the required system role
        if ($sysRole && user_can($sysRole)) {
            // Standard flow — user has this role
        } elseif ($sysRole === SystemRole::CAPTAIN && user_can(SystemRole::UNIT_ROLE)) {
            // Squad access: UNIT_ROLE user viewing Captain hangar of their squad
            $squadCaptainInfo = $this->roleService->getCaptainForUserUnitRole(
                $this->authService->getCurrentUser()->id
            );
            if (!$squadCaptainInfo) {
                $this->addFlash('error', trans('assets.squad_no_captain'));
                return $this->redirect('/assets');
            }
            $isSquadView = true;
        } else {
            $this->addFlash('error', trans('assets.errors.unauthorized'));
            return $this->redirect('/assets');
        }

        $user = clone $this->authService->getCurrentUser();
        $includeEmpty = isset($_GET['include_empty']) && $_GET['include_empty'] === '1';

        // For squad view, use the Captain's user ID; otherwise use the current user's ID
        $ownerId = $isSquadView ? (int)$squadCaptainInfo['id'] : $user->id;

        $roleAssets = $this->assetService->getAssets($ownerId, $sysRole->value, $includeEmpty);
        $roleAssets = $this->populateAssetReferences($roleAssets);

        $title = $isSquadView
            ? trans('assets.squad_hangar_title')
            : trans('assets.role_hangar', ['role' => $sysRole->label()]);

        $assetsData = [
            'title'        => $title,
            'assets'       => $roleAssets,
            'role_context' => $sysRole->value,
            'include_empty' => $includeEmpty,
        ];

        $isRoleHolder = $sysRole !== null && user_can($sysRole);
        $pendingOperations = $this->assetService->getPendingOperationsForRoleContext($sysRole->value, $user->id, $isRoleHolder);
        $pendingOperations = $this->populateOperationLocationNames($pendingOperations);

        // Banker view: fetch asset prices for the price column
        $prices = [];
        if ($sysRole === SystemRole::BANKER) {
            $prices = $this->assetService->getAllAssetPrices();
        }

        // Merchant view: fetch per-asset merchant prices for the price column
        $merchantPrices = [];
        if ($sysRole === SystemRole::MERCHANT) {
            $merchantPrices = $this->assetService->getAllMerchantPrices();
        }

        $this->render('assets/role_view', [
            'assetsData'        => $assetsData,
            'user'              => $user,
            'pendingOperations' => $pendingOperations,
            'isSquadView'       => $isSquadView,
            'squadCaptainInfo'  => $squadCaptainInfo,
            'prices'            => $prices,
            'merchantPrices'    => $merchantPrices,
        ]);
    }

    /**
     * Org Warehouse view: read-only browse of all BANKER and STOREKEEPER assets.
     * Accessible to ALL authenticated users regardless of role.
     */
    public function orgView(): void
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();
        $includeEmpty = isset($_GET['include_empty']) && $_GET['include_empty'] === '1';

        $bankerAssets = $this->assetService->getAssetsForRoleContext(SystemRole::BANKER->value, $includeEmpty);
        $bankerAssets = $this->populateAssetReferences($bankerAssets);

        $storekeeperAssets = $this->assetService->getAssetsForRoleContext(SystemRole::STOREKEEPER->value, $includeEmpty);
        $storekeeperAssets = $this->populateAssetReferences($storekeeperAssets);

        $prices = $this->assetService->getAllAssetPrices();

        $this->render('assets/org_view', [
            'user'               => $user,
            'bankerAssets'       => $bankerAssets,
            'storekeeperAssets'  => $storekeeperAssets,
            'prices'             => $prices,
            'includeEmpty'       => $includeEmpty,
        ]);
    }

    public function add()
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
             $roleContext = $_GET['role_context'] ?? null;
             // Let's get items/commodities via ScwService (ideally we should use autocomplete, but a simple drop-down for now)
             $items = $this->scwService->getAllItems();
             $commodities = $this->scwService->getAllCommodities();
             $locations = $this->scwService->getLocations('asset');

             $this->renderPartial('assets/_add_modal', [
                 'roleContext' => $roleContext,
                 'items' => $items,
                 'commodities' => $commodities,
                 'locations' => $locations,
                 'returnPath' => $this->deriveReturnPath('/assets'),
             ]);
             return;
        }

        // Handle POST submission
        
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
            $this->addFlash('danger', trans('assets.errors.invalid_data'));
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
            $this->addFlash('success', trans('assets.messages.added'));
        } catch (\Exception $e) {
            $this->addFlash('danger', trans('assets.errors.add_failed', ['message' => $e->getMessage()]));
        }

        $this->redirect($this->resolveReturnPath('/assets'));
    }

    public function request()
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();
        $isSquadRequest = isset($_GET['squad']) && $_GET['squad'] === '1';

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $assetId = (int)($_GET['id'] ?? 0);
            $asset = $this->assetService->getAssetById($assetId);
            
            if (!$asset) {
                $this->renderPartial('partials/error_alert', ['message' => trans('assets.errors.not_found')]);
                return;
            }

            // Squad request: validate that the user has UNIT_ROLE and the asset belongs to a Captain in their squad
            if ($isSquadRequest) {
                if (!user_can(SystemRole::UNIT_ROLE) || user_can(SystemRole::CAPTAIN)) {
                    $this->renderPartial('partials/error_alert', ['message' => trans('assets.errors.unauthorized')]);
                    return;
                }
                $squadCaptainInfo = $this->roleService->getCaptainForUserUnitRole($user->id);
                if (!$squadCaptainInfo || (int)$squadCaptainInfo['id'] !== $asset->owner_id || $asset->role_context !== SystemRole::CAPTAIN->value) {
                    $this->renderPartial('partials/error_alert', ['message' => trans('assets.errors.unauthorized')]);
                    return;
                }
            }

            if ($asset->asset_type === AssetType::ITEM) {
                $asset->reference_item = $this->scwService->getItemById($asset->reference_id);
            } elseif ($asset->asset_type === AssetType::COMMODITY) {
                $asset->reference_commodity = $this->scwService->getCommodityById($asset->reference_id);
            }

            $returnPath = $this->deriveReturnPath('/assets');
            // Shared/squad transfer requests are loans/borrows between users and do NOT involve credits.
            // Only org warehouse purchases (purchase() flow, _purchase_modal.php) use credit costs.
            // Do not pass $creditCost so the template's "Estimated Cost" block stays hidden.
            require __DIR__ . '/../../templates/assets/_request_modal.php';
            return;
        }

        

        $assetId = (int)($_POST['asset_id'] ?? 0);
        $quantity = (float)($_POST['quantity'] ?? 1);
        $isSquadPost = isset($_POST['squad']) && $_POST['squad'] === '1';
        
        $asset = $this->assetService->getAssetById($assetId);
        if ($asset && $asset->asset_type === AssetType::ITEM) {
            $quantity = (float)floor($quantity);
        }

        $note = trim($_POST['note'] ?? '');
        $requesterRoleContext = $_POST['role_context'] ?? null;
        if ($requesterRoleContext === '') $requesterRoleContext = null;

        // For squad requests, always use personal context
        if ($isSquadPost) {
            $requesterRoleContext = null;
        }

        try {
            $operationId = $this->assetService->requestAsset($assetId, $user->id, $requesterRoleContext, $quantity, $note ?: null, $isSquadPost);
            $this->addFlash('success', trans('assets.request_sent'));
        } catch (\Exception $e) {
            $this->addFlash('danger', trans('assets.errors.request_failed', ['message' => $e->getMessage()]));
        }

        $this->redirect($this->resolveReturnPath($isSquadPost ? '/assets/captain' : '/assets'));
    }

    public function transfer()
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $assetId = (int)($_GET['id'] ?? 0);
            $asset = $this->assetService->getAssetById($assetId);
            
            if (!$asset || $asset->owner_id !== $user->id) {
                $this->renderPartial('partials/error_alert', ['message' => trans('assets.errors.not_found_or_unauthorized')]);
                return;
            }

            $users = $this->userService->findAll();

            // The destination role dropdown is populated dynamically per target user
            // via HTMX (GET /assets/transfer-roles). On modal open no user is selected,
            // so the select starts with just the "Personal" option. See transferRoles().

            // Populate reference name for modal
            if ($asset->asset_type === AssetType::ITEM) {
                $asset->reference_item = $this->scwService->getItemById($asset->reference_id);
            } elseif ($asset->asset_type === AssetType::COMMODITY) {
                $asset->reference_item = $this->scwService->getCommodityById($asset->reference_id);
            }
            $asset->name = $asset->reference_item ? $asset->reference_item->name : trans('assets.unknown');

            $this->renderPartial('assets/_transfer_modal', [
                'asset' => $asset,
                'users' => $users,
                'returnPath' => $this->deriveReturnPath('/assets'),
            ]);
            return;
        }

        // --- POST branch ---
        $assetId = (int)($_POST['asset_id'] ?? 0);
        $targetUserId = (int)($_POST['target_user_id'] ?? 0);
        $targetRoleContext = $_POST['target_role_context'] ?? null;
        if ($targetRoleContext === '') $targetRoleContext = null;
        
        $quantity = (float)($_POST['quantity'] ?? 1);
        
        $asset = $this->assetService->getAssetById($assetId);
        if ($asset && $asset->asset_type === AssetType::ITEM) {
            $quantity = (float)floor($quantity);
        }

        $notes = trim($_POST['notes'] ?? '');

        try {
            $asset = $this->assetService->getAssetById($assetId);
            $operationService = new \App\Service\OperationService();

            $operationId = $operationService->createAssetOperation(
                $user->id,
                \App\Enum\OperationType::ASSET_TRANSFER,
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
                $notes,
                $operationId
            );
            $this->addFlash('success', trans('assets.messages.transferred'));
        } catch (\Exception $e) {
            $this->addFlash('danger', trans('assets.errors.transfer_failed', ['message' => $e->getMessage()]));
        }

        $this->redirect($this->resolveReturnPath('/assets'));
    }

    /**
     * HTMX endpoint: returns the <option> elements for the transfer
     * target-role <select>, filtered to the hangar roles the selected
     * target user actually holds.
     *
     * GET /assets/transfer-roles?target_user_id=<id>
     */
    public function transferRoles()
    {
        $this->requireAuth();

        // The target user <select> has name="target_user_id"; HTMX includes
        // it as a query param on the GET request (via hx-include="this").
        $userId = (int)($_GET['target_user_id'] ?? $_GET['user_id'] ?? 0);
        if ($userId <= 0) {
            // No/invalid user → just the "Personal" option
            $this->renderPartial('assets/_transfer_role_options', ['targetUserRoles' => []]);
            return;
        }

        $targetUser = $this->userService->find($userId);
        if (!$targetUser) {
            $this->renderPartial('assets/_transfer_role_options', ['targetUserRoles' => []]);
            return;
        }

        // Only SystemRole hangar roles (BANKER, CAPTAIN, STOREKEEPER, MERCHANT) are
        // eligible destination contexts — never ACCESS, ADMIN, UNIT_ROLE.
        // "Personal" (no role context) is always available and rendered first by the partial.
        $targetUserRoles = [];
        foreach ([SystemRole::BANKER, SystemRole::CAPTAIN, SystemRole::STOREKEEPER, SystemRole::MERCHANT] as $role) {
            if ($this->roleService->hasSystemRole($targetUser->getRolesArray(), $role)) {
                $targetUserRoles[] = $role;
            }
        }

        $this->renderPartial('assets/_transfer_role_options', ['targetUserRoles' => $targetUserRoles]);
    }

    public function toggleShare()
    {
        $this->requireAuth();
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            
            $assetId = (int)($_POST['asset_id'] ?? 0);
            $isShared = ($_POST['is_shared'] ?? '0') === '1';
            
            $user = $this->authService->getCurrentUser();
            // Typically shares only apply to personal assets
            $success = $this->assetService->updateAssetShareStatus($assetId, $user->id, null, $isShared);
            
            if ($success && $isShared) {
                $this->renderPartial('assets/_share_badge', ['assetId' => $assetId, 'isShared' => true]);
            } elseif ($success && !$isShared) {
                 $this->renderPartial('assets/_share_badge', ['assetId' => $assetId, 'isShared' => false]);
            } else {
                 $this->renderPartial('partials/error_alert', ['message' => trans('assets.error')]);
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
            $this->addFlash('error', trans('assets.errors.not_found'));
            return $this->redirect('/assets');
        }

        $isAdmin = user_can(SystemRole::ADMIN);
        $isAssetOwner = false;
        if ($asset->owner_id === $user->id) {
            if ($asset->role_context === null) {
                $isAssetOwner = true;
            } else {
                $assetRole = SystemRole::tryFrom($asset->role_context);
                $isAssetOwner = $assetRole && $this->roleService->hasSystemRole($user->getRolesArray(), $assetRole);
            }
        }

        if (!$isAdmin && !$isAssetOwner) {
            $this->addFlash('error', trans('assets.errors.unauthorized_edit'));
            return $this->redirect('/assets');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            
            $quantity = (float)($_POST['quantity'] ?? 0);
            $locationCombo = trim((string)($_POST['location'] ?? ''));
            $locationType = null;
            $locationId = null;
            if ($locationCombo !== '') {
                [$lType, $lIdStr] = array_pad(explode('-', $locationCombo, 2), 2, '');
                $locationType = $lType !== '' ? $lType : null;
                $locationId   = $lIdStr !== '' ? ((int)$lIdStr ?: null) : null;
            }

            if ($quantity < 0) $quantity = 0;
            if ($asset->asset_type === AssetType::ITEM) {
                $quantity = (int)$quantity;
            }

            $notes = trim($_POST['notes'] ?? '');

            try {
                $actorRole = $isAssetOwner ? $asset->role_context : null;
                $this->assetService->updateAsset(
                    $assetId, $quantity, $locationType, $locationId,
                    $user->id, $actorRole, $notes
                );
                $this->addFlash('success', trans('assets.messages.updated'));
            } catch (\Exception $e) {
                $this->addFlash('error', $e->getMessage());
            }
            $historyBase = $asset->role_context
                ? '/assets/' . $asset->role_context . '/history'
                : '/assets/history';
            $defaultReturn = $historyBase . '?id=' . $assetId;
            $resolvedReturn = $this->resolveReturnPath($defaultReturn, 'return_path', '/assets');
            // Ensure the return path always carries the asset id when it
            // points to a history page. The submitted return_path may have
            // been captured without the query string (older modals), which
            // would cause history() to reject it with "invalid asset ID".
            if (preg_match('#^/assets(?:/[a-z]+)?/history$#', parse_url($resolvedReturn, PHP_URL_PATH) ?: '') && !str_contains($resolvedReturn, 'id=')) {
                $resolvedReturn .= (str_contains($resolvedReturn, '?') ? '&' : '?') . 'id=' . $assetId;
            }
            return $this->redirect($resolvedReturn);
        }

        $asset = $this->populateAssetReferences([$asset])[0];
        $locations = $this->scwService->getLocations('asset');

        $this->renderPartial('assets/_edit_modal', [
            'asset' => $asset,
            'locations' => $locations,
            'returnPath' => $this->deriveReturnPath('/assets'),
        ]);
    }

    public function delete()
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();
        $assetId = (int)($_REQUEST['id'] ?? 0);

        $asset = $this->assetService->getAssetById($assetId);
        if (!$asset) {
            $this->addFlash('error', trans('assets.errors.not_found'));
            return $this->redirect('/assets');
        }

        $isAdmin = user_can(SystemRole::ADMIN);

        if (!$isAdmin) {
            $this->addFlash('error', trans('assets.errors.delete_admin_only'));
            return $this->redirect('/assets');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            
            $roleCtxForRedirect = $asset->role_context ?: null;
            $defaultRedirect = $roleCtxForRedirect ? '/assets/' . $roleCtxForRedirect : '/assets';
            try {
                $this->assetService->deleteAsset($assetId, $user->id, SystemRole::ADMIN->value);
                $this->addFlash('success', trans('assets.messages.deleted'));
                return $this->redirect($this->resolveReturnPath($defaultRedirect));
            } catch (\Exception $e) {
                $this->addFlash('error', $e->getMessage());
                $historyBase = $roleCtxForRedirect
                    ? '/assets/' . $roleCtxForRedirect . '/history'
                    : '/assets/history';
                $defaultReturn = $historyBase . '?id=' . $assetId;
                $resolvedReturn = $this->resolveReturnPath($defaultReturn, 'return_path', '/assets');
                if (preg_match('#^/assets(?:/[a-z]+)?/history$#', parse_url($resolvedReturn, PHP_URL_PATH) ?: '') && !str_contains($resolvedReturn, 'id=')) {
                    $resolvedReturn .= (str_contains($resolvedReturn, '?') ? '&' : '?') . 'id=' . $assetId;
                }
                return $this->redirect($resolvedReturn);
            }
        }

        $asset = $this->populateAssetReferences([$asset])[0];
        $this->renderPartial('assets/_delete_modal', [
            'asset' => $asset,
            'returnPath' => $this->deriveReturnPath('/assets'),
        ]);
    }

    /**
     * Admin-only: delete a single asset_log record.
     * Redirects back to the asset history page.
     */
    public function deleteLog(): void
    {
        $this->requireAuth();

        if (!user_can(SystemRole::ADMIN)) {
            $this->addFlash('error', trans('operations.errors.unauthorized_delete_record'));
            $this->redirect('/assets');
            return;
        }

        if (!$this->isPost()) {
            $this->redirect('/assets');
            return;
        }

        $assetLogId = (int)($_POST['asset_log_id'] ?? 0);
        $assetId = (int)($_POST['asset_id'] ?? 0);
        $returnPath = trim((string)($_POST['return_path'] ?? ''));

        if ($assetLogId <= 0) {
            $this->addFlash('error', trans('operations.errors.invalid_asset_log_id'));
            $this->redirect($assetId > 0 ? '/assets/history?id=' . $assetId : '/assets');
            return;
        }

        // Validate return path prefix
        if (!str_starts_with($returnPath, '/assets')) {
            $returnPath = $assetId > 0 ? '/assets/history?id=' . $assetId : '/assets';
        }

        try {
            $this->assetService->deleteAssetLog($assetLogId);

            // If the log was linked to an operation, purge the operation if empty
            $operationId = (int)($_POST['operation_id'] ?? 0);
            if ($operationId > 0) {
                $operationService = new \App\Service\OperationService();
                $operationService->purgeOperationIfEmpty($operationId);
            }

            $this->addFlash('success', trans('operations.messages.asset_log_deleted'));
        } catch (\Exception $e) {
            $this->addFlash('error', $e->getMessage());
        }

        $this->redirect($returnPath);
    }

    public function history(?string $roleContext = null)
    {
        $this->requireAuth();

        $assetId = (int)($_GET['id'] ?? 0);
        if ($assetId <= 0) {
            $this->addFlash('danger', trans('assets.errors.invalid_id'));
            $this->redirect($roleContext ? '/assets/' . $roleContext : '/assets');
            return;
        }

        $asset = $this->assetService->getAssetById($assetId);
        if (!$asset) {
            $this->addFlash('danger', trans('assets.errors.not_found'));
            $this->redirect($roleContext ? '/assets/' . $roleContext : '/assets');
            return;
        }

        // If no explicit roleContext from URL, derive it from the asset itself
        if ($roleContext === null) {
            $roleContext = $asset->role_context ?: null;
        }

        // Determine view and edit permissions
        $user = clone $this->authService->getCurrentUser();
        $isAdmin = user_can(SystemRole::ADMIN);

        // Check if the current user is the actual owner of this asset (with matching role)
        $isAssetOwner = false;
        if ($asset->owner_id === $user->id) {
            if ($asset->role_context === null) {
                $isAssetOwner = true; // Personal asset
            } else {
                $assetRole = SystemRole::tryFrom($asset->role_context);
                $isAssetOwner = (bool)($assetRole && $this->roleService->hasSystemRole($user->getRolesArray(), $assetRole));
            }
        }
        $canEdit = $isAdmin || $isAssetOwner;

        // canView: canEdit already covers it; additionally allow:
        // - Any systemrole member viewing assets of the same role_context (e.g. banker viewing banker hangar)
        // - Any user viewing a shared personal asset
        $canView = $canEdit || ($asset->is_shared && $asset->role_context === null);
        if (!$canView && $asset->role_context !== null) {
            $assetRole = SystemRole::tryFrom($asset->role_context);
            if ($assetRole && $this->roleService->hasSystemRole($user->getRolesArray(), $assetRole)) {
                $canView = true;
            }
        }

        if (!$canView) {
            $this->addFlash('danger', trans('assets.errors.access_denied'));
            $this->redirect('/assets');
            return;
        }

        $asset = $this->populateAssetReferences([$asset])[0];

        $logs = $this->assetService->getAssetLogs($assetId);

        // Delete is admin-only, and only shown in the admin path
        $canDelete = $isAdmin && $roleContext === SystemRole::ADMIN->value;

        $this->render('assets/history', [
            'pageTitle'   => trans('asset.history'),
            'asset'       => $asset,
            'logs'        => $logs,
            'roleContext' => $roleContext,
            'canModify'   => $canEdit,
            'canDelete'   => $canDelete,
            'canTransfer' => $isAssetOwner && $asset->role_context !== null,
            'canShare'    => $isAssetOwner && $asset->role_context === null,
            'canDonate'   => $isAssetOwner && $asset->role_context === null,
        ]);
    }

    public function adminView(): void
    {
        $this->requireAuth();
        if (!user_can(SystemRole::ADMIN)) {
            $this->addFlash('danger', trans('assets.errors.unauthorized'));
            $this->redirect('/assets');
            return;
        }

        $user = clone $this->authService->getCurrentUser();
        $includeEmpty = isset($_GET['include_empty']) && $_GET['include_empty'] === '1';

        $grouped = [
            'personal'    => $this->assetService->getAllPersonalAssets($includeEmpty),
            SystemRole::STOREKEEPER->value => $this->assetService->getAssetsForRoleContext(SystemRole::STOREKEEPER->value, $includeEmpty),
            SystemRole::BANKER->value      => $this->assetService->getAssetsForRoleContext(SystemRole::BANKER->value, $includeEmpty),
            SystemRole::CAPTAIN->value     => $this->assetService->getAssetsForRoleContext(SystemRole::CAPTAIN->value, $includeEmpty),
            SystemRole::MERCHANT->value    => $this->assetService->getAssetsForRoleContext(SystemRole::MERCHANT->value, $includeEmpty),
        ];

        foreach ($grouped as $key => $assets) {
            $grouped[$key] = $this->populateAssetReferences($assets);
        }

        $pendingOperations = $this->assetService->getAllPendingOperations();
        $pendingOperations = $this->populateOperationLocationNames($pendingOperations);

        $this->render('assets/admin_view', [
            'grouped'           => $grouped,
            'includeEmpty'      => $includeEmpty,
            'pendingOperations' => $pendingOperations,
        ]);
    }

    public function shared(): void
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();
        $includeEmpty = isset($_GET['include_empty']) && $_GET['include_empty'] === '1';
        $sharedAssets = $this->assetService->getSharedAssets($includeEmpty, $user->id);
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
            $this->renderPartial('partials/error_alert', ['message' => trans('assets.errors.not_found')]);
            return;
        }
        if ($asset->owner_id !== $user->id || $asset->role_context !== null) {
            $this->renderPartial('partials/error_alert', ['message' => trans('assets.errors.personal_only_donate')]);
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            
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
                $this->addFlash('success', trans('assets.messages.donation_submitted'));
            } catch (\Exception $e) {
                $this->addFlash('danger', trans('assets.errors.donation_failed', ['message' => $e->getMessage()]));
            }
            return $this->redirect($this->resolveReturnPath('/assets/history?id=' . $assetId, 'return_path', '/assets'));
        }

        $asset = $this->populateAssetReferences([$asset])[0];
        $this->renderPartial('assets/_donate_modal', [
            'asset' => $asset,
            'returnPath' => $this->deriveReturnPath('/assets'),
        ]);
    }

    /**
     * Use an asset in an EVENT operation (2-phase workflow).
     * GET: renders modal partial with event/operation selection.
     * POST: creates the EVENT_USE asset_log (PENDING) and redirects.
     */
    public function useInEvent(): void
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();
        $assetId = (int)($_REQUEST['id'] ?? 0);

        $asset = $this->assetService->getAssetById($assetId);
        if (!$asset) {
            $this->renderPartial('partials/error_alert', ['message' => trans('assets.errors.not_found')]);
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            
            $quantity = (float)($_POST['quantity'] ?? 0);
            if ($asset->asset_type === AssetType::ITEM) {
                $quantity = (float)floor($quantity);
            }
            $notes = trim((string)($_POST['notes'] ?? ''));
            $operationSelection = trim((string)($_POST['operation_selection'] ?? ''));
            $eventId = isset($_POST['event_id']) && $_POST['event_id'] !== '' ? (int)$_POST['event_id'] : null;

            try {
                $operationId = null;
                if ($operationSelection !== '' && $operationSelection !== 'new') {
                    $operationId = (int)$operationSelection;
                }

                $resultOpId = $this->assetService->useAssetInEvent(
                    $assetId,
                    $user->id,
                    $quantity,
                    $operationId,
                    $eventId,
                    $notes
                );
                $this->addFlash('success', trans('assets.messages.event_use_submitted'));
                // Redirect to the operation detail page preserving the asset path context
                // (e.g. /assets/operation?id=X or /assets/banker/operation?id=X)
                $returnPath = $this->resolveReturnPath('/assets/history?id=' . $assetId, 'return_path', '/assets');
                $opPath = '/assets/operation';
                if (preg_match('#^/assets/([a-z]+)/#i', $returnPath, $m)) {
                    $opPath = '/assets/' . $m[1] . '/operation';
                }
                $this->redirect($opPath . '?id=' . $resultOpId);
                return;
            } catch (\Exception $e) {
                $this->addFlash('danger', trans('assets.errors.event_use_failed', ['message' => $e->getMessage()]));
                $this->redirect($this->resolveReturnPath('/assets/history?id=' . $assetId, 'return_path', '/assets'));
                return;
            }
        }

        // GET: render modal
        $operationService = new \App\Service\OperationService();
        $eventService = new \App\Service\EventService();
        $pendingEventOperations = $operationService->getPendingEventOperationsForUser($user->id);
        $unassignedEvents = $eventService->getUnassignedEventsByCreatorOrParticipants($user->id);

        $asset = $this->populateAssetReferences([$asset])[0];
        $this->renderPartial('assets/_use_in_event_modal', [
            'asset' => $asset,
            'pendingEventOperations' => $pendingEventOperations,
            'unassignedEvents' => $unassignedEvents,
            'returnPath' => $this->deriveReturnPath('/assets'),
        ]);
    }

    /**
     * Configure/edit price for an asset reference (Item/Commodity).
     * GET: renders modal partial. POST: upserts price via AssetService.
     * Only accessible by BANKER role.
     */
    public function priceEdit(): void
    {
        $this->requireAuth();
        if (!user_can(SystemRole::BANKER)) {
            $this->renderPartial('partials/error_alert', ['message' => trans('assets.errors.unauthorized')]);
            return;
        }

        $assetId = (int)($_REQUEST['id'] ?? 0);
        $asset = $this->assetService->getAssetById($assetId);
        if (!$asset) {
            $this->renderPartial('partials/error_alert', ['message' => trans('assets.errors.not_found')]);
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            // Show modal — fetch current price if exists
            $currentPrice = $this->assetService->getAssetPriceForAsset($asset->asset_type, $asset->reference_id);
            // Populate references so the asset name is available in the modal
            $assets = $this->populateAssetReferences([$asset]);
            $asset = $assets[0];
            $this->renderPartial('assets/_price_modal', [
                'asset' => $asset,
                'currentPrice' => $currentPrice,
                'returnPath' => $this->deriveReturnPath('/assets'),
            ]);
            return;
        }

        // POST: save price
        
        $auec = isset($_POST['auec']) && $_POST['auec'] !== '' ? (int)$_POST['auec'] : null;
        $credits = isset($_POST['credits']) && $_POST['credits'] !== '' ? (int)$_POST['credits'] : null;
        $paymentMethod = $_POST['payment_method'] ?? 'none';
        $allowedMethods = ['auec', 'credits', 'both', 'none'];
        if (!in_array($paymentMethod, $allowedMethods, true)) {
            $paymentMethod = 'none';
        }

        try {
            $this->assetService->upsertAssetPrice($asset->asset_type, $asset->reference_id, $auec, $credits, $paymentMethod);
            $this->addFlash('success', trans('assets.messages.price_updated'));
        } catch (\Exception $e) {
            $this->addFlash('danger', trans('assets.errors.price_update_failed', ['message' => $e->getMessage()]));
        }
        $this->redirect($this->resolveReturnPath('/assets/banker'));
    }

    /**
     * Configure/edit merchant price for a specific asset (per-asset, not per-reference).
     * GET: renders modal partial. POST: upserts price via AssetService.
     * Only accessible by MERCHANT role.
     */
    public function merchantPriceEdit(): void
    {
        $this->requireAuth();
        if (!user_can(SystemRole::MERCHANT)) {
            $this->renderPartial('partials/error_alert', ['message' => trans('assets.errors.unauthorized')]);
            return;
        }

        $assetId = (int)($_REQUEST['id'] ?? 0);
        $asset = $this->assetService->getAssetById($assetId);
        if (!$asset) {
            $this->renderPartial('partials/error_alert', ['message' => trans('assets.errors.not_found')]);
            return;
        }

        // Only allow pricing assets in the merchant's own hangar
        $user = clone $this->authService->getCurrentUser();
        if ($asset->owner_id !== $user->id || $asset->role_context !== SystemRole::MERCHANT->value) {
            $this->renderPartial('partials/error_alert', ['message' => trans('assets.errors.unauthorized')]);
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $currentPrice = $this->assetService->getMerchantPriceForAsset($assetId);
            $assets = $this->populateAssetReferences([$asset]);
            $asset = $assets[0];
            $this->renderPartial('assets/_merchant_price_modal', [
                'asset' => $asset,
                'currentPrice' => $currentPrice,
                'returnPath' => $this->deriveReturnPath('/assets'),
            ]);
            return;
        }

        // POST: save price (aUEC only — no credits or payment method for merchant)
        $auec = isset($_POST['auec']) && $_POST['auec'] !== '' ? (int)$_POST['auec'] : null;

        try {
            $this->assetService->upsertMerchantPrice($assetId, $auec);
            $this->addFlash('success', trans('assets.messages.merchant_price_updated'));

            // Best-effort: push updated listings to portal if share_trade is enabled
            $this->pushTradeListingsIfEnabled();
        } catch (\Exception $e) {
            $this->addFlash('danger', trans('assets.errors.merchant_price_update_failed', ['message' => $e->getMessage()]));
        }
        $this->redirect($this->resolveReturnPath('/assets/merchant'));
    }

    /**
     * Purchase an asset from the BANKER hangar (Phase 1).
     * GET: renders the purchase modal partial.
     * POST: calls AssetService::purchaseAsset() and redirects.
     */
    public function purchase(): void
    {
        $this->requireAuth();
        $user = clone $this->authService->getCurrentUser();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $assetId = (int)($_GET['id'] ?? 0);
            $asset = $this->assetService->getAssetById($assetId);
            if (!$asset) {
                $this->renderPartial('partials/error_alert', ['message' => trans('assets.errors.not_found')]);
                return;
            }
            if ($asset->role_context !== SystemRole::BANKER->value) {
                $this->renderPartial('partials/error_alert', ['message' => trans('assets.errors.not_banker_asset')]);
                return;
            }

            // Populate reference name
            if ($asset->asset_type === AssetType::ITEM) {
                $asset->reference_item = $this->scwService->getItemById($asset->reference_id);
            } elseif ($asset->asset_type === AssetType::COMMODITY) {
                $asset->reference_commodity = $this->scwService->getCommodityById($asset->reference_id);
            }
            $asset->name = ($asset->reference_item?->name ?? $asset->reference_commodity?->name) ?: trans('assets.unknown');

            $price = $this->assetService->getAssetPriceForAsset($asset->asset_type, $asset->reference_id);
            $qualityMultiplier = \App\Service\AssetService::calculateQualityMultiplier($asset->quality);

            $returnPath = $this->deriveReturnPath('/assets');
            require __DIR__ . '/../../templates/assets/_purchase_modal.php';
            return;
        }

        // POST: process purchase
        
        $assetId = (int)($_POST['asset_id'] ?? 0);
        $quantity = (float)($_POST['quantity'] ?? 1);
        $notes = trim($_POST['notes'] ?? '');
        $payWithCredits = isset($_POST['pay_credits']) || ($_POST['payment_choice'] ?? '') === 'credits';
        $payWithAuec = isset($_POST['pay_auec']) || ($_POST['payment_choice'] ?? '') === 'auec';
        $requesterRoleContext = $_POST['role_context'] ?? null;
        if ($requesterRoleContext === '') {
            $requesterRoleContext = null;
        }

        $asset = $this->assetService->getAssetById($assetId);
        if ($asset && $asset->asset_type === AssetType::ITEM) {
            $quantity = (float)floor($quantity);
        }

        // Enforce payment_method rules from the configured price
        if ($asset) {
            $price = $this->assetService->getAssetPriceForAsset($asset->asset_type, $asset->reference_id);
            $paymentMethod = $price->payment_method ?? 'none';

            if ($paymentMethod === 'auec') {
                if (!$payWithAuec) {
                    $this->addFlash('danger', trans('assets.errors.payment_method_auec_only'));
                    $this->redirect($this->resolveReturnPath('/assets/shared'));
                    return;
                }
                $payWithCredits = false;
            } elseif ($paymentMethod === 'credits') {
                if (!$payWithCredits) {
                    $this->addFlash('danger', trans('assets.errors.payment_method_credits_only'));
                    $this->redirect($this->resolveReturnPath('/assets/shared'));
                    return;
                }
                $payWithAuec = false;
            } elseif ($paymentMethod === 'both') {
                if (!$payWithCredits || !$payWithAuec) {
                    $this->addFlash('danger', trans('assets.errors.payment_method_requires_both'));
                    $this->redirect($this->resolveReturnPath('/assets/shared'));
                    return;
                }
            } else {
                // 'none' — exactly one payment method required (not both)
                if ($payWithCredits && $payWithAuec) {
                    $this->addFlash('danger', trans('assets.errors.payment_method_only_one'));
                    $this->redirect($this->resolveReturnPath('/assets/shared'));
                    return;
                }
                if (!$payWithCredits && !$payWithAuec) {
                    $this->addFlash('danger', trans('assets.errors.invalid_payment_method'));
                    $this->redirect($this->resolveReturnPath('/assets/shared'));
                    return;
                }
            }
        }

        try {
            $this->assetService->purchaseAsset(
                $assetId,
                $user->id,
                $requesterRoleContext,
                $quantity,
                $notes ?: null,
                $payWithCredits,
                $payWithAuec
            );

            // Check if this was a self-purchase (banker buying from own warehouse)
            // — Phase 2 and Phase 4 were auto-confirmed, only Phase 3 remains.
            if ($asset && (int)$asset->owner_id === (int)$user->id) {
                $this->addFlash('success', trans('assets.purchase_self_confirmed'));
            } else {
                $this->addFlash('success', trans('assets.purchase_success'));
            }
        } catch (\Exception $e) {
            $this->addFlash('danger', trans('assets.errors.request_failed', ['message' => $e->getMessage()]));
        }

        $this->redirect($this->resolveReturnPath('/assets/shared'));
    }

    public function operation(?string $roleContext = null)
    {
        $this->requireAuth();
        $operationId = (int)($_GET['id'] ?? 0);
        if ($operationId <= 0) {
            $this->addFlash('danger', trans('assets.invalid_operation'));
            return $this->redirect($roleContext ? '/assets/' . $roleContext : '/assets');
        }
        // Derive back URL from current path by removing /operation suffix
        // e.g. /assets/captain/operation → /assets/captain, /assets/operation → /assets
        $currentPath = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
        $backUrl = str_ends_with($currentPath, '/operation')
            ? substr($currentPath, 0, -strlen('/operation'))
            : ($roleContext ? '/assets/' . $roleContext : '/assets');
        if (empty($backUrl) || $backUrl === '') {
            $backUrl = '/assets';
        }
        // Preserve an explicit `return_to` from the query string (e.g. the
        // trading outgoing-orders "View Operation" link passes return_to=
        // /assets/trading). Only fall back to the path-derived back URL when
        // the caller did not supply one. OperationController::show() reads
        // `return_to` (with `from` as a legacy fallback).
        if (trim((string)($_GET['return_to'] ?? '')) === '') {
            $_GET['return_to'] = $backUrl;
        }
        // Forward without redirect — keeps the browser URL at /assets/.../operation
        $opController = new \App\Controller\OperationController();
        $opController->show();
    }

    // -------------------------------------------------------------------------
    // Cross-Org Merchant Trading
    // -------------------------------------------------------------------------

    /**
     * Trading browse page — shows other orgs' merchant listings + outgoing orders.
     *
     * GET /assets/trading
     * Visible to any UNIT_ROLE+ user (any role beyond ACCESS).
     * "Request Purchase" button visible only to MERCHANT.
     */
    public function trading(): void
    {
        $this->requireAuth();

        $user = clone $this->authService->getCurrentUser();
        $roles = $user->getRolesArray();

        // Guard: must have at least one role beyond ACCESS (any UNIT_ROLE+)
        $roleService = new \App\Service\RoleService();
        $hasUnitRolePlus = $roleService->hasUnitRole($user)
            || $roleService->hasAdministrationRole($user);
        if (!$hasUnitRolePlus) {
            $this->addFlash('danger', trans('assets.errors.unauthorized'));
            $this->redirect('/assets');
            return;
        }

        $isMerchant = user_can(SystemRole::MERCHANT);

        // Fetch listings and outgoing orders from portal (best-effort)
        $tradeService = new \App\Service\TradeCollabService();
        $listingsResult = $tradeService->getListings();
        $listings = $listingsResult['listings'] ?? [];

        $outgoingResult = $tradeService->listOutgoingOrders();
        $outgoingOrders = $outgoingResult['orders'] ?? [];

        // Enrich outgoing orders with the local buyer operation status
        // (PENDING / COMPLETED / CANCELLED).  The portal 'status' field is the
        // portal *order* status (pending/approved/completed/cancelled/denied),
        // not the local operation status.  We fetch the local operation status
        // in a single batch query so the template can show both.
        $buyerOpIds = [];
        foreach ($outgoingOrders as $order) {
            $opId = (int)($order['buyer_local_op_id'] ?? 0);
            if ($opId > 0) {
                $buyerOpIds[] = $opId;
            }
        }
        $opStatuses = $this->assetService->getOperationStatusesByIds($buyerOpIds);
        foreach ($outgoingOrders as &$order) {
            $opId = (int)($order['buyer_local_op_id'] ?? 0);
            $order['buyer_op_status'] = $opStatuses[$opId] ?? null;
        }
        unset($order);

        // Buyer-side aUEC transaction confirmation + auto-completion:
        // When the seller confirms aUEC receipt (portal order status =
        // 'auec_confirmed' OR 'completed'), the buyer's container auto-runs
        // confirmCrossOrgPurchaseCompletion() — adds the in-game transfer tax
        // to the PENDING ASSET_PURCHASE transaction, confirms it to COMPLETED.
        // The buyer's operation stays PENDING until the buyer also confirms
        // receipt (BUY log stays PENDING → hasPendingMovements() = true).
        // When both confirmations are done (portal = 'completed'), the BUY log
        // is already COMPLETED (from confirmCrossOrgReceipt()), so the operation
        // auto-completes here too.
        // Also runs in cron/trade_orders_sync.php for offline buyers.
        $autoCompleted = 0;
        foreach ($outgoingOrders as $order) {
            $orderStatus = ($order['status'] ?? '');
            if ($orderStatus !== 'completed' && $orderStatus !== 'auec_confirmed') {
                continue;
            }
            $buyerOpId = (int)($order['buyer_local_op_id'] ?? 0);
            if ($buyerOpId <= 0) {
                continue;
            }
            // Only process if the local operation is still PENDING
            $opStatus = $opStatuses[$buyerOpId] ?? null;
            if ($opStatus !== \App\Enum\OperationStatus::PENDING->value) {
                continue;
            }
            try {
                $this->assetService->confirmCrossOrgPurchaseCompletion($buyerOpId, $user->id);
                $autoCompleted++;
            } catch (\Exception $e) {
                // Best-effort — don't crash the page if one order fails
                error_log('trade auto-completion failed for op ' . $buyerOpId . ': ' . $e->getMessage());
            }
        }
        if ($autoCompleted > 0) {
            // Refresh operation statuses after auto-completion
            $opStatuses = $this->assetService->getOperationStatusesByIds($buyerOpIds);
            foreach ($outgoingOrders as &$order) {
                $opId = (int)($order['buyer_local_op_id'] ?? 0);
                $order['buyer_op_status'] = $opStatuses[$opId] ?? null;
            }
            unset($order);
            $this->addFlash('success', trans('assets.trading.auto_confirmed_orders', ['count' => $autoCompleted]));
        }

        // The buyer's DRAFT carts (one per seller org) — shown in the
        // "Draft carts" section of the outgoing tab so the user can review
        // and submit them.
        $draftCarts = $isMerchant ? $this->assetService->getDraftCarts($user->id) : [];

        $this->render('assets/trading', [
            'user'           => $user,
            'listings'       => $listings,
            'outgoingOrders' => $outgoingOrders,
            'isMerchant'     => $isMerchant,
            'draftCarts'     => $draftCarts,
        ]);
    }

    /**
     * Add-to-cart modal for a cross-org listing.
     * GET: renders the add-to-cart modal partial (quantity only).
     * POST: adds the item to the buyer's DRAFT cart for the seller org
     *       (creating the cart if needed — one cart per seller org).
     *
     * GET/POST /assets/trading/cart-add
     */
    public function cartAdd(): void
    {
        $this->requireAuth();
        if (!user_can(SystemRole::MERCHANT)) {
            $this->addFlash('danger', trans('assets.errors.unauthorized'));
            $this->redirect('/assets/trading');
            return;
        }

        $listingId = (int)($_REQUEST['listing_id'] ?? 0);
        if ($listingId <= 0) {
            $this->addFlash('danger', trans('assets.errors.cross_org_listing_not_found'));
            $this->redirect('/assets/trading');
            return;
        }

        $tradeService = new \App\Service\TradeCollabService();
        $listing = $tradeService->getListing($listingId);
        if ($listing === null || isset($listing['error'])) {
            $this->addFlash('danger', trans('assets.errors.cross_org_listing_not_found'));
            $this->redirect('/assets/trading');
            return;
        }

        $user = clone $this->authService->getCurrentUser();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            // GET: render modal
            $this->renderPartial('assets/_trade_cart_add_modal', [
                'listing' => $listing,
            ]);
            return;
        }

        // POST: add the item to the buyer's cart for this seller org
        $quantity = (float)($_POST['quantity'] ?? 0);
        $sellerOrgId = (int)($listing['org']['id'] ?? 0);

        try {
            $cartId = $this->assetService->getOrCreateDraftCart($user->id, $sellerOrgId);
            $this->assetService->addCartItem($cartId, $user->id, SystemRole::MERCHANT->value, $listing, $quantity);
            $this->addFlash('success', trans('assets.trading.item_added_to_cart'));
        } catch (\Exception $e) {
            $this->addFlash('danger', $e->getMessage());
        }
        $this->redirect('/assets/trading');
    }

    /**
     * Cart review modal (HTMX): shows the cart items with LIVE prices fetched
     * from the portal, the order total, payment checkbox and notes. Submitting
     * the form posts to /operation/manage (action=cross_org_submit).
     *
     * GET /assets/trading/cart-review
     */
    public function cartReview(): void
    {
        $this->requireAuth();
        if (!user_can(SystemRole::MERCHANT)) {
            $this->addFlash('danger', trans('assets.errors.unauthorized'));
            $this->redirect('/assets/trading');
            return;
        }

        $operationId = (int)($_GET['operation_id'] ?? 0);
        if ($operationId <= 0) {
            $this->addFlash('danger', trans('assets.errors.operation_not_found'));
            $this->redirect('/assets/trading');
            return;
        }

        $user = clone $this->authService->getCurrentUser();
        $items = $this->assetService->getCartItems($operationId);
        if (count($items) === 0) {
            $this->addFlash('danger', trans('assets.errors.cross_org_cart_empty'));
            $this->redirect('/assets/trading');
            return;
        }

        // Verify ownership (the cart's operation creator must be this user)
        $pdo = \App\Core\Database::getInstance()->getConnection();
        $stmt = $pdo->prepare('SELECT id, status, type, created_by FROM operations WHERE id = :id');
        $stmt->execute([':id' => $operationId]);
        $op = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$op || (int)$op['created_by'] !== $user->id) {
            $this->addFlash('danger', trans('assets.errors.cross_org_not_authorized'));
            $this->redirect('/assets/trading');
            return;
        }
        if ($op['status'] !== \App\Enum\OperationStatus::DRAFT->value) {
            $this->addFlash('danger', trans('assets.errors.cross_org_not_draft'));
            $this->redirect('/assets/trading');
            return;
        }

        // Re-fetch LIVE listings for current prices/availability (best-effort
        // per item — a missing listing is flagged in the partial so the user
        // can remove that item before submitting)
        $tradeService = new \App\Service\TradeCollabService();
        $reviewItems = [];
        $total = 0;
        $staleItems = 0;
        foreach ($items as $item) {
            $itemData = $item['item_data'];
            $listingId = (int)($itemData['listing_id'] ?? 0);
            $listing = $listingId > 0 ? $tradeService->getListing($listingId) : null;
            $live = ($listing !== null && !isset($listing['error'])) ? $listing : null;
            $unitPrice = $live !== null
                ? (int)($live['asset_snapshot']['auec_price'] ?? 0)
                : (int)($itemData['unit_price'] ?? 0);
            $availableQty = $live !== null
                ? (float)($live['asset_snapshot']['quantity'] ?? 0)
                : (float)($itemData['quantity'] ?? 0);
            if ($live === null || (float)$item['quantity'] > $availableQty) {
                $staleItems++;
            }
            $subtotal = (int)round($unitPrice * (float)$item['quantity']);
            $total += $subtotal;

            $reviewItems[] = [
                'log_id'        => $item['id'],
                'listing_id'    => $listingId,
                'name'          => (string)($itemData['name'] ?? ''),
                'asset_type'    => (string)($itemData['asset_type'] ?? 'ITEM'),
                'quantity'      => (float)$item['quantity'],
                'unit_price'    => $unitPrice,
                'subtotal'      => $subtotal,
                'available_qty' => $availableQty,
                'live'          => $live !== null,
                'qty_ok'        => $live === null ? false : ((float)$item['quantity'] <= $availableQty),
            ];
        }

        // Resolve buyer SC handle (display only — resolved again at submit)
        $scMembersSync = new \App\Service\ScMembersSyncService();
        $buyerScHandle = $scMembersSync->resolveHandle($user->id);

        $this->renderPartial('assets/_trade_cart_review', [
            'operationId'   => $operationId,
            'items'         => $reviewItems,
            'total'         => $total,
            'staleItems'    => $staleItems,
            'buyerScHandle' => $buyerScHandle,
            // Return URL for the submit POST: this partial is loaded via HTMX
            // (REQUEST_URI = the cart-review endpoint, NOT the page the user is
            // viewing) — per the ReturnPath convention, hardcode the parent
            // operation detail URL instead of deriving it from REQUEST_URI.
            'returnUrl'     => '/assets/merchant/operation?id=' . $operationId,
        ]);
    }

    /**
     * Seller approve modal (HTMX): multi-item order with per-item confirmed
     * quantity inputs (max = min(ordered qty, local available stack)).
     *
     * GET /assets/trade-approve-modal
     */
    public function tradeApproveModal(): void
    {
        $this->requireAuth();
        if (!user_can(SystemRole::MERCHANT)) {
            return;
        }

        $portalOrderId = (int)($_GET['portal_order_id'] ?? 0);
        if ($portalOrderId <= 0) {
            return;
        }

        $tradeService = new \App\Service\TradeCollabService();
        $order = $tradeService->getOrder($portalOrderId);
        if ($order === null || isset($order['error'])) {
            return;
        }

        $orgId = $tradeService->getOrgIdForHost();
        if ($orgId === null || $order['seller_org']['id'] !== $orgId) {
            return;
        }
        if ($order['status'] !== 'pending') {
            return; // Only pending orders can be approved
        }

        // Resolve per-item local availability (for the qty input max)
        $modalItems = [];
        foreach (($order['items'] ?? []) as $item) {
            $snapshot = $item['asset_snapshot'] ?? [];
            $assetType = (string)($snapshot['asset_type'] ?? '');
            $referenceId = (int)($snapshot['reference_id'] ?? 0);
            $localAsset = null;
            if ($assetType !== '' && $referenceId > 0) {
                $localAsset = $this->assetService->findMerchantAssetByTypeAndRef($assetType, $referenceId);
            }
            $modalItems[] = [
                'id'            => (int)$item['id'],
                'name'          => (string)($snapshot['name'] ?? ''),
                'asset_type'    => $assetType,
                'ordered_qty'   => (float)($item['quantity'] ?? 0),
                'unit_price'    => (int)($item['unit_price'] ?? 0),
                'local_qty'     => $localAsset !== null ? (float)$localAsset->quantity : 0.0,
                'local_asset'   => $localAsset !== null,
            ];
        }

        $this->renderPartial('assets/_trade_approve_modal', [
            'order'  => $order,
            'items'  => $modalItems,
        ]);
    }

    /**
     * Manage a trade order (approve, deny, confirm receipt, cancel).
     * POST /assets/trade-manage
     */
    public function tradeManage(): void
    {
        $this->requireAuth();

        $action = trim((string)($_POST['action'] ?? ''));
        $portalOrderId = (int)($_POST['portal_order_id'] ?? 0);
        $user = clone $this->authService->getCurrentUser();

        $tradeService = new \App\Service\TradeCollabService();
        $order = $tradeService->getOrder($portalOrderId);
        if ($order === null || isset($order['error'])) {
            $this->addFlash('danger', trans('assets.errors.cross_org_order_not_found'));
            $returnTo = $_POST['return_to'] ?? '/assets/trading';
            if (str_contains($returnTo, 'trade-incoming-widget')) {
                $returnTo = '/assets/merchant';
            }
            $this->redirect($returnTo);
            return;
        }

        // Determine if this user is the buyer or seller
        $tradeService2 = new \App\Service\TradeCollabService();
        $orgId = $tradeService2->getOrgIdForHost();
        $isBuyer = $orgId !== null && $order['buyer_org']['id'] === $orgId;
        $isSeller = $orgId !== null && $order['seller_org']['id'] === $orgId;

        if (!$isBuyer && !$isSeller) {
            $this->addFlash('danger', trans('assets.errors.cross_org_not_authorized'));
            $this->redirect('/assets/trading');
            return;
        }

        try {
            switch ($action) {
                case 'approve':
                    if (!$isSeller) {
                        throw new \Exception(trans('assets.errors.cross_org_not_authorized'));
                    }
                    if (!user_can(SystemRole::MERCHANT)) {
                        throw new \Exception(trans('assets.errors.unauthorized'));
                    }

                    // Resolve seller SC handle: organization_members.handle first, fallback to users.sc_handle
                    $scMembersSync = new \App\Service\ScMembersSyncService();
                    $sellerScHandle = $scMembersSync->resolveHandle($user->id);

                    // Multi-item (cart) order: per-item confirmed quantities from
                    // the approve modal (item_id[] + confirmed_quantity[] arrays).
                    // Falls back to the order-level single quantity for legacy orders.
                    $orderItems = $order['items'] ?? [];
                    $itemIds = $_POST['item_id'] ?? [];
                    $confirmedQtys = $_POST['confirmed_quantity'] ?? [];
                    if (count($orderItems) > 0) {
                        $approveItems = [];
                        $portalConfirmItems = [];
                        foreach ($orderItems as $idx => $item) {
                            $itemId = (int)($item['id'] ?? 0);
                            $defaultQty = (float)($item['quantity'] ?? 0);
                            // Match the submitted qty by item id (from modal form)
                            $submittedQty = null;
                            foreach ((array)$itemIds as $key => $submittedId) {
                                if ((int)$submittedId === $itemId) {
                                    $submittedQty = (float)($confirmedQtys[$key] ?? $defaultQty);
                                    break;
                                }
                            }
                            $confirmedQty = $submittedQty ?? $defaultQty;
                            if ($confirmedQty <= 0) {
                                throw new \Exception(trans('assets.errors.invalid_request_quantity'));
                            }
                            $approveItems[] = [
                                'asset_snapshot'     => $item['asset_snapshot'] ?? [],
                                'confirmed_quantity' => $confirmedQty,
                                'unit_price'         => (int)($item['unit_price'] ?? 0),
                            ];
                            $portalConfirmItems[] = [
                                'id'                 => $itemId,
                                'confirmed_quantity' => $confirmedQty,
                            ];
                        }

                        $localOpId = $this->assetService->approveCrossOrgSale(
                            $portalOrderId,
                            $user->id,
                            $approveItems,
                            $sellerScHandle
                        );
                        $tradeService->updateOrderStatus(
                            $portalOrderId,
                            'approved',
                            (string)$localOpId,
                            $sellerScHandle,
                            $portalConfirmItems
                        );
                    } else {
                        // Legacy single-item order (no items in the portal payload)
                        $confirmedQty = (float)($_POST['confirmed_quantity'] ?? $order['quantity']);
                        $snap = $order['asset_snapshot'] ?? [];
                        $assetType = (string)($snap['asset_type'] ?? '');
                        $referenceId = (int)($snap['reference_id'] ?? 0);
                        $localAsset = null;
                        if ($assetType !== '' && $referenceId > 0) {
                            $localAsset = $this->assetService->findMerchantAssetByTypeAndRef($assetType, $referenceId);
                        }
                        if ($localAsset === null) {
                            throw new \Exception(trans('assets.errors.not_found'));
                        }

                        $auecUnitPrice = (int)($order['auec_unit_price'] ?? 0);
                        $localOpId = $this->assetService->approveCrossOrgSale(
                            $portalOrderId,
                            $user->id,
                            [], // items — triggers legacy fallback
                            $sellerScHandle,
                            $confirmedQty,
                            $localAsset->id,
                            $auecUnitPrice
                        );
                        $tradeService->updateOrderStatus(
                            $portalOrderId,
                            'approved',
                            (string)$localOpId,
                            $sellerScHandle
                        );
                    }
                    $this->addFlash('success', trans('assets.trading.sale_approved'));
                    break;

                case 'deny':
                    if (!$isSeller) {
                        throw new \Exception(trans('assets.errors.cross_org_not_authorized'));
                    }
                    if (!user_can(SystemRole::MERCHANT)) {
                        throw new \Exception(trans('assets.errors.unauthorized'));
                    }
                    $orderItems = $order['items'] ?? [];
                    if (count($orderItems) > 0) {
                        $this->assetService->denyCrossOrgSale($portalOrderId, $user->id, $orderItems);
                    } else {
                        // Legacy single-item order
                        $snap = $order['asset_snapshot'] ?? [];
                        $assetType = (string)($snap['asset_type'] ?? '');
                        $referenceId = (int)($snap['reference_id'] ?? 0);
                        $localAsset = null;
                        if ($assetType !== '' && $referenceId > 0) {
                            $localAsset = $this->assetService->findMerchantAssetByTypeAndRef($assetType, $referenceId);
                        }
                        $this->assetService->denyCrossOrgSale($portalOrderId, $user->id, [], (int)($localAsset?->id ?? 0));
                    }
                    $tradeService->updateOrderStatus($portalOrderId, 'denied');
                    $this->addFlash('success', trans('assets.trading.sale_denied'));
                    break;

                case 'confirm_receipt':
                    if (!$isBuyer) {
                        throw new \Exception(trans('assets.errors.cross_org_not_authorized'));
                    }
                    $assetSnapshot = $order['asset_snapshot'] ?? [];
                    $portalItems = $order['items'] ?? [];

                    // Parse optional location selection (composite "type-id" format, hyphen separator)
                    $locationInput = trim((string)($_POST['location'] ?? ''));
                    $locationType = null;
                    $locationId = null;
                    if ($locationInput !== '') {
                        $parsed = \App\Enum\LocationType::parseComposite($locationInput, '-');
                        if ($parsed !== null) {
                            $locationType = $parsed['type'];
                            $locationId = $parsed['id'];
                        }
                    }

                    // Use the order-level quantity + notes (buyer's), NOT the listing
                    // snapshot quantity (seller's total) / notes (seller's asset notes).
                    $orderNotes = trim((string)($order['notes'] ?? ''));
                    $this->assetService->confirmCrossOrgReceipt(
                        $order['buyer_local_op_id'] ? (int)$order['buyer_local_op_id'] : 0,
                        $user->id,
                        $assetSnapshot,
                        $locationType,
                        $locationId,
                        (float)($order['quantity'] ?? null),
                        $orderNotes !== '' ? $orderNotes : null,
                        count($portalItems) > 0 ? $portalItems : null
                    );
                    // Receipt confirmation creates the local asset + updates logs.
                    // Notify the portal that the buyer has confirmed receipt.
                    // The portal sets buyer_receipt_confirmed=true and determines
                    // the final status: 'completed' if the seller already confirmed
                    // aUEC, otherwise 'receipt_confirmed'. The buyer's PENDING
                    // transaction stays PENDING until the portal says 'completed'.
                    $tradeService->confirmOrderReceipt($portalOrderId);
                    $this->addFlash('success', trans('assets.trading.receipt_confirmed'));
                    break;

                case 'cancel':
                    if ($isBuyer) {
                        $localOpId = (int)($order['buyer_local_op_id'] ?? 0);
                        if ($localOpId > 0) {
                            $this->assetService->cancelCrossOrgPurchase($localOpId, $user->id);
                        }
                        $tradeService->updateOrderStatus($portalOrderId, 'cancelled');
                    } elseif ($isSeller) {
                        $localOpId = (int)($order['seller_local_op_id'] ?? 0);
                        if ($localOpId > 0) {
                            $this->assetService->cancelCrossOrgSale($localOpId, $user->id);
                        }
                        $tradeService->updateOrderStatus($portalOrderId, 'cancelled');
                    }
                    $this->addFlash('success', trans('assets.trading.order_cancelled'));
                    break;

                default:
                    throw new \Exception(trans('assets.errors.cross_org_invalid_action'));
            }
        } catch (\Exception $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        // Never redirect back to the HTMX widget URL — it would show the raw
        // partial outside the page shell. Guard against it as a safety net.
        $returnTo = $_POST['return_to'] ?? '/assets/trading';
        if (str_contains($returnTo, 'trade-incoming-widget')) {
            $returnTo = '/assets/merchant';
        }
        $this->redirect($returnTo);
    }

    /**
     * HTMX widget: incoming trade orders for the merchant view.
     * GET /assets/trade-incoming-widget
     */
    public function tradeIncomingWidget(): void
    {
        $this->requireAuth();
        if (!user_can(SystemRole::MERCHANT)) {
            return;
        }

        // Use markNotified=false — the widget shows ALL active incoming orders,
        // not just unnotified ones. The notified_at flag is used only for the
        // dashboard count widget (like the collab requests notification flow).
        $tradeService = new \App\Service\TradeCollabService();
        $result = $tradeService->listIncomingOrders(false);
        $orders = $result['orders'] ?? [];

        $this->renderPartial('assets/_trade_incoming_orders', [
            'orders' => $orders,
        ]);
    }
}
