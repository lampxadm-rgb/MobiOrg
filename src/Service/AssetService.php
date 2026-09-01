<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Enum\AssetAction;
use App\Enum\AssetRequestType;
use App\Enum\AssetStatus;
use App\Enum\AssetType;
use App\Enum\OperationStatus;
use App\Enum\OperationType;
use App\Enum\SystemRole;
use App\Model\Asset;
use App\Model\AssetLog;
use App\Model\AssetPrice;
use App\Model\MerchantPrice;

class AssetService
{
    private \PDO $db;
    private CreditService $creditService;
    private ?OperationService $operationService = null;
    private ?TransactionService $transactionService = null;
    private ?EventService $eventService = null;

    public function __construct(?CreditService $creditService = null, ?OperationService $operationService = null, ?TransactionService $transactionService = null, ?EventService $eventService = null)
    {
        $this->db = Database::getInstance()->getConnection();
        $this->creditService = $creditService ?? new CreditService();
        $this->operationService = $operationService;
        $this->transactionService = $transactionService;
        $this->eventService = $eventService;
    }

    /**
     * Lazy-getter for OperationService (avoids circular dependency at construction time).
     * If not injected via constructor, instantiates on first use.
     */
    private function getOperationService(): OperationService
    {
        return $this->operationService ??= new OperationService();
    }

    /**
     * Lazy-getter for TransactionService.
     */
    private function getTransactionService(): TransactionService
    {
        return $this->transactionService ??= new TransactionService();
    }

    /**
     * Lazy-getter for EventService.
     */
    private function getEventService(): EventService
    {
        return $this->eventService ??= new EventService();
    }

    /**
     * Calculate the quality-based price multiplier for an asset.
     *
     * Star Citizen quality scaling formula (verified against user examples):
     *   bonus% = 5 + (quality - 600) × 0.1125
     *   multiplier = bonus% / 5
     *
     * - Q ≤ 600 → multiplier = 1.0 (base price, no increase)
     * - Q = 600 → 5/5 = 1x (baseline)
     * - Q = 1000 → 50/5 = 10x (max potential)
     * - Q > 1000 → capped at 10x (bonus% capped at 50)
     *
     * @param int $quality Asset quality score (0–1000+)
     * @return float Price multiplier (1.0 for Q ≤ 600, up to 10.0 for Q ≥ 1000)
     */
    public static function calculateQualityMultiplier(int $quality): float
    {
        if ($quality <= 600) {
            return 1.0;
        }
        $bonusPercent = 5 + ($quality - 600) * 0.1125;
        if ($bonusPercent > 50.0) {
            $bonusPercent = 50.0;
        }
        return round($bonusPercent / 5.0, 4);
    }

    /**
     * Calculate the credit cost for requesting a given quantity of an asset.
     *
     * Uses the AssetPrice.credits value (per-unit base cost) from the asset_price
     * table, multiplied by the quality multiplier when quality > 600.
     * Returns 0.0 when no price is configured (free asset).
     */
    public function getAssetCreditCost(Asset $asset, float $quantity): float
    {
        if ($asset->asset_type === null) {
            return 0.0;
        }
        $price = $this->getAssetPriceForAsset($asset->asset_type, $asset->reference_id);
        $unitCredits = (float)($price->credits ?? 0);
        if ($unitCredits <= 0) {
            return 0.0;
        }
        $multiplier = self::calculateQualityMultiplier($asset->quality);
        return round($unitCredits * $multiplier * $quantity, 2);
    }

    /**
     * Find the PENDING user_credits row associated with an asset operation.
     * Returns the credit row id, or null when no pending row exists.
     */
    private function findPendingCreditForOperation(int $operationId): ?int
    {
        $stmt = $this->db->prepare(
            "SELECT id FROM user_credits
             WHERE source_type = :type AND source_id = :opId AND status = :pending
             LIMIT 1"
        );
        $stmt->execute([
            ':type' => \App\Enum\CreditSourceType::ASSET_PURCHASE->value,
            ':opId' => $operationId,
            ':pending' => \App\Enum\CreditStatus::PENDING->value,
        ]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int)$id : null;
    }

    /**
     * Reject (delete) any PENDING credit row associated with an operation.
     * Safe to call when no pending row exists.
     */
    private function rejectPendingCreditForOperation(int $operationId): void
    {
        $creditId = $this->findPendingCreditForOperation($operationId);
        if ($creditId !== null) {
            $this->creditService->rejectCredit($creditId);
        }
    }

    /**
     * Confirm any PENDING credit row associated with an operation.
     * Safe to call when no pending row exists.
     */
    private function confirmPendingCreditForOperation(int $operationId): void
    {
        $creditId = $this->findPendingCreditForOperation($operationId);
        if ($creditId !== null) {
            $this->creditService->confirmCredit($creditId);
        }
    }

    /**
     * Confirm any PENDING EVENT_USE_CREDIT rows for the given asset log.
     * Called when the operation manager confirms the asset use.
     */
    private function confirmPendingEventUseCredit(int $assetLogId): void
    {
        $stmt = $this->db->prepare("
            SELECT id FROM user_credits
            WHERE source_type = :type AND source_id = :logId AND status = :pending
        ");
        $stmt->execute([
            ':type' => \App\Enum\CreditSourceType::EVENT_USE_CREDIT->value,
            ':logId' => $assetLogId,
            ':pending' => \App\Enum\CreditStatus::PENDING->value,
        ]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $this->creditService->confirmCredit((int)$row['id']);
        }
    }

    /**
     * Delete any PENDING EVENT_USE_CREDIT rows for the given asset log.
     * Called when the asset use is denied or cancelled.
     */
    private function rejectPendingEventUseCredit(int $assetLogId): void
    {
        $stmt = $this->db->prepare("
            SELECT id FROM user_credits
            WHERE source_type = :type AND source_id = :logId AND status = :pending
        ");
        $stmt->execute([
            ':type' => \App\Enum\CreditSourceType::EVENT_USE_CREDIT->value,
            ':logId' => $assetLogId,
            ':pending' => \App\Enum\CreditStatus::PENDING->value,
        ]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $this->creditService->rejectCredit((int)$row['id']);
        }
    }

    /**
     * Delete an asset_log record by ID.
     *
     * AssetService owns asset_logs — only it should DELETE from that table.
     * Operation lifecycle (deleting the parent operation when empty) is
     * delegated to OperationService::purgeOperationIfEmpty().
     */
    public function deleteAssetLog(int $assetLogId): void
    {
        $this->db->prepare("DELETE FROM asset_logs WHERE id = :id")
            ->execute([':id' => $assetLogId]);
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
            $sql .= "AND a.status != '" . AssetStatus::EMPTY->value . "' ";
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
    
    public function getSharedAssets(bool $includeEmpty = false, ?int $excludeOwnerId = null): array
    {
        $sql = "SELECT a.*, u.username as owner_username 
                FROM assets a
                JOIN users u ON a.owner_id = u.id
                WHERE a.is_shared = TRUE ";
                
        if (!$includeEmpty) {
            $sql .= "AND a.status != '" . AssetStatus::EMPTY->value . "' ";
        }

        if ($excludeOwnerId !== null) {
            $sql .= "AND a.owner_id != :exclude_id ";
        }
        
        $sql .= "ORDER BY a.updated_at DESC";

        $stmt = $this->db->prepare($sql);
        if ($excludeOwnerId !== null) {
            $stmt->bindValue(':exclude_id', $excludeOwnerId, \PDO::PARAM_INT);
        }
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

    /**
     * Find the local MERCHANT asset matching the given type + reference_id.
     * Used by cross-org trade approval to resolve the local asset from an
     * order's asset_snapshot (which contains asset_type + reference_id but
     * not the local asset id).
     *
     * Returns the first non-empty MERCHANT stack matching the type + ref, or null.
     */
    public function findMerchantAssetByTypeAndRef(string $assetType, int $referenceId): ?Asset
    {
        $sql = "SELECT a.*, u.username as owner_username
                FROM assets a
                JOIN users u ON a.owner_id = u.id
                WHERE a.asset_type = :type
                  AND a.reference_id = :refId
                  AND a.role_context = :role
                  AND a.status != :emptyStatus
                ORDER BY a.id ASC
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':type', $assetType, \PDO::PARAM_STR);
        $stmt->bindValue(':refId', $referenceId, \PDO::PARAM_INT);
        $stmt->bindValue(':role', SystemRole::MERCHANT->value, \PDO::PARAM_STR);
        $stmt->bindValue(':emptyStatus', AssetStatus::EMPTY->value, \PDO::PARAM_STR);
        $stmt->execute();
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ? new Asset($row) : null;
    }

    /**
     * Lightweight batch fetch of operation statuses by operation IDs.
     *
     * Returns a map of [operationId => statusString] (e.g. 'PENDING',
     * 'COMPLETED', 'CANCELLED').  Missing operations are omitted from the
     * result.  Used to enrich cross-org trading tables with the *local*
     * operation status without the overhead of getOperationById().
     *
     * @param array<int,int> $operationIds
     * @return array<int,string> keyed by operation id
     */
    public function getOperationStatusesByIds(array $operationIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $operationIds), fn($id) => $id > 0));
        if (empty($ids)) {
            return [];
        }
        // Unique IDs only
        $ids = array_values(array_unique($ids));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("SELECT id, status FROM operations WHERE id IN ($placeholders)");
        $stmt->execute($ids);
        $result = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $result[(int)$row['id']] = (string)$row['status'];
        }
        return $result;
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
            $this->logAction($assetId, $ownerId, $roleContext, null, null, $action, $asset->quantity, null, $operationId, null, AssetStatus::COMPLETED);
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
        ?string $notes = null,
        ?int $operationId = null
    ): void {
        $asset = $this->getAssetById($assetId);
        if (!$asset || $asset->owner_id !== $initiatorId || $asset->role_context !== $initiatorRole) {
            throw new \Exception(trans('assets.errors.unauthorized_or_not_found'));
        }
        
        if ($quantity > $asset->quantity || $quantity <= 0) {
            throw new \Exception(trans('assets.errors.invalid_quantity'));
        }

        $this->db->beginTransaction();
        try {
            // Deduct from current (it goes into transit)
            $sql = "UPDATE assets SET quantity = quantity - :qty WHERE id = :id";
            $this->db->prepare($sql)->execute([':qty' => $quantity, ':id' => $assetId]);
            
            // Mark as empty if source stack is depleted
            $this->db->prepare("UPDATE assets SET quantity = 0, status = '" . AssetStatus::EMPTY->value . "' WHERE quantity <= 0 AND id = :id")->execute([':id' => $assetId]);
            
            $this->logAction($assetId, $initiatorId, $initiatorRole, $targetId, $targetRole, \App\Enum\AssetAction::TRANSFER_OFFER, $quantity, "Transfer pending acceptance: " . $notes, $operationId, AssetRequestType::TRANSFER_OFFER, AssetStatus::PENDING, true);
            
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
        bool $allowSquadRequest = false
    ): int {
        $asset = $this->getAssetById($assetId);
        if (!$asset) {
            throw new \Exception(trans('assets.errors.not_found'));
        }
        // Squad requests bypass the is_shared check — the asset belongs to the squad Captain
        if (!$allowSquadRequest && !$asset->is_shared) {
            throw new \Exception(trans('assets.errors.not_available'));
        }
        if ($allowSquadRequest && $asset->role_context !== SystemRole::CAPTAIN->value) {
            throw new \Exception(trans('assets.errors.squad_captain_only'));
        }
        if ($quantity > $asset->quantity || $quantity <= 0) {
            throw new \Exception(trans('assets.errors.invalid_request_quantity'));
        }

        $this->db->beginTransaction();
        try {
            $operationService = $this->getOperationService();
            $operationId = $operationService->createAssetOperation(
                $requesterId,
                OperationType::ASSET_REQUEST,
                OperationStatus::PENDING,
                $notes ?? 'Shared asset request',
                $asset->role_context,
                $asset->owner_id
            );

            $this->logAction($assetId, $requesterId, $requesterRole, $asset->owner_id, $asset->role_context, AssetAction::REQUEST, $quantity, $notes, $operationId, AssetRequestType::SHARED_REQUEST, AssetStatus::PENDING, false);

            $this->db->commit();
            return $operationId;
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Update the requested quantity on a SHARED_REQUEST (Phase B — owner modifies quantity).
     * Only allowed when the latest workflow log is SHARED_REQUEST with status PENDING.
     */
    public function updateSharedRequestQuantity(int $operationId, int $ownerId, ?string $ownerRole, float $newQuantity): void
    {
        $latest = $this->getLatestWorkflowLog($operationId);
        if (!$latest || $latest['request_type'] !== AssetRequestType::SHARED_REQUEST->value || $latest['status'] !== AssetStatus::PENDING->value) {
            throw new \RuntimeException(trans('assets.errors.shared_not_pending'));
        }

        // Validate the current user is the asset owner (target of the request)
        $first = $this->getFirstWorkflowLog($operationId, AssetRequestType::SHARED_REQUEST);
        $normalizedOwnerRole = $ownerRole === '' ? null : $ownerRole;
        if ((int)$first['target_id'] !== $ownerId || $first['target_role_context'] !== $normalizedOwnerRole) {
            throw new \RuntimeException(trans('assets.errors.owner_only_modify'));
        }

        $asset = $this->getAssetById((int)$first['asset_id']);
        if (!$asset) {
            throw new \RuntimeException(trans('assets.errors.not_found'));
        }
        if ($newQuantity <= 0 || $newQuantity > $asset->quantity) {
            throw new \RuntimeException(trans('assets.errors.invalid_quantity_range'));
        }

        // Update the quantity on the first SHARED_REQUEST log
        $stmt = $this->db->prepare(
            "UPDATE asset_logs SET quantity = :qty
             WHERE id = (SELECT id FROM asset_logs
                         WHERE operation_id = :op AND request_type = :rt
                         ORDER BY id ASC LIMIT 1)"
        );
        $stmt->execute([':qty' => $newQuantity, ':op' => $operationId, ':rt' => AssetRequestType::SHARED_REQUEST->value]);
    }

    /**
     * Cancel a shared request by the requester.
     */
    public function cancelSharedRequestByRequester(int $operationId, int $requesterId, ?string $requesterRole): void
    {
        $latest = $this->getLatestWorkflowLog($operationId);
        if (!$latest || $latest['request_type'] !== AssetRequestType::SHARED_REQUEST->value) {
            throw new \RuntimeException(trans('assets.errors.not_shared_request'));
        }
        if (!in_array($latest['status'], [AssetStatus::PENDING->value, AssetStatus::AVAILABLE->value], true)) {
            throw new \RuntimeException(trans('assets.errors.shared_cancel_invalid_state'));
        }

        $first = $this->getFirstWorkflowLog($operationId, AssetRequestType::SHARED_REQUEST);
        $normalizedRequesterRole = $requesterRole === '' ? null : $requesterRole;
        if ((int)$first['initiator_id'] !== $requesterId || $first['initiator_role_context'] !== $normalizedRequesterRole) {
            throw new \RuntimeException(trans('assets.errors.requester_only_cancel'));
        }

        $this->db->beginTransaction();
        try {
            $this->logAction(
                (int)$first['asset_id'], $requesterId, $requesterRole,
                (int)$first['target_id'], $first['target_role_context'],
                AssetAction::DENY, (float)$first['quantity'],
                'Request cancelled by requester',
                $operationId, AssetRequestType::SHARED_REQUEST, AssetStatus::CANCELLED, false
            );
            $this->updateFirstWorkflowLogStatus($operationId, AssetRequestType::SHARED_REQUEST, AssetStatus::CANCELLED->value);

            $this->getOperationService()->forceUpdateOperationStatus(
                $operationId,
                \App\Enum\OperationStatus::CANCELLED
            );
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Cancel/deny a shared request by the owner.
     */
    public function cancelSharedRequestByOwner(int $operationId, int $ownerId, ?string $ownerRole): void
    {
        $latest = $this->getLatestWorkflowLog($operationId);
        if (!$latest || $latest['request_type'] !== AssetRequestType::SHARED_REQUEST->value) {
            throw new \RuntimeException(trans('assets.errors.not_shared_request'));
        }
        if (!in_array($latest['status'], [AssetStatus::PENDING->value, AssetStatus::AVAILABLE->value], true)) {
            throw new \RuntimeException(trans('assets.errors.shared_deny_invalid_state'));
        }

        $first = $this->getFirstWorkflowLog($operationId, AssetRequestType::SHARED_REQUEST);
        $normalizedOwnerRole = $ownerRole === '' ? null : $ownerRole;
        if ((int)$first['target_id'] !== $ownerId || $first['target_role_context'] !== $normalizedOwnerRole) {
            throw new \RuntimeException(trans('assets.errors.owner_only_deny'));
        }

        $this->db->beginTransaction();
        try {
            $this->logAction(
                (int)$first['asset_id'], $ownerId, $ownerRole,
                (int)$first['initiator_id'], $first['initiator_role_context'],
                AssetAction::DENY, (float)$first['quantity'],
                'Request denied by owner',
                $operationId, AssetRequestType::SHARED_REQUEST, AssetStatus::DENIED, false
            );
            $this->updateFirstWorkflowLogStatus($operationId, AssetRequestType::SHARED_REQUEST, AssetStatus::DENIED->value);

            $this->getOperationService()->forceUpdateOperationStatus(
                $operationId,
                \App\Enum\OperationStatus::CANCELLED
            );
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
    
        /**
     * @return array<int, array<string, mixed>>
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
                JOIN operations o ON o.id = fl.operation_id
                JOIN users ui ON ui.id = fl.initiator_id
                LEFT JOIN users ut ON ut.id = ls.target_id
                WHERE ls.status NOT IN ('" . AssetStatus::APPROVED->value . "','" . AssetStatus::DENIED->value . "','" . AssetStatus::CANCELLED->value . "','" . AssetStatus::COMPLETED->value . "')
                  AND o.status != '" . OperationStatus::CANCELLED->value . "'
                  AND (
                    (fl.request_type = '" . AssetRequestType::SHARED_REQUEST->value . "'
                        AND a.owner_id = :userId
                        AND (a.role_context = :roleContext OR (a.role_context IS NULL AND :roleContext IS NULL)))
                    OR (fl.request_type = '" . AssetRequestType::TRANSFER_OFFER->value . "' AND fl.target_id = :userId)
                    OR (fl.request_type = '" . AssetRequestType::DONATION->value . "' AND ls.status = '" . AssetStatus::CLAIMED->value . "' AND ls.target_id = :userId)
                  )
                ORDER BY fl.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':userId', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':roleContext', $roleContext);
        $stmt->execute();
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(function ($row) {
            $row['asset'] = $this->getAssetById((int)($row['asset_id'] ?? 0));
            return $row;
        }, $rows);
    }

    /**
     * Pending donations visible to systemrole users (PENDING state, not yet claimed).
     * @return array<int, array<string, mixed>>
     */
    public function getPendingDonations(): array
    {
        $sql = "WITH latest_status AS (
                    SELECT DISTINCT ON (operation_id) *
                    FROM asset_logs
                    WHERE request_type = '" . AssetRequestType::DONATION->value . "'
                    ORDER BY operation_id, id DESC
                )
                SELECT ls.*, ls.operation_id AS id, ls.initiator_id AS requester_id,
                       u.username AS requester_username
                FROM latest_status ls
                JOIN users u ON u.id = ls.initiator_id
                JOIN operations o ON o.id = ls.operation_id
                WHERE ls.status = '" . AssetStatus::PENDING->value . "'
                  AND o.status != '" . OperationStatus::CANCELLED->value . "'
                ORDER BY ls.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(function ($row) {
            $row['asset'] = $this->getAssetById((int)($row['asset_id'] ?? 0));
            return $row;
        }, $rows);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getOutgoingRequests(int $requesterId, ?string $roleContext = null): array
    {
        $roleFilter = $roleContext === null
            ? "(fl.initiator_role_context IS NULL OR fl.request_type = '" . AssetRequestType::TRANSFER_OFFER->value . "')"
            : "(fl.initiator_role_context = :roleContext OR fl.request_type = '" . AssetRequestType::TRANSFER_OFFER->value . "')";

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
                JOIN operations o ON o.id = fl.operation_id
                JOIN users ui ON ui.id = fl.initiator_id
                WHERE fl.initiator_id = :reqId
                  AND ls.status NOT IN ('" . AssetStatus::APPROVED->value . "','" . AssetStatus::DENIED->value . "','" . AssetStatus::CANCELLED->value . "','" . AssetStatus::COMPLETED->value . "')
                  AND o.status != '" . OperationStatus::CANCELLED->value . "'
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
            $row['asset'] = $this->getAssetById((int)($row['asset_id'] ?? 0));
            return $row;
        }, $rows);
    }

    public function updateAsset(
        int $assetId,
        float $newQuantity,
        ?string $locationType,
        ?int $locationId,
        int $initiatorId,
        ?string $initiatorRole,
        string $notes = ''
    ): void {
        $asset = $this->getAssetById($assetId);
        if (!$asset) {
            throw new \Exception(trans('assets.errors.not_found'));
        }

        // Clamp negative quantity to 0 (status will be set to EMPTY below)
        if ($newQuantity < 0) {
            $newQuantity = 0;
        }

        $currentQty = (float)$asset->quantity;
        $currentLocType = $asset->location_type;
        $currentLocId = $asset->location_id !== null ? (int)$asset->location_id : null;

        $qtyChanged = abs($newQuantity - $currentQty) > 0.000001;
        $locChanged = ($currentLocType !== $locationType) || ($currentLocId !== $locationId);

        // Case C pre-flight: if both qty and location change, newQuantity IS the
        // quantity to move. It must be strictly less than currentQty for a split;
        // equal to currentQty is a full move. Greater than currentQty is forbidden
        // here — user must edit qty first, separately.
        if ($locChanged && $qtyChanged && ($newQuantity - $currentQty) > 0.000001) {
            throw new \Exception(trans('assets.errors.no_increase_on_move'));
        }

        $this->db->beginTransaction();
        try {
            $operationService = $this->getOperationService();

            if (!$locChanged && !$qtyChanged) {
                // No-op: nothing changed. Commit empty transaction.
                $this->db->commit();
                return;
            }

            if ($locChanged && !$qtyChanged) {
                // CASE A: location changed, quantity NOT changed → ASSET_TRANSFER
                // Must check for existing stack at destination to avoid duplicates.
                $operationId = $operationService->createAssetOperation(
                    $initiatorId,
                    OperationType::ASSET_TRANSFER,
                    OperationStatus::COMPLETED,
                    $notes,
                    $initiatorRole,
                    $initiatorId
                );

                // Check if a matching stack already exists at the destination
                $checkSql = "SELECT id FROM assets
                             WHERE asset_type = :type AND reference_id = :refId
                               AND owner_id = :ownerId AND (role_context = :roleContext OR (role_context IS NULL AND :roleContext IS NULL))
                               AND quality = :quality
                               AND (location_type = :locationType OR (location_type IS NULL AND :locationType IS NULL))
                               AND (location_id = :locationId OR (location_id IS NULL AND :locationId IS NULL))
                               AND id != :excludeId
                             LIMIT 1 FOR UPDATE";
                $checkStmt = $this->db->prepare($checkSql);
                $checkStmt->execute([
                    ':type' => $asset->asset_type->value,
                    ':refId' => $asset->reference_id,
                    ':ownerId' => $asset->owner_id,
                    ':roleContext' => $asset->role_context,
                    ':quality' => (int)($asset->quality ?? 500),
                    ':locationType' => $locationType,
                    ':locationId' => $locationId,
                    ':excludeId' => $assetId
                ]);
                $existingDest = $checkStmt->fetch(\PDO::FETCH_ASSOC);

                if ($existingDest) {
                    // Merge: add quantity to existing destination row
                    $this->db->prepare("UPDATE assets SET quantity = quantity + :qty, status = '" . AssetStatus::STOCKED->value . "' WHERE id = :id")
                        ->execute([':qty' => $currentQty, ':id' => $existingDest['id']]);
                    // Mark source as EMPTY
                    $this->db->prepare("UPDATE assets SET quantity = 0, status = '" . AssetStatus::EMPTY->value . "' WHERE id = :id")
                        ->execute([':id' => $assetId]);
                } else {
                    // No merge needed: just update location on source row
                    $this->db->prepare("UPDATE assets SET location_type = :locType, location_id = :locId WHERE id = :id")
                        ->execute([':locType' => $locationType, ':locId' => $locationId, ':id' => $assetId]);
                }

                $this->logAction(
                    $assetId, $initiatorId, $initiatorRole,
                    $initiatorId, $initiatorRole,
                    AssetAction::TRANSFER, $currentQty,
                    $notes !== '' ? $notes : 'Asset location updated',
                    $operationId
                );

                $this->db->commit();
                return;
            }

            if ($qtyChanged && !$locChanged) {
                // CASE B1 / B2: quantity changed, location NOT changed
                $delta = $newQuantity - $currentQty;
                if ($delta > 0) {
                    $opType = OperationType::ASSET_ADDITION;
                    $action = AssetAction::ADD;
                    $logQty = $delta;
                    $logNote = $notes !== '' ? $notes : 'Asset quantity increased';
                } else {
                    $opType = OperationType::ASSET_REMOVAL;
                    $action = AssetAction::REMOVE;
                    $logQty = abs($delta);
                    $logNote = $notes !== '' ? $notes : 'Asset quantity decreased';
                }

                $operationId = $operationService->createAssetOperation(
                    $initiatorId, $opType, OperationStatus::COMPLETED,
                    $notes, $initiatorRole, $initiatorId
                );

                $status = $newQuantity <= 0 ? AssetStatus::EMPTY->value : AssetStatus::STOCKED->value;
                $sql = "UPDATE assets SET quantity = :qty, status = :status WHERE id = :id";
                $this->db->prepare($sql)->execute([
                    ':qty'    => $newQuantity,
                    ':status' => $status,
                    ':id'     => $assetId
                ]);

                $this->logAction(
                    $assetId, $initiatorId, $initiatorRole,
                    $initiatorId, $initiatorRole,
                    $action, $logQty, $logNote, $operationId
                );

                $this->db->commit();
                return;
            }

            // Both quantity AND location changed → CASE C1 (split) or C2 (full move)
            // Pre-flight check (above) guarantees newQuantity <= currentQty.
            $isFullMove = abs($newQuantity - $currentQty) <= 0.000001;

            $operationId = $operationService->createAssetOperation(
                $initiatorId,
                OperationType::ASSET_TRANSFER,
                OperationStatus::COMPLETED,
                $notes,
                $initiatorRole,
                $initiatorId
            );

            if ($isFullMove) {
                // CASE C2: full move — entire quantity moves to new location
                // Must check for existing stack at destination to avoid duplicates.
                $checkSql = "SELECT id FROM assets
                             WHERE asset_type = :type AND reference_id = :refId
                               AND owner_id = :ownerId AND (role_context = :roleContext OR (role_context IS NULL AND :roleContext IS NULL))
                               AND quality = :quality
                               AND (location_type = :locationType OR (location_type IS NULL AND :locationType IS NULL))
                               AND (location_id = :locationId OR (location_id IS NULL AND :locationId IS NULL))
                               AND id != :excludeId
                             LIMIT 1 FOR UPDATE";
                $checkStmt = $this->db->prepare($checkSql);
                $checkStmt->execute([
                    ':type' => $asset->asset_type->value,
                    ':refId' => $asset->reference_id,
                    ':ownerId' => $asset->owner_id,
                    ':roleContext' => $asset->role_context,
                    ':quality' => (int)($asset->quality ?? 1000),
                    ':locationType' => $locationType,
                    ':locationId' => $locationId,
                    ':excludeId' => $assetId
                ]);
                $existingDest = $checkStmt->fetch(\PDO::FETCH_ASSOC);

                if ($existingDest) {
                    // Merge: add quantity to existing destination row
                    $this->db->prepare("UPDATE assets SET quantity = quantity + :qty, status = '" . AssetStatus::STOCKED->value . "' WHERE id = :id")
                        ->execute([':qty' => $currentQty, ':id' => $existingDest['id']]);
                    // Mark source as EMPTY
                    $this->db->prepare("UPDATE assets SET quantity = 0, status = '" . AssetStatus::EMPTY->value . "' WHERE id = :id")
                        ->execute([':id' => $assetId]);
                } else {
                    // No merge needed: just update location on source row
                    $this->db->prepare("UPDATE assets SET location_type = :locType, location_id = :locId WHERE id = :id")
                        ->execute([':locType' => $locationType, ':locId' => $locationId, ':id' => $assetId]);
                }

                $this->logAction(
                    $assetId, $initiatorId, $initiatorRole,
                    $initiatorId, $initiatorRole,
                    AssetAction::TRANSFER, $currentQty,
                    $notes !== '' ? $notes : 'Asset moved to new location',
                    $operationId
                );

                $this->db->commit();
                return;
            }

            // CASE C1: split — source A loses newQuantity, new stack B gets newQuantity
            $remainingOnSource = $currentQty - $newQuantity;
            $sourceStatus = $remainingOnSource <= 0 ? AssetStatus::EMPTY->value : AssetStatus::STOCKED->value;

            $sqlUpd = "UPDATE assets
                       SET quantity = quantity - :mvQty, status = :status
                       WHERE id = :id";
            $this->db->prepare($sqlUpd)->execute([
                ':mvQty'  => $newQuantity,
                ':status' => $sourceStatus,
                ':id'     => $assetId
            ]);

            // TRANSFER log on the source A
            $this->logAction(
                $assetId, $initiatorId, $initiatorRole,
                $initiatorId, $initiatorRole,
                AssetAction::TRANSFER, $newQuantity,
                $notes !== '' ? $notes : "Asset split: $newQuantity moved to new location",
                $operationId
            );

            // Reuse addAsset() to insert/merge a new stack at B
            // (it detects $ownTxn, so the outer transaction wraps this write)
            $this->addAsset(
                $asset->owner_id,
                $asset->role_context,
                $asset->reference_id,
                $asset->asset_type,
                $newQuantity,
                (int)($asset->quality ?? 1000),
                $notes !== '' ? $notes : "Stack created from split of asset #$assetId",
                $locationType,
                $locationId,
                $operationId,
                $asset->is_shared,
                $assetId
            );

            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function deleteAsset(int $assetId, int $initiatorId, ?string $initiatorRole): void
    {
        $asset = $this->getAssetById($assetId);
        if (!$asset) {
            throw new \Exception(trans('assets.errors.not_found'));
        }

        $this->db->beginTransaction();
        try {
            // Soft delete or status 'EMPTY' + quantity 0, but here let's just delete the record or mark it EMPTY as per the system logic.
            // "può eliminare qualsiasi oggetto... o azzerare/modificare la quantità". 
            // In many ERPs, it's better to zero it out, but ASSET.txt says "possono eliminare... o azzerare". Let's delete the record for "delete".
            
            $this->logAction($assetId, $initiatorId, $initiatorRole, $initiatorId, $initiatorRole, AssetAction::DESTROY, $asset->quantity, "Asset manually deleted", null, null, AssetStatus::COMPLETED);
            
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
        ?int $operationId = null,
        ?bool $isShared = null,
        ?int $excludeAssetId = null
    ): Asset {
        $ownTxn = !$this->db->inTransaction();
        if ($ownTxn) $this->db->beginTransaction();
        try {
            // Check if a stack for this exact object already exists in the same location.
            // When called as part of a move/split (e.g. updateAsset C1, confirmTransferReceiptByOperation,
            // confirmSharedReceiptByOperation) the source row has just been UPDATEd to qty=0/EMPTY at
            // the destination, so it would otherwise match this SELECT and PG's unordered
            // LIMIT 1 would happily return the source row itself — preventing the actual merge.
            // Callers therefore pass $excludeAssetId (the source id) to skip that row.
            $checkSql = "SELECT id FROM assets
                         WHERE asset_type = :type AND reference_id = :refId
                           AND owner_id = :ownerId AND (role_context = :roleContext OR (role_context IS NULL AND :roleContext IS NULL))
                           AND quality = :quality
                           AND (location_type = :locationType OR (location_type IS NULL AND :locationType IS NULL))
                           AND (location_id = :locationId OR (location_id IS NULL AND :locationId IS NULL))";
            if ($excludeAssetId !== null) {
                $checkSql .= " AND id != :excludeId";
            }
            $checkSql .= " LIMIT 1 FOR UPDATE";

            $params = [
                ':type' => $type->value,
                ':refId' => $referenceId,
                ':ownerId' => $ownerId,
                ':roleContext' => $roleContext,
                ':quality' => $quality,
                ':locationType' => $locationType,
                ':locationId' => $locationId,
            ];
            if ($excludeAssetId !== null) {
                $params[':excludeId'] = $excludeAssetId;
            }

            $stmt = $this->db->prepare($checkSql);
            $stmt->execute($params);

            $existing = $stmt->fetch(\PDO::FETCH_ASSOC);

            if ($existing) {
                // Merge into existing stack at destination.
                // is_shared is INHERITED from the existing destination row by design
                // (per user requirement: destination dictates the share flag).
                $updSql = "UPDATE assets SET quantity = quantity + :quantity, status = '" . AssetStatus::STOCKED->value . "' WHERE id = :id RETURNING *";
                $updStmt = $this->db->prepare($updSql);
                $updStmt->execute([
                    ':quantity' => $quantity,
                    ':id' => $existing['id']
                ]);
                $row = $updStmt->fetch(\PDO::FETCH_ASSOC);
            } else {
                // No existing stack at destination → INSERT a new one.
                // Propagate the source's is_shared value (default = DB default false).
                $sql = "INSERT INTO assets (asset_type, reference_id, quantity, quality, owner_id, role_context, notes, location_type, location_id, status, is_shared)
                        VALUES (:type, :refId, :quantity, :quality, :ownerId, :roleContext, :notes, :locationType, :locationId, '" . AssetStatus::STOCKED->value . "', :isShared)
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
                    ':locationId' => $locationId,
                    ':isShared' => ($isShared ?? false) ? 'true' : 'false'
                ]);
                $row = $insStmt->fetch(\PDO::FETCH_ASSOC);
            }
            
            $asset = new Asset($row);
            
            $this->logAction($asset->id, $ownerId, $roleContext, null, null, AssetAction::ADD, $quantity, $notes, $operationId, null, AssetStatus::COMPLETED);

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
        ?AssetRequestType $requestType = null,
        AssetStatus $workflowStatus = AssetStatus::COMPLETED,
        bool $isOffer = false,
        ?array $itemData = null
    ): void {
        $sql = "INSERT INTO asset_logs 
                (asset_id, initiator_id, initiator_role_context, target_id, target_role_context,
                 action, quantity, notes, operation_id, request_type, status, is_offer, item_data)
                VALUES (:ast, :ini, :ini_r, :tgt, :tgt_r, :act, :qty, :nts, :op, :req_type, :status, :is_offer, :item_data)";
                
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
            ':req_type' => $requestType?->value,
            ':status'   => $workflowStatus->value,
            ':is_offer' => $isOffer ? 'true' : 'false',
            ':item_data' => $itemData !== null ? json_encode($itemData) : null,
        ]);
    }

    /**
     * @return array<AssetLog>
     */
    public function getAssetLogs(int $assetId): array
    {
        $sql = "SELECT l.*, ui.username AS initiator_username, ut.username AS target_username,
                       a.asset_type, a.reference_id,
                       COALESCE(it.name, cm.name) AS asset_name
                FROM asset_logs l
                LEFT JOIN users ui ON l.initiator_id = ui.id
                LEFT JOIN users ut ON l.target_id = ut.id
                LEFT JOIN assets a ON a.id = l.asset_id
                LEFT JOIN scw_items it ON a.asset_type = '" . AssetType::ITEM->value . "' AND it.id = a.reference_id
                LEFT JOIN scw_commodities cm ON a.asset_type = '" . AssetType::COMMODITY->value . "' AND cm.id = a.reference_id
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
        $sql = "SELECT l.*, ui.username AS initiator_username, ut.username AS target_username,
                       a.asset_type, a.reference_id,
                       COALESCE(it.name, cm.name) AS asset_name
                FROM asset_logs l
                LEFT JOIN users ui ON l.initiator_id = ui.id
                LEFT JOIN users ut ON l.target_id = ut.id
                LEFT JOIN assets a ON a.id = l.asset_id
                LEFT JOIN scw_items it ON a.asset_type = '" . AssetType::ITEM->value . "' AND it.id = a.reference_id
                LEFT JOIN scw_commodities cm ON a.asset_type = '" . AssetType::COMMODITY->value . "' AND cm.id = a.reference_id
                WHERE l.operation_id = :op
                ORDER BY l.created_at ASC, l.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':op' => $operationId]);
        
        return array_map(fn($row) => new AssetLog($row), $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * Check if a user has visibility into an operation via asset_logs.
     * Returns true if the user is the creator of the operation OR appears as
     * initiator/target in any asset_log for that operation.
     */
    public function userHasLogsInOperation(int $operationId, int $userId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM operations o
             WHERE o.id = :operation_id AND (
                 o.created_by = :user_id
                 OR EXISTS (
                     SELECT 1 FROM asset_logs al
                     WHERE al.operation_id = :operation_id
                       AND (al.initiator_id = :user_id OR al.target_id = :user_id)
                 )
             ) LIMIT 1"
        );
        $stmt->execute([':operation_id' => $operationId, ':user_id' => $userId]);
        return (bool)$stmt->fetchColumn();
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
            throw new \Exception(trans('assets.errors.personal_only_donate'));
        }
        if ($quantity <= 0 || $quantity > $asset->quantity) {
            throw new \Exception(trans('assets.errors.invalid_donation_quantity'));
        }

        $this->db->beginTransaction();
        try {
            // Deduct immediately so the item is "in transit"
            $this->db->prepare('UPDATE assets SET quantity = quantity - :qty WHERE id = :id')
                ->execute([':qty' => $quantity, ':id' => $assetId]);
            $this->db->prepare("UPDATE assets SET quantity = 0, status = '" . AssetStatus::EMPTY->value . "' WHERE quantity <= 0 AND id = :id")
                ->execute([':id' => $assetId]);

            $this->logAction($assetId, $donorId, null, null, null, AssetAction::DONATE, $quantity, $notes, $operationId, AssetRequestType::DONATION, AssetStatus::PENDING, false);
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
    public function getLatestWorkflowLog(int $operationId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM asset_logs
             WHERE operation_id = :op AND request_type IS NOT NULL AND status != '" . AssetStatus::CANCELLED->value . "'
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([':op' => $operationId]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Check whether the asset workflow for an operation has reached COMPLETED state.
     *
     * Used by OperationService to determine if Phase 3 (receipt confirmation)
     * has been completed before finalising the operation in Phase 4.
     */
    public function isAssetWorkflowCompleted(int $operationId): bool
    {
        $latest = $this->getLatestWorkflowLog($operationId);
        return $latest !== null && $latest['status'] === AssetStatus::COMPLETED->value;
    }

    /**
     * Get the first (original) workflow log for an operation and request_type.
     * @return array<string, mixed>|null
     */
    public function getFirstWorkflowLog(int $operationId, AssetRequestType $requestType): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM asset_logs
             WHERE operation_id = :op AND request_type = :rt
             ORDER BY id ASC LIMIT 1"
        );
        $stmt->execute([':op' => $operationId, ':rt' => $requestType->value]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Update the status of the latest workflow log (last log with request_type set) for an operation.
     */
    private function updateLatestWorkflowLogStatus(int $operationId, string $newStatus): void
    {
        $stmt = $this->db->prepare(
            "UPDATE asset_logs SET status = :status
             WHERE id = (
                 SELECT id FROM asset_logs
                 WHERE operation_id = :op AND request_type IS NOT NULL
                 ORDER BY id DESC LIMIT 1
             )"
        );
        $stmt->execute([':status' => $newStatus, ':op' => $operationId]);
    }

    /**
     * Update the status of the first workflow log for a given request_type.
     */
    private function updateFirstWorkflowLogStatus(int $operationId, AssetRequestType $requestType, string $newStatus): void
    {
        $stmt = $this->db->prepare(
            "UPDATE asset_logs SET status = :status
             WHERE id = (
                 SELECT id FROM asset_logs
                 WHERE operation_id = :op AND request_type = :rt
                 ORDER BY id ASC LIMIT 1
             )"
        );
        $stmt->execute([':status' => $newStatus, ':op' => $operationId, ':rt' => $requestType->value]);
    }

    /**
     * Accept a TRANSFER_OFFER (PENDING → CLAIMED) identified by operation_id.
     */
    public function acceptTransferOfferByOperation(int $operationId, int $userId): void
    {
        $log = $this->getLatestWorkflowLog($operationId);
        if (!$log || $log['request_type'] !== AssetRequestType::TRANSFER_OFFER->value || $log['status'] !== AssetStatus::PENDING->value) {
            throw new \RuntimeException(trans('assets.errors.transfer_not_pending'));
        }
        if ((int)$log['target_id'] !== $userId) {
            throw new \RuntimeException(trans('assets.errors.unauthorized'));
        }
        $this->logAction(
            (int)$log['asset_id'], $userId, $log['target_role_context'],
            (int)$log['initiator_id'], $log['initiator_role_context'],
            AssetAction::APPROVE, (float)$log['quantity'],
            'Transfer offer accepted, awaiting physical confirmation',
            $operationId, AssetRequestType::TRANSFER_OFFER, AssetStatus::CLAIMED, true
        );
    }

    /**
     * Accept a TRANSFER_OFFER and complete the transfer in a single step (PENDING → COMPLETED).
     *
     * Combines acceptTransferOfferByOperation + confirmTransferReceiptByOperation(TRANSFER_OFFER)
     * into one transaction, bypassing the intermediate CLAIMED state entirely.
     * The location defaults to the source asset's location if not provided.
     */
    public function acceptTransferWithLocation(int $operationId, int $userId, ?string $locationType, ?int $locationId): void
    {
        $log = $this->getLatestWorkflowLog($operationId);
        if (!$log || $log['request_type'] !== AssetRequestType::TRANSFER_OFFER->value || $log['status'] !== AssetStatus::PENDING->value) {
            throw new \RuntimeException(trans('assets.errors.transfer_not_pending'));
        }
        if ((int)$log['target_id'] !== $userId) {
            throw new \RuntimeException(trans('assets.errors.unauthorized'));
        }

        $first    = $this->getFirstWorkflowLog($operationId, AssetRequestType::TRANSFER_OFFER);
        $asset    = $this->getAssetById((int)$first['asset_id']);
        if (!$asset) {
            throw new \RuntimeException(trans('assets.errors.not_found'));
        }

        // Default to source asset location if none provided
        if ($locationType === null || $locationId === null) {
            $locationType = $asset->location_type;
            $locationId   = $asset->location_id;
        }

        $receiverId   = (int)$first['target_id'];
        $receiverRole = $first['target_role_context'];

        $this->db->beginTransaction();
        try {
            // 1. Log APPROVE action with COMPLETED status (not CLAIMED — single-step transfer)
            $this->logAction(
                (int)$first['asset_id'], $userId, $receiverRole,
                (int)$first['initiator_id'], $first['initiator_role_context'],
                AssetAction::APPROVE, (float)$first['quantity'],
                'Transfer accepted and completed',
                $operationId, AssetRequestType::TRANSFER_OFFER, AssetStatus::COMPLETED, true
            );

            // 2. Log TRANSFER as PENDING (intermediate log for the actual asset move)
            $this->logAction(
                (int)$first['asset_id'], $receiverId, $receiverRole,
                (int)$first['initiator_id'], $first['initiator_role_context'],
                AssetAction::TRANSFER, (float)$first['quantity'],
                'Transfer receipt confirmed',
                $operationId, AssetRequestType::TRANSFER_OFFER, AssetStatus::PENDING, true
            );

            // 3. Add asset to receiver hangar (creates ADD log with COMPLETED)
            // is_shared is NOT inherited during transfer — receiver gets DB default (false)
            $this->addAsset(
                $receiverId, $receiverRole,
                $asset->reference_id, $asset->asset_type,
                (float)$first['quantity'], $asset->quality,
                'Transfer Receipt Confirmed', $locationType, $locationId, $operationId,
                null,
                (int)$first['asset_id']
            );

            // 4. Update TRANSFER log to COMPLETED
            $this->updateLatestWorkflowLogStatus($operationId, AssetStatus::COMPLETED->value);

            // 5. Update original TRANSFER_OFFER log to COMPLETED
            $this->updateFirstWorkflowLogStatus($operationId, AssetRequestType::TRANSFER_OFFER, AssetStatus::COMPLETED->value);

            // 6. Mark operation as completed
            $this->getOperationService()->updateOperationStatus(
                $operationId,
                \App\Enum\OperationStatus::COMPLETED
            );

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Deny/cancel the active workflow identified by operation_id.
     */
    public function denyWorkflowByOperation(int $operationId, int $userId): void
    {
        $latest = $this->getLatestWorkflowLog($operationId);
        if (!$latest) {
            throw new \RuntimeException(trans('assets.errors.no_active_workflow'));
        }
        $first = $this->getFirstWorkflowLog($operationId, AssetRequestType::from($latest['request_type']));

        $this->db->beginTransaction();
        try {
            switch ($latest['request_type']) {
                case AssetRequestType::TRANSFER_OFFER->value:
                    $this->db->prepare("UPDATE assets SET quantity = quantity + :qty, status = '" . AssetStatus::STOCKED->value . "' WHERE id = :id")
                        ->execute([':qty' => $first['quantity'], ':id' => $first['asset_id']]);
                    $this->logAction(
                        (int)$first['asset_id'], $userId, null,
                        (int)$first['initiator_id'], $first['initiator_role_context'],
                        AssetAction::DENY, (float)$first['quantity'],
                        'Transfer denied — quantity refunded',
                        $operationId, AssetRequestType::TRANSFER_OFFER, AssetStatus::DENIED, true
                    );
                    // Update the original TRANSFER_OFFER log from PENDING to DENIED
                    $this->updateFirstWorkflowLogStatus($operationId, AssetRequestType::TRANSFER_OFFER, AssetStatus::DENIED->value);
                    break;
                case AssetRequestType::DONATION->value:
                    $this->db->prepare("UPDATE assets SET quantity = quantity + :qty, status = '" . AssetStatus::STOCKED->value . "' WHERE id = :id")
                        ->execute([':qty' => $first['quantity'], ':id' => $first['asset_id']]);
                    $this->logAction(
                        (int)$first['asset_id'], (int)$first['initiator_id'], null,
                        null, null,
                        AssetAction::DENY, (float)$first['quantity'],
                        'Donation cancelled — quantity refunded',
                        $operationId, AssetRequestType::DONATION, AssetStatus::CANCELLED, false
                    );
                    // Update the original DONATION log from PENDING to CANCELLED
                    $this->updateFirstWorkflowLogStatus($operationId, AssetRequestType::DONATION, AssetStatus::CANCELLED->value);
                    // If donation was already claimed, also cancel the CLAIM log
                    if ($latest['status'] === AssetStatus::CLAIMED->value) {
                        $this->updateLatestWorkflowLogStatus($operationId, AssetStatus::CANCELLED->value);
                    }
                    break;
                case AssetRequestType::SHARED_REQUEST->value:
                    $this->logAction(
                        (int)$first['asset_id'], $userId, null,
                        (int)$first['initiator_id'], $first['initiator_role_context'],
                        AssetAction::DENY, (float)$first['quantity'],
                        'Shared request denied',
                        $operationId, AssetRequestType::SHARED_REQUEST, AssetStatus::DENIED, false
                    );
                    // Update the original SHARED_REQUEST log from PENDING to DENIED
                    $this->updateFirstWorkflowLogStatus($operationId, AssetRequestType::SHARED_REQUEST, AssetStatus::DENIED->value);
                    break;
                default:
                    throw new \RuntimeException(trans('assets.errors.unknown_workflow_type', ['type' => $latest['request_type']]));
            }
            $this->getOperationService()->updateOperationStatus(
                $operationId,
                \App\Enum\OperationStatus::CANCELLED
            );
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
        if (!$latest || $latest['status'] !== AssetStatus::CLAIMED->value) {
            throw new \RuntimeException(trans('assets.errors.not_claimed'));
        }
        $first = $this->getFirstWorkflowLog($operationId, AssetRequestType::from($latest['request_type']));
        $asset = $this->getAssetById((int)$first['asset_id']);
        if (!$asset) {
            throw new \RuntimeException(trans('assets.errors.not_found'));
        }

        // Default to source asset location if none provided
        if ($locationType === null || $locationId === null) {
            $locationType = $asset->location_type;
            $locationId = $asset->location_id;
        }

        $this->db->beginTransaction();
        try {
            if ($latest['request_type'] === AssetRequestType::TRANSFER_OFFER->value) {
                // Receiver (target of first log) confirms receipt
                $receiverId   = (int)$first['target_id'];
                $receiverRole = $first['target_role_context'];

                // 1. Log TRANSFER as PENDING first
                $this->logAction(
                    (int)$first['asset_id'], $receiverId, $receiverRole,
                    (int)$first['initiator_id'], $first['initiator_role_context'],
                    AssetAction::TRANSFER, (float)$first['quantity'],
                    'Transfer receipt confirmed',
                    $operationId, AssetRequestType::TRANSFER_OFFER, AssetStatus::PENDING, true
                );

                // 2. Add asset to receiver hangar (creates ADD log with COMPLETED)
                // is_shared is NOT inherited during transfer — receiver gets DB default (false)
                $this->addAsset(
                    $receiverId, $receiverRole,
                    $asset->reference_id, $asset->asset_type,
                    (float)$first['quantity'], $asset->quality,
                    'Transfer Receipt Confirmed', $locationType, $locationId, $operationId,
                    null,
                    (int)$first['asset_id']
                );

                // 3. Update TRANSFER log to COMPLETED
                $this->updateLatestWorkflowLogStatus($operationId, AssetStatus::COMPLETED->value);

                // 4. Update original TRANSFER_OFFER log to COMPLETED
                $this->updateFirstWorkflowLogStatus($operationId, AssetRequestType::TRANSFER_OFFER, AssetStatus::COMPLETED->value);

            } elseif ($latest['request_type'] === AssetRequestType::DONATION->value) {
                // Claimer (target of CLAIMED log) confirms receipt
                $claimerId   = (int)$latest['initiator_id'];
                $claimerRole = $latest['initiator_role_context'];

                // 1. Log TRANSFER as PENDING first
                $this->logAction(
                    (int)$first['asset_id'], (int)$first['initiator_id'], null,
                    $claimerId, $claimerRole,
                    AssetAction::TRANSFER, (float)$first['quantity'],
                    'Donation transfer confirmed',
                    $operationId, AssetRequestType::DONATION, AssetStatus::PENDING, false
                );

                // 2. Add asset to claimer hangar (creates ADD log with COMPLETED)
                // is_shared is NOT inherited during donation — receiver gets DB default (false)
                $this->addAsset(
                    $claimerId, $claimerRole,
                    $asset->reference_id, $asset->asset_type,
                    (float)$first['quantity'], $asset->quality,
                    'Donation received', $locationType, $locationId, $operationId,
                    null,
                    (int)$first['asset_id']
                );

                // 3. Update TRANSFER log to COMPLETED
                $this->updateLatestWorkflowLogStatus($operationId, AssetStatus::COMPLETED->value);

                // 4. Update original DONATION log to COMPLETED
                $this->updateFirstWorkflowLogStatus($operationId, AssetRequestType::DONATION, AssetStatus::COMPLETED->value);

            } else {
                throw new \RuntimeException(trans('assets.errors.confirm_transfer_not_applicable', ['type' => $latest['request_type']]));
            }
            $this->getOperationService()->updateOperationStatus(
                $operationId,
                \App\Enum\OperationStatus::COMPLETED
            );
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // -------------------------------------------------------------------------
    // EVENT USE FLOW (2-phase)
    // Phase 1: useAssetInEvent()        - User requests asset usage in an EVENT operation
    //                                    (creates asset_log PENDING, no quantity change)
    // Phase 2: confirmEventAssetUse()   - Manager confirms → decrements quantity from owner
    //          denyEventAssetUse()      - Manager denies → no quantity change
    // -------------------------------------------------------------------------

    /**
     * Request to use an asset in an EVENT operation.
     *
     * If $operationId is null, a new EVENT operation is created (PENDING).
     * If $eventId is provided and a new operation is created, the event is linked
     * to the operation via EventService::assignOperationToEvent().
     *
     * Creates an asset_log with action=USE, request_type=EVENT_USE, status=PENDING.
     * The asset quantity is NOT decremented at this stage — only on manager confirmation.
     *
     * @return int The operation_id (existing or newly created)
     */
    public function useAssetInEvent(
        int $assetId,
        int $userId,
        float $quantity,
        ?int $operationId,
        ?int $eventId,
        string $notes = ''
    ): int {
        $asset = $this->getAssetById($assetId);
        if (!$asset) {
            throw new \RuntimeException(trans('assets.errors.not_found'));
        }
        if ($quantity <= 0 || $quantity > $asset->quantity) {
            throw new \RuntimeException(trans('assets.errors.event_use_quantity_exceeds'));
        }

        $operationService = $this->getOperationService();
        $eventService = $this->getEventService();

        $ownTxn = !$this->db->inTransaction();
        if ($ownTxn) {
            $this->db->beginTransaction();
        }
        try {
            if ($operationId !== null && $operationId > 0) {
                // Use existing EVENT operation — verify permission
                if (!$eventService->canUserAddToEventOperation($userId, $operationId)) {
                    throw new \RuntimeException(trans('assets.errors.event_not_participant'));
                }
            } else {
                // Create a new EVENT operation (PENDING)
                $operationId = $operationService->createAssetOperation(
                    $userId,
                    OperationType::EVENT,
                    \App\Enum\OperationStatus::PENDING,
                    $notes,
                    null,
                    $userId
                );

                // Link event if selected
                if ($eventId !== null && $eventId > 0) {
                    if (!$eventService->isUserEventParticipant($eventId, $userId)) {
                        throw new \RuntimeException(trans('assets.errors.event_not_participant'));
                    }
                    $eventService->assignOperationToEvent($eventId, $operationId);
                }
            }

            // Create the asset_log: action=USE, request_type=EVENT_USE, status=PENDING
            // initiator = requesting user, target = asset owner
            $this->logAction(
                $assetId,
                $userId,
                $asset->role_context,
                $asset->owner_id,
                $asset->role_context,
                AssetAction::USE,
                $quantity,
                $notes !== '' ? $notes : null,
                $operationId,
                AssetRequestType::EVENT_USE,
                AssetStatus::PENDING,
                false
            );

            // Get the ID of the just-inserted EVENT_USE log
            $logId = (int)$this->db->lastInsertId();

            // Award event-use credits (PENDING) if the setting is configured.
            // Two exclusion rules apply:
            //  1. UNIT_ROLE category events — the linked event's category is a
            //     personal/unit category (mirrors CreditService::calculateTotalEventCredits
            //     which skips unit-role categories). Personal/unit events never
            //     receive EVENT_USE_CREDIT rows.
            //  2. Non-personal asset context — credits are awarded ONLY when the
            //     used asset belongs to a Personal context (role_context is null
            //     or unit_role). When the asset's role_context is a system-role
            //     warehouse (storekeeper, banker, captain, merchant, admin), no
            //     credits are generated — using org-warehouse assets in events is
            //     a duty of that role, not a creditable personal activity.
            $isUnitRoleEvent = $this->isLinkedEventUnitRoleCategory($operationId, $eventId);
            $isPersonalAsset = $asset->role_context === null
                || $asset->role_context === ''
                || $asset->role_context === SystemRole::UNIT_ROLE->value;
            if (!$isUnitRoleEvent && $isPersonalAsset) {
                $eventAssetCreditValue = $this->creditService->getEventAssetCreditValue();
                if ($eventAssetCreditValue > 0 && !$this->creditService->hasEventUseCreditForLog($logId)) {
                    $creditAmount = round($eventAssetCreditValue * $quantity, 2);
                    if ($creditAmount > 0) {
                        $this->creditService->addEventUseCredit(
                            $userId,
                            $logId,
                            $creditAmount,
                            trans('credits.event_use_note', ['quantity' => $quantity]),
                            $operationId
                        );
                    }
                }
            }

            // Auto-approve: if the requesting user is also the operation manager,
            // confirm the asset use immediately (same pattern as bank transaction auto-approval).
            // For org EVENT operations (manager_role='banker', manager_user_id=NULL), a BANKER
            // acting on the operation is treated as the manager and claims the role — mirroring
            // the bank-side createEventMovement auto-confirm logic. Personal/unit events keep
            // the strict manager_user_id === userId check.
            $op = $operationService->getOperationById($operationId);
            $managerUserId = $op ? (int)($op->manager_user_id ?? 0) : 0;
            $managerRole = $op ? (string)($op->manager_role ?? '') : '';
            $isUnclaimedBankerOp = ($managerRole === SystemRole::BANKER->value && $managerUserId === 0);
            $isManager = ($managerUserId === $userId)
                || ($isUnclaimedBankerOp && user_can(SystemRole::BANKER));
            if ($isManager) {
                $this->confirmEventAssetUse($operationId, $userId, $logId);
            }

            if ($ownTxn) {
                $this->db->commit();
            }
            return $operationId;
        } catch (\Exception $e) {
            if ($ownTxn) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Determine whether the event linked to an EVENT operation is a UNIT_ROLE
     * (personal/unit) category event.
     *
     * Mirrors CreditService::calculateTotalEventCredits(): that method skips
     * categories whose `roles` JSON contains the `unit_role` sentinel when
     * computing dynamic event credits. To keep the two credit sources
     * consistent, event-use credits (EVENT_USE_CREDIT) are also skipped for
     * unit-role category events — personal/unit events never generate credit
     * rows of any kind.
     *
     * Resolution order:
     *  1. If $eventId is provided, use it directly.
     *  2. Otherwise, resolve the linked event via EventService::getEventIdByOperationId().
     *  3. Fetch the event row (EventService::getEventById) and read its `category` id.
     *  4. Delegate to EventCategoryService::isUnitRoleCategory().
     *
     * If no event can be resolved (no $eventId and the operation is not linked
     * to an event, or the event/category no longer exists), returns false —
     * i.e. keep the current behavior (award credits). The exclusion is strictly
     * about confirming a linked event is a unit-role event, not about requiring
     * an event link for an EVENT operation.
     *
     * @param int      $operationId
     * @param int|null $eventId
     * @return bool  True when the linked event's category is a unit-role category.
     */
    private function isLinkedEventUnitRoleCategory(int $operationId, ?int $eventId): bool
    {
        $resolvedEventId = $eventId;
        if ($resolvedEventId === null || $resolvedEventId <= 0) {
            $resolvedEventId = $this->getEventService()->getEventIdByOperationId($operationId);
        }
        if ($resolvedEventId === null || $resolvedEventId <= 0) {
            return false;
        }

        $event = $this->getEventService()->getEventById($resolvedEventId);
        if (!$event) {
            return false;
        }

        $categoryId = isset($event['category']) ? (int)$event['category'] : 0;
        if ($categoryId <= 0) {
            return false;
        }

        return (new \App\Service\EventCategoryService())->isUnitRoleCategory($categoryId);
    }

    /**
     * Confirm an EVENT_USE request identified by the specific asset_log ID.
     *
     * Queries the specific EVENT_USE asset_log by ID, decrements the quantity from
     * the asset owner, and sets that log's status to COMPLETED.
     */
    public function confirmEventAssetUse(int $operationId, int $managerId, int $assetLogId): void
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM asset_logs WHERE id = :id AND operation_id = :op AND request_type = :rt"
        );
        $stmt->execute([
            ':id' => $assetLogId,
            ':op' => $operationId,
            ':rt' => AssetRequestType::EVENT_USE->value,
        ]);
        $first = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$first) {
            throw new \RuntimeException(trans('assets.errors.no_active_workflow'));
        }
        if ($first['status'] !== AssetStatus::PENDING->value) {
            throw new \RuntimeException(trans('assets.errors.no_active_workflow'));
        }

        $assetId = (int)$first['asset_id'];
        $quantity = (float)$first['quantity'];
        $asset = $this->getAssetById($assetId);
        if (!$asset) {
            throw new \RuntimeException(trans('assets.errors.not_found'));
        }
        if ($quantity > $asset->quantity) {
            throw new \RuntimeException(trans('assets.errors.insufficient_quantity'));
        }

        $ownTxn = !$this->db->inTransaction();
        if ($ownTxn) {
            $this->db->beginTransaction();
        }
        try {
            // Decrement quantity from the owner
            $this->db->prepare('UPDATE assets SET quantity = quantity - :qty WHERE id = :id')
                ->execute([':qty' => $quantity, ':id' => $assetId]);
            // Set status to EMPTY if quantity reaches 0
            $this->db->prepare("UPDATE assets SET quantity = 0, status = '" . AssetStatus::EMPTY->value . "' WHERE quantity <= 0 AND id = :id")
                ->execute([':id' => $assetId]);

            // Update the EVENT_USE log status to COMPLETED (no new log created —
            // the action stays USE, only the status changes, like transaction approval)
            $this->db->prepare("UPDATE asset_logs SET status = :status WHERE id = :id")
                ->execute([':status' => AssetStatus::COMPLETED->value, ':id' => $assetLogId]);

            // Confirm the PENDING EVENT_USE_CREDIT row for this asset log
            $this->confirmPendingEventUseCredit($assetLogId);

            // Persist manager_user_id for org EVENT operations if not already
            // assigned — the first banker to confirm an asset use claims the
            // manager role (mirrors the bank-side transaction approval flow).
            $this->getOperationService()->assignManagerIfEmpty($operationId, $managerId);

            if ($ownTxn) {
                $this->db->commit();
            }
        } catch (\Exception $e) {
            if ($ownTxn) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Deny an EVENT_USE request identified by the specific asset_log ID.
     *
     * Deletes the asset_log record and, if no movements remain (bank_transactions,
     * asset_logs, user_credits), deletes the parent operation. The PENDING
     * EVENT_USE_CREDIT row is also deleted. No quantity change occurs.
     */
    public function denyEventAssetUse(int $operationId, int $managerId, int $assetLogId): void
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM asset_logs WHERE id = :id AND operation_id = :op AND request_type = :rt"
        );
        $stmt->execute([
            ':id' => $assetLogId,
            ':op' => $operationId,
            ':rt' => AssetRequestType::EVENT_USE->value,
        ]);
        $first = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$first) {
            throw new \RuntimeException(trans('assets.errors.no_active_workflow'));
        }
        if ($first['status'] !== AssetStatus::PENDING->value) {
            throw new \RuntimeException(trans('assets.errors.no_active_workflow'));
        }

        $ownTxn = !$this->db->inTransaction();
        if ($ownTxn) {
            $this->db->beginTransaction();
        }
        try {
            // Reject (delete) the PENDING EVENT_USE_CREDIT row before removing
            // the asset_log — the credit row is linked via source_id.
            $this->rejectPendingEventUseCredit($assetLogId);

            // Delete the EVENT_USE asset_log (AssetService owns asset_logs).
            $this->deleteAssetLog($assetLogId);

            // If no movements remain (bank_transactions, asset_logs, user_credits),
            // delete the now-empty parent operation. OperationService owns the
            // operation lifecycle decision.
            $this->getOperationService()->purgeOperationIfEmpty($operationId);

            if ($ownTxn) {
                $this->db->commit();
            }
        } catch (\Exception $e) {
            if ($ownTxn) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cancel an EVENT_USE request by the initiator.
     * Deletes the asset_log record and, if no movements remain (bank_transactions,
     * asset_logs, user_credits), deletes the parent operation. The PENDING
     * EVENT_USE_CREDIT row is also deleted. No quantity change occurs.
     * Only the log initiator can cancel.
     */
    public function cancelEventAssetUse(int $operationId, int $userId, int $assetLogId): void
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM asset_logs WHERE id = :id AND operation_id = :op AND request_type = :rt"
        );
        $stmt->execute([
            ':id' => $assetLogId,
            ':op' => $operationId,
            ':rt' => AssetRequestType::EVENT_USE->value,
        ]);
        $first = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$first) {
            throw new \RuntimeException(trans('assets.errors.no_active_workflow'));
        }
        if ($first['status'] !== AssetStatus::PENDING->value) {
            throw new \RuntimeException(trans('assets.errors.no_active_workflow'));
        }
        if ((int)$first['initiator_id'] !== $userId) {
            throw new \RuntimeException(trans('operations.errors.unauthorized'));
        }

        $ownTxn = !$this->db->inTransaction();
        if ($ownTxn) {
            $this->db->beginTransaction();
        }
        try {
            // Reject (delete) the PENDING EVENT_USE_CREDIT row before removing
            // the asset_log — the credit row is linked via source_id.
            $this->rejectPendingEventUseCredit($assetLogId);

            // Delete the EVENT_USE asset_log (AssetService owns asset_logs).
            $this->deleteAssetLog($assetLogId);

            // If no movements remain (bank_transactions, asset_logs, user_credits),
            // delete the now-empty parent operation. OperationService owns the
            // operation lifecycle decision.
            $this->getOperationService()->purgeOperationIfEmpty($operationId);

            if ($ownTxn) {
                $this->db->commit();
            }
        } catch (\Exception $e) {
            if ($ownTxn) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Claim a pending DONATION identified by operation_id.
     */
    public function claimDonationByOperation(int $operationId, int $claimerId, ?string $claimerRole): void
    {
        $log = $this->getLatestWorkflowLog($operationId);
        if (!$log || $log['request_type'] !== AssetRequestType::DONATION->value || $log['status'] !== AssetStatus::PENDING->value) {
            throw new \RuntimeException(trans('assets.errors.donation_unavailable'));
        }
        $this->logAction(
            (int)$log['asset_id'], $claimerId, $claimerRole,
            (int)$log['initiator_id'], null,
            AssetAction::CLAIM, (float)$log['quantity'], null,
            $operationId, AssetRequestType::DONATION, AssetStatus::CLAIMED, false
        );
    }

    /**
     * Cancel a claim on a donation (CLAIMED → PENDING).
     * The claim log is set to CANCELLED, and the original DONATION log reverts to PENDING.
     * The donation quantity remains deducted (still in transit).
     */
    public function cancelClaimByOperation(int $operationId, int $userId): void
    {
        $latest = $this->getLatestWorkflowLog($operationId);
        if (!$latest || $latest['request_type'] !== AssetRequestType::DONATION->value || $latest['status'] !== AssetStatus::CLAIMED->value) {
            throw new \RuntimeException(trans('assets.errors.no_claim_to_cancel'));
        }

        $this->db->beginTransaction();
        try {
            // Mark the CLAIM log as CANCELLED
            $this->updateLatestWorkflowLogStatus($operationId, AssetStatus::CANCELLED->value);

            // Revert the original DONATION log back to PENDING
            $this->updateFirstWorkflowLogStatus($operationId, AssetRequestType::DONATION, AssetStatus::PENDING->value);

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Confirm shared asset availability (PENDING → AVAILABLE) identified by operation_id.
     * Optionally allows the owner to modify the confirmed quantity.
     */
    public function confirmSharedAvailabilityByOperation(int $operationId, int $ownerId, ?string $ownerRole, ?float $confirmedQuantity = null): void
    {
        $log = $this->getLatestWorkflowLog($operationId);
        if (!$log || $log['request_type'] !== AssetRequestType::SHARED_REQUEST->value || $log['status'] !== AssetStatus::PENDING->value) {
            throw new \RuntimeException(trans('assets.errors.shared_not_pending'));
        }
        $asset = $this->getAssetById((int)$log['asset_id']);
        // Normalize null vs empty string for role_context comparison
        $normalizedOwnerRole = $ownerRole === '' ? null : $ownerRole;
        if (!$asset || $asset->owner_id !== $ownerId || $asset->role_context !== $normalizedOwnerRole) {
            throw new \RuntimeException(trans('assets.errors.not_asset_owner'));
        }

        // If owner wants to modify the quantity, update the first SHARED_REQUEST log
        $finalQuantity = (float)$log['quantity'];
        if ($confirmedQuantity !== null) {
            if ($confirmedQuantity <= 0 || $confirmedQuantity > $asset->quantity) {
                throw new \RuntimeException(trans('assets.errors.invalid_confirmed_quantity'));
            }
            $this->updateSharedRequestQuantity($operationId, $ownerId, $normalizedOwnerRole, $confirmedQuantity);
            $finalQuantity = $confirmedQuantity;
        } else {
            if ($asset->quantity < $finalQuantity) {
                throw new \RuntimeException(trans('assets.errors.insufficient_quantity'));
            }
        }

        $this->logAction(
            (int)$log['asset_id'], $ownerId, $ownerRole,
            (int)$log['initiator_id'], $log['initiator_role_context'],
            AssetAction::APPROVE, $finalQuantity,
            'Availability confirmed, awaiting requester receipt',
            $operationId, AssetRequestType::SHARED_REQUEST, AssetStatus::AVAILABLE, false
        );
    }

    /**
     * Confirm shared asset receipt (AVAILABLE → COMPLETED) identified by operation_id.
     * If $useImmediately is true, the asset is consumed without creating a new hangar entry.
     * If $useImmediately is false (warehouse transfer), the asset is transferred to the requester's hangar.
     */
    public function confirmSharedReceiptByOperation(int $operationId, int $requesterId, ?string $requesterRole, bool $useImmediately, ?string $locationType, ?int $locationId): void
    {
        $latest = $this->getLatestWorkflowLog($operationId);
        if (!$latest || $latest['request_type'] !== AssetRequestType::SHARED_REQUEST->value || $latest['status'] !== AssetStatus::AVAILABLE->value) {
            throw new \RuntimeException(trans('assets.errors.shared_not_available'));
        }
        $first = $this->getFirstWorkflowLog($operationId, AssetRequestType::SHARED_REQUEST);
        $normalizedRequesterRole = $requesterRole === '' ? null : $requesterRole;
        if ((int)$first['initiator_id'] !== $requesterId || $first['initiator_role_context'] !== $normalizedRequesterRole) {
            throw new \RuntimeException(trans('assets.errors.unauthorized'));
        }
        $asset = $this->getAssetById((int)$first['asset_id']);
        if (!$asset || $asset->quantity < (float)$first['quantity']) {
            throw new \RuntimeException(trans('assets.errors.quantity_no_longer_sufficient'));
        }

        // Default to source asset location if none provided (for warehouse transfer)
        if (!$useImmediately && ($locationType === null || $locationId === null)) {
            $locationType = $asset->location_type;
            $locationId = $asset->location_id;
        }

        $this->db->beginTransaction();
        try {
            // Deduct quantity from the shared asset (owner's asset)
            $this->db->prepare('UPDATE assets SET quantity = quantity - :qty WHERE id = :id')
                ->execute([':qty' => $first['quantity'], ':id' => $first['asset_id']]);
            $this->db->prepare("UPDATE assets SET quantity = 0, status = '" . AssetStatus::EMPTY->value . "' WHERE quantity <= 0 AND id = :id")
                ->execute([':id' => $first['asset_id']]);

            if ($useImmediately) {
                // Use immediately: no new asset created, just log the transfer as completed
                $this->logAction(
                    (int)$first['asset_id'],
                    (int)$first['target_id'], $first['target_role_context'],
                    $requesterId, $requesterRole,
                    AssetAction::TRANSFER, (float)$first['quantity'],
                    'Shared asset used immediately',
                    $operationId, AssetRequestType::SHARED_REQUEST, AssetStatus::COMPLETED, false
                );
            } else {
                // Warehouse transfer: create a new asset in the requester's hangar
                // 1. Log TRANSFER as PENDING first
                $this->logAction(
                    (int)$first['asset_id'],
                    (int)$first['target_id'], $first['target_role_context'],
                    $requesterId, $requesterRole,
                    AssetAction::TRANSFER, (float)$first['quantity'],
                    'Shared asset receipt confirmed',
                    $operationId, AssetRequestType::SHARED_REQUEST, AssetStatus::PENDING, false
                );

                // 2. Add asset to requester hangar (creates ADD log with COMPLETED)
                $this->addAsset(
                    $requesterId, $requesterRole,
                    $asset->reference_id, $asset->asset_type,
                    (float)$first['quantity'], $asset->quality,
                    'Shared asset received', $locationType, $locationId, $operationId,
                    $asset->is_shared,
                    (int)$first['asset_id']
                );

                // 3. Update TRANSFER log to COMPLETED
                $this->updateLatestWorkflowLogStatus($operationId, AssetStatus::COMPLETED->value);
            }

            // 4. Update original SHARED_REQUEST log to COMPLETED
            $this->updateFirstWorkflowLogStatus($operationId, AssetRequestType::SHARED_REQUEST, AssetStatus::COMPLETED->value);

            $this->getOperationService()->updateOperationStatus(
                $operationId,
                \App\Enum\OperationStatus::COMPLETED
            );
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
            $sql .= "AND a.status != '" . AssetStatus::EMPTY->value . "' ";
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
            $sql .= "AND a.status != '" . AssetStatus::EMPTY->value . "' ";
        }
        $sql .= "ORDER BY u.username ASC, a.updated_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':roleContext', $roleContext);
        $stmt->execute();
        return array_map(fn($row) => new Asset($row), $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * Get price for a specific asset from asset_price table.
     * Returns a default AssetPrice (0 auec, 0 credits) if no price is configured yet.
     * @return AssetPrice
     */
    public function getAssetPriceForAsset(AssetType $type, int $referenceId): AssetPrice
    {
        $sql = "SELECT * FROM asset_price WHERE type = :type AND reference_id = :referenceId";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':type', $type->value);
        $stmt->bindValue(':referenceId', $referenceId, \PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            // No price configured yet — return default of 0 (owner should provide a price)
            return new AssetPrice([
                'id' => 0,
                'type' => $type->value,
                'reference_id' => $referenceId,
                'auec' => 0,
                'credits' => 0,
                'payment_method' => 'none',
            ]);
        }
        return new AssetPrice($row);
    }

    /**
     * Get all asset prices, indexed by "{type}_{referenceId}".
     * Assets without a configured price are not included; callers should
     * treat a missing key as a default of 0 for both auec and credits.
     * @return array<string, AssetPrice>
     */
    /**
     * Insert or update a price for a given asset reference (Item/Commodity).
     * Uses UPSERT (ON CONFLICT) on the unique (type, reference_id) constraint.
     */
    public function upsertAssetPrice(AssetType $type, int $referenceId, ?int $auec, ?int $credits, string $paymentMethod = 'none'): AssetPrice
    {
        $sql = "INSERT INTO asset_price (type, reference_id, auec, credits, payment_method)
                VALUES (:type, :referenceId, :auec, :credits, :paymentMethod)
                ON CONFLICT (type, reference_id)
                DO UPDATE SET auec = EXCLUDED.auec, credits = EXCLUDED.credits, payment_method = EXCLUDED.payment_method
                RETURNING *";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':type', $type->value);
        $stmt->bindValue(':referenceId', $referenceId, \PDO::PARAM_INT);
        $stmt->bindValue(':auec', $auec, $auec === null ? \PDO::PARAM_NULL : \PDO::PARAM_INT);
        $stmt->bindValue(':credits', $credits, $credits === null ? \PDO::PARAM_NULL : \PDO::PARAM_INT);
        $stmt->bindValue(':paymentMethod', $paymentMethod, \PDO::PARAM_STR);
        $stmt->execute();
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return new AssetPrice($row);
    }

    public function getAllAssetPrices(): array
    {
        $sql = "SELECT * FROM asset_price";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $prices = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $price = new AssetPrice($row);
            $prices[$price->type->value . '_' . $price->reference_id] = $price;
        }
        return $prices;
    }

    // -----------------------------------------------------------------------
    // Merchant price methods (per-asset, keyed on assets.id — no quality
    // multiplier; the configured price is final).
    // -----------------------------------------------------------------------

    /**
     * Get the merchant price for a specific asset.
     * Returns a default MerchantPrice (0 auec) if no price is configured yet.
     */
    public function getMerchantPriceForAsset(int $assetId): MerchantPrice
    {
        $sql = "SELECT * FROM merchant_price WHERE asset_id = :assetId";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':assetId', $assetId, \PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            return new MerchantPrice([
                'id' => 0,
                'asset_id' => $assetId,
                'auec' => 0,
            ]);
        }
        return new MerchantPrice($row);
    }

    /**
     * Insert or update the merchant aUEC price for a given asset.
     * Uses UPSERT (ON CONFLICT) on the unique (asset_id) constraint.
     */
    public function upsertMerchantPrice(int $assetId, ?int $auec): MerchantPrice
    {
        $sql = "INSERT INTO merchant_price (asset_id, auec)
                VALUES (:assetId, :auec)
                ON CONFLICT (asset_id)
                DO UPDATE SET auec = EXCLUDED.auec
                RETURNING *";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':assetId', $assetId, \PDO::PARAM_INT);
        $stmt->bindValue(':auec', $auec, $auec === null ? \PDO::PARAM_NULL : \PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return new MerchantPrice($row);
    }

    /**
     * Get all merchant prices, indexed by asset_id.
     * Assets without a configured price are not included; callers should
     * treat a missing key as a default of 0 auec.
     * @return array<int, MerchantPrice>
     */
    public function getAllMerchantPrices(): array
    {
        $sql = "SELECT * FROM merchant_price";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $prices = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $price = new MerchantPrice($row);
            $prices[$price->asset_id] = $price;
        }
        return $prices;
    }

    /**
     * Get pending workflow operations (PENDING state) involving a specific role context
     * as initiator or target. Used by the role-view to show a "Pending Operations" section.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPendingOperationsForRole(string $roleContext): array
    {
        $assetTypes = "'" . implode("','", OperationType::getAssetTypes()) . "'";
        $sql = "WITH latest_status AS (
                    SELECT DISTINCT ON (operation_id) *
                    FROM asset_logs
                    WHERE status != '" . AssetStatus::CANCELLED->value . "'
                    ORDER BY operation_id, id DESC
                )
                SELECT
                    ls.*,
                    o.type         AS operation_type,
                    ui.username    AS initiator_username,
                    ut.username    AS target_username
                FROM operations o
                LEFT JOIN latest_status ls ON ls.operation_id = o.id
                LEFT JOIN users ui ON ui.id = ls.initiator_id
                LEFT JOIN users ut ON ut.id = ls.target_id
                WHERE o.status = '" . OperationStatus::PENDING->value . "'
                  AND o.type IN (" . $assetTypes . ")
                  AND EXISTS (SELECT 1 FROM asset_logs al WHERE al.operation_id = o.id AND al.status != '" . AssetStatus::CANCELLED->value . "')
                  AND (
                    EXISTS (SELECT 1 FROM asset_logs al WHERE al.operation_id = o.id AND (al.initiator_role_context = :role OR al.target_role_context = :role))
                    OR (o.type = '" . OperationType::ASSET_DONATION->value . "' AND (o.manager_role IS NULL OR o.manager_role = '" . SystemRole::UNIT_ROLE->value . "'))
                  )
                ORDER BY ls.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':role', $roleContext);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Get PENDING and CLAIMED operations visible to a user in their personal hangar.
     * A user sees operations where:
     * - They are the manager (manager_user_id = user AND (manager_role IS NULL OR manager_role = 'unit_role'))
     * - OR they appear in asset_logs as initiator/target with null or UNIT_ROLE role context
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPendingOperationsForPersonal(int $userId): array
    {
        $assetTypes = "'" . implode("','", OperationType::getAssetTypes()) . "'";
        $sql = "WITH latest_status AS (
                    SELECT DISTINCT ON (operation_id) *
                    FROM asset_logs
                    WHERE status != '" . AssetStatus::CANCELLED->value . "'
                    ORDER BY operation_id, id DESC
                )
                SELECT
                    ls.*,
                    o.type              AS operation_type,
                    o.manager_user_id,
                    o.manager_role,
                    mu.username         AS manager_username,
                    ui.username         AS initiator_username,
                    ut.username         AS target_username,
                    a.asset_type,
                    a.reference_id,
                    a.quality,
                    a.location_type,
                    a.location_id,
                    COALESCE(it.name, cm.name) AS asset_name
                FROM operations o
                LEFT JOIN latest_status ls ON ls.operation_id = o.id
                LEFT JOIN users mu ON mu.id = o.manager_user_id
                LEFT JOIN users ui ON ui.id = ls.initiator_id
                LEFT JOIN users ut ON ut.id = ls.target_id
                LEFT JOIN assets a ON a.id = ls.asset_id
                LEFT JOIN scw_items it ON a.asset_type = '" . AssetType::ITEM->value . "' AND it.id = a.reference_id
                LEFT JOIN scw_commodities cm ON a.asset_type = '" . AssetType::COMMODITY->value . "' AND cm.id = a.reference_id
                WHERE o.status = '" . OperationStatus::PENDING->value . "'
                  AND o.type IN (" . $assetTypes . ")
                  AND EXISTS (SELECT 1 FROM asset_logs al WHERE al.operation_id = o.id AND al.status != '" . AssetStatus::CANCELLED->value . "')
                  AND (
                    o.manager_user_id = :user_id1 AND (o.manager_role IS NULL OR o.manager_role = '" . SystemRole::UNIT_ROLE->value . "')
                    OR EXISTS (SELECT 1 FROM asset_logs al WHERE al.operation_id = o.id AND al.initiator_id = :user_id2 AND (al.initiator_role_context IS NULL OR al.initiator_role_context = '" . SystemRole::UNIT_ROLE->value . "'))
                    OR EXISTS (SELECT 1 FROM asset_logs al WHERE al.operation_id = o.id AND al.target_id = :user_id3 AND (al.target_role_context IS NULL OR al.target_role_context = '" . SystemRole::UNIT_ROLE->value . "'))
                  )
                ORDER BY ls.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':user_id1', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':user_id2', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':user_id3', $userId, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Get PENDING and CLAIMED operations visible to a user in a role-context hangar.
     * A user sees operations where:
     * - They are the manager for that role (manager_user_id = user AND manager_role = role)
     * - OR they appear in asset_logs as initiator/target with that role context
     * - PLUS (when $includeClaimableDonations is true): PENDING DONATION operations with
     *   no specific role manager (claimable by any system-role holder)
     *
     * The donation clause is excluded for squad-view (UNIT_ROLE user viewing the
     * Captain hangar) since those viewers cannot claim donations as that role.
     *
     * @param bool $includeClaimableDonations Whether to include the unscoped pending-donation branch.
     * @return array<int, array<string, mixed>>
     */
    public function getPendingOperationsForRoleContext(string $roleContext, int $userId, bool $includeClaimableDonations = true): array
    {
        $assetTypes = "'" . implode("','", OperationType::getAssetTypes()) . "'";
        $donationClause = $includeClaimableDonations
            ? "\n                    OR (o.type = '" . OperationType::ASSET_DONATION->value . "' AND (o.manager_role IS NULL OR o.manager_role = '" . SystemRole::UNIT_ROLE->value . "'))"
            : '';
        $sql = "WITH latest_status AS (
                    SELECT DISTINCT ON (operation_id) *
                    FROM asset_logs
                    WHERE status != '" . AssetStatus::CANCELLED->value . "'
                    ORDER BY operation_id, id DESC
                )
                SELECT
                    ls.*,
                    o.type              AS operation_type,
                    o.manager_user_id,
                    o.manager_role,
                    mu.username         AS manager_username,
                    ui.username         AS initiator_username,
                    ut.username         AS target_username,
                    a.asset_type,
                    a.reference_id,
                    a.quality,
                    a.location_type,
                    a.location_id,
                    COALESCE(it.name, cm.name) AS asset_name
                FROM operations o
                LEFT JOIN latest_status ls ON ls.operation_id = o.id
                LEFT JOIN users mu ON mu.id = o.manager_user_id
                LEFT JOIN users ui ON ui.id = ls.initiator_id
                LEFT JOIN users ut ON ut.id = ls.target_id
                LEFT JOIN assets a ON a.id = ls.asset_id
                LEFT JOIN scw_items it ON a.asset_type = '" . AssetType::ITEM->value . "' AND it.id = a.reference_id
                LEFT JOIN scw_commodities cm ON a.asset_type = '" . AssetType::COMMODITY->value . "' AND cm.id = a.reference_id
                WHERE o.status = '" . OperationStatus::PENDING->value . "'
                  AND o.type IN (" . $assetTypes . ")
                  AND EXISTS (SELECT 1 FROM asset_logs al WHERE al.operation_id = o.id AND al.status != '" . AssetStatus::CANCELLED->value . "')
                  AND (
                    (o.manager_role = :role AND (o.manager_user_id = :user_id1 OR o.manager_user_id IS NULL))
                    OR EXISTS (SELECT 1 FROM asset_logs al WHERE al.operation_id = o.id AND al.initiator_id = :user_id2 AND al.initiator_role_context = :role)
                    OR EXISTS (SELECT 1 FROM asset_logs al WHERE al.operation_id = o.id AND al.target_id = :user_id3 AND al.target_role_context = :role)" . $donationClause . "
                  )
                ORDER BY ls.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':user_id1', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':user_id2', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':user_id3', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':role', $roleContext);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Get ALL PENDING and CLAIMED operations (admin view).
     * Returns every active asset operation regardless of role context.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAllPendingOperations(): array
    {
        $assetTypes = "'" . implode("','", OperationType::getAssetTypes()) . "'";
        $sql = "WITH latest_status AS (
                    SELECT DISTINCT ON (operation_id) *
                    FROM asset_logs
                    WHERE status != '" . AssetStatus::CANCELLED->value . "'
                    ORDER BY operation_id, id DESC
                )
                SELECT
                    ls.*,
                    o.type              AS operation_type,
                    o.manager_user_id,
                    o.manager_role,
                    mu.username         AS manager_username,
                    ui.username         AS initiator_username,
                    ut.username         AS target_username,
                    a.asset_type,
                    a.reference_id,
                    a.quality,
                    a.location_type,
                    a.location_id,
                    COALESCE(it.name, cm.name) AS asset_name
                FROM operations o
                LEFT JOIN latest_status ls ON ls.operation_id = o.id
                LEFT JOIN users mu ON mu.id = o.manager_user_id
                LEFT JOIN users ui ON ui.id = ls.initiator_id
                LEFT JOIN users ut ON ut.id = ls.target_id
                LEFT JOIN assets a ON a.id = ls.asset_id
                LEFT JOIN scw_items it ON a.asset_type = '" . AssetType::ITEM->value . "' AND it.id = a.reference_id
                LEFT JOIN scw_commodities cm ON a.asset_type = '" . AssetType::COMMODITY->value . "' AND cm.id = a.reference_id
                WHERE o.status = '" . OperationStatus::PENDING->value . "'
                  AND o.type IN (" . $assetTypes . ")
                  AND EXISTS (SELECT 1 FROM asset_logs al WHERE al.operation_id = o.id AND al.status != '" . AssetStatus::CANCELLED->value . "')
                ORDER BY ls.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    // ==================================================================
    //  ASSET PURCHASE WORKFLOW (BANKER hangar → user, paid with aUEC/credits)
    //  Phases: 1) request  2) owner approves availability+price
    //          3) user confirms receipt  3a) auto-complete if no aUEC
    //          4) banker confirms aUEC payment receipt
    // ==================================================================

    /**
     * Phase 1 — User requests to purchase an asset from the BANKER hangar.
     *
     * Creates an ASSET_PURCHASE operation (PENDING), a BUY asset_log,
     * a PENDING credit spend row (if paying with credits), and a PENDING
     * bank transaction (if paying with aUEC).
     *
     * @return int Operation ID
     */
    public function purchaseAsset(
        int $assetId,
        int $requesterId,
        ?string $requesterRole,
        float $quantity,
        ?string $notes,
        bool $payWithCredits,
        bool $payWithAuec
    ): int {
        $asset = $this->getAssetById($assetId);
        if (!$asset) {
            throw new \Exception(trans('assets.errors.not_found'));
        }
        if ($asset->role_context !== SystemRole::BANKER->value) {
            throw new \Exception(trans('assets.errors.not_banker_asset'));
        }
        if ($quantity > $asset->quantity || $quantity <= 0) {
            throw new \Exception(trans('assets.errors.invalid_request_quantity'));
        }
        if (!$payWithCredits && !$payWithAuec) {
            throw new \Exception(trans('assets.errors.no_payment_method'));
        }

        $price = $this->getAssetPriceForAsset($asset->asset_type, $asset->reference_id);
        $auecUnit = (int)($price->auec ?? 0);
        $creditsUnit = (int)($price->credits ?? 0);

        // Apply quality multiplier to both aUEC and credits unit prices
        $qualityMultiplier = self::calculateQualityMultiplier($asset->quality);

        $creditCost = 0.0;
        $auecCost = 0;

        if ($payWithCredits) {
            $creditCost = round($creditsUnit * $qualityMultiplier * $quantity, 2);
            if ($creditCost > 0 && !$this->creditService->hasSufficientCredits($requesterId, $creditCost)) {
                throw new \Exception(trans('credits.insufficient'));
            }
        }
        if ($payWithAuec) {
            $auecCost = (int)round($auecUnit * $qualityMultiplier * $quantity);
        }

        $this->db->beginTransaction();
        try {
            $operationService = $this->getOperationService();
            $operationId = $operationService->createAssetOperation(
                $requesterId,
                OperationType::ASSET_PURCHASE,
                OperationStatus::PENDING,
                $notes ?? 'Asset purchase request',
                $asset->role_context,
                $asset->owner_id
            );

            $this->logAction(
                $assetId,
                $requesterId,
                $requesterRole,
                $asset->owner_id,
                $asset->role_context,
                AssetAction::BUY,
                $quantity,
                $notes,
                $operationId,
                AssetRequestType::PURCHASE,
                AssetStatus::PENDING,
                false
            );

            if ($payWithCredits && $creditCost > 0) {
                $this->creditService->spendCredits(
                    $requesterId,
                    $creditCost,
                    \App\Enum\CreditSourceType::ASSET_PURCHASE->value,
                    $operationId,
                    trans('credits.asset_purchase_note', ['quantity' => $quantity, 'asset' => $asset->name ?? '']),
                    $operationId
                );
            }

            if ($payWithAuec && $auecCost > 0) {
                $transactionService = $this->getTransactionService();
                $transactionService->createTransaction(
                    $requesterId,
                    \App\Enum\TransactionType::ASSET_PURCHASE,
                    $auecCost,
                    '+',
                    $notes ?? trans('assets.purchase_title'),
                    \App\Enum\TransactionStatus::PENDING,
                    $asset->owner_id,
                    SystemRole::BANKER,
                    $requesterRole !== null ? SystemRole::tryFrom($requesterRole) : null,
                    $operationId
                );
            }

            $this->db->commit();

            // ── Self-purchase auto-confirm ──────────────────────────────
            // When the BANKER buys from their own warehouse (requester is the
            // same user who owns the asset), Phase 2 (availability) and Phase 4
            // (aUEC payment) are auto-confirmed — the banker is both buyer and
            // seller.  Only Phase 3 (receipt confirmation) remains manual.
            //
            // This mirrors the donation auto-confirm pattern used in
            // OperationService::approveOperationAndTransactions() where the
            // manager creating the transaction auto-confirms it.
            if ($requesterId === $asset->owner_id) {
                $this->autoConfirmSelfPurchase(
                    $operationId,
                    $asset,
                    $quantity,
                    $auecUnit,
                    $creditsUnit
                );
            }

            return $operationId;
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Auto-confirm Phase 2 (availability) and Phase 4 (aUEC payment) for a
     * self-purchase — when the BANKER buys from their own warehouse.
     *
     * - Phase 2: calls approvePurchaseByOwner() with the original requested
     *   quantity and the base unit prices (no price/quantity changes).
     * - Phase 4: confirms the PENDING aUEC transaction (if any) via
     *   OperationService::approveOperationAndTransactions().  The operation
     *   stays PENDING because Phase 3 (receipt) hasn't happened yet — it will
     *   be completed in confirmPurchaseReceipt() when the user confirms
     *   receipt and no PENDING aUEC transaction remains.
     *
     * Credits remain PENDING until Phase 3, consistent with the normal flow
     * (confirmPurchaseReceipt confirms them).
     *
     * @param int      $operationId  The purchase operation ID
     * @param Asset    $asset        The source BANKER asset
     * @param float    $quantity     The requested quantity
     * @param int      $auecUnit     Base aUEC unit price (before quality multiplier)
     * @param int      $creditsUnit  Base credits unit price (before quality multiplier)
     */
    private function autoConfirmSelfPurchase(
        int $operationId,
        Asset $asset,
        float $quantity,
        int $auecUnit,
        int $creditsUnit
    ): void {
        // Phase 2 — auto-confirm availability with original quantity and prices
        $this->approvePurchaseByOwner(
            $operationId,
            $asset->owner_id,
            $quantity,
            $auecUnit > 0 ? $auecUnit : null,
            $creditsUnit > 0 ? $creditsUnit : null,
            trans('assets.self_purchase_auto_confirmed')
        );

        // Phase 4 — auto-confirm the PENDING aUEC transaction (if any).
        // The banker doesn't pay aUEC to themselves, so we confirm/skip it.
        $pendingTx = $this->findPendingAuecTransactionForOperation($operationId);
        if ($pendingTx) {
            $operationService = $this->getOperationService();
            $operationService->approveOperationAndTransactions(
                (int)$pendingTx['id'],
                $asset->owner_id,
                SystemRole::BANKER,
                0
            );
        }
    }

    /**
     * Find the PENDING aUEC bank transaction for an asset purchase operation.
     * Returns the transaction row as array, or null.
     *
     * @return array<string, mixed>|null
     */
    private function findPendingAuecTransactionForOperation(int $operationId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM bank_transactions
             WHERE operation_id = :op
               AND transaction_type = :type
               AND status = :pending
             ORDER BY id ASC LIMIT 1"
        );
        $stmt->execute([
            ':op' => $operationId,
            ':type' => \App\Enum\TransactionType::ASSET_PURCHASE->value,
            ':pending' => \App\Enum\TransactionStatus::PENDING->value,
        ]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Check whether an asset purchase operation has any PENDING aUEC transaction.
     */
    private function hasPendingAuecTransaction(int $operationId): bool
    {
        return $this->findPendingAuecTransactionForOperation($operationId) !== null;
    }

    /**
     * Find the PENDING CROSS_ORG_SALE bank transaction for a seller's sale operation.
     * Returns the transaction row as array, or null.
     *
     * @return array<string, mixed>|null
     */
    private function findPendingSaleTransactionForOperation(int $operationId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM bank_transactions
             WHERE operation_id = :op
               AND transaction_type = :type
               AND status = :pending
             ORDER BY id ASC LIMIT 1"
        );
        $stmt->execute([
            ':op' => $operationId,
            ':type' => \App\Enum\TransactionType::CROSS_ORG_SALE->value,
            ':pending' => \App\Enum\TransactionStatus::PENDING->value,
        ]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Phase 2 — BANKER/owner confirms availability and sets/updates the price.
     *
     * - Updates asset_price if auec/credits changed or were missing
     * - Creates or updates the PENDING aUEC transaction if amount changed
     * - Recreates the PENDING credit row if the credit cost changed
     * - Moves the workflow log from PENDING → AVAILABLE
     */
    public function approvePurchaseByOwner(
        int $operationId,
        int $ownerId,
        float $confirmedQuantity,
        ?int $auecPrice,
        ?int $creditsPrice,
        ?string $notes
    ): void {
        $latest = $this->getLatestWorkflowLog($operationId);
        if (!$latest || $latest['request_type'] !== AssetRequestType::PURCHASE->value) {
            throw new \RuntimeException(trans('assets.errors.not_purchase'));
        }
        if ($latest['status'] !== AssetStatus::PENDING->value) {
            throw new \RuntimeException(trans('assets.errors.purchase_not_pending'));
        }

        $first = $this->getFirstWorkflowLog($operationId, AssetRequestType::PURCHASE);
        $normalizedOwnerRole = $latest['target_role_context'] === '' ? null : $latest['target_role_context'];
        if ((int)$first['target_id'] !== $ownerId || $first['target_role_context'] !== $normalizedOwnerRole) {
            throw new \RuntimeException(trans('assets.errors.owner_only_modify'));
        }

        $asset = $this->getAssetById((int)$first['asset_id']);
        if (!$asset) {
            throw new \RuntimeException(trans('assets.errors.not_found'));
        }
        if ($confirmedQuantity <= 0 || $confirmedQuantity > $asset->quantity) {
            throw new \RuntimeException(trans('assets.errors.invalid_quantity_range'));
        }

        // Validate that at least one price is set (>0) — owner must configure a price
        $auecPrice = $auecPrice ?? 0;
        $creditsPrice = $creditsPrice ?? 0;
        if ($auecPrice <= 0 && $creditsPrice <= 0) {
            throw new \RuntimeException(trans('assets.set_price_required'));
        }

        $this->db->beginTransaction();
        try {
            // 1. Upsert the asset price — preserve the existing payment_method
            //    configured by the banker (do NOT overwrite it with 'none')
            $currentPrice = $this->getAssetPriceForAsset($asset->asset_type, $asset->reference_id);
            $this->upsertAssetPrice(
                $asset->asset_type,
                $asset->reference_id,
                $auecPrice > 0 ? $auecPrice : null,
                $creditsPrice > 0 ? $creditsPrice : null,
                $currentPrice->payment_method ?? 'none'
            );

            // 2. Update the confirmed quantity on the first PURCHASE log
            $stmt = $this->db->prepare(
                "UPDATE asset_logs SET quantity = :qty
                 WHERE id = (SELECT id FROM asset_logs
                             WHERE operation_id = :op AND request_type = :rt
                             ORDER BY id ASC LIMIT 1)"
            );
            $stmt->execute([':qty' => $confirmedQuantity, ':op' => $operationId, ':rt' => AssetRequestType::PURCHASE->value]);

            // 3. Handle aUEC transaction: create or update amount
            //    The existence of a pending aUEC transaction (created in Phase 1)
            //    indicates the user chose to pay with aUEC. No need for pay_auec column.
            //    Apply quality multiplier to match Phase 1 pricing.
            $qualityMultiplier = self::calculateQualityMultiplier($asset->quality);
            $auecCost = (int)round($auecPrice * $qualityMultiplier * $confirmedQuantity);
            $existingTx = $this->findPendingAuecTransactionForOperation($operationId);
            if ($existingTx && $auecCost > 0) {
                $transactionService = $this->getTransactionService();
                if ((int)$existingTx['amount'] !== $auecCost) {
                    $transactionService->updateTransactionAmount((int)$existingTx['id'], $auecCost);
                }
            } elseif ($existingTx && $auecCost <= 0) {
                // aUEC cost became 0 — delete the pending transaction
                $this->getTransactionService()->deleteTransaction((int)$existingTx['id']);
            }
            // If no existing transaction and auecCost > 0, the user did not choose aUEC
            // in Phase 1, so we do NOT create one.

            // 4. Handle credits: if cost changed, recreate the PENDING row
            //    The existence of a pending credit row (created in Phase 1)
            //    indicates the user chose to pay with credits. No need for pay_credits column.
            //    Apply quality multiplier to match Phase 1 pricing.
            $creditCost = round($creditsPrice * $qualityMultiplier * $confirmedQuantity, 2);
            $existingCreditId = $this->findPendingCreditForOperation($operationId);
            if ($existingCreditId !== null && $creditCost > 0) {
                // Delete and recreate with new amount
                $this->creditService->rejectCredit($existingCreditId);
                $this->creditService->spendCredits(
                    (int)$first['initiator_id'],
                    $creditCost,
                    \App\Enum\CreditSourceType::ASSET_PURCHASE->value,
                    $operationId,
                    trans('credits.asset_purchase_note', ['quantity' => $confirmedQuantity, 'asset' => $asset->name ?? '']),
                    $operationId
                );
            } elseif ($existingCreditId !== null && $creditCost <= 0) {
                // Credits cost became 0 — refund the existing pending credit
                $this->creditService->rejectCredit($existingCreditId);
            }
            // If no existing credit row and creditCost > 0, the user did not choose credits
            // in Phase 1, so we do NOT create one.

            // 5. Log APPROVE and move workflow to AVAILABLE
            $this->logAction(
                (int)$first['asset_id'],
                $ownerId,
                $latest['target_role_context'],
                (int)$first['initiator_id'],
                $first['initiator_role_context'],
                AssetAction::APPROVE,
                $confirmedQuantity,
                $notes,
                $operationId,
                AssetRequestType::PURCHASE,
                AssetStatus::AVAILABLE,
                false
            );

            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Phase 3 — Requester confirms receipt of the purchased asset.
     *
     * - Deducts quantity from the BANKER asset
     * - If useImmediately: logs TRANSFER COMPLETED, no new asset
     * - If location selected: creates asset in requester hangar via addAsset()
     * - Confirms the PENDING credit row
     * - If no PENDING aUEC transaction: completes the operation (Phase 3a)
     * - If PENDING aUEC transaction exists: operation stays PENDING for Phase 4
     */
    public function confirmPurchaseReceipt(
        int $operationId,
        int $requesterId,
        bool $useImmediately,
        ?string $locationType,
        ?int $locationId
    ): void {
        $latest = $this->getLatestWorkflowLog($operationId);
        if (!$latest || $latest['request_type'] !== AssetRequestType::PURCHASE->value) {
            throw new \RuntimeException(trans('assets.errors.not_purchase'));
        }
        if ($latest['status'] !== AssetStatus::AVAILABLE->value) {
            throw new \RuntimeException(trans('assets.errors.purchase_not_available'));
        }

        $first = $this->getFirstWorkflowLog($operationId, AssetRequestType::PURCHASE);
        $normalizedRequesterRole = $first['initiator_role_context'] === '' ? null : $first['initiator_role_context'];
        if ((int)$first['initiator_id'] !== $requesterId) {
            throw new \RuntimeException(trans('assets.errors.unauthorized'));
        }

        $asset = $this->getAssetById((int)$first['asset_id']);
        if (!$asset || $asset->quantity < (float)$first['quantity']) {
            throw new \RuntimeException(trans('assets.errors.quantity_no_longer_sufficient'));
        }

        // Default to source asset location if none provided
        if (!$useImmediately && ($locationType === null || $locationId === null)) {
            $locationType = $asset->location_type;
            $locationId = $asset->location_id;
        }

        $this->db->beginTransaction();
        try {
            // 1. Deduct quantity from the BANKER asset
            $this->db->prepare('UPDATE assets SET quantity = quantity - :qty WHERE id = :id')
                ->execute([':qty' => $first['quantity'], ':id' => $first['asset_id']]);
            $this->db->prepare("UPDATE assets SET quantity = 0, status = '" . AssetStatus::EMPTY->value . "' WHERE quantity <= 0 AND id = :id")
                ->execute([':id' => $first['asset_id']]);

            if ($useImmediately) {
                $this->logAction(
                    (int)$first['asset_id'],
                    (int)$first['target_id'],
                    $first['target_role_context'],
                    $requesterId,
                    $normalizedRequesterRole,
                    AssetAction::TRANSFER,
                    (float)$first['quantity'],
                    'Purchased asset used immediately',
                    $operationId,
                    AssetRequestType::PURCHASE,
                    AssetStatus::COMPLETED,
                    false
                );
            } else {
                // Log TRANSFER as PENDING first
                $this->logAction(
                    (int)$first['asset_id'],
                    (int)$first['target_id'],
                    $first['target_role_context'],
                    $requesterId,
                    $normalizedRequesterRole,
                    AssetAction::TRANSFER,
                    (float)$first['quantity'],
                    'Purchased asset receipt confirmed',
                    $operationId,
                    AssetRequestType::PURCHASE,
                    AssetStatus::PENDING,
                    false
                );

                // Add asset to requester hangar
                $this->addAsset(
                    $requesterId,
                    $normalizedRequesterRole,
                    $asset->reference_id,
                    $asset->asset_type,
                    (float)$first['quantity'],
                    $asset->quality,
                    'Purchased asset received',
                    $locationType,
                    $locationId,
                    $operationId,
                    false,
                    (int)$first['asset_id']
                );

                // Update TRANSFER log to COMPLETED
                $this->updateLatestWorkflowLogStatus($operationId, AssetStatus::COMPLETED->value);
            }

            // 2. Update original PURCHASE log to COMPLETED
            $this->updateFirstWorkflowLogStatus($operationId, AssetRequestType::PURCHASE, AssetStatus::COMPLETED->value);

            // 3. Confirm the PENDING credit row
            $this->confirmPendingCreditForOperation($operationId);

            // 4. Check for PENDING aUEC transaction
            $operationService = $this->getOperationService();
            if (!$this->hasPendingAuecTransaction($operationId)) {
                // Phase 3a: no aUEC payment → auto-complete
                $operationService->forceUpdateOperationStatus($operationId, OperationStatus::COMPLETED);
            }
            // else: operation stays PENDING for Phase 4 (banker confirms aUEC receipt)

            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cancel a purchase request by the requester (Phases 1-2, before receipt).
     * Refunds credits (reject PENDING row) and deletes the PENDING aUEC transaction.
     */
    public function cancelPurchaseByRequester(int $operationId, int $requesterId): void
    {
        $latest = $this->getLatestWorkflowLog($operationId);
        if (!$latest || $latest['request_type'] !== AssetRequestType::PURCHASE->value) {
            throw new \RuntimeException(trans('assets.errors.not_purchase'));
        }
        if (!in_array($latest['status'], [AssetStatus::PENDING->value, AssetStatus::AVAILABLE->value], true)) {
            throw new \RuntimeException(trans('assets.errors.purchase_cancel_invalid_state'));
        }

        $first = $this->getFirstWorkflowLog($operationId, AssetRequestType::PURCHASE);
        if ((int)$first['initiator_id'] !== $requesterId) {
            throw new \RuntimeException(trans('assets.errors.requester_only_cancel'));
        }

        $this->db->beginTransaction();
        try {
            $this->logAction(
                (int)$first['asset_id'],
                $requesterId,
                $first['initiator_role_context'],
                (int)$first['target_id'],
                $first['target_role_context'],
                AssetAction::DENY,
                (float)$first['quantity'],
                'Purchase cancelled by requester',
                $operationId,
                AssetRequestType::PURCHASE,
                AssetStatus::CANCELLED,
                false
            );
            $this->updateFirstWorkflowLogStatus($operationId, AssetRequestType::PURCHASE, AssetStatus::CANCELLED->value);

            // Refund credits
            $this->rejectPendingCreditForOperation($operationId);

            // Delete PENDING aUEC transaction
            $existingTx = $this->findPendingAuecTransactionForOperation($operationId);
            if ($existingTx) {
                $this->getTransactionService()->deleteTransaction((int)$existingTx['id']);
            }

            $this->getOperationService()->forceUpdateOperationStatus($operationId, OperationStatus::CANCELLED);
            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cancel/deny a purchase by the owner (Phases 1-2, before receipt).
     * Refunds credits and deletes the PENDING aUEC transaction.
     */
    public function cancelPurchaseByOwner(int $operationId, int $ownerId): void
    {
        $latest = $this->getLatestWorkflowLog($operationId);
        if (!$latest || $latest['request_type'] !== AssetRequestType::PURCHASE->value) {
            throw new \RuntimeException(trans('assets.errors.not_purchase'));
        }
        if (!in_array($latest['status'], [AssetStatus::PENDING->value, AssetStatus::AVAILABLE->value], true)) {
            throw new \RuntimeException(trans('assets.errors.purchase_cancel_invalid_state'));
        }

        $first = $this->getFirstWorkflowLog($operationId, AssetRequestType::PURCHASE);
        if ((int)$first['target_id'] !== $ownerId) {
            throw new \RuntimeException(trans('assets.errors.owner_only_deny'));
        }

        $this->db->beginTransaction();
        try {
            $this->logAction(
                (int)$first['asset_id'],
                $ownerId,
                $first['target_role_context'],
                (int)$first['initiator_id'],
                $first['initiator_role_context'],
                AssetAction::DENY,
                (float)$first['quantity'],
                'Purchase denied by owner',
                $operationId,
                AssetRequestType::PURCHASE,
                AssetStatus::DENIED,
                false
            );
            $this->updateFirstWorkflowLogStatus($operationId, AssetRequestType::PURCHASE, AssetStatus::DENIED->value);

            // Refund credits
            $this->rejectPendingCreditForOperation($operationId);

            // Delete PENDING aUEC transaction
            $existingTx = $this->findPendingAuecTransactionForOperation($operationId);
            if ($existingTx) {
                $this->getTransactionService()->deleteTransaction((int)$existingTx['id']);
            }

            $this->getOperationService()->forceUpdateOperationStatus($operationId, OperationStatus::CANCELLED);
            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // -------------------------------------------------------------------------
    // Cross-Org Merchant Trading
    // -------------------------------------------------------------------------
    //
    // Cross-org trading lets MERCHANTs from one org sell assets to MERCHANTs
    // of another org. The workflow mirrors the BANKER purchase (4 phases) but
    // the asset lives in a different org's DB, so all coordination goes
    // through the portal's collab_trade_orders table via TradeCollabService.
    //
    // Buyer side: CROSS_ORG_PURCHASE operation (credits + aUEC tracked locally)
    // Seller side: CROSS_ORG_SALE operation (asset_log only, no financial movements)
    //
    // SC in-game handles are exchanged via the portal so both parties know
    // who to contact in-game for the asset/aUEC transfer.

    /**
     * Build a portable snapshot of this org's merchant asset listings.
     *
     * Queries all merchant assets with a non-zero merchant_price, resolves
     * display names via SQL-level COALESCE JOIN on scw_items/scw_commodities,
     * resolves location names, and returns an array suitable for pushing to
     * the portal via TradeCollabService::pushListings().
     *
     * @return array [{asset_ref, asset_snapshot: {name, asset_type, reference_id, quantity, quality, auec_price, location_name, notes}}]
     */
    public function buildMerchantListingSnapshot(): array
    {
        $sql = "SELECT a.id, a.asset_type, a.reference_id, a.quantity, a.quality,
                       a.location_type, a.location_id, a.notes,
                       COALESCE(it.name, cm.name) AS asset_name,
                       mp.auec AS merchant_auec
                FROM assets a
                LEFT JOIN scw_items it
                    ON LOWER(a.asset_type) = 'item' AND it.id = a.reference_id
                LEFT JOIN scw_commodities cm
                    ON LOWER(a.asset_type) = 'commodity' AND cm.id = a.reference_id
                LEFT JOIN merchant_price mp ON mp.asset_id = a.id
                WHERE a.role_context = :roleContext
                  AND a.status != :emptyStatus
                  AND mp.auec IS NOT NULL AND mp.auec > 0
                ORDER BY a.updated_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':roleContext'  => SystemRole::MERCHANT->value,
            ':emptyStatus'  => AssetStatus::EMPTY->value,
        ]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $scwService = $this->getScwService();
        $listings = [];
        foreach ($rows as $row) {
            $locationName = null;
            if (!empty($row['location_type']) && !empty($row['location_id'])) {
                $locationName = $scwService->getLocationLabel(
                    (string)$row['location_type'],
                    (int)$row['location_id']
                );
            }

            $assetRef = $row['asset_type'] . '-' . $row['reference_id'];
            $listings[] = [
                'asset_ref' => $assetRef,
                'asset_snapshot' => [
                    'name'          => $row['asset_name'] ?? trans('assets.unknown'),
                    'asset_type'    => $row['asset_type'],
                    'reference_id'  => (int)$row['reference_id'],
                    'quantity'      => (float)$row['quantity'],
                    'quality'       => (int)$row['quality'],
                    'auec_price'    => (int)$row['merchant_auec'],
                    'location_name' => $locationName,
                    'notes'         => $row['notes'] ?? '',
                ],
            ];
        }
        return $listings;
    }

    /**
     * Phase 1 (Buyer): Create a cross-org purchase order.
     *
     * Creates a local CROSS_ORG_PURCHASE operation (PENDING), logs a BUY
     * action, creates PENDING credit/aUEC rows, and creates a portal order
     * via TradeCollabService.
     *
     * @param int         $listingId     Portal listing id
     * @param int         $requesterId   Buyer user id
     * @param ?string     $requesterRole Buyer role context
     * @param float       $quantity      Requested quantity
     * @param int         $auecUnitPrice aUEC unit price (from listing snapshot)
     * @param bool        $payWithCredits Pay with local credits
     * @param bool        $payWithAuec    Pay with aUEC
     * @param ?string     $notes         Optional notes
     * @param ?string     $buyerScHandle  Buyer SC in-game handle (from organization_members)
     * @return int Operation id (local). Returns 0 if portal order creation fails.
     */
    public function purchaseCrossOrgAsset(
        int $listingId,
        int $requesterId,
        ?string $requesterRole,
        float $quantity,
        int $auecUnitPrice,
        bool $payWithCredits,
        bool $payWithAuec,
        ?string $notes,
        ?string $buyerScHandle,
        ?string $assetName = null
    ): int {
        // DEPRECATED 2026-08-29 — superseded by the cart model (getOrCreateDraftCart
        // + addCartItem + submitCart). Kept temporarily: the single-asset path is
        // emulated on top of the cart so any residual caller keeps working.
        $listing = (new \App\Service\TradeCollabService())->getListing($listingId);
        if ($listing === null) {
            throw new \Exception(trans('assets.errors.cross_org_listing_not_found'));
        }
        $cartId = $this->getOrCreateDraftCart($requesterId, (int)$listing['org']['id']);
        $this->addCartItem($cartId, $requesterId, $requesterRole, $listing, $quantity);
        return $this->submitCart($cartId, $requesterId, $payWithCredits, $payWithAuec, $notes, $buyerScHandle);
    }

    /**
     * Get (or create) the buyer's DRAFT cart operation for a given seller org.
     *
     * One cart per (buyer, seller org). The cart is a CROSS_ORG_PURCHASE
     * operation in DRAFT status with portal_seller_org_id set. While DRAFT
     * it holds only BUY asset_logs (PENDING) with item_data metadata and no
     * portal order — nothing is pushed to the portal until submitCart().
     *
     * @param int $userId     Buyer user id
     * @param int $sellerOrgId Seller org id (portal registry)
     * @return int Operation id (the cart)
     */
    public function getOrCreateDraftCart(int $userId, int $sellerOrgId): int
    {
        // Reuse an existing DRAFT cart for this (buyer, seller org) pair
        $stmt = $this->db->prepare(
            "SELECT id FROM operations
             WHERE type = :type
               AND status = :draft
               AND created_by = :user_id
               AND portal_seller_org_id = :seller_org
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([
            ':type'       => OperationType::CROSS_ORG_PURCHASE->value,
            ':draft'      => OperationStatus::DRAFT->value,
            ':user_id'    => $userId,
            ':seller_org' => $sellerOrgId,
        ]);
        $existing = (int)$stmt->fetchColumn();
        if ($existing > 0) {
            return $existing;
        }

        $operationService = $this->getOperationService();
        return $operationService->createAssetOperation(
            $userId,
            OperationType::CROSS_ORG_PURCHASE,
            OperationStatus::DRAFT,
            trans('assets.trading.cart_title'),
            SystemRole::MERCHANT->value,
            $userId
        );
        // portal_seller_org_id is set by addCartItem() right after (the cart
        // row must exist first to get an id).
    }

    /**
     * Add an item to the buyer's DRAFT cart (or merge if the same listing is
     * already in the cart).
     *
     * Creates a BUY asset_log (PENDING, asset_id NULL) with frozen item_data
     * metadata. If the cart already contains the same listing_id, the
     * quantities are merged (validated against the live listing availability).
     *
     * @param int   $cartId        Cart operation id (from getOrCreateDraftCart)
     * @param int   $userId        Buyer user id
     * @param ?string $requesterRole Buyer role context (MERCHANT)
     * @param array $listing       Portal listing {listing_id, org, asset_ref, asset_snapshot}
     * @param float $quantity      Quantity to add
     * @return void
     */
    public function addCartItem(int $cartId, int $userId, ?string $requesterRole, array $listing, float $quantity): void
    {
        if ($quantity <= 0) {
            throw new \Exception(trans('assets.errors.invalid_request_quantity'));
        }

        $listingId = (int)($listing['listing_id'] ?? 0);
        $snapshot = $listing['asset_snapshot'] ?? [];
        $availableQty = (float)($snapshot['quantity'] ?? 0);
        if ($quantity > $availableQty) {
            throw new \Exception(trans('assets.errors.cross_org_qty_exceeds_available'));
        }

        $sellerOrg = $listing['org'] ?? [];

        $this->db->beginTransaction();
        try {
            // Ensure the cart carries the seller org id (also marks a newly
            // created DRAFT operation as belonging to this seller org).
            $stmtOrg = $this->db->prepare(
                'UPDATE operations SET portal_seller_org_id = :sid, updated_at = NOW() WHERE id = :id'
            );
            $stmtOrg->execute([
                ':sid' => (int)($sellerOrg['id'] ?? 0),
                ':id'  => $cartId,
            ]);

            // Merge if the same listing is already in the cart
            $stmtFind = $this->db->prepare(
                "SELECT id, quantity FROM asset_logs
                 WHERE operation_id = :op
                   AND request_type = :reqType
                   AND action = :action
                   AND status = :pending
                   AND item_data->>'listing_id' = :listing_id
                 LIMIT 1"
            );
            $stmtFind->execute([
                ':op'         => $cartId,
                ':reqType'    => AssetRequestType::CROSS_ORG_PURCHASE->value,
                ':action'     => AssetAction::BUY->value,
                ':pending'    => AssetStatus::PENDING->value,
                ':listing_id' => (string)$listingId,
            ]);
            $existing = $stmtFind->fetch(\PDO::FETCH_ASSOC);
            if ($existing) {
                $newQty = (float)$existing['quantity'] + $quantity;
                if ($newQty > $availableQty) {
                    throw new \Exception(trans('assets.errors.cross_org_qty_exceeds_available'));
                }
                $stmtMerge = $this->db->prepare(
                    'UPDATE asset_logs SET quantity = :qty, updated_at = NOW() WHERE id = :id'
                );
                $stmtMerge->execute([':qty' => $newQty, ':id' => (int)$existing['id']]);
                $this->db->commit();
                return;
            }

            // Freeze the item metadata (never mutates on later listing re-pushes)
            $itemData = [
                'listing_id'     => $listingId,
                'asset_ref'      => (string)($listing['asset_ref'] ?? ''),
                'name'           => (string)($snapshot['name'] ?? ''),
                'asset_type'     => (string)($snapshot['asset_type'] ?? 'ITEM'),
                'reference_id'   => (int)($snapshot['reference_id'] ?? 0),
                'quality'        => (int)($snapshot['quality'] ?? 1000),
                'unit_price'     => (int)($snapshot['auec_price'] ?? 0),
                'seller_org_id'  => (int)($sellerOrg['id'] ?? 0),
                'seller_org_name'=> (string)($sellerOrg['name'] ?? ''),
            ];

            $assetName = $itemData['name'];
            $this->logAction(
                null,
                $userId,
                $requesterRole,
                $userId,
                SystemRole::MERCHANT->value,
                AssetAction::BUY,
                $quantity,
                $assetName,
                $cartId,
                AssetRequestType::CROSS_ORG_PURCHASE,
                AssetStatus::PENDING,
                false,
                $itemData
            );

            // Touch the operation so updated_at reflects cart activity
            // (used by the 30-day abandoned-cart cleanup).
            $stmtTouch = $this->db->prepare('UPDATE operations SET updated_at = NOW() WHERE id = :id');
            $stmtTouch->execute([':id' => $cartId]);

            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Remove an item from a DRAFT cart. If the cart becomes empty the whole
     * DRAFT operation is deleted (no orphan empty carts).
     *
     * @param int $logId   asset_log id (the cart item)
     * @param int $userId  Buyer user id (must own the cart)
     * @return void
     */
    public function removeCartItem(int $logId, int $userId): void
    {
        $stmt = $this->db->prepare(
            "SELECT l.id, l.operation_id, o.status, o.type, o.created_by
             FROM asset_logs l
             JOIN operations o ON o.id = l.operation_id
             WHERE l.id = :id
               AND l.request_type = :reqType
               AND l.action = :action
               AND l.status = :pending
             LIMIT 1"
        );
        $stmt->execute([
            ':id'      => $logId,
            ':reqType' => AssetRequestType::CROSS_ORG_PURCHASE->value,
            ':action'  => AssetAction::BUY->value,
            ':pending' => AssetStatus::PENDING->value,
        ]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            throw new \Exception(trans('assets.errors.cross_org_item_not_found'));
        }
        if ((int)$row['created_by'] !== $userId) {
            throw new \Exception(trans('assets.errors.cross_org_not_authorized'));
        }
        if ($row['status'] !== OperationStatus::DRAFT->value || $row['type'] !== OperationType::CROSS_ORG_PURCHASE->value) {
            throw new \Exception(trans('assets.errors.cross_org_not_draft'));
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM asset_logs WHERE id = :id')
                ->execute([':id' => $logId]);

            // Purge the empty cart operation (no movements → delete)
            $this->getOperationService()->purgeOperationIfEmpty((int)$row['operation_id']);

            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Update the quantity of a cart item (DRAFT carts only).
     *
     * @param int   $logId   asset_log id (the cart item)
     * @param int   $userId  Buyer user id (must own the cart)
     * @param float $quantity New quantity (> 0, <= listing availability)
     * @return void
     */
    public function updateCartItemQty(int $logId, int $userId, float $quantity): void
    {
        if ($quantity <= 0) {
            throw new \Exception(trans('assets.errors.invalid_request_quantity'));
        }

        $stmt = $this->db->prepare(
            "SELECT l.id, l.operation_id, l.item_data, o.status, o.type, o.created_by
             FROM asset_logs l
             JOIN operations o ON o.id = l.operation_id
             WHERE l.id = :id
               AND l.request_type = :reqType
               AND l.action = :action
               AND l.status = :pending
             LIMIT 1"
        );
        $stmt->execute([
            ':id'      => $logId,
            ':reqType' => AssetRequestType::CROSS_ORG_PURCHASE->value,
            ':action'  => AssetAction::BUY->value,
            ':pending' => AssetStatus::PENDING->value,
        ]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            throw new \Exception(trans('assets.errors.cross_org_item_not_found'));
        }
        if ((int)$row['created_by'] !== $userId) {
            throw new \Exception(trans('assets.errors.cross_org_not_authorized'));
        }
        if ($row['status'] !== OperationStatus::DRAFT->value || $row['type'] !== OperationType::CROSS_ORG_PURCHASE->value) {
            throw new \Exception(trans('assets.errors.cross_org_not_draft'));
        }

        // Validate against the LIVE listing availability (re-fetched from portal)
        $itemData = $row['item_data'];
        if (is_string($itemData)) {
            $itemData = json_decode($itemData, true) ?: [];
        }
        $listingId = (int)($itemData['listing_id'] ?? 0);
        $tradeService = new \App\Service\TradeCollabService();
        $listing = $listingId > 0 ? $tradeService->getListing($listingId) : null;
        if ($listing === null) {
            throw new \Exception(trans('assets.errors.cross_org_listing_not_found'));
        }
        $availableQty = (float)($listing['asset_snapshot']['quantity'] ?? 0);
        if ($quantity > $availableQty) {
            throw new \Exception(trans('assets.errors.cross_org_qty_exceeds_available'));
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare('UPDATE asset_logs SET quantity = :qty, updated_at = NOW() WHERE id = :id')
                ->execute([':qty' => $quantity, ':id' => $logId]);
            $this->db->prepare('UPDATE operations SET updated_at = NOW() WHERE id = :id')
                ->execute([':id' => (int)$row['operation_id']]);
            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * List the buyer's DRAFT carts with item summary (org, item count, total).
     *
     * @param int $userId Buyer user id
     * @return array [{operation_id, seller_org_id, seller_org_name, item_count, total_auec, updated_at}]
     */
    public function getDraftCarts(int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT o.id, o.portal_seller_org_id, o.updated_at,
                    COUNT(l.id) AS item_count,
                    COALESCE(SUM(
                        COALESCE((l.item_data->>'unit_price')::numeric, 0) * l.quantity
                    ), 0) AS total_auec
             FROM operations o
             LEFT JOIN asset_logs l
                    ON l.operation_id = o.id
                   AND l.request_type = :reqType
                   AND l.action = :action
                   AND l.status = :pending
             WHERE o.type = :type
               AND o.status = :draft
               AND o.created_by = :user_id
             GROUP BY o.id, o.portal_seller_org_id, o.updated_at
             ORDER BY o.updated_at DESC"
        );
        $stmt->execute([
            ':reqType' => AssetRequestType::CROSS_ORG_PURCHASE->value,
            ':action'  => AssetAction::BUY->value,
            ':pending' => AssetStatus::PENDING->value,
            ':type'    => OperationType::CROSS_ORG_PURCHASE->value,
            ':draft'   => OperationStatus::DRAFT->value,
            ':user_id' => $userId,
        ]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Resolve seller org names from the item_data (avoids a portal call
        // per cart — the name is frozen in each item's metadata).
        $carts = [];
        foreach ($rows as $row) {
            $sellerOrgName = '';
            if ((int)$row['item_count'] > 0) {
                $stmtName = $this->db->prepare(
                    "SELECT item_data->>'seller_org_name' AS org_name
                     FROM asset_logs
                     WHERE operation_id = :op
                       AND request_type = :reqType
                       AND action = :action
                       AND status = :pending
                     LIMIT 1"
                );
                $stmtName->execute([
                    ':op'      => (int)$row['id'],
                    ':reqType' => AssetRequestType::CROSS_ORG_PURCHASE->value,
                    ':action'  => AssetAction::BUY->value,
                    ':pending' => AssetStatus::PENDING->value,
                ]);
                $sellerOrgName = (string)$stmtName->fetchColumn();
            }
            $carts[] = [
                'operation_id'    => (int)$row['id'],
                'seller_org_id'   => (int)$row['portal_seller_org_id'],
                'seller_org_name' => $sellerOrgName,
                'item_count'      => (int)$row['item_count'],
                'total_auec'      => (int)round((float)$row['total_auec']),
                'updated_at'      => $row['updated_at'],
            ];
        }
        return $carts;
    }

    /**
     * Submit a DRAFT cart to the seller org: re-fetches LIVE listings,
     * re-validates quantities/prices, creates the total PENDING
     * ASSET_PURCHASE transaction, pushes the multi-item order to the
     * portal and moves the operation DRAFT → PENDING.
     *
     * On portal failure the cart stays DRAFT (items preserved — the user
     * can retry or remove items).
     *
     * @param int      $operationId   Cart operation id
     * @param int      $userId        Buyer user id (must own the cart)
     * @param bool     $payWithCredits Pay with credits (schema compat — unused, cross-org is aUEC-only)
     * @param bool     $payWithAuec   Pay with aUEC
     * @param ?string  $notes         Order-level notes
     * @param ?string  $buyerScHandle Buyer SC in-game handle
     * @return int The same operation id (now PENDING)
     */
    public function submitCart(
        int $operationId,
        int $userId,
        bool $payWithCredits,
        bool $payWithAuec,
        ?string $notes,
        ?string $buyerScHandle
    ): int {
        // Load the cart + its items
        $stmt = $this->db->prepare(
            'SELECT id, status, type, created_by, portal_seller_org_id FROM operations WHERE id = :id'
        );
        $stmt->execute([':id' => $operationId]);
        $op = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$op) {
            throw new \Exception(trans('assets.errors.operation_not_found'));
        }
        if ($op['type'] !== OperationType::CROSS_ORG_PURCHASE->value) {
            throw new \Exception(trans('operations.errors.cross_org_not_purchase'));
        }
        if ((int)$op['created_by'] !== $userId) {
            throw new \Exception(trans('assets.errors.cross_org_not_authorized'));
        }
        if ($op['status'] !== OperationStatus::DRAFT->value) {
            throw new \Exception(trans('assets.errors.cross_org_not_draft'));
        }

        $items = $this->getCartItems($operationId);
        if (count($items) === 0) {
            throw new \Exception(trans('assets.errors.cross_org_cart_empty'));
        }
        if (!$payWithCredits && !$payWithAuec) {
            throw new \Exception(trans('assets.errors.no_payment_method'));
        }

        // Re-fetch LIVE listings and re-validate each item (price/qty may
        // have changed since add-to-cart — the LIVE price wins at submit)
        $tradeService = new \App\Service\TradeCollabService();
        $portalItems = [];
        $totalAuec = 0;
        $sellerOrgId = 0;
        foreach ($items as $item) {
            $itemData = $item['item_data'] ?? [];
            $listingId = (int)($itemData['listing_id'] ?? 0);
            $listing = $listingId > 0 ? $tradeService->getListing($listingId) : null;
            if ($listing === null) {
                $name = (string)($itemData['name'] ?? trans('assets.trading.item'));
                throw new \Exception(trans('assets.errors.cross_org_listing_gone', ['name' => $name]));
            }
            $liveQty = (float)($listing['asset_snapshot']['quantity'] ?? 0);
            if ((float)$item['quantity'] > $liveQty) {
                throw new \Exception(trans('assets.errors.cross_org_qty_exceeds_available_item', [
                    'name' => (string)($itemData['name'] ?? trans('assets.trading.item')),
                ]));
            }
            // LIVE unit price at submit time (frozen by the portal at order creation)
            $unitPrice = (int)($listing['asset_snapshot']['auec_price'] ?? 0);
            $sellerOrgId = (int)($listing['org']['id'] ?? 0);

            $portalItems[] = [
                'listing_id' => $listingId,
                'quantity'   => (float)$item['quantity'],
                'unit_price' => $unitPrice,
            ];
            $totalAuec += (int)round($unitPrice * (float)$item['quantity']);
        }

        $sellerOrgName = (string)($items[0]['item_data']['seller_org_name'] ?? '');

        $this->db->beginTransaction();
        try {
            // Total PENDING ASSET_PURCHASE transaction (buyer's MERCHANT account debited)
            if ($payWithAuec && $totalAuec > 0) {
                $this->getTransactionService()->createTransaction(
                    $userId,
                    \App\Enum\TransactionType::ASSET_PURCHASE,
                    $totalAuec,
                    '-',
                    $sellerOrgName !== '' ? trans('assets.trading.cart_tx_notes', ['org' => $sellerOrgName]) : trans('assets.trading.cart_tx_notes_no_org'),
                    \App\Enum\TransactionStatus::PENDING,
                    $userId,
                    SystemRole::MERCHANT,
                    SystemRole::MERCHANT,
                    $operationId
                );
            }

            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        // Push the multi-item order to the portal
        $result = $tradeService->createOrder([
            'items'             => $portalItems,
            'pay_with_credits'  => $payWithCredits,
            'pay_with_auec'     => $payWithAuec,
            'notes'             => $notes ?? '',
            'buyer_sc_handle'   => $buyerScHandle,
            'buyer_local_op_id' => (string)$operationId,
        ]);

        if ($result === null || isset($result['error'])) {
            // Portal order creation failed — delete the local tx so the cart
            // can be retried, and keep the cart in DRAFT.
            $existingTx = $this->findPendingAuecTransactionForOperation($operationId);
            if ($existingTx) {
                $this->getTransactionService()->deleteTransaction((int)$existingTx['id']);
            }
            $errorMsg = $result['error'] ?? trans('assets.errors.cross_org_order_failed');
            throw new \Exception($errorMsg);
        }

        // Success: DRAFT → PENDING + store the portal order id
        $portalOrderId = (int)($result['order_id'] ?? 0);
        $this->db->beginTransaction();
        try {
            $stmtUpd = $this->db->prepare(
                'UPDATE operations
                 SET status = :pending,
                     description = :desc,
                     portal_order_id = :pid,
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $stmtUpd->execute([
                ':pending' => OperationStatus::PENDING->value,
                ':desc'    => 'Cross-org purchase — portal order #' . $portalOrderId,
                ':pid'     => $portalOrderId > 0 ? $portalOrderId : null,
                ':id'      => $operationId,
            ]);
            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return $operationId;
    }

    /**
     * Get the cart items (BUY logs with item_data) of a DRAFT cart.
     *
     * @param int $operationId Cart operation id
     * @return array [{id, quantity, item_data}]
     */
    public function getCartItems(int $operationId): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, quantity, item_data
             FROM asset_logs
             WHERE operation_id = :op
               AND request_type = :reqType
               AND action = :action
               AND status = :pending
             ORDER BY id ASC"
        );
        $stmt->execute([
            ':op'      => $operationId,
            ':reqType' => AssetRequestType::CROSS_ORG_PURCHASE->value,
            ':action'  => AssetAction::BUY->value,
            ':pending' => AssetStatus::PENDING->value,
        ]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(function (array $row): array {
            $itemData = $row['item_data'];
            if (is_string($itemData)) {
                $itemData = json_decode($itemData, true) ?: [];
            }
            return [
                'id'         => (int)$row['id'],
                'quantity'   => (float)$row['quantity'],
                'item_data'  => is_array($itemData) ? $itemData : [],
            ];
        }, $rows);
    }

    /**
     * Delete abandoned DRAFT carts older than the given number of days.
     * Called by cron/trade_orders_sync.php. Notifies the buyer.
     *
     * @param int $days Age threshold in days
     * @return int Number of carts deleted
     */
    public function cleanupDraftCarts(int $days = 30): int
    {
        $stmt = $this->db->prepare(
            "SELECT id, created_by FROM operations
             WHERE type = :type
               AND status = :draft
               AND updated_at < NOW() - (:days || ' days')::interval"
        );
        $stmt->execute([
            ':type' => OperationType::CROSS_ORG_PURCHASE->value,
            ':draft'=> OperationStatus::DRAFT->value,
            ':days' => (string)$days,
        ]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $notificationService = new \App\Service\NotificationService();
        $deleted = 0;
        foreach ($rows as $row) {
            $cartId = (int)$row['id'];
            $userId = (int)$row['created_by'];

            $this->db->beginTransaction();
            try {
                // Delete the cart items (BUY logs)
                $this->db->prepare('DELETE FROM asset_logs WHERE operation_id = :op')
                    ->execute([':op' => $cartId]);
                // Delete the empty DRAFT operation
                $this->db->prepare('DELETE FROM operations WHERE id = :id')
                    ->execute([':id' => $cartId]);
                $this->db->commit();
                $deleted++;

                $notificationService->createNotification(
                    $userId,
                    trans('assets.trading.cart_expired'),
                    '/assets/trading'
                );
            } catch (\Exception $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                // Skip this cart — try the next one
            }
        }
        return $deleted;
    }

    /**
     * Phase 3 (Buyer): Confirm receipt of a cross-org purchase — ALL items.
     *
     * For each PENDING BUY log of the operation the item's frozen metadata
     * (asset_logs.item_data) is used to create a local asset in the buyer's
     * MERCHANT hangar at the chosen location; each BUY log is backfilled
     * with the new asset_id and updated to COMPLETED. A single APPROVE log
     * records the overall receipt confirmation.
     *
     * Legacy single-item orders without item_data fall back to the portal
     * order-level snapshot (assetSnapshot parameter).
     *
     * IMPORTANT: The buyer's PENDING ASSET_PURCHASE bank_transaction is
     * NOT confirmed here and the operation stays PENDING. The transaction
     * (and tax) are applied later — see confirmCrossOrgPurchaseCompletion()
     * — when the seller confirms aUEC receipt and the portal order status
     * becomes 'completed'.
     *
     * @param int         $operationId   Local operation id
     * @param int         $requesterId   Buyer user id
     * @param array       $assetSnapshot Portal order-level snapshot (legacy fallback: {name, asset_type, reference_id, quantity, quality, auec_price, location_name, notes})
     * @param string|null $locationType  Optional location type (e.g. 'landing_zone', 'outpost') — applied to ALL items (single confirmation)
     * @param int|null    $locationId    Optional location id — applied to ALL items
     * @param float|null  $orderQuantity Legacy fallback quantity (single-item orders)
     * @param string|null $orderNotes    Legacy fallback notes
     * @param array|null  $portalItems   Portal order items (fallback when a BUY log has no item_data — maps by position)
     * @return void
     */
    public function confirmCrossOrgReceipt(
        int $operationId,
        int $requesterId,
        array $assetSnapshot,
        ?string $locationType = null,
        ?int $locationId = null,
        ?float $orderQuantity = null,
        ?string $orderNotes = null,
        ?array $portalItems = null
    ): void {
        $this->db->beginTransaction();
        try {
            // Load ALL PENDING BUY logs of this operation (cart = N items).
            // NOTE: asset_id is NULL at this stage for every BUY log — it is
            // backfilled inside the loop below once the received asset is
            // created. The column is selected so the key exists, but the
            // operation-level APPROVE audit log anchors to the FIRST created
            // asset via $firstReceivedAssetId (the in-memory $buyLogs array
            // is stale — it still holds the pre-backfill NULL values).
            $stmtLogs = $this->db->prepare(
                "SELECT id, asset_id, quantity, item_data, notes FROM asset_logs
                 WHERE operation_id = :op
                   AND request_type = :reqType
                   AND action = :action
                   AND status = :pending
                 ORDER BY id ASC"
            );
            $stmtLogs->execute([
                ':op'      => $operationId,
                ':reqType' => AssetRequestType::CROSS_ORG_PURCHASE->value,
                ':action'  => AssetAction::BUY->value,
                ':pending' => AssetStatus::PENDING->value,
            ]);
            $buyLogs = $stmtLogs->fetchAll(\PDO::FETCH_ASSOC);

            if (count($buyLogs) === 0) {
                throw new \Exception(trans('assets.errors.cross_org_no_pending_items'));
            }

            // Audit anchor for the operation-level APPROVE log below: the id
            // of the first asset created by this receipt confirmation.
            $firstReceivedAssetId = null;

            foreach ($buyLogs as $index => $log) {
                // Resolve the item metadata: frozen item_data (cart model) or
                // fallback to the order-level legacy snapshot (pre-cart orders)
                $itemData = $log['item_data'];
                if (is_string($itemData)) {
                    $itemData = json_decode($itemData, true) ?: null;
                }
                $portalItem = is_array($portalItems) ? ($portalItems[$index] ?? null) : null;
                if (!is_array($itemData) || $itemData === []) {
                    // Cart items submitted via submitCart() always carry item_data;
                    // for legacy orders fall back: portal items by position, then
                    // the order-level snapshot.
                    $snapshotForItem = is_array($portalItem) && isset($portalItem['asset_snapshot'])
                        ? $portalItem['asset_snapshot']
                        : $assetSnapshot;
                    $qtyForItem = is_array($portalItem) && isset($portalItem['quantity'])
                        ? (float)$portalItem['quantity']
                        : ($orderQuantity ?? (float)($snapshotForItem['quantity'] ?? 0));
                    $notesForItem = $orderNotes ?? (string)($snapshotForItem['notes'] ?? '');
                } else {
                    $snapshotForItem = $itemData; // item_data mirrors the snapshot shape + extras
                    $qtyForItem = (float)$log['quantity'];
                    $notesForItem = (string)($log['notes'] ?? '');
                }

                // Seller's confirmed quantity wins over the ordered quantity when
                // present (the seller may have reduced the quantity at approval —
                // the buyer receives what was actually shipped, not what was ordered).
                if (is_array($portalItem)
                    && isset($portalItem['confirmed_quantity'])
                    && $portalItem['confirmed_quantity'] !== null
                    && (float)$portalItem['confirmed_quantity'] > 0
                ) {
                    $qtyForItem = (float)$portalItem['confirmed_quantity'];
                }

                $referenceId = (int)($snapshotForItem['reference_id'] ?? 0);
                $assetTypeStr = (string)($snapshotForItem['asset_type'] ?? 'ITEM');
                $assetType = \App\Enum\AssetType::tryFrom(strtoupper($assetTypeStr)) ?? \App\Enum\AssetType::ITEM;
                $quality = (int)($snapshotForItem['quality'] ?? 1000);

                // Create a new asset in the buyer's MERCHANT hangar (optionally at a selected location)
                $asset = $this->addAsset(
                    $requesterId,
                    \App\Enum\SystemRole::MERCHANT->value,
                    $referenceId,
                    $assetType,
                    $qtyForItem,
                    $quality,
                    $notesForItem,
                    $locationType,
                    $locationId,
                    $operationId
                );

                // Capture the first created asset id (audit anchor for the
                // operation-level APPROVE log below).
                if ($firstReceivedAssetId === null) {
                    $firstReceivedAssetId = (int)$asset->id;
                }

                // Backfill THIS BUY log with the newly created asset_id
                $this->db->prepare(
                    "UPDATE asset_logs SET asset_id = :asset_id, updated_at = NOW() WHERE id = :id"
                )->execute([':asset_id' => $asset->id, ':id' => (int)$log['id']]);

                // Update THIS BUY log to COMPLETED
                $this->db->prepare(
                    "UPDATE asset_logs SET status = :status, updated_at = NOW() WHERE id = :id"
                )->execute([
                    ':status' => AssetStatus::COMPLETED->value,
                    ':id'     => (int)$log['id'],
                ]);
            }

            // Single receipt-confirmation log (operation level): the APPROVE
            // row is the operation-level receipt-confirmation marker — one per
            // order, even for a multi-item cart (a single confirmation covers
            // ALL items), hence quantity 0 by design. It anchors to the FIRST
            // received asset as audit reference (captured in the loop above;
            // $buyLogs[0]['asset_id'] cannot be used because the in-memory
            // rows still hold the pre-backfill NULL).
            $this->logAction(
                $firstReceivedAssetId,
                $requesterId,
                \App\Enum\SystemRole::MERCHANT->value,
                $requesterId,
                \App\Enum\SystemRole::MERCHANT->value,
                AssetAction::APPROVE,
                0,
                trans('assets.cross_org_purchase_receipt_confirmed'),
                $operationId,
                AssetRequestType::CROSS_ORG_PURCHASE,
                AssetStatus::COMPLETED,
                false
            );

            // NOTE: The PENDING ASSET_PURCHASE bank_transaction is intentionally
            // left untouched here. The buyer confirms receipt of the ASSETS, but
            // the aUEC transaction stays PENDING until the seller confirms they
            // received the aUEC in-game. At that point the portal order status
            // becomes 'completed' and the buyer's container auto-completes via
            // confirmCrossOrgPurchaseCompletion() (cron + page-load detection).
            // The operation also stays PENDING — it will be completed by
            // confirmCrossOrgPurchaseCompletion() when the transaction is
            // confirmed.

            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Phase 4 (Buyer): Auto-completion when the portal order becomes 'completed'.
     *
     * Called by cron/trade_orders_sync.php and AssetController::trading() when
     * the portal order status is 'completed' (the seller confirmed aUEC receipt).
     * Adds the in-game transfer tax to the PENDING ASSET_PURCHASE transaction,
     * confirms it to COMPLETED, logs the auto-confirmation, and completes the
     * buyer's CROSS_ORG_PURCHASE operation.
     *
     * @param int $operationId Buyer's local CROSS_ORG_PURCHASE operation id
     * @param int $buyerId     Buyer user id
     * @return void
     */
    public function confirmCrossOrgPurchaseCompletion(int $operationId, int $buyerId): void
    {
        // Idempotency guard: if the operation is already COMPLETED, do nothing.
        $opCheck = $this->db->prepare('SELECT status FROM operations WHERE id = :id');
        $opCheck->execute([':id' => $operationId]);
        $opRow = $opCheck->fetch(\PDO::FETCH_ASSOC);
        if ($opRow && $opRow['status'] === OperationStatus::COMPLETED->value) {
            return;
        }

        $this->db->beginTransaction();
        try {
            // Find the PENDING ASSET_PURCHASE transaction for this operation
            $pendingTx = $this->findPendingAuecTransactionForOperation($operationId);
            if ($pendingTx !== null) {
                $txId = (int)$pendingTx['id'];
                $originalAmount = (int)$pendingTx['amount'];

                // Calculate the in-game transfer tax (Star Citizen aUEC transfer fee)
                $taxPercentage = $this->getTransactionService()->getTaxPercentage();
                $taxAmount = (int)round($originalAmount * ($taxPercentage / 100));
                $newAmount = $originalAmount + $taxAmount;

                // Update the transaction amount (add tax) and confirm to COMPLETED
                $this->getTransactionService()->updateTransactionAmount($txId, $newAmount);
                $this->getTransactionService()->updateTransactionStatus(
                    $txId,
                    \App\Enum\TransactionStatus::COMPLETED
                );

                // NOTE: This is a PURE financial action — no asset_log is
                // created. The audit trail is in the bank_transaction itself
                // (amount includes the tax, status is COMPLETED). The asset
                // is created separately by confirmCrossOrgReceipt() when the
                // buyer confirms receipt. Asset and transaction are independent.
            }

            // Complete the buyer's operation only when no movements are still
            // PENDING (bank_transactions, asset_logs, user_credits).
            if (!$this->getOperationService()->hasPendingMovements($operationId)) {
                $this->getOperationService()->forceUpdateOperationStatus(
                    $operationId,
                    OperationStatus::COMPLETED
                );
            }

            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cancel a cross-org purchase (buyer cancels in phases 1-2).
     *
     * Deletes PENDING aUEC transaction, cancels the operation. Credits are
     * not used in cross-org purchases (no local credit spending — payment is
     * aUEC only, tracked as a bank_transaction).
     *
     * @param int $operationId  Local operation id
     * @param int $requesterId  Buyer user id
     * @return void
     */
    public function cancelCrossOrgPurchase(int $operationId, int $requesterId): void
    {
        $this->db->beginTransaction();
        try {
            // Delete PENDING aUEC transaction
            $existingTx = $this->findPendingAuecTransactionForOperation($operationId);
            if ($existingTx) {
                $this->getTransactionService()->deleteTransaction((int)$existingTx['id']);
            }

            // Cancel ALL pending BUY logs (cart model: N items)
            $this->db->prepare(
                "UPDATE asset_logs
                 SET status = :cancelled, updated_at = NOW()
                 WHERE operation_id = :op
                   AND request_type = :reqType
                   AND action = :action
                   AND status = :pending"
            )->execute([
                ':cancelled' => AssetStatus::CANCELLED->value,
                ':op'        => $operationId,
                ':reqType'   => AssetRequestType::CROSS_ORG_PURCHASE->value,
                ':action'    => AssetAction::BUY->value,
                ':pending'   => AssetStatus::PENDING->value,
            ]);

            // Log cancellation
            $this->logAction(
                null,
                $requesterId,
                null,
                null,
                null,
                AssetAction::DENY,
                0,
                trans('assets.cross_org_purchase_cancelled'),
                $operationId,
                AssetRequestType::CROSS_ORG_PURCHASE,
                AssetStatus::CANCELLED,
                false
            );

            $this->getOperationService()->forceUpdateOperationStatus(
                $operationId,
                OperationStatus::CANCELLED
            );

            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Phase 2 (Seller): Approve a cross-org sale (multi-item).
     *
     * For each order item: resolves the local MERCHANT asset by (asset_type,
     * reference_id) from the item's frozen snapshot (all-or-nothing — if any
     * item cannot be resolved or the confirmed qty exceeds the local stack,
     * the approval fails and NOTHING is created), validates the confirmed
     * quantity, then creates a single local CROSS_ORG_SALE operation with
     * one SELL log per item (status AVAILABLE, asset_id set) and ONE total
     * PENDING CROSS_ORG_SALE bank_transaction.
     *
     * Legacy single-item orders (no items in the portal order) fall back to
     * the order-level snapshot + confirmedQty parameters.
     *
     * Does NOT deduct quantities yet — deduction happens per item when the
     * buyer confirms receipt (confirmCrossOrgSaleReceipt).
     *
     * @param int      $portalOrderId  Portal order id (for tracking)
     * @param int      $sellerId       Seller user id
     * @param array    $items          Order items [{id (portal item id), asset_snapshot, confirmed_quantity, unit_price}]
     * @param ?string  $sellerScHandle Seller SC in-game handle
     * @param float    $legacyConfirmedQty Legacy fallback confirmed qty (single-item orders)
     * @param int      $legacyLocalAssetId Legacy fallback local asset id (single-item orders)
     * @param int      $auecUnitPrice  Legacy fallback unit price (single-item orders)
     * @return int Local operation id
     */
    public function approveCrossOrgSale(
        int $portalOrderId,
        int $sellerId,
        array $items,
        ?string $sellerScHandle,
        float $legacyConfirmedQty = 0,
        int $legacyLocalAssetId = 0,
        int $auecUnitPrice = 0
    ): int {
        // Normalize to a per-item list (legacy single-item fallback)
        $normalized = [];
        if (count($items) > 0) {
            foreach ($items as $item) {
                $snapshot = $item['asset_snapshot'] ?? [];
                $confirmedQty = (float)($item['confirmed_quantity'] ?? 0);
                $assetType = (string)($snapshot['asset_type'] ?? '');
                $referenceId = (int)($snapshot['reference_id'] ?? 0);

                // Resolve the local MERCHANT asset for this item (all-or-nothing)
                $localAsset = $this->findMerchantAssetByTypeAndRef($assetType, $referenceId);
                if ($localAsset === null) {
                    throw new \Exception(trans('assets.errors.cross_org_local_asset_missing', [
                        'name' => (string)($snapshot['name'] ?? trans('assets.trading.item')),
                    ]));
                }
                if ($confirmedQty <= 0 || $confirmedQty > $localAsset->quantity) {
                    throw new \Exception(trans('assets.errors.invalid_request_quantity'));
                }

                $normalized[] = [
                    'asset'         => $localAsset,
                    'confirmed_qty' => $confirmedQty,
                    'unit_price'    => (int)($item['unit_price'] ?? 0),
                ];
            }
        } else {
            // Legacy single-item order
            $asset = $this->getAssetById($legacyLocalAssetId);
            if (!$asset) {
                throw new \Exception(trans('assets.errors.not_found'));
            }
            if ($legacyConfirmedQty <= 0 || $legacyConfirmedQty > $asset->quantity) {
                throw new \Exception(trans('assets.errors.invalid_request_quantity'));
            }
            $normalized[] = [
                'asset'         => $asset,
                'confirmed_qty' => $legacyConfirmedQty,
                'unit_price'    => $auecUnitPrice,
            ];
        }

        if (count($normalized) === 0) {
            throw new \Exception(trans('assets.errors.cross_org_cart_empty'));
        }

        // Total incoming aUEC (single transaction for the whole order)
        $totalAuec = 0;
        foreach ($normalized as $n) {
            $totalAuec += (int)round($n['unit_price'] * $n['confirmed_qty']);
        }
        $firstAsset = $normalized[0]['asset'];

        $this->db->beginTransaction();
        try {
            $operationService = $this->getOperationService();
            $operationId = $operationService->createAssetOperation(
                $sellerId,
                OperationType::CROSS_ORG_SALE,
                OperationStatus::PENDING,
                'Cross-org sale — portal order #' . $portalOrderId,
                $firstAsset->role_context,
                $sellerId
            );

            // Store portal_order_id in the structured column
            $stmtPid = $this->db->prepare(
                'UPDATE operations SET portal_order_id = :pid WHERE id = :id'
            );
            $stmtPid->execute([':pid' => $portalOrderId, ':id' => $operationId]);

            // One SELL log per item (status AVAILABLE, local asset linked)
            foreach ($normalized as $n) {
                $asset = $n['asset'];
                $this->logAction(
                    $asset->id,
                    $sellerId,
                    $asset->role_context,
                    null,
                    null,
                    AssetAction::SELL,
                    $n['confirmed_qty'],
                    'Cross-org sale approved',
                    $operationId,
                    AssetRequestType::CROSS_ORG_SALE,
                    AssetStatus::AVAILABLE,
                    false
                );
            }

            // Single PENDING incoming aUEC transaction for the seller (MERCHANT account)
            if ($totalAuec > 0) {
                $transactionService = $this->getTransactionService();
                $transactionService->createTransaction(
                    $sellerId,
                    \App\Enum\TransactionType::CROSS_ORG_SALE,
                    $totalAuec,
                    '+',
                    'Cross-org sale — portal order #' . $portalOrderId,
                    \App\Enum\TransactionStatus::PENDING,
                    $sellerId,
                    SystemRole::MERCHANT,
                    $firstAsset->role_context !== null ? SystemRole::tryFrom($firstAsset->role_context) : null,
                    $operationId
                );
            }

            $this->db->commit();
            return $operationId;
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Deny a cross-org sale (seller denies in phases 1-2).
     *
     * Creates a lightweight CANCELLED operation for the audit trail with one
     * DENIED log per order item (asset_id NULL — the seller never accepted).
     *
     * @param int    $portalOrderId Portal order id
     * @param int    $sellerId      Seller user id
     * @param array  $items         Order items [{asset_snapshot}] (legacy: single item via $legacyAssetId)
     * @param int    $legacyAssetId Legacy fallback local asset id (single-item orders)
     * @return void
     */
    public function denyCrossOrgSale(int $portalOrderId, int $sellerId, array $items = [], int $legacyAssetId = 0): void
    {
        $this->db->beginTransaction();
        try {
            // Create a lightweight operation for audit trail
            $operationService = $this->getOperationService();
            $operationId = $operationService->createAssetOperation(
                $sellerId,
                OperationType::CROSS_ORG_SALE,
                OperationStatus::CANCELLED,
                'Cross-org sale denied — portal order #' . $portalOrderId,
                null,
                $sellerId
            );
            $this->db->prepare(
                'UPDATE operations SET portal_order_id = :pid WHERE id = :id'
            )->execute([':pid' => $portalOrderId, ':id' => $operationId]);

            // One DENIED log per item (audit)
            if (count($items) > 0) {
                foreach ($items as $item) {
                    $snapshot = $item['asset_snapshot'] ?? [];
                    $this->logAction(
                        null,
                        $sellerId,
                        null,
                        null,
                        null,
                        AssetAction::SELL,
                        0,
                        (string)($snapshot['name'] ?? '') . ' — Cross-org sale denied by seller',
                        $operationId,
                        AssetRequestType::CROSS_ORG_SALE,
                        AssetStatus::DENIED,
                        false
                    );
                }
            } else {
                $asset = $this->getAssetById($legacyAssetId);
                $this->logAction(
                    $legacyAssetId > 0 ? $legacyAssetId : null,
                    $sellerId,
                    $asset?->role_context,
                    null,
                    null,
                    AssetAction::SELL,
                    0,
                    'Cross-org sale denied by seller',
                    $operationId,
                    AssetRequestType::CROSS_ORG_SALE,
                    AssetStatus::DENIED,
                    false
                );
            }

            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Phase 3b (Seller): Confirm aUEC receipt — deduct the sold quantity.
     *
     * Called when the seller manually confirms they received the aUEC in-game
     * from the buyer (the buyer has already confirmed asset receipt → portal
     * order status 'receipt_confirmed'). Deducts quantity from the seller's
     * asset (sets EMPTY if 0), confirms the PENDING CROSS_ORG_SALE transaction
     * to COMPLETED, and completes the seller's operation. After this, the
     * controller pushes the portal order to 'completed', which triggers the
     * buyer's container to auto-complete via confirmCrossOrgPurchaseCompletion().
     *
     * @param int $operationId  Seller's local operation id
     * @param int $sellerId     Seller user id
     * @return void
     */
    public function confirmCrossOrgSaleDispatch(int $operationId, int $sellerId): void
    {
        // Idempotency guard: if the operation is already COMPLETED, do nothing.
        $opCheck = $this->db->prepare('SELECT status FROM operations WHERE id = :id');
        $opCheck->execute([':id' => $operationId]);
        $opRow = $opCheck->fetch(\PDO::FETCH_ASSOC);
        if ($opRow && $opRow['status'] === OperationStatus::COMPLETED->value) {
            return; // Already completed — nothing to do
        }

        // Confirm the PENDING CROSS_ORG_SALE transaction (aUEC received).
        // This is a PURE financial action — it does NOT touch the asset or
        // create any asset_log. The asset deduction + SELL log completion
        // happen when the BUYER confirms receipt (portal = 'receipt_confirmed'
        // or 'completed'), via confirmCrossOrgSaleReceipt(). Asset and
        // transaction are independent.
        $existingTx = $this->findPendingSaleTransactionForOperation($operationId);
        if ($existingTx) {
            $this->getTransactionService()->updateTransactionStatus(
                (int)$existingTx['id'],
                \App\Enum\TransactionStatus::COMPLETED
            );
        }

        // The operation stays PENDING — it completes only when both the
        // seller confirmed aUEC (this method) AND the buyer confirmed receipt
        // (confirmCrossOrgSaleReceipt() updates the SELL log to COMPLETED).
        // When both are done, portal = 'completed' and confirmCrossOrgSaleCompletion()
        // completes the operation.
    }

    /**
     * Phase 3c (Seller): Confirm asset receipt by the buyer — deduct the asset.
     *
     * Called when the seller's container detects the portal order status is
     * 'receipt_confirmed' (buyer confirmed receipt, seller hasn't confirmed
     * aUEC yet) OR 'completed' (both confirmations done). Deducts the sold
     * quantity from the seller's asset (sets EMPTY if 0) and updates the SELL
     * asset_log (created in approveCrossOrgSale() with status AVAILABLE) to
     * COMPLETED. The CROSS_ORG_SALE bank_transaction is confirmed separately
     * in confirmCrossOrgSaleDispatch() (when the seller confirms aUEC). Asset
     * and transaction are independent.
     *
     * @param int $operationId Seller's local CROSS_ORG_SALE operation id
     * @param int $sellerId    Seller user id (0 when called from cron)
     * @return void
     */
    public function confirmCrossOrgSaleReceipt(int $operationId, int $sellerId): void
    {
        // Load ALL SELL logs (cart model: N items) — process each one that is
        // not yet COMPLETED (idempotent per item).
        $stmt = $this->db->prepare(
            "SELECT id, asset_id, quantity, status FROM asset_logs
             WHERE operation_id = :opId
               AND request_type = :reqType
               AND action = :action
             ORDER BY id ASC"
        );
        $stmt->execute([
            ':opId'    => $operationId,
            ':reqType' => AssetRequestType::CROSS_ORG_SALE->value,
            ':action'  => AssetAction::SELL->value,
        ]);
        $sellLogs = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($sellLogs) === 0) {
            return; // No SELL logs — nothing to do
        }

        $allCompleted = true;
        foreach ($sellLogs as $log) {
            if ($log['status'] !== AssetStatus::COMPLETED->value) {
                $allCompleted = false;
                break;
            }
        }
        if ($allCompleted) {
            return; // All items already dispatched — nothing to do
        }

        $this->db->beginTransaction();
        try {
            $dispatchedCount = 0;
            foreach ($sellLogs as $log) {
                if ($log['status'] === AssetStatus::COMPLETED->value) {
                    continue; // Already dispatched — skip (idempotent)
                }

                $assetId = (int)$log['asset_id'];
                $quantity = (float)$log['quantity'];
                $asset = $assetId > 0 ? $this->getAssetById($assetId) : null;

                if ($asset) {
                    // Deduct quantity from the seller's asset
                    $newQty = $asset->quantity - $quantity;
                    if ($newQty <= 0) {
                        $stmtUpd = $this->db->prepare(
                            "UPDATE assets SET quantity = 0, status = :emptyStatus WHERE id = :id"
                        );
                        $stmtUpd->execute([
                            ':emptyStatus' => AssetStatus::EMPTY->value,
                            ':id'          => $assetId,
                        ]);
                    } else {
                        $stmtUpd = $this->db->prepare(
                            "UPDATE assets SET quantity = :qty WHERE id = :id"
                        );
                        $stmtUpd->execute([':qty' => $newQty, ':id' => $assetId]);
                    }

                    // Log the asset deduction for audit trail
                    $this->logAction(
                        $assetId,
                        $sellerId,
                        $asset->role_context,
                        null,
                        null,
                        AssetAction::SELL,
                        $quantity,
                        trans('assets.cross_org_sale_asset_dispatched'),
                        $operationId,
                        AssetRequestType::CROSS_ORG_SALE,
                        AssetStatus::COMPLETED,
                        false
                    );
                }

                // Update THIS SELL log (created in approveCrossOrgSale() with
                // status AVAILABLE) to COMPLETED — the buyer confirmed receipt.
                $this->db->prepare(
                    "UPDATE asset_logs SET status = :status, updated_at = NOW() WHERE id = :id"
                )->execute([
                    ':status' => AssetStatus::COMPLETED->value,
                    ':id'     => (int)$log['id'],
                ]);
                $dispatchedCount++;
            }

            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Phase 4 (Seller): Auto-completion when the portal order becomes 'completed'.
     *
     * Called by cron/trade_orders_sync.php and OperationController::show() when
     * the portal order status is 'completed' (the buyer confirmed receipt AND
     * the seller confirmed aUEC). Completes the seller's CROSS_ORG_SALE
     * operation. By this point, both the SELL asset_log (updated to COMPLETED
     * by confirmCrossOrgSaleReceipt() when the buyer confirmed receipt) and
     * the CROSS_ORG_SALE bank_transaction (confirmed to COMPLETED by
     * confirmCrossOrgSaleDispatch() when the seller confirmed aUEC) are
     * already terminal, so this method only completes the operation.
     *
     * @param int $operationId Seller's local CROSS_ORG_SALE operation id
     * @param int $sellerId    Seller user id (0 when called from cron)
     * @return void
     */
    public function confirmCrossOrgSaleCompletion(int $operationId, int $sellerId): void
    {
        // Idempotency guard: if the operation is already COMPLETED, do nothing.
        $opCheck = $this->db->prepare('SELECT status, type FROM operations WHERE id = :id');
        $opCheck->execute([':id' => $operationId]);
        $opRow = $opCheck->fetch(\PDO::FETCH_ASSOC);
        if (!$opRow) {
            return;
        }
        if ($opRow['status'] === OperationStatus::COMPLETED->value) {
            return; // Already completed — nothing to do
        }

        // Safety: only complete CROSS_ORG_SALE operations
        if ($opRow['type'] !== \App\Enum\OperationType::CROSS_ORG_SALE->value) {
            return;
        }

        $this->db->beginTransaction();
        try {
            // Log the auto-completion for audit trail
            $this->logAction(
                null,
                $sellerId,
                \App\Enum\SystemRole::MERCHANT->value,
                $sellerId,
                \App\Enum\SystemRole::MERCHANT->value,
                AssetAction::APPROVE,
                0,
                trans('assets.cross_org_sale_auto_completed'),
                $operationId,
                AssetRequestType::CROSS_ORG_SALE,
                AssetStatus::COMPLETED,
                false
            );

            // Complete the seller's operation — all local movements are
            // now terminal (SELL log + CROSS_ORG_SALE transaction).
            if (!$this->getOperationService()->hasPendingMovements($operationId)) {
                $this->getOperationService()->forceUpdateOperationStatus(
                    $operationId,
                    OperationStatus::COMPLETED
                );
            }

            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cancel a cross-org sale (seller cancels after approval, before dispatch).
     *
     * @param int $operationId Seller's local operation id
     * @param int $sellerId    Seller user id
     * @return void
     */
    public function cancelCrossOrgSale(int $operationId, int $sellerId): void
    {
        $this->db->beginTransaction();
        try {
            // Delete PENDING CROSS_ORG_SALE transaction if it exists
            $existingTx = $this->findPendingSaleTransactionForOperation($operationId);
            if ($existingTx) {
                $this->getTransactionService()->deleteTransaction((int)$existingTx['id']);
            }

            $this->logAction(
                null,
                $sellerId,
                null,
                null,
                null,
                AssetAction::DENY,
                0,
                'Cross-org sale cancelled by seller',
                $operationId,
                AssetRequestType::CROSS_ORG_SALE,
                AssetStatus::CANCELLED,
                false
            );

            $this->getOperationService()->forceUpdateOperationStatus(
                $operationId,
                OperationStatus::CANCELLED
            );

            $this->db->commit();
        } catch (\Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Lazy-get ScwService (not injected by default — used for location label resolution).
     */
    private ?\App\Service\ScwService $scwService = null;

    private function getScwService(): \App\Service\ScwService
    {
        return $this->scwService ??= new \App\Service\ScwService();
    }
}
