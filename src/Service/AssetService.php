<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Enum\AssetAction;
use App\Enum\AssetType;
use App\Enum\RequestStatus;
use App\Model\Asset;
use App\Model\AssetLog;

class AssetService
{
    private \PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    /**
     * Determines the quality tier based on a raw integer score (0-1000)
     */
    public function getQualityTier(int $quality): string
    {
        if ($quality < 500) {
            return 'Tier 1';
        } elseif ($quality < 700) {
            return 'Tier 2';
        } elseif ($quality < 900) {
            return 'Tier 3';
        } else {
            return 'Tier 4';
        }
    }

    public function getAssets(int $ownerId, ?string $roleContext = null, bool $includeEmpty = false): array
    {
        $sql = "SELECT a.*, u.username as owner_username 
                FROM assets a
                JOIN users u ON a.owner_id = u.id
                WHERE a.owner_id = :ownerId ";
                
        if ($roleContext === null) {
            $sql .= "AND a.role_context IS NULL ";
        } else {
            $sql .= "AND a.role_context = :roleContext ";
        }

        if (!$includeEmpty) {
            $sql .= "AND a.status != 'EMPTY' ";
        }
        
        $sql .= "ORDER BY a.updated_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ownerId', $ownerId, \PDO::PARAM_INT);
        if ($roleContext !== null) {
            $stmt->bindValue(':roleContext', $roleContext);
        }
        $stmt->execute();

        return array_map(fn($row) => new Asset($row), $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }
    
    public function getSharedAssets(bool $includeEmpty = false): array
    {
        $sql = "SELECT a.*, u.username as owner_username 
                FROM assets a
                JOIN users u ON a.owner_id = u.id
                WHERE a.is_shared = TRUE ";
                
        if (!$includeEmpty) {
            $sql .= "AND a.status != 'EMPTY' ";
        }
        
        $sql .= "ORDER BY a.updated_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();

        return array_map(fn($row) => new Asset($row), $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function getAssetById(int $assetId): ?Asset
    {
        $stmt = $this->db->prepare("SELECT a.*, u.username as owner_username FROM assets a JOIN users u ON a.owner_id = u.id WHERE a.id = :id");
        $stmt->bindValue(':id', $assetId, \PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        return $row ? new Asset($row) : null;
    }

    public function updateAssetShareStatus(int $assetId, int $ownerId, ?string $roleContext, bool $isShared, ?int $operationId = null): bool
    {
        $asset = $this->getAssetById($assetId);
        if (!$asset || $asset->owner_id !== $ownerId || $asset->role_context !== $roleContext) {
            return false;
        }

        $sql = "UPDATE assets SET is_shared = :isShared WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $result = $stmt->execute([
            ':isShared' => $isShared ? 'true' : 'false',
            ':id' => $assetId
        ]);

        if ($result) {
            $action = $isShared ? AssetAction::SHARE : AssetAction::UNSHARE;
            $this->logAction($assetId, $ownerId, $roleContext, null, null, $action, $asset->quantity, null, $operationId);
        }

        return $result;
    }

    public function transferAsset(
        int $assetId,
        int $initiatorId,
        ?string $initiatorRole,
        int $targetId,
        ?string $targetRole,
        float $quantity,
        ?int $salePrice = null,
        ?string $notes = null,
        ?int $operationId = null
    ): void {
        $asset = $this->getAssetById($assetId);
        if (!$asset || $asset->owner_id !== $initiatorId || $asset->role_context !== $initiatorRole) {
            throw new \Exception("Unauthorized or asset not found.");
        }
        
        if ($quantity > $asset->quantity || $quantity <= 0) {
            throw new \Exception("Invalid quantity.");
        }

        $this->db->beginTransaction();
        try {
            // Deduct from current (it goes into transit)
            $sql = "UPDATE assets SET quantity = quantity - :qty WHERE id = :id";
            $this->db->prepare($sql)->execute([':qty' => $quantity, ':id' => $assetId]);
            
            // Mark as empty if source stack is depleted
            $this->db->prepare("UPDATE assets SET quantity = 0, status = 'EMPTY' WHERE quantity <= 0 AND id = :id")->execute([':id' => $assetId]);
            
            $this->logAction($assetId, $initiatorId, $initiatorRole, $targetId, $targetRole, \App\Enum\AssetAction::TRANSFER_OFFER, $quantity, "Transfer pending acceptance: " . $notes, $operationId, 'TRANSFER_OFFER', 'PENDING', true);
            
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Receiver accepts a TRANSFER_OFFER (PENDING → CLAIMED). No asset movement yet.
     */
    public function acceptTransferOffer(int $requestId, int $userId): void
    {
        $stmt = $this->db->prepare("SELECT * FROM asset_requests WHERE id = :id");
        $stmt->execute([':id' => $requestId]);
        $request = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$request || $request['request_type'] !== 'TRANSFER_OFFER') {
            throw new \Exception("Transfer offer not found.");
        }
        if ((int)$request['target_id'] !== $userId) {
            throw new \Exception("Unauthorized.");
        }
        if ($request['status'] !== 'PENDING') {
            throw new \Exception("Offer is not in pending state.");
        }

        $operationId = isset($request['operation_id']) ? ((int)$request['operation_id'] ?: null) : null;
        $this->db->prepare("UPDATE asset_requests SET status = 'CLAIMED' WHERE id = :id")->execute([':id' => $requestId]);
        $this->logAction((int)$request['asset_id'], $userId, $request['target_role_context'], (int)$request['requester_id'], $request['requester_role_context'], \App\Enum\AssetAction::APPROVE, (float)$request['quantity'], 'Transfer offer accepted, awaiting physical confirmation', $operationId, 'TRANSFER_OFFER', 'CLAIMED', true);
    }

    /**
     * Receiver confirms physical receipt of a TRANSFER_OFFER (CLAIMED → APPROVED). Asset added to receiver.
     */
    public function confirmTransferReceipt(int $requestId, int $userId, ?string $locationType = null, ?int $locationId = null): void
    {
        $stmt = $this->db->prepare("SELECT * FROM asset_requests WHERE id = :id");
        $stmt->execute([':id' => $requestId]);
        $request = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$request || $request['request_type'] !== 'TRANSFER_OFFER') {
            throw new \Exception("Transfer offer not found.");
        }
        if ((int)$request['target_id'] !== $userId) {
            throw new \Exception("Unauthorized.");
        }
        if ($request['status'] !== 'CLAIMED') {
            throw new \Exception("Offer must be accepted before confirming receipt.");
        }

        $asset = $this->getAssetById((int)$request['asset_id']);
        $operationId = isset($request['operation_id']) ? ((int)$request['operation_id'] ?: null) : null;

        $this->db->beginTransaction();
        try {
            $this->addAsset(
                $userId,
                $request['target_role_context'],
                $asset->reference_id,
                $asset->asset_type,
                (float)$request['quantity'],
                $asset->quality,
                'Transfer Receipt Confirmed',
                $locationType,
                $locationId,
                $operationId
            );

            $this->db->prepare("UPDATE asset_requests SET status = 'APPROVED' WHERE id = :id")->execute([':id' => $requestId]);
            $this->logAction((int)$request['asset_id'], $userId, $request['target_role_context'], (int)$request['requester_id'], $request['requester_role_context'], \App\Enum\AssetAction::TRANSFER, (float)$request['quantity'], 'Transfer Completed', $operationId, 'TRANSFER_OFFER', 'APPROVED', true);

            if ($operationId) {
                $this->db->prepare("UPDATE operations SET status = 'COMPLETED' WHERE id = :id AND status = 'PENDING'")->execute([':id' => $operationId]);
            }

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Receiver denies a TRANSFER_OFFER (PENDING → DENIED). Quantity refunded to sender.
     */
    public function denyTransferOffer(int $requestId, int $userId): void
    {
        $stmt = $this->db->prepare("SELECT * FROM asset_requests WHERE id = :id");
        $stmt->execute([':id' => $requestId]);
        $request = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$request || $request['request_type'] !== 'TRANSFER_OFFER') {
            throw new \Exception("Transfer offer not found.");
        }
        if ((int)$request['target_id'] !== $userId) {
            throw new \Exception("Unauthorized.");
        }
        if ($request['status'] !== 'PENDING') {
            throw new \Exception("Offer is not in pending state.");
        }

        $operationId = isset($request['operation_id']) ? ((int)$request['operation_id'] ?: null) : null;

        $this->db->beginTransaction();
        try {
            // Refund quantity to sender
            $this->db->prepare("UPDATE assets SET quantity = quantity + :qty, status = 'STOCKED' WHERE id = :id")
                ->execute([':qty' => $request['quantity'], ':id' => $request['asset_id']]);

            $this->db->prepare("UPDATE asset_requests SET status = 'DENIED' WHERE id = :id")->execute([':id' => $requestId]);
            $this->logAction((int)$request['asset_id'], $userId, $request['target_role_context'], (int)$request['requester_id'], $request['requester_role_context'], \App\Enum\AssetAction::DENY, (float)$request['quantity'], 'Transfer offer denied, quantity refunded to sender', $operationId, 'TRANSFER_OFFER', 'DENIED', true);

            if ($operationId) {
                $this->db->prepare("UPDATE operations SET status = 'CANCELLED' WHERE id = :id AND status = 'PENDING'")->execute([':id' => $operationId]);
            }

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function requestAsset(
        int $assetId, 
        int $requesterId, 
        ?string $requesterRole, 
        float $quantity, 
        ?string $notes,
        ?int $operationId = null
    ): void {
        $asset = $this->getAssetById($assetId);
        if (!$asset || !$asset->is_shared) {
            throw new \Exception("Asset not available for request.");
        }
        if ($quantity > $asset->quantity || $quantity <= 0) {
            throw new \Exception("Invalid request quantity.");
        }

        $this->logAction($assetId, $requesterId, $requesterRole, $asset->owner_id, $asset->role_context, AssetAction::REQUEST, $quantity, $notes, $operationId, 'SHARED_REQUEST', 'PENDING', false);
    }
    
        /**
     * @return \App\Model\AssetRequest[]
     */
    public function getIncomingRequests(int $userId, ?string $roleContext = null): array
    {
        // Sources from asset_logs (no more asset_requests):
        // 1. SHARED_REQUEST where the asset owner = me
        // 2. TRANSFER_OFFER where target = me (PENDING or CLAIMED)
        // 3. DONATION CLAIMED where claimer (target in latest log) = me
        $sql = "WITH first_log AS (
                    SELECT DISTINCT ON (operation_id)
                        operation_id, asset_id, request_type, is_offer,
                        initiator_id, initiator_role_context,
                        target_id, target_role_context,
                        quantity, notes, created_at
                    FROM asset_logs
                    WHERE request_type IS NOT NULL
                    ORDER BY operation_id, id ASC
                ),
                latest_status AS (
                    SELECT DISTINCT ON (operation_id)
                        operation_id, status, target_id, target_role_context
                    FROM asset_logs
                    WHERE request_type IS NOT NULL
                    ORDER BY operation_id, id DESC
                )
                SELECT
                    fl.operation_id,
                    fl.operation_id AS id,
                    fl.asset_id,
                    fl.request_type,
                    fl.is_offer,
                    fl.initiator_id   AS requester_id,
                    fl.initiator_role_context AS requester_role_context,
                    fl.quantity,
                    fl.notes,
                    fl.created_at,
                    ls.status,
                    ls.target_id,
                    ls.target_role_context,
                    ui.username       AS requester_username,
                    ut.username       AS target_username
                FROM first_log fl
                JOIN latest_status ls ON ls.operation_id = fl.operation_id
                JOIN assets a ON a.id = fl.asset_id
                JOIN users ui ON ui.id = fl.initiator_id
                LEFT JOIN users ut ON ut.id = ls.target_id
                WHERE ls.status NOT IN ('APPROVED','DENIED','CANCELLED')
                  AND (
                    (fl.request_type = 'SHARED_REQUEST'
                        AND a.owner_id = :userId
                        AND (a.role_context = :roleContext OR (a.role_context IS NULL AND :roleContext IS NULL)))
                    OR (fl.request_type = 'TRANSFER_OFFER' AND fl.target_id = :userId)
                    OR (fl.request_type = 'DONATION' AND ls.status = 'CLAIMED' AND ls.target_id = :userId)
                  )
                ORDER BY fl.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':userId', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':roleContext', $roleContext);
        $stmt->execute();
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(function ($row) {
            $req = new \App\Model\AssetRequest($row);
            $req->asset = $this->getAssetById($req->asset_id);
            return $req;
        }, $rows);
    }

    /**
     * Pending donations visible to systemrole users (PENDING state, not yet claimed).
     * @return \App\Model\AssetRequest[]
     */
    public function getPendingDonations(): array
    {
        $sql = "WITH latest_status AS (
                    SELECT DISTINCT ON (operation_id) *
                    FROM asset_logs
                    WHERE request_type = 'DONATION'
                    ORDER BY operation_id, id DESC
                )
                SELECT ls.*, ls.operation_id AS id, ls.initiator_id AS requester_id,
                       u.username AS requester_username
                FROM latest_status ls
                JOIN users u ON u.id = ls.initiator_id
                WHERE ls.status = 'PENDING'
                ORDER BY ls.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(function ($row) {
            $req = new \App\Model\AssetRequest($row);
            $req->asset = $this->getAssetById((int)$row['asset_id']);
            return $req;
        }, $rows);
    }

    /**
     * @return \App\Model\AssetRequest[]
     */
    public function getOutgoingRequests(int $requesterId, ?string $roleContext = null): array
    {
        $roleFilter = $roleContext === null
            ? "(fl.initiator_role_context IS NULL OR fl.request_type = 'TRANSFER_OFFER')"
            : "(fl.initiator_role_context = :roleContext OR fl.request_type = 'TRANSFER_OFFER')";

        $sql = "WITH first_log AS (
                    SELECT DISTINCT ON (operation_id)
                        operation_id, asset_id, request_type, is_offer,
                        initiator_id, initiator_role_context,
                        target_id, target_role_context,
                        quantity, notes, created_at
                    FROM asset_logs
                    WHERE request_type IS NOT NULL
                    ORDER BY operation_id, id ASC
                ),
                latest_status AS (
                    SELECT DISTINCT ON (operation_id)
                        operation_id, status, target_id, target_role_context
                    FROM asset_logs
                    WHERE request_type IS NOT NULL
                    ORDER BY operation_id, id DESC
                )
                SELECT
                    fl.operation_id,
                    fl.operation_id AS id,
                    fl.asset_id,
                    fl.request_type,
                    fl.is_offer,
                    fl.initiator_id   AS requester_id,
                    fl.initiator_role_context AS requester_role_context,
                    fl.quantity,
                    fl.notes,
                    fl.created_at,
                    ls.status,
                    ls.target_id,
                    ls.target_role_context,
                    ui.username AS requester_username
                FROM first_log fl
                JOIN latest_status ls ON ls.operation_id = fl.operation_id
                JOIN users ui ON ui.id = fl.initiator_id
                WHERE fl.initiator_id = :reqId
                  AND ls.status NOT IN ('APPROVED','DENIED','CANCELLED')
                  AND $roleFilter
                ORDER BY fl.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':reqId', $requesterId, \PDO::PARAM_INT);
        if ($roleContext !== null) {
            $stmt->bindValue(':roleContext', $roleContext);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(function ($row) {
            $req = new \App\Model\AssetRequest($row);
            $req->asset = $this->getAssetById((int)$row['asset_id']);
            return $req;
        }, $rows);
    }

    public function resolveRequest(int $requestId, int $userId, ?string $roleContext, \App\Enum\RequestStatus $status, ?string $notes = null, ?int $operationId = null, ?string $targetLocationType = null, ?int $targetLocationId = null): void
    {
        $sql = "SELECT ar.*, a.owner_id, a.role_context as owner_role 
                FROM asset_requests ar 
                JOIN assets a ON ar.asset_id = a.id 
                WHERE ar.id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $requestId]);
        $request = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$request) {
            throw new \Exception("Request not found.");
        }

        $isOffer = (bool)$request['is_offer'];

        // If it's an offer, the receiver (target) resolves it. If it's a request, the sender (owner) resolves it.
        if ($isOffer) {
            if ($request['target_id'] !== $userId || $request['target_role_context'] !== $roleContext) {
                throw new \Exception("Unauthorized to resolve this offer.");
            }
        } else {
            if ($request['owner_id'] !== $userId || $request['owner_role'] !== $roleContext) {
                throw new \Exception("Unauthorized to resolve this request.");
            }
        }
        
        if ($request['status'] !== 'PENDING') {
            throw new \Exception("Request is already resolved.");
        }

        $this->db->beginTransaction();

        try {
            $upd = "UPDATE asset_requests SET status = :status, notes = COALESCE(notes || '\n Resolution: ' || :notes, :notes) WHERE id = :id";
            $this->db->prepare($upd)->execute([
                ':status' => $status->value, 
                ':notes' => $notes, 
                ':id' => $requestId
            ]);

            $actionEnum = $status === \App\Enum\RequestStatus::APPROVED ? \App\Enum\AssetAction::APPROVE : \App\Enum\AssetAction::DENY;
            $this->logAction($request['asset_id'], $userId, $roleContext, $request['requester_id'], $request['requester_role_context'], $actionEnum, (float)$request['quantity'], $notes, $operationId);

            if ($status === \App\Enum\RequestStatus::APPROVED) {
                $asset = $this->getAssetById($request['asset_id']);
                
                if ($isOffer) {
                    // For an offer, the asset quantity is already deducted. We just add the asset to the target.
                    $this->addAsset(
                        $request['target_id'], 
                        $request['target_role_context'], 
                        $asset->reference_id, 
                        $asset->asset_type, 
                        (float)$request['quantity'], 
                        $asset->quality, 
                        "Offer Accepted", 
                        $targetLocationType, 
                        $targetLocationId,
                        $operationId
                    );
                    $this->logAction($request['asset_id'], $request['requester_id'], $request['requester_role_context'], $request['target_id'], $request['target_role_context'], \App\Enum\AssetAction::TRANSFER, (float)$request['quantity'], "Transfer Completed", $operationId);
                } else {
                    // For a normal request, we must deduct from owner and add to requester
                    if (!$asset || $asset->quantity < $request['quantity']) {
                        throw new \Exception("Insufficient quantity in warehouse to approve request.");
                    }
                    
                    // Deduct from current
                    $sql = "UPDATE assets SET quantity = quantity - :qty WHERE id = :id";
                    $this->db->prepare($sql)->execute([':qty' => $request['quantity'], ':id' => $request['asset_id']]);
                    $this->db->prepare("UPDATE assets SET quantity = 0, status = 'EMPTY' WHERE quantity <= 0 AND id = :id")->execute([':id' => $request['asset_id']]);

                    $this->addAsset(
                        $request['requester_id'], 
                        $request['requester_role_context'], 
                        $asset->reference_id, 
                        $asset->asset_type, 
                        (float)$request['quantity'], 
                        $asset->quality, 
                        "Request Approved", 
                        null, 
                        null, // requester can edit location later, or we could pass location from requester
                        $operationId
                    );
                    $this->logAction($request['asset_id'], $request['owner_id'], $request['owner_role'], $request['requester_id'], $request['requester_role_context'], \App\Enum\AssetAction::TRANSFER, (float)$request['quantity'], "Transfer Completed", $operationId);
                }
            } else if ($status === \App\Enum\RequestStatus::DENIED && $isOffer) {
                // Refund the offer quantity back to the sender
                $sql = "UPDATE assets SET quantity = quantity + :qty, status = 'STOCKED' WHERE id = :id";
                $this->db->prepare($sql)->execute([':qty' => $request['quantity'], ':id' => $request['asset_id']]);
            }

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function updateAsset(int $assetId, float $quantity, ?string $locationType, ?int $locationId, int $initiatorId, ?string $initiatorRole): void
    {
        $asset = $this->getAssetById($assetId);
        if (!$asset) {
            throw new \Exception("Asset not found.");
        }

        $this->db->beginTransaction();
        try {
            $status = $quantity <= 0 ? 'EMPTY' : 'STOCKED';
            if ($quantity < 0) $quantity = 0;

            $sql = "UPDATE assets SET quantity = :qty, status = :status, location_type = :locType, location_id = :locId WHERE id = :id";
            $this->db->prepare($sql)->execute([
                ':qty' => $quantity,
                ':status' => $status,
                ':locType' => $locationType,
                ':locId' => $locationId,
                ':id' => $assetId
            ]);

            $this->logAction($assetId, $initiatorId, $initiatorRole, $initiatorId, $initiatorRole, AssetAction::EDIT, $quantity, 'Quantity/Location manually updated', null);

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function deleteAsset(int $assetId, int $initiatorId, ?string $initiatorRole): void
    {
        $asset = $this->getAssetById($assetId);
        if (!$asset) {
            throw new \Exception("Asset not found.");
        }

        $this->db->beginTransaction();
        try {
            // Soft delete or status 'EMPTY' + quantity 0, but here let's just delete the record or mark it EMPTY as per the system logic.
            // "può eliminare qualsiasi oggetto... o azzerare/modificare la quantità". 
            // In many ERPs, it's better to zero it out, but ASSET.txt says "possono eliminare... o azzerare". Let's delete the record for "delete".
            
            $this->logAction($assetId, $initiatorId, $initiatorRole, $initiatorId, $initiatorRole, AssetAction::DESTROY, $asset->quantity, "Asset manually deleted", null);
            
            $sql = "DELETE FROM assets WHERE id = :id";
            $this->db->prepare($sql)->execute([':id' => $assetId]);

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function addAsset(
        int $ownerId, 
        ?string $roleContext, 
        int $referenceId, 
        AssetType $type, 
        float $quantity, 
        int $quality = 1000,
        ?string $notes = null,
        ?string $locationType = null,
        ?int $locationId = null,
        ?int $operationId = null
    ): Asset {
        $ownTxn = !$this->db->inTransaction();
        if ($ownTxn) $this->db->beginTransaction();
        try {
            // Check if a stack for this exact object already exists in the same location
            $checkSql = "SELECT id FROM assets 
                         WHERE asset_type = :type AND reference_id = :refId 
                           AND owner_id = :ownerId AND (role_context = :roleContext OR (role_context IS NULL AND :roleContext IS NULL))
                           AND quality = :quality
                           AND (location_type = :locationType OR (location_type IS NULL AND :locationType IS NULL))
                           AND (location_id = :locationId OR (location_id IS NULL AND :locationId IS NULL))
                           AND is_shared = false
                         LIMIT 1 FOR UPDATE";
            
            $stmt = $this->db->prepare($checkSql);
            $stmt->execute([
                ':type' => $type->value,
                ':refId' => $referenceId,
                ':ownerId' => $ownerId,
                ':roleContext' => $roleContext,
                ':quality' => $quality,
                ':locationType' => $locationType,
                ':locationId' => $locationId
            ]);
            
            $existing = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if ($existing) {
                // Change status back to STOCKED if it was empty (though the check above excludes empty)
                $updSql = "UPDATE assets SET quantity = quantity + :quantity, status = 'STOCKED' WHERE id = :id RETURNING *";
                $updStmt = $this->db->prepare($updSql);
                $updStmt->execute([
                    ':quantity' => $quantity,
                    ':id' => $existing['id']
                ]);
                $row = $updStmt->fetch(\PDO::FETCH_ASSOC);
            } else {
                $sql = "INSERT INTO assets (asset_type, reference_id, quantity, quality, owner_id, role_context, notes, location_type, location_id, status)
                        VALUES (:type, :refId, :quantity, :quality, :ownerId, :roleContext, :notes, :locationType, :locationId, 'STOCKED') 
                        RETURNING *";
                        
                $insStmt = $this->db->prepare($sql);
                $insStmt->execute([
                    ':type' => $type->value,
                    ':refId' => $referenceId,
                    ':quantity' => $quantity,
                    ':quality' => $quality,
                    ':ownerId' => $ownerId,
                    ':roleContext' => $roleContext,
                    ':notes' => $notes,
                    ':locationType' => $locationType,
                    ':locationId' => $locationId
                ]);
                $row = $insStmt->fetch(\PDO::FETCH_ASSOC);
            }
            
            $asset = new Asset($row);
            
            $this->logAction($asset->id, $ownerId, $roleContext, null, null, AssetAction::ADD, $quantity, $notes, $operationId);

            if ($ownTxn) $this->db->commit();
            return $asset;
        } catch (\Exception $e) {
            if ($ownTxn) $this->db->rollBack();
            throw $e;
        }
    }

    public function logAction(
        ?int $assetId,
        ?int $initiatorId,
        ?string $initiatorRole,
        ?int $targetId,
        ?string $targetRole,
        AssetAction $action,
        float $quantity,
        ?string $notes,
        ?int $operationId = null,
        ?string $requestType = null,
        string $workflowStatus = 'COMPLETED',
        bool $isOffer = false
    ): void {
        $sql = "INSERT INTO asset_logs 
                (asset_id, initiator_id, initiator_role_context, target_id, target_role_context,
                 action, quantity, notes, operation_id, request_type, status, is_offer)
                VALUES (:ast, :ini, :ini_r, :tgt, :tgt_r, :act, :qty, :nts, :op, :req_type, :status, :is_offer)";
                
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':ast'      => $assetId,
            ':ini'      => $initiatorId,
            ':ini_r'    => $initiatorRole,
            ':tgt'      => $targetId,
            ':tgt_r'    => $targetRole,
            ':act'      => $action->value,
            ':qty'      => $quantity,
            ':nts'      => $notes,
            ':op'       => $operationId,
            ':req_type' => $requestType,
            ':status'   => $workflowStatus,
            ':is_offer' => $isOffer ? 'true' : 'false',
        ]);
    }

    /**
     * @return array<AssetLog>
     */
    public function getAssetLogs(int $assetId): array
    {
        $sql = "SELECT l.*, ui.username AS initiator_username, ut.username AS target_username
                FROM asset_logs l
                LEFT JOIN users ui ON l.initiator_id = ui.id
                LEFT JOIN users ut ON l.target_id = ut.id
                WHERE l.asset_id = :id
                ORDER BY l.created_at DESC, l.id DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $assetId]);
        
        return array_map(fn($row) => new AssetLog($row), $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * @return array<AssetLog>
     */
    public function getOperationLogs(int $operationId): array
    {
        $sql = "SELECT l.*, ui.username AS initiator_username, ut.username AS target_username
                FROM asset_logs l
                LEFT JOIN users ui ON l.initiator_id = ui.id
                LEFT JOIN users ut ON l.target_id = ut.id
                WHERE l.operation_id = :op
                ORDER BY l.created_at ASC, l.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':op' => $operationId]);
        
        return array_map(fn($row) => new AssetLog($row), $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    // -------------------------------------------------------------------------
    // DONATION FLOW (3-phase)
    // Phase 1: donateAsset()          - Personal donor creates donation (deducts immediately)
    // Phase 2: claimDonation()        - Systemrole claims it (sets target, CLAIMED)
    // Phase 3: confirmDonationTransfer() - Claimer confirms physical receipt (adds to hangar)
    // -------------------------------------------------------------------------

    public function donateAsset(
        int $assetId,
        int $donorId,
        float $quantity,
        ?string $notes = null,
        ?int $operationId = null
    ): void {
        $asset = $this->getAssetById($assetId);
        if (!$asset || $asset->owner_id !== $donorId || $asset->role_context !== null) {
            throw new \Exception('Only Personal assets can be donated.');
        }
        if ($quantity <= 0 || $quantity > $asset->quantity) {
            throw new \Exception('Invalid donation quantity.');
        }

        $this->db->beginTransaction();
        try {
            // Deduct immediately so the item is "in transit"
            $this->db->prepare('UPDATE assets SET quantity = quantity - :qty WHERE id = :id')
                ->execute([':qty' => $quantity, ':id' => $assetId]);
            $this->db->prepare("UPDATE assets SET quantity = 0, status = 'EMPTY' WHERE quantity <= 0 AND id = :id")
                ->execute([':id' => $assetId]);

            $this->logAction($assetId, $donorId, null, null, null, AssetAction::DONATE, $quantity, $notes, $operationId, 'DONATION', 'PENDING', false);
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function claimDonation(int $requestId, int $claimerId, ?string $claimerRole): void
    {
        $stmt = $this->db->prepare("SELECT ar.*, a.asset_type, a.reference_id, a.quality
                                    FROM asset_requests ar JOIN assets a ON ar.asset_id = a.id
                                    WHERE ar.id = :id AND ar.request_type = 'DONATION' AND ar.status = 'PENDING'");
        $stmt->execute([':id' => $requestId]);
        $request = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$request) {
            throw new \Exception('Donation not found or no longer available.');
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare("UPDATE asset_requests SET status = 'CLAIMED', target_id = :tgt, target_role_context = :role WHERE id = :id")
                ->execute([':tgt' => $claimerId, ':role' => $claimerRole, ':id' => $requestId]);

            $operationId = isset($request['operation_id']) ? ((int)$request['operation_id'] ?: null) : null;
            $this->logAction($request['asset_id'], $claimerId, $claimerRole, $request['requester_id'], null, AssetAction::CLAIM, (float)$request['quantity'], null, $operationId, 'DONATION', 'CLAIMED', false);
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function confirmDonationTransfer(int $requestId, int $claimerId, ?string $locationType = null, ?int $locationId = null): void
    {
        $stmt = $this->db->prepare("SELECT ar.*, a.asset_type, a.reference_id, a.quality
                                    FROM asset_requests ar JOIN assets a ON ar.asset_id = a.id
                                    WHERE ar.id = :id AND ar.request_type = 'DONATION' AND ar.status = 'CLAIMED'");
        $stmt->execute([':id' => $requestId]);
        $request = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$request || (int)$request['target_id'] !== $claimerId) {
            throw new \Exception('Donation not found or not claimed by you.');
        }

        $claimerRole = $request['target_role_context'];
        $operationId = isset($request['operation_id']) ? ((int)$request['operation_id'] ?: null) : null;

        $this->db->beginTransaction();
        try {
            $assetType = AssetType::tryFrom($request['asset_type']);
            $this->addAsset(
                $claimerId,
                $claimerRole,
                (int)$request['reference_id'],
                $assetType,
                (float)$request['quantity'],
                (int)$request['quality'],
                'Donation received',
                $locationType,
                $locationId,
                $operationId
            );

            $this->db->prepare("UPDATE asset_requests SET status = 'APPROVED' WHERE id = :id")
                ->execute([':id' => $requestId]);

            // Mark the associated operation as completed
            if ($operationId) {
                $this->db->prepare("UPDATE operations SET status = 'COMPLETED' WHERE id = :id AND status = 'PENDING'")
                    ->execute([':id' => $operationId]);
            }

            $this->logAction($request['asset_id'], $request['requester_id'], null, $claimerId, $claimerRole, AssetAction::TRANSFER, (float)$request['quantity'], 'Donation transfer confirmed', $operationId, 'DONATION', 'APPROVED', false);
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // -------------------------------------------------------------------------
    // SHARED ASSET REQUEST FLOW (3-phase)
    // Phase 1: requestAsset()              - Anyone requests a shared asset (PENDING)
    // Phase 2: confirmSharedAvailability() - Owner confirms item is still available (AVAILABLE)
    // Phase 3: confirmSharedReceipt()      - Requester confirms physical receipt (APPROVED, transfer)
    // -------------------------------------------------------------------------

    public function confirmSharedAvailability(int $requestId, int $ownerId, ?string $ownerRole): void
    {
        $stmt = $this->db->prepare("SELECT ar.*, a.owner_id, a.role_context as owner_role
                                    FROM asset_requests ar JOIN assets a ON ar.asset_id = a.id
                                    WHERE ar.id = :id AND ar.request_type = 'SHARED_REQUEST' AND ar.status = 'PENDING'");
        $stmt->execute([':id' => $requestId]);
        $request = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$request || $request['owner_id'] !== $ownerId || $request['owner_role'] !== $ownerRole) {
            throw new \Exception('Request not found or you are not the asset owner.');
        }
        if ($request['quantity'] > $this->getAssetById($request['asset_id'])->quantity) {
            throw new \Exception('Insufficient quantity available.');
        }

        $this->db->prepare("UPDATE asset_requests SET status = 'AVAILABLE' WHERE id = :id")
            ->execute([':id' => $requestId]);

        $this->logAction($request['asset_id'], $ownerId, $ownerRole, $request['requester_id'], $request['requester_role_context'], AssetAction::APPROVE, (float)$request['quantity'], 'Availability confirmed, awaiting requester receipt', null, 'SHARED_REQUEST', 'AVAILABLE', false);
    }

    public function confirmSharedReceipt(int $requestId, int $requesterId, ?string $requesterRole, ?string $locationType = null, ?int $locationId = null, ?int $operationId = null): void
    {
        $stmt = $this->db->prepare("SELECT ar.*, a.owner_id, a.role_context as owner_role, a.asset_type, a.reference_id, a.quality
                                    FROM asset_requests ar JOIN assets a ON ar.asset_id = a.id
                                    WHERE ar.id = :id AND ar.request_type = 'SHARED_REQUEST' AND ar.status = 'AVAILABLE'");
        $stmt->execute([':id' => $requestId]);
        $request = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$request || $request['requester_id'] !== $requesterId || $request['requester_role_context'] !== $requesterRole) {
            throw new \Exception('Request not found or you are not the requester.');
        }

        $asset = $this->getAssetById($request['asset_id']);
        if (!$asset || $asset->quantity < $request['quantity']) {
            throw new \Exception('Asset quantity no longer sufficient.');
        }

        $this->db->beginTransaction();
        try {
            // Deduct from owner
            $this->db->prepare('UPDATE assets SET quantity = quantity - :qty WHERE id = :id')
                ->execute([':qty' => $request['quantity'], ':id' => $request['asset_id']]);
            $this->db->prepare("UPDATE assets SET quantity = 0, status = 'EMPTY' WHERE quantity <= 0 AND id = :id")
                ->execute([':id' => $request['asset_id']]);

            $assetType = AssetType::tryFrom($request['asset_type']);
            $this->addAsset(
                $requesterId,
                $requesterRole,
                (int)$request['reference_id'],
                $assetType,
                (float)$request['quantity'],
                (int)$request['quality'],
                'Shared asset received',
                $locationType,
                $locationId,
                $operationId
            );

            $this->db->prepare("UPDATE asset_requests SET status = 'APPROVED' WHERE id = :id")
                ->execute([':id' => $requestId]);

            $this->logAction($request['asset_id'], $request['owner_id'], $request['owner_role'], $requesterId, $requesterRole, AssetAction::TRANSFER, (float)$request['quantity'], 'Shared asset receipt confirmed', $operationId, 'SHARED_REQUEST', 'APPROVED', false);
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // -------------------------------------------------------------------------
    // BY-OPERATION WRAPPERS (operation_id-based, used by /operation/manage)
    // Work directly with asset_logs — no asset_requests dependency.
    // -------------------------------------------------------------------------

    /**
     * Get the latest workflow log for an operation (highest id with request_type IS NOT NULL).
     * @return array<string, mixed>|null
     */
    private function getLatestWorkflowLog(int $operationId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM asset_logs
             WHERE operation_id = :op AND request_type IS NOT NULL
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([':op' => $operationId]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Get the first (original) workflow log for an operation and request_type.
     * @return array<string, mixed>|null
     */
    private function getFirstWorkflowLog(int $operationId, string $requestType): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM asset_logs
             WHERE operation_id = :op AND request_type = :rt
             ORDER BY id ASC LIMIT 1"
        );
        $stmt->execute([':op' => $operationId, ':rt' => $requestType]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Accept a TRANSFER_OFFER (PENDING → CLAIMED) identified by operation_id.
     */
    public function acceptTransferOfferByOperation(int $operationId, int $userId): void
    {
        $log = $this->getLatestWorkflowLog($operationId);
        if (!$log || $log['request_type'] !== 'TRANSFER_OFFER' || $log['status'] !== 'PENDING') {
            throw new \RuntimeException('Transfer offer not found or not in PENDING state.');
        }
        if ((int)$log['target_id'] !== $userId) {
            throw new \RuntimeException('Unauthorized.');
        }
        $this->logAction(
            (int)$log['asset_id'], $userId, $log['target_role_context'],
            (int)$log['initiator_id'], $log['initiator_role_context'],
            AssetAction::APPROVE, (float)$log['quantity'],
            'Transfer offer accepted, awaiting physical confirmation',
            $operationId, 'TRANSFER_OFFER', 'CLAIMED', true
        );
    }

    /**
     * Deny/cancel the active workflow identified by operation_id.
     */
    public function denyWorkflowByOperation(int $operationId, int $userId): void
    {
        $latest = $this->getLatestWorkflowLog($operationId);
        if (!$latest) {
            throw new \RuntimeException('No active workflow found for this operation.');
        }
        $first = $this->getFirstWorkflowLog($operationId, $latest['request_type']);

        $this->db->beginTransaction();
        try {
            switch ($latest['request_type']) {
                case 'TRANSFER_OFFER':
                    $this->db->prepare("UPDATE assets SET quantity = quantity + :qty, status = 'STOCKED' WHERE id = :id")
                        ->execute([':qty' => $first['quantity'], ':id' => $first['asset_id']]);
                    $this->logAction(
                        (int)$first['asset_id'], $userId, null,
                        (int)$first['initiator_id'], $first['initiator_role_context'],
                        AssetAction::DENY, (float)$first['quantity'],
                        'Transfer denied — quantity refunded',
                        $operationId, 'TRANSFER_OFFER', 'DENIED', true
                    );
                    break;
                case 'DONATION':
                    $this->db->prepare("UPDATE assets SET quantity = quantity + :qty, status = 'STOCKED' WHERE id = :id")
                        ->execute([':qty' => $first['quantity'], ':id' => $first['asset_id']]);
                    $this->logAction(
                        (int)$first['asset_id'], (int)$first['initiator_id'], null,
                        null, null,
                        AssetAction::DENY, (float)$first['quantity'],
                        'Donation cancelled — quantity refunded',
                        $operationId, 'DONATION', 'CANCELLED', false
                    );
                    break;
                case 'SHARED_REQUEST':
                    $this->logAction(
                        (int)$first['asset_id'], $userId, null,
                        (int)$first['initiator_id'], $first['initiator_role_context'],
                        AssetAction::DENY, (float)$first['quantity'],
                        'Shared request denied',
                        $operationId, 'SHARED_REQUEST', 'DENIED', false
                    );
                    break;
                default:
                    throw new \RuntimeException('Unknown workflow type: ' . $latest['request_type']);
            }
            $this->db->prepare("UPDATE operations SET status = 'CANCELLED' WHERE id = :id AND status = 'PENDING'")
                ->execute([':id' => $operationId]);
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Confirm physical receipt/transfer for TRANSFER_OFFER or DONATION (CLAIMED → APPROVED).
     */
    public function confirmTransferReceiptByOperation(int $operationId, int $userId, ?string $locationType, ?int $locationId): void
    {
        $latest = $this->getLatestWorkflowLog($operationId);
        if (!$latest || $latest['status'] !== 'CLAIMED') {
            throw new \RuntimeException('Operation is not in CLAIMED state.');
        }
        $first = $this->getFirstWorkflowLog($operationId, $latest['request_type']);
        $asset = $this->getAssetById((int)$first['asset_id']);
        if (!$asset) {
            throw new \RuntimeException('Asset not found.');
        }

        $this->db->beginTransaction();
        try {
            if ($latest['request_type'] === 'TRANSFER_OFFER') {
                // Receiver (target of first log) confirms receipt
                $receiverId   = (int)$first['target_id'];
                $receiverRole = $first['target_role_context'];
                $this->addAsset(
                    $receiverId, $receiverRole,
                    $asset->reference_id, $asset->asset_type,
                    (float)$first['quantity'], $asset->quality,
                    'Transfer Receipt Confirmed', $locationType, $locationId, $operationId
                );
                $this->logAction(
                    (int)$first['asset_id'], $receiverId, $receiverRole,
                    (int)$first['initiator_id'], $first['initiator_role_context'],
                    AssetAction::TRANSFER, (float)$first['quantity'],
                    'Transfer Completed',
                    $operationId, 'TRANSFER_OFFER', 'APPROVED', true
                );
            } elseif ($latest['request_type'] === 'DONATION') {
                // Claimer (target of CLAIMED log) confirms receipt
                $claimerId   = (int)$latest['initiator_id'];
                $claimerRole = $latest['initiator_role_context'];
                $this->addAsset(
                    $claimerId, $claimerRole,
                    $asset->reference_id, $asset->asset_type,
                    (float)$first['quantity'], $asset->quality,
                    'Donation received', $locationType, $locationId, $operationId
                );
                $this->logAction(
                    (int)$first['asset_id'], (int)$first['initiator_id'], null,
                    $claimerId, $claimerRole,
                    AssetAction::TRANSFER, (float)$first['quantity'],
                    'Donation transfer confirmed',
                    $operationId, 'DONATION', 'APPROVED', false
                );
            } else {
                throw new \RuntimeException('Confirm transfer not applicable for: ' . $latest['request_type']);
            }
            $this->db->prepare("UPDATE operations SET status = 'COMPLETED' WHERE id = :id AND status = 'PENDING'")
                ->execute([':id' => $operationId]);
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Claim a pending DONATION identified by operation_id.
     */
    public function claimDonationByOperation(int $operationId, int $claimerId, ?string $claimerRole): void
    {
        $log = $this->getLatestWorkflowLog($operationId);
        if (!$log || $log['request_type'] !== 'DONATION' || $log['status'] !== 'PENDING') {
            throw new \RuntimeException('Donation not found or no longer available.');
        }
        $this->logAction(
            (int)$log['asset_id'], $claimerId, $claimerRole,
            (int)$log['initiator_id'], null,
            AssetAction::CLAIM, (float)$log['quantity'], null,
            $operationId, 'DONATION', 'CLAIMED', false
        );
    }

    /**
     * Confirm shared asset availability (PENDING → AVAILABLE) identified by operation_id.
     */
    public function confirmSharedAvailabilityByOperation(int $operationId, int $ownerId, ?string $ownerRole): void
    {
        $log = $this->getLatestWorkflowLog($operationId);
        if (!$log || $log['request_type'] !== 'SHARED_REQUEST' || $log['status'] !== 'PENDING') {
            throw new \RuntimeException('Shared request not found or not in PENDING state.');
        }
        $asset = $this->getAssetById((int)$log['asset_id']);
        if (!$asset || $asset->owner_id !== $ownerId || $asset->role_context !== $ownerRole) {
            throw new \RuntimeException('You are not the asset owner.');
        }
        if ($asset->quantity < (float)$log['quantity']) {
            throw new \RuntimeException('Insufficient quantity available.');
        }
        $this->logAction(
            (int)$log['asset_id'], $ownerId, $ownerRole,
            (int)$log['initiator_id'], $log['initiator_role_context'],
            AssetAction::APPROVE, (float)$log['quantity'],
            'Availability confirmed, awaiting requester receipt',
            $operationId, 'SHARED_REQUEST', 'AVAILABLE', false
        );
    }

    /**
     * Confirm shared asset receipt (AVAILABLE → APPROVED) identified by operation_id.
     */
    public function confirmSharedReceiptByOperation(int $operationId, int $requesterId, ?string $requesterRole, ?string $locationType, ?int $locationId): void
    {
        $latest = $this->getLatestWorkflowLog($operationId);
        if (!$latest || $latest['request_type'] !== 'SHARED_REQUEST' || $latest['status'] !== 'AVAILABLE') {
            throw new \RuntimeException('Shared request not in AVAILABLE state.');
        }
        $first = $this->getFirstWorkflowLog($operationId, 'SHARED_REQUEST');
        if ((int)$first['initiator_id'] !== $requesterId || $first['initiator_role_context'] !== $requesterRole) {
            throw new \RuntimeException('Unauthorized.');
        }
        $asset = $this->getAssetById((int)$first['asset_id']);
        if (!$asset || $asset->quantity < (float)$first['quantity']) {
            throw new \RuntimeException('Asset quantity no longer sufficient.');
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare('UPDATE assets SET quantity = quantity - :qty WHERE id = :id')
                ->execute([':qty' => $first['quantity'], ':id' => $first['asset_id']]);
            $this->db->prepare("UPDATE assets SET quantity = 0, status = 'EMPTY' WHERE quantity <= 0 AND id = :id")
                ->execute([':id' => $first['asset_id']]);

            $this->addAsset(
                $requesterId, $requesterRole,
                $asset->reference_id, $asset->asset_type,
                (float)$first['quantity'], $asset->quality,
                'Shared asset received', $locationType, $locationId, $operationId
            );
            // target of first log = owner
            $this->logAction(
                (int)$first['asset_id'],
                (int)$first['target_id'], $first['target_role_context'],
                $requesterId, $requesterRole,
                AssetAction::TRANSFER, (float)$first['quantity'],
                'Shared asset receipt confirmed',
                $operationId, 'SHARED_REQUEST', 'APPROVED', false
            );
            $this->db->prepare("UPDATE operations SET status = 'COMPLETED' WHERE id = :id AND status = 'PENDING'")
                ->execute([':id' => $operationId]);
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Cancel a donation offer — refunds quantity to the donor.
     */
    public function cancelDonation(int $requestId, int $donorId): void
    {
        $stmt = $this->db->prepare("SELECT * FROM asset_requests WHERE id = :id AND request_type = 'DONATION' AND requester_id = :uid AND status IN ('PENDING','CLAIMED')");
        $stmt->execute([':id' => $requestId, ':uid' => $donorId]);
        $request = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$request) {
            throw new \Exception('Donation not found or cannot be cancelled.');
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare("UPDATE asset_requests SET status = 'CANCELLED' WHERE id = :id")
                ->execute([':id' => $requestId]);
            // Refund
            $this->db->prepare("UPDATE assets SET quantity = quantity + :qty, status = 'STOCKED' WHERE id = :id")
                ->execute([':qty' => $request['quantity'], ':id' => $request['asset_id']]);
            $this->logAction($request['asset_id'], $donorId, null, null, null, AssetAction::DENY, (float)$request['quantity'], 'Donation cancelled — quantity refunded', null);
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Get all assets for a given role context (all owners).
     * Used by other systemrole users who can view the hangar.
     * @return Asset[]
     */
    public function getAllPersonalAssets(bool $includeEmpty = false): array
    {
        $sql = "SELECT a.*, u.username as owner_username
                FROM assets a
                JOIN users u ON a.owner_id = u.id
                WHERE a.role_context IS NULL ";
        if (!$includeEmpty) {
            $sql .= "AND a.status != 'EMPTY' ";
        }
        $sql .= "ORDER BY u.username ASC, a.updated_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return array_map(fn($row) => new Asset($row), $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function getAssetsForRoleContext(string $roleContext, bool $includeEmpty = false): array
    {
        $sql = "SELECT a.*, u.username as owner_username
                FROM assets a
                JOIN users u ON a.owner_id = u.id
                WHERE a.role_context = :roleContext ";

        if (!$includeEmpty) {
            $sql .= "AND a.status != 'EMPTY' ";
        }
        $sql .= "ORDER BY u.username ASC, a.updated_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':roleContext', $roleContext);
        $stmt->execute();
        return array_map(fn($row) => new Asset($row), $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }
}
