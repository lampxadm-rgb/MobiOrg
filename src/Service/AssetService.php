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
    ): ?Asset {
        $asset = $this->getAssetById($assetId);
        if (!$asset || $asset->owner_id !== $initiatorId || $asset->role_context !== $initiatorRole) {
            throw new \Exception("Unauthorized or asset not found.");
        }
        
        if ($quantity > $asset->quantity || $quantity <= 0) {
            throw new \Exception("Invalid quantity.");
        }

        $this->db->beginTransaction();
        try {
            // Deduct from current
            $sql = "UPDATE assets SET quantity = quantity - :qty WHERE id = :id";
            $this->db->prepare($sql)->execute([':qty' => $quantity, ':id' => $assetId]);
            
            // Mark as empty if source stack is depleted
            $this->db->prepare("UPDATE assets SET quantity = 0, status = 'EMPTY' WHERE quantity <= 0 AND id = :id")->execute([':id' => $assetId]);
            
            // Create or merge new asset for target
            $newAsset = $this->addAsset(
                $targetId, 
                $targetRole, 
                $asset->reference_id, 
                $asset->asset_type, 
                $quantity, 
                $asset->quality, 
                $notes, 
                $asset->location_type, 
                $asset->location_id,
                $operationId
            );
            
            if ($salePrice !== null) {
                $this->db->prepare("UPDATE assets SET sale_price = :price WHERE id = :newId")->execute([
                    ':price' => $salePrice,
                    ':newId' => $newAsset->id
                ]);
            }
            
            $action = $salePrice > 0 ? AssetAction::SELL : AssetAction::TRANSFER; 
            
            $this->logAction($assetId, $initiatorId, $initiatorRole, $targetId, $targetRole, $action, $quantity, $notes, $operationId);
            
            $this->db->commit();
            return $newAsset;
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

        $sql = "INSERT INTO asset_requests (asset_id, requester_id, requester_role_context, status, quantity, notes)
                VALUES (:ast, :req, :reqRole, 'PENDING', :qty, :notes)";
        $this->db->prepare($sql)->execute([
            ':ast' => $assetId,
            ':req' => $requesterId,
            ':reqRole' => $requesterRole,
            ':qty' => $quantity,
            ':notes' => $notes
        ]);

        $this->logAction($assetId, $requesterId, $requesterRole, $asset->owner_id, $asset->role_context, AssetAction::REQUEST, $quantity, $notes, $operationId);
    }
    
        /**
     * @return \App\Model\AssetRequest[]
     */
        /**
     * @return \App\Model\AssetRequest[]
     */
    public function getIncomingRequests(int $ownerId, ?string $roleContext = null): array
    {
        $sql = "SELECT ar.*, u.username as requester_username 
                FROM asset_requests ar
                JOIN assets a ON ar.asset_id = a.id
                JOIN users u ON ar.requester_id = u.id
                WHERE a.owner_id = :ownerId ";
                
        if ($roleContext === null) {
            $sql .= "AND a.role_context IS NULL ";
        } else {
            $sql .= "AND a.role_context = :roleContext ";
        }
        
        $sql .= "ORDER BY ar.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ownerId', $ownerId, \PDO::PARAM_INT);
        if ($roleContext !== null) {
            $stmt->bindValue(':roleContext', $roleContext);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        
        return array_map(function ($row) {
            $req = new \App\Model\AssetRequest($row);
            $req->asset = $this->getAssetById($req->asset_id);
            return $req;
        }, $rows);
    }

    /**
     * @return \App\Model\AssetRequest[]
     */
    public function getOutgoingRequests(int $requesterId, ?string $roleContext = null): array
    {
        $sql = "SELECT ar.*, u.username as requester_username 
                FROM asset_requests ar
                JOIN users u ON ar.requester_id = u.id
                WHERE ar.requester_id = :reqId ";
                
        if ($roleContext === null) {
            $sql .= "AND ar.requester_role_context IS NULL ";
        } else {
            $sql .= "AND ar.requester_role_context = :roleContext ";
        }
        
        $sql .= "ORDER BY ar.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':reqId', $requesterId, \PDO::PARAM_INT);
        if ($roleContext !== null) {
            $stmt->bindValue(':roleContext', $roleContext);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        
        return array_map(function ($row) {
            $req = new \App\Model\AssetRequest($row);
            $req->asset = $this->getAssetById($req->asset_id);
            return $req;
        }, $rows);
    }



        public function resolveRequest(int $requestId, int $ownerId, ?string $roleContext, \App\Enum\RequestStatus $status, ?string $notes = null, ?int $operationId = null): void
    {
        $sql = "SELECT ar.*, a.owner_id, a.role_context as owner_role 
                FROM asset_requests ar 
                JOIN assets a ON ar.asset_id = a.id 
                WHERE ar.id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $requestId]);
        $request = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$request || $request['owner_id'] !== $ownerId || $request['owner_role'] !== $roleContext) {
            throw new \Exception("Unauthorized to resolve this request.");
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
            $this->logAction($request['asset_id'], $ownerId, $roleContext, $request['requester_id'], $request['requester_role_context'], $actionEnum, (float)$request['quantity'], $notes, $operationId);

            if ($status === \App\Enum\RequestStatus::APPROVED) {
                // Must ensure asset exists and has enough quantity
                $asset = $this->getAssetById($request['asset_id']);
                if (!$asset || $asset->quantity < $request['quantity']) {
                    throw new \Exception("Insufficient quantity in warehouse to approve request.");
                }

                $this->transferAsset(
                    $request['asset_id'],
                    $request['requester_id'],
                    $request['requester_role_context'],
                    (float)$request['quantity'],
                    null,
                    "Approved request #$requestId",
                    $operationId
                );
            }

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
        $this->db->beginTransaction();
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
            
            $this->db->commit();
            return $asset;
        } catch (\Exception $e) {
            $this->db->rollBack();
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
        ?int $operationId = null
    ): void {
        $sql = "INSERT INTO asset_logs 
                (asset_id, initiator_id, initiator_role_context, target_id, target_role_context, action, quantity, notes, operation_id)
                VALUES (:ast, :ini, :ini_r, :tgt, :tgt_r, :act, :qty, :nts, :op)";
                
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':ast' => $assetId,
            ':ini' => $initiatorId,
            ':ini_r' => $initiatorRole,
            ':tgt' => $targetId,
            ':tgt_r' => $targetRole,
            ':act' => $action->value,
            ':qty' => $quantity,
            ':nts' => $notes,
            ':op'  => $operationId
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
}
