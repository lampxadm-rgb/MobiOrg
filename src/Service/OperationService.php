<?php

namespace App\Service;

use App\Core\Database;
use PDO;
use App\Enum\SystemRole;
use App\Enum\OperationType;
use App\Enum\OperationStatus;
use App\Enum\TransactionType;
use App\Enum\TransactionStatus;

class OperationService
{
    private PDO $pdo;
    private TransactionService $transactionService;

    public function __construct(?TransactionService $transactionService = null)
    {
        $this->pdo = Database::getInstance()->getConnection();
        $this->transactionService = $transactionService ?? new TransactionService();
    }

    /**
     * @return array<int, \App\Model\Operation>
     */
    public function getAdminHistoryOperations(int $viewerUserId = 0, bool $prioritizeOwnPendingEvent = false): array
    {
        return $this->getHistoryOperationsByMatch('1=1', [':viewer_user_id' => $viewerUserId], $prioritizeOwnPendingEvent);
    }

    /**
     * @return array<int, \App\Model\Operation>
     */
    public function getPersonalHistoryOperations(int $userId): array
    {
        return $this->getHistoryOperationsByMatch(
            '(bt.initiator_user_id = :user_id AND bt.initiator_role_context IS NULL) OR (bt.target_user_id = :user_id AND bt.target_role_context IS NULL)',
            [':user_id' => $userId, ':viewer_user_id' => $userId],
            true,
            "o.manager_user_id = :user_id AND (o.manager_role = '" . \App\Enum\SystemRole::UNIT_ROLE->value . "' OR o.manager_role IS NULL)"
        );
    }

    /**
     * @return array<int, \App\Model\Operation>
     */
    public function getRoleHistoryOperations(
        string $role,
        ?int $userId = null,
        bool $prioritizeOwnPendingEvent = false,
        int $viewerUserId = 0
    ): array
    {
        if ($userId !== null) {
            return $this->getHistoryOperationsByMatch(
                '(bt.initiator_role_context = :role AND bt.initiator_user_id = :user_id) OR (bt.target_role_context = :role AND bt.target_user_id = :user_id)',
                [':role' => $role, ':user_id' => $userId, ':viewer_user_id' => $viewerUserId],
                $prioritizeOwnPendingEvent,
                "o.manager_user_id = :user_id AND o.manager_role = :role"
            );
        }

        return $this->getHistoryOperationsByMatch(
            'bt.initiator_role_context = :role OR bt.target_role_context = :role',
            [':role' => $role, ':viewer_user_id' => $viewerUserId],
            $prioritizeOwnPendingEvent,
            "o.manager_role = :role"
        );
    }

    /**
     * @return array<int, \App\Model\Operation>
     */
    public function getAllRoleContextOperations(int $viewerUserId = 0, bool $prioritizeOwnPendingEvent = false): array
    {
        return $this->getHistoryOperationsByMatch(
            'bt.initiator_role_context IS NOT NULL OR bt.target_role_context IS NOT NULL',
            [':viewer_user_id' => $viewerUserId],
            $prioritizeOwnPendingEvent
        );
    }

    /**
     * Get all pending operations (operations with PENDING status and unassigned transactions).
     * These are operations waiting for banker approval to assign target role/user.
     *
     * @return array<int, \App\Model\Operation>
     */
    public function getPendingOperationsForBanker(int $viewerUserId = 0, bool $prioritizeOwnPendingEvent = false): array
    {
        return $this->getHistoryOperationsByMatch(
            'o.status = :status AND bt.status = :tx_status AND bt.target_user_id IS NULL AND bt.target_role_context IS NULL',
            [
                ':status' => OperationStatus::PENDING->value,
                ':tx_status' => TransactionStatus::PENDING->value,
                ':viewer_user_id' => $viewerUserId,
            ],
            $prioritizeOwnPendingEvent
        );
    }

    /**
     * @return array<int, array{id:int, created_at:string|null, created_by_username:string|null, tx_count:int}>
     */
    public function getPendingEventOperationsForSelection(): array
    {
        $sql = "SELECT o.id, o.created_at, u.username AS created_by_username, COUNT(bt.id) AS tx_count, MIN(de.name) AS event_name
                FROM operations o
                LEFT JOIN users u ON u.id = o.created_by
                LEFT JOIN users mu ON mu.id = o.manager_user_id
                LEFT JOIN bank_transactions bt ON bt.operation_id = o.id
                LEFT JOIN discord_events de ON de.operation_id = o.id
                WHERE o.type = :type
                  AND o.status = :status";

        $params = [
            ':type' => OperationType::EVENT->value,
            ':status' => OperationStatus::PENDING->value,
        ];

        $sql .= " GROUP BY o.id, o.created_at, u.username
                  ORDER BY o.created_at DESC, o.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get pending EVENT operations filtered by user participation.
     *
     * Only returns operations the user can add transactions to:
     * - Admin/Banker sees all
     * - For operations with linked events: user must have participated in at least one
     * - For operations without linked events: user must have participated in at least one sell_group event
     *
     * @param int $userId
     * @return array<int, array{id:int, created_at:string|null, created_by_username:string|null, tx_count:int}>
     */
    public function getPendingEventOperationsForUser(int $userId): array
    {
        $allOperations = $this->getPendingEventOperationsForSelection();

        // Admin/Banker sees all
        if (\user_can(SystemRole::ADMIN) || \user_can(SystemRole::BANKER)) {
            return $allOperations;
        }

        $eventService = new \App\Service\EventService();
        $participatingEventIds = $eventService->getParticipatingEventIds($userId);

        // Get sell_group event IDs once for reuse
        $sellGroupEvents = $eventService->getEventsBySellGroup();
        $sellGroupEventIds = $sellGroupEvents
            ? array_map('intval', array_column($sellGroupEvents, 'id'))
            : [];

        $filtered = [];
        foreach ($allOperations as $op) {
            $opId = (int)$op['id'];
            $linkedEvents = $eventService->getEventsByOperationId($opId);

            if (!empty($linkedEvents)) {
                // Operation has linked events — user must have participated in at least one
                $linkedEventIds = array_map('intval', array_column($linkedEvents, 'id'));
                if (!empty(array_intersect($participatingEventIds, $linkedEventIds))) {
                    $filtered[] = $op;
                }
            } else {
                // No linked events — generic org operation, check sell_group participation
                if (!empty($sellGroupEventIds) && !empty(array_intersect($participatingEventIds, $sellGroupEventIds))) {
                    $filtered[] = $op;
                }
            }
        }

        return $filtered;
    }

    /**
     * @return array{id: int, operation: \App\Model\Operation, transactions: array<int, \App\Model\Transaction>}|null
     */
    public function getOperationDetailForViewer(int $operationId, int $viewerUserId, bool $canViewAll, array $viewerRoles): ?array
    {
        $stmtOp = $this->pdo->prepare(
            "SELECT o.*, u.username AS created_by_username, mu.username AS manager_username
             FROM operations o
             LEFT JOIN users u ON u.id = o.created_by
             LEFT JOIN users mu ON mu.id = o.manager_user_id
             WHERE o.id = :operation_id"
        );
        $stmtOp->execute([':operation_id' => $operationId]);
        $operation = $stmtOp->fetchObject(\App\Model\Operation::class);

        if (!$operation) {
            return null;
        }

        if (!$canViewAll) {
            $params = [':operation_id' => $operationId, ':viewer_user_id' => $viewerUserId];
            $conds = ['(bt.initiator_user_id = :viewer_user_id AND bt.initiator_role_context IS NULL)'];

            if (!empty($viewerRoles)) {
                $rolePlaceholders = [];
                foreach (array_values($viewerRoles) as $idx => $roleVal) {
                    $ph = ':viewer_role_' . $idx;
                    $rolePlaceholders[] = $ph;
                    $params[$ph] = $roleVal;
                }

                $in = implode(', ', $rolePlaceholders);
                $conds[] = "(bt.initiator_user_id = :viewer_user_id AND bt.initiator_role_context IN ($in))";
                $conds[] = "(bt.target_user_id = :viewer_user_id AND bt.target_role_context IN ($in))";
            }

            $accessSql = "SELECT 1
                          FROM bank_transactions bt
                          WHERE bt.operation_id = :operation_id
                            AND (" . implode(' OR ', $conds) . ")
                          LIMIT 1";
            $stmtAccess = $this->pdo->prepare($accessSql);
            $stmtAccess->execute($params);

            if (!$stmtAccess->fetchColumn()) {
                // Also grant access via asset_logs (asset-only operations):
                // creator, or any initiator/target across all log rows for this operation.
                $assetAccessSql = "SELECT 1 FROM operations o
                                   WHERE o.id = :operation_id AND (
                                       o.created_by = :viewer_user_id
                                       OR EXISTS (
                                           SELECT 1 FROM asset_logs al
                                           WHERE al.operation_id = :operation_id
                                             AND (al.initiator_id = :viewer_user_id OR al.target_id = :viewer_user_id)
                                       )
                                   ) LIMIT 1";
                $stmtAssetAccess = $this->pdo->prepare($assetAccessSql);
                $stmtAssetAccess->execute([':operation_id' => $operationId, ':viewer_user_id' => $viewerUserId]);

                if (!$stmtAssetAccess->fetchColumn()) {
                    return null;
                }
            }
        }

        $stmtTx = $this->pdo->prepare(
            "SELECT bt.*, ui.username AS initiator_username, ut.username AS target_username
             FROM bank_transactions bt
             LEFT JOIN users ui ON ui.id = bt.initiator_user_id
             LEFT JOIN users ut ON ut.id = bt.target_user_id
             WHERE bt.operation_id = :operation_id
             ORDER BY bt.created_at ASC, bt.id ASC"
        );
        $stmtTx->execute([':operation_id' => $operationId]);
        $transactions = $stmtTx->fetchAll(PDO::FETCH_CLASS, \App\Model\Transaction::class);

        $stmtAl = $this->pdo->prepare(
            "SELECT al.*, ui.username AS initiator_username, ut.username AS target_username,
                    a.asset_type, a.reference_id,
                    COALESCE(it.name, cm.name) AS asset_name
             FROM asset_logs al
             LEFT JOIN users ui ON ui.id = al.initiator_id
             LEFT JOIN users ut ON ut.id = al.target_id
             LEFT JOIN assets a ON a.id = al.asset_id
             LEFT JOIN items it ON a.asset_type = 'ITEM' AND it.id = a.reference_id
             LEFT JOIN commodities cm ON a.asset_type = 'COMMODITY' AND cm.id = a.reference_id
             WHERE al.operation_id = :operation_id
             ORDER BY al.id ASC"
        );
        $stmtAl->execute([':operation_id' => $operationId]);
        $assetLogs = array_map(
            static fn(array $row) => new \App\Model\AssetLog($row),
            $stmtAl->fetchAll(PDO::FETCH_ASSOC)
        );

        $this->populateManagerForOperation($operation, $transactions);

        // For EVENT operations, if a non-privileged viewer has own pending transactions,
        // show only those pending entries in detail.
        if (
            !$canViewAll
            && (string)$operation->type === OperationType::EVENT->value
        ) {
            $ownPendingTransactions = array_values(array_filter(
                $transactions,
                static fn($tx) =>
                    (int)($tx->initiator_user_id ?? 0) === $viewerUserId
                    && (string)($tx->status ?? '') === TransactionStatus::PENDING->value
            ));

            if (!empty($ownPendingTransactions)) {
                $transactions = $ownPendingTransactions;
            }
        }

        $operation->transactions = $transactions;
        $operation->asset_logs   = $assetLogs;

        return [
            'id'          => $operationId,
            'operation'   => $operation,
            'transactions' => $transactions,
            'asset_logs'  => $assetLogs,
        ];
    }

    // -------------------------------------------------------------------------
    // Asset-Operations History (mirrors bank history methods using asset_logs)
    // -------------------------------------------------------------------------

    /**
     * Personal asset-operations visible to the given user (they appear as initiator without a role context).
     *
     * @return array<int, \App\Model\Operation>
     */
    public function getPersonalAssetOperations(int $userId): array
    {
        return $this->getAssetHistoryOperationsByMatch(
            'al0.initiator_id = :user_id AND al0.initiator_role_context IS NULL',
            [':user_id' => $userId]
        );
    }

    /**
     * Asset-operations visible for a specific role context, optionally scoped to a single user.
     *
     * @return array<int, \App\Model\Operation>
     */
    public function getRoleAssetOperations(string $role, ?int $userId = null): array
    {
        if ($userId !== null) {
            return $this->getAssetHistoryOperationsByMatch(
                '(al0.initiator_role_context = :role AND al0.initiator_id = :user_id)
                 OR (al0.target_role_context = :role AND al0.target_id = :user_id)',
                [':role' => $role, ':user_id' => $userId],
                "o.manager_user_id = :user_id AND o.manager_role = :role"
            );
        }

        return $this->getAssetHistoryOperationsByMatch(
            'al0.initiator_role_context = :role OR al0.target_role_context = :role',
            [':role' => $role],
            "o.manager_role = :role"
        );
    }

    /**
     * All asset-operations (admin / storekeeper-all view).
     *
     * @return array<int, \App\Model\Operation>
     */
    public function getAllAssetOperations(): array
    {
        return $this->getAssetHistoryOperationsByMatch('1=1', []);
    }

    /**
     * Core query for asset-operations history.  Mirrors getHistoryOperationsByMatch() but
     * uses asset_logs instead of bank_transactions.
     *
     * @param array<string, mixed> $params
     * @return array<int, \App\Model\Operation>
     */
    private function getAssetHistoryOperationsByMatch(
        string $matchCondition,
        array $params = [],
        string $managerCondition = 'FALSE'
    ): array {
        // EXISTS alias (al0.*) and DISPLAY alias (ald.*) derived from caller condition
        $matchExists  = str_replace('al.', 'al0.', $matchCondition);
        $assetTypes   = "'" . implode("','", \App\Enum\OperationType::getAssetTypes()) . "'";

        $sql = "SELECT o.*, u.username AS created_by_username, mu.username AS manager_username,
                       ald.id                      AS display_transaction_id,
                       ald.action                  AS display_transaction_type,
                       CAST(ald.quantity AS INT)   AS display_transaction_amount,
                       '+'                         AS display_transaction_sign,
                       COALESCE(al_latest.status, o.status) AS display_transaction_status,
                       ald.initiator_id            AS display_initiator_user_id,
                       ald.initiator_role_context  AS display_initiator_role_context,
                       ui.username                 AS display_initiator_username,
                       ald.target_id               AS display_target_user_id,
                       ald.target_role_context     AS display_target_role_context,
                       ut.username                 AS display_target_username,
                       ald.notes                   AS display_transaction_notes
                FROM operations o
                LEFT JOIN users u  ON u.id  = o.created_by
                LEFT JOIN users mu ON mu.id = o.manager_user_id
                -- Display row: first asset_log for this operation
                LEFT JOIN LATERAL (
                    SELECT ald_inner.*
                    FROM asset_logs ald_inner
                    WHERE ald_inner.operation_id = o.id
                    ORDER BY ald_inner.id ASC
                    LIMIT 1
                ) ald ON TRUE
                LEFT JOIN users ui ON ui.id = ald.initiator_id
                LEFT JOIN users ut ON ut.id = ald.target_id
                -- Latest workflow status for list-view badge
                LEFT JOIN LATERAL (
                    SELECT al_last.status AS status
                    FROM asset_logs al_last
                    WHERE al_last.operation_id = o.id
                      AND al_last.request_type IS NOT NULL
                    ORDER BY al_last.id DESC
                    LIMIT 1
                ) al_latest ON TRUE
                WHERE (
                    EXISTS (
                        SELECT 1
                        FROM asset_logs al0
                        WHERE al0.operation_id = o.id
                          AND ($matchExists)
                    )
                    OR ($managerCondition)
                )
                AND o.type IN ($assetTypes)
                ORDER BY o.created_at DESC, o.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_CLASS, \App\Model\Operation::class);
    }

    /**
     * @return array<int, \App\Model\Operation>
     */
    private function getHistoryOperationsByMatch(
        string $matchCondition,
        array $params = [],
        bool $prioritizeOwnPendingEvent = false,
        string $managerCondition = 'FALSE'
    ): array
    {
        $matchExists = str_replace('bt.', 'bt0.', $matchCondition);
        $matchDisplay = str_replace('bt.', 'btd.', $matchCondition);
        if ($prioritizeOwnPendingEvent && !isset($params[':viewer_user_id'])) {
            $params[':viewer_user_id'] = 0;
        }
        if (!$prioritizeOwnPendingEvent && isset($params[':viewer_user_id'])) {
            unset($params[':viewer_user_id']);
        }

        $rolePriority = isset($params[':role'])
            ? "CASE WHEN btd.target_role_context = :role THEN 0 ELSE 1 END,"
            : "CASE 
                   WHEN btd.target_role_context = 'banker' THEN 0 
                   WHEN btd.target_role_context = btd.initiator_role_context THEN 1
                   WHEN btd.target_role_context IS NOT NULL THEN 2 
                   ELSE 3 
               END,";

        $eventPendingPriorityOrder = $prioritizeOwnPendingEvent
            ? "CASE
                   WHEN o.type = 'EVENT'
                        AND btd.status = 'PENDING'
                        AND btd.initiator_user_id = :viewer_user_id
                   THEN 0
                   ELSE 1
               END"
            : "CASE WHEN 1=1 THEN 0 END";
                $eventAmountExpression = $prioritizeOwnPendingEvent
                        ? "ABS(COALESCE((
                                     SELECT SUM(CASE WHEN bt_sum.sign = '+' THEN bt_sum.amount ELSE -bt_sum.amount END)
                                     FROM bank_transactions bt_sum
                                     WHERE bt_sum.operation_id = o.id
                                         AND bt_sum.status = 'PENDING'
                                         AND bt_sum.initiator_user_id = :viewer_user_id
                             ), 0))"
                        : "ABS(COALESCE((
                                     SELECT SUM(CASE WHEN bt_sum.sign = '+' THEN bt_sum.amount ELSE -bt_sum.amount END)
                                     FROM bank_transactions bt_sum
                                     WHERE bt_sum.operation_id = o.id
                                         AND bt_sum.status IN ('COMPLETED', 'CONFIRMED')
                             ), 0))";
                $eventSignExpression = $prioritizeOwnPendingEvent
                        ? "CASE
                                     WHEN COALESCE((
                                             SELECT SUM(CASE WHEN bt_sum.sign = '+' THEN bt_sum.amount ELSE -bt_sum.amount END)
                                             FROM bank_transactions bt_sum
                                             WHERE bt_sum.operation_id = o.id
                                                 AND bt_sum.status = 'PENDING'
                                                 AND bt_sum.initiator_user_id = :viewer_user_id
                                     ), 0) < 0 THEN '-'
                                     ELSE '+'
                             END"
                        : "CASE
                                     WHEN COALESCE((
                                             SELECT SUM(CASE WHEN bt_sum.sign = '+' THEN bt_sum.amount ELSE -bt_sum.amount END)
                                             FROM bank_transactions bt_sum
                                             WHERE bt_sum.operation_id = o.id
                                                 AND bt_sum.status IN ('COMPLETED', 'CONFIRMED')
                                     ), 0) < 0 THEN '-'
                                     ELSE '+'
                             END";

        $sql = "SELECT o.*, u.username AS created_by_username, mu.username AS manager_username,
                       dt.id AS display_transaction_id,
                       dt.transaction_type AS display_transaction_type,
                       CASE
                           WHEN o.type = 'EVENT' THEN $eventAmountExpression
                           ELSE COALESCE(dt.amount, 0)
                       END AS display_transaction_amount,
                       CASE
                           WHEN o.type = 'EVENT' THEN $eventSignExpression
                           ELSE COALESCE(dt.sign, '+')
                       END AS display_transaction_sign,
                       o.status AS display_transaction_status,
                       dt.initiator_user_id AS display_initiator_user_id,
                       dt.initiator_role_context AS display_initiator_role_context,
                       dt.initiator_username AS display_initiator_username,
                       dt.target_user_id AS display_target_user_id,
                       dt.target_role_context AS display_target_role_context,
                       dt.target_username AS display_target_username,
                       dt.notes AS display_transaction_notes
                FROM operations o
                LEFT JOIN users u ON u.id = o.created_by
                LEFT JOIN users mu ON mu.id = o.manager_user_id
                LEFT JOIN LATERAL (
                    SELECT btd.*, ui.username AS initiator_username, ut.username AS target_username
                    FROM bank_transactions btd
                    LEFT JOIN users ui ON ui.id = btd.initiator_user_id
                    LEFT JOIN users ut ON ut.id = btd.target_user_id
                    WHERE btd.operation_id = o.id
                      AND ($matchDisplay)
                                        ORDER BY $eventPendingPriorityOrder, $rolePriority btd.created_at ASC, btd.id ASC
                    LIMIT 1
                ) dt ON TRUE
                WHERE (
                    EXISTS (
                        SELECT 1
                        FROM bank_transactions bt0
                        WHERE bt0.operation_id = o.id
                          AND ($matchExists)
                    )
                    OR ($managerCondition)
                )
                AND o.type IN ('" . implode("','", \App\Enum\OperationType::getBankTypes()) . "')
                ORDER BY o.created_at DESC, o.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_CLASS, \App\Model\Operation::class);
    }

    /**
     * Esegue un trasferimento di fondi creando l'Operazione e due Transazioni (in e out).
     */
    public function executeTransfer(
        int $initiatorId, 
        SystemRole $fromRole, 
        SystemRole $toRole, 
        int $incomeAmount, 
        int $expenseAmount, 
        ?int $targetUserId, 
        string $notes = ''
    ): int {
        $this->pdo->beginTransaction();
        try {
            // 1. Crea l'Operazione
            $stmt = $this->pdo->prepare("INSERT INTO operations (type, status, created_by, description) VALUES (?, ?, ?, ?) RETURNING id");
            $stmt->execute([OperationType::FUNDS_TRANSFER->value, OperationStatus::COMPLETED->value, $initiatorId, $notes]);
            $operationId = (int)$stmt->fetchColumn();

            // 2. Transazione in Uscita (mittente)
            $this->transactionService->createTransaction(
                $initiatorId,
                TransactionType::TRANSFER,
                $expenseAmount,
                '-',
                $notes,
                TransactionStatus::COMPLETED,
                $initiatorId,
                $fromRole,
                $fromRole,
                $operationId
            );

            // 3. Transazione in Entrata (destinatario)
            $this->transactionService->createTransaction(
                $initiatorId,
                TransactionType::TRANSFER,
                $incomeAmount,
                '+',
                $notes,
                TransactionStatus::COMPLETED,
                $targetUserId,
                $toRole,
                $fromRole,
                $operationId
            );

            $this->pdo->commit();
            return $operationId;
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Crea un'operazione singola di spesa (Expense)
     */
    public function createExpense(int $userId, string $roleContext, float $amount, string $notes = ''): int
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("INSERT INTO operations (type, status, created_by, description) VALUES (?, ?, ?, ?) RETURNING id");
            $stmt->execute([OperationType::EXPENSE->value, OperationStatus::COMPLETED->value, $userId, $notes]);
            $operationId = (int)$stmt->fetchColumn();

            $sysRole = SystemRole::tryFrom($roleContext);

            $this->transactionService->createTransaction(
                $userId,
                TransactionType::OUTGO, // Assuming this exists or falls back
                $amount,
                '-',
                $notes,
                TransactionStatus::COMPLETED,
                $userId,
                $sysRole,
                $sysRole,
                $operationId
            );

            $this->pdo->commit();
            return $operationId;
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Crea un'operazione generica di entrata da parte di un utente (Donazione, ecc) sempre in STATO PENDING
     */
    public function createUserIncome(int $userId, TransactionType $type, int $amount, string $notes = '', bool $autoApproveBanker = false): int
    {
        $this->pdo->beginTransaction();
        try {
            $opType = $type === TransactionType::DONATION ? OperationType::DONATION : ($type === TransactionType::EVENT_PROFIT ? OperationType::EVENT : OperationType::INCOME);
            
            $opStatus = $autoApproveBanker ? OperationStatus::COMPLETED->value : OperationStatus::PENDING->value;
            
            // Bank operations destined to org always have manager_role = BANKER
            // manager_user_id is set only when the first action identifies who the manager is
            $managerRole = SystemRole::BANKER->value;
            $managerUserId = $autoApproveBanker ? $userId : null;

            $stmt = $this->pdo->prepare("INSERT INTO operations (type, status, created_by, description, manager_role, manager_user_id) VALUES (?, ?, ?, ?, ?, ?) RETURNING id");
            $stmt->execute([$opType->value, $opStatus, $userId, $notes, $managerRole, $managerUserId]);
            $operationId = (int)$stmt->fetchColumn();

            $txStatus = $autoApproveBanker ? TransactionStatus::COMPLETED : TransactionStatus::PENDING;
            $targetUserId = $autoApproveBanker ? $userId : null;
            $targetRole = $autoApproveBanker ? SystemRole::BANKER : null;

            $this->transactionService->createTransaction(
                $userId,
                $type,
                $amount,
                '+',
                $notes,
                $txStatus,
                $targetUserId,
                $targetRole,
                null,
                $operationId
            );

            $this->pdo->commit();
            return $operationId;
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function createEventMovement(
        int $userId,
        TransactionType $type,
        int $amount,
        string $notes = '',
        ?string $actingManagerRole = null,
        ?int $operationId = null,
        ?int $managerUserId = null
    ): int
    {
        if (!in_array($type, [TransactionType::EVENT_PROFIT, TransactionType::EVENT_OUTGO], true)) {
            throw new \InvalidArgumentException('Invalid event transaction type.');
        }

        if ($amount <= 0) {
            throw new \InvalidArgumentException('Amount must be greater than zero.');
        }

        $this->pdo->beginTransaction();
        try {
            if ($operationId !== null && $operationId > 0) {
                $stmtCheck = $this->pdo->prepare(
                    "SELECT o.id
                     FROM operations o
                     WHERE o.id = :operation_id
                       AND o.type = :type
                       AND o.status = :status
                     LIMIT 1"
                );
                $stmtCheck->execute([
                    ':operation_id' => $operationId,
                    ':type' => OperationType::EVENT->value,
                    ':status' => OperationStatus::PENDING->value,
                ]);

                if (!$stmtCheck->fetchColumn()) {
                    throw new \RuntimeException('Selected operation is invalid or not accessible.');
                }
            } else {
                // EVENT operations: manager_role/manager_user_id assignment depends on the acting role.
                // - Org roles (BANKER, CAPTAIN, etc.): manager_role=role, manager_user_id from caller.
                // - UNIT_ROLE (Personal): manager_role=NULL, manager_user_id=creator_id.
                // - No acting role (org event / sell_group): manager_role=BANKER, manager_user_id=NULL.
                if ($actingManagerRole !== null) {
                    $dbManagerRole = $actingManagerRole;
                    $dbManagerUserId = $managerUserId;
                } else {
                    // UNIT_ROLE: manager_role stays NULL in DB, manager_user_id from caller.
                    $dbManagerRole = null;
                    $dbManagerUserId = $managerUserId;
                }

                $stmt = $this->pdo->prepare("INSERT INTO operations (type, status, created_by, description, manager_role, manager_user_id) VALUES (?, ?, ?, ?, ?, ?) RETURNING id");
                $stmt->execute([OperationType::EVENT->value, OperationStatus::PENDING->value, $userId, $notes, $dbManagerRole, $dbManagerUserId]);
                $operationId = (int)$stmt->fetchColumn();
            }

            $sign = $type === TransactionType::EVENT_OUTGO ? '-' : '+';
            
            $status = TransactionStatus::PENDING;
            $targetUserId = null;
            $targetRole = null;
            $initiatorRole = null;
            $bankerClaimedManager = false;

            if ($actingManagerRole === SystemRole::BANKER->value) {
                // BANKER-managed event (sell_group / org event with empty category):
                // If the user IS a banker, auto-confirm with banker context.
                // Otherwise, PENDING — needs banker approval.
                // For org events (managerUserId=null), any banker can auto-confirm.
                // For banker-managed events with a specific manager, only that manager can auto-confirm.
                // BUG FIX: initiator_role_context must reflect the user's ACTUAL role, not the fallback manager role.
                // A non-banker creating an org event should have initiator_role_context=NULL (personal),
                // not BANKER — they don't have the banker role.
                $isBanker = user_can(SystemRole::BANKER);
                $initiatorRole = $isBanker ? SystemRole::BANKER : null;
                $isManager = ($managerUserId === null) ? $isBanker : ($userId === $managerUserId);

                if ($isManager) {
                    // Manager (banker) is creating the transaction — auto-confirm if sufficient banker funds
                    $hasFunds = true;
                    if ($sign === '-') {
                        $currentFunds = $this->transactionService->getUserRoleFunds($userId, SystemRole::BANKER);
                        if ($amount > $currentFunds) {
                            $hasFunds = false;
                        }
                    }

                    if ($hasFunds) {
                        $status = TransactionStatus::CONFIRMED;
                        $targetUserId = $userId;
                        $targetRole = SystemRole::BANKER;
                    }

                    // For org events (manager_user_id=null), the first banker to act becomes the manager
                    if ($managerUserId === null) {
                        $bankerClaimedManager = true;
                    }
                }
                // When PENDING (not manager or insufficient funds), target is not yet determined
            } elseif ($actingManagerRole !== null) {
                // Other roles (captain, merchant, etc.): user acts in their role context.
                // Only the manager (event creator) can auto-confirm. Others must wait for approval.
                // BUG FIX: initiator_role_context must reflect the user's ACTUAL role.
                // If the user doesn't have the actingManagerRole, their initiator context is personal (null).
                $actingRoleEnum = SystemRole::tryFrom($actingManagerRole);
                $userHasRole = ($actingRoleEnum && user_can($actingRoleEnum));
                $initiatorRole = $userHasRole ? $actingRoleEnum : null;

                if ($userHasRole && $managerUserId !== null && $userId === $managerUserId) {
                    // Manager with the required role is creating the transaction — auto-confirm if sufficient role funds
                    $hasFunds = true;
                    if ($sign === '-') {
                        $currentFunds = $this->transactionService->getUserRoleFunds($userId, $actingRoleEnum);
                        if ($amount > $currentFunds) {
                            $hasFunds = false;
                        }
                    }

                    if ($hasFunds) {
                        $status = TransactionStatus::CONFIRMED;
                        $targetUserId = $userId;
                        $targetRole = $actingRoleEnum;
                    }
                }
                // When PENDING (not manager, insufficient funds, or user lacks role), target is not yet determined
            } else {
                // UNIT_ROLE (Personal): user acts in personal context.
                // Only the manager (event creator) can auto-confirm. Others must wait for approval.
                if ($managerUserId !== null && $userId === $managerUserId) {
                    $hasFunds = true;
                    if ($sign === '-') {
                        $currentFunds = $this->transactionService->getUserRoleFunds($userId, null);
                        if ($amount > $currentFunds) {
                            $hasFunds = false;
                        }
                    }

                    if ($hasFunds) {
                        $status = TransactionStatus::CONFIRMED;
                        $targetUserId = $userId;
                    }
                }
                // When PENDING, target is not yet determined — will be set on approval
                $targetRole = null;
                $initiatorRole = null;
            }

            $this->transactionService->createTransaction(
                $userId,
                $type,
                $amount,
                $sign,
                $notes,
                $status,
                $targetUserId,
                $targetRole,
                $initiatorRole,
                (int)$operationId
            );

            // For BANKER-managed org events (manager_user_id=null), the first banker to act becomes the manager.
            if ($bankerClaimedManager) {
                $this->updateOperationManagerInDb($operationId, SystemRole::BANKER->value, $userId);
            }

            $this->pdo->commit();
            return $operationId;
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Approva un'operazione in pending
     */
    public function approveOperationAndTransactions(int $transactionId, ?int $targetUserId, ?SystemRole $targetRole, int $calculatedAmount = 0): void
    {
        $this->pdo->beginTransaction();
        try {
            // Find transaction to get operation_id and transaction_type
            $stmt = $this->pdo->prepare("SELECT operation_id, amount, sign, transaction_type FROM bank_transactions WHERE id = ?");
            $stmt->execute([$transactionId]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);
            $operationId = $result['operation_id'] ?? null;
            $originalAmount = (int)($result['amount'] ?? 0);
            $transactionType = $result['transaction_type'] ?? '';
            $transactionSign = (string)($result['sign'] ?? '+');

            // If calculated_amount provided, update the transaction amount (for EVENT transactions)
            if ($calculatedAmount > 0 && $calculatedAmount !== $originalAmount) {
                $updateStmt = $this->pdo->prepare("UPDATE bank_transactions SET amount = ? WHERE id = ?");
                $updateStmt->execute([$calculatedAmount, $transactionId]);
            }

            // Fund check for single EVENT_OUTGO approval (banker pays out)
            $isEventTransaction = in_array($transactionType, ['EVENT_OUTGO', 'EVENT_PROFIT'], true);
            if ($isEventTransaction && $transactionSign === '-' && $targetUserId !== null) {
                $effectiveAmount = $calculatedAmount > 0 ? $calculatedAmount : $originalAmount;
                $this->transactionService->assertSufficientRoleFunds($targetUserId, $targetRole, $effectiveAmount);
            }

            // Update transaction status to COMPLETED with target user/role
            // Force nullifying target_role_context when target is personal (UNIT_ROLE / sell_group)
            $forceNullRole = ($targetRole === null);
            $this->transactionService->updateTransactionStatus($transactionId, TransactionStatus::COMPLETED, $targetUserId, $targetRole, $forceNullRole);

            // Only update operation status to COMPLETED for non-EVENT transactions
            // EVENT transactions keep the operation in PENDING state for banker review
            if ($operationId) {
                if (!$isEventTransaction) {
                    // For non-EVENT transactions (DONATION, PAYOUT, etc.), mark operation as COMPLETED
                    $stmtOp = $this->pdo->prepare("UPDATE operations SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                    $stmtOp->execute([OperationStatus::COMPLETED->value, $operationId]);

                    // Persist manager_user_id for bank operations if not already assigned
                    // (manager_role is already set at creation time)
                    $op = $this->getOperationById($operationId);
                    if ($op && empty($op->manager_user_id)) {
                        $this->updateOperationManagerInDb($operationId, $op->manager_role, $targetUserId);
                    }
                }
            }

            $this->pdo->commit();
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Approve all pending EVENT transactions in the operation for the same initiator,
     * applying tax once on the net signed amount.
     *
     * @param array<int,int> $transactionIds
     */
    public function approveEventTransactionsBatch(
        int $operationId,
        array $transactionIds,
        ?int $targetUserId,
        ?SystemRole $targetRole
    ): int {
        $ids = array_values(array_unique(array_filter(array_map('intval', $transactionIds), static fn(int $v): bool => $v > 0)));
        if (empty($ids)) {
            throw new \RuntimeException('No valid transactions selected for batch approval.');
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $sql = "SELECT id, initiator_user_id, amount, sign, status, transaction_type
                FROM bank_transactions
                WHERE operation_id = ?
                  AND id IN ($placeholders)
                  AND status = ?
                  AND transaction_type IN (?, ?)
                ORDER BY created_at ASC, id ASC";

        $params = array_merge(
            [$operationId],
            $ids,
            [
                TransactionStatus::PENDING->value,
                TransactionType::EVENT_OUTGO->value,
                TransactionType::EVENT_PROFIT->value,
            ]
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rows)) {
            throw new \RuntimeException('No pending EVENT transactions found for batch approval.');
        }

        $firstInitiatorId = (int)($rows[0]['initiator_user_id'] ?? 0);
        foreach ($rows as $row) {
            if ((int)($row['initiator_user_id'] ?? 0) !== $firstInitiatorId) {
                throw new \RuntimeException('Batch approval requires transactions from the same initiator.');
            }
        }

        $stmtOp = $this->pdo->prepare("SELECT manager_user_id FROM operations WHERE id = ?");
        $stmtOp->execute([$operationId]);
        $managerUserId = (int)$stmtOp->fetchColumn();

        $rawNetAmount = 0;
        foreach ($rows as $row) {
            $amount = (int)($row['amount'] ?? 0);
            $sign = (string)($row['sign'] ?? '+');
            $rawNetAmount += $sign === '-' ? -$amount : $amount;
        }

        $taxAmount = 0;
        $desiredNetAmount = $rawNetAmount;
        // Do not apply tax if the transaction initiator is the manager of the operation
        if ($rawNetAmount !== 0 && $firstInitiatorId !== $managerUserId) {
            $taxPercentage = $this->transactionService->getTaxPercentage();
            $taxAmount = (int)round(abs($rawNetAmount) * $taxPercentage / 100);
            // Net transfer after tax: raw - tax for both directions.
            $desiredNetAmount = $rawNetAmount - $taxAmount;
        }

        $delta = $desiredNetAmount - $rawNetAmount;

        // Fund check: when net is negative, banker pays out abs(desiredNetAmount)
        if ($desiredNetAmount < 0 && $targetUserId !== null) {
            $this->transactionService->assertSufficientRoleFunds($targetUserId, $targetRole, abs($desiredNetAmount));
        }

        $this->pdo->beginTransaction();
        try {
            // Apply tax delta once to a single transaction to preserve aggregate consistency.
            if ($delta !== 0) {
                $adjustTx = null;

                if ($rawNetAmount > 0) {
                    foreach ($rows as $row) {
                        if ((string)$row['sign'] === '+') {
                            $adjustTx = $row;
                            break;
                        }
                    }

                    if ($adjustTx !== null) {
                        $currentAmount = (int)$adjustTx['amount'];
                        $newAmount = max(0, $currentAmount + $delta); // delta is negative when tax is applied
                        $stmtAdjust = $this->pdo->prepare("UPDATE bank_transactions SET amount = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                        $stmtAdjust->execute([$newAmount, (int)$adjustTx['id']]);
                    }
                } elseif ($rawNetAmount < 0) {
                    foreach ($rows as $row) {
                        if ((string)$row['sign'] === '-') {
                            $adjustTx = $row;
                            break;
                        }
                    }

                    if ($adjustTx !== null) {
                        $currentAmount = (int)$adjustTx['amount'];
                        $newAmount = $currentAmount + abs($delta);
                        $stmtAdjust = $this->pdo->prepare("UPDATE bank_transactions SET amount = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                        $stmtAdjust->execute([$newAmount, (int)$adjustTx['id']]);
                    }
                }
            }

            // Force nullifying target_role_context when target is personal (UNIT_ROLE / sell_group)
            $forceNullRole = ($targetRole === null);
            foreach ($rows as $row) {
                $this->transactionService->updateTransactionStatus(
                    (int)$row['id'],
                    TransactionStatus::COMPLETED,
                    $targetUserId,
                    $targetRole,
                    $forceNullRole
                );
            }

            // Persist manager_user_id for EVENT operations if not already assigned
            // (manager_role is already set at creation time)
            $op = $this->getOperationById($operationId);
            if ($op && empty($op->manager_user_id)) {
                $this->updateOperationManagerInDb($operationId, $op->manager_role, $targetUserId);
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return count($rows);
    }

    /**
     * Elimina (annulla) una transazione/operazione
     */
    public function deleteTransactionAndOperation(int $transactionId): void
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT operation_id FROM bank_transactions WHERE id = ?");
            $stmt->execute([$transactionId]);
            $operationId = $stmt->fetchColumn();

            $this->transactionService->deleteTransaction($transactionId);

            if ($operationId) {
                // Check if this operation has any remaining transactions.
                $stmtCount = $this->pdo->prepare("SELECT COUNT(*) FROM bank_transactions WHERE operation_id = ?");
                $stmtCount->execute([$operationId]);
                $remainingTx = (int)$stmtCount->fetchColumn();

                if ($remainingTx === 0) {
                    // Check if it's an EVENT operation. If so, leave it PENDING maybe?
                    // Actually, if it has 0 transactions, we can cancel it or leave it. 
                    // Let's modify the behavior specifically.
                    
                    $stmtOpType = $this->pdo->prepare("SELECT type FROM operations WHERE id = ?");
                    $stmtOpType->execute([$operationId]);
                    $opType = $stmtOpType->fetchColumn();
                    
                    if ($opType === OperationType::EVENT->value) {
                         // EVENT operations serve as folders for multiple tx, they should remain PENDING until approved.
                         // So we don't automatically cancel them just because a transaction was deleted.
                    } else {
                         // For other single-tx operations, if the last tx is gone, the operation is practically void.
                         $stmtOp = $this->pdo->prepare("UPDATE operations SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                         $stmtOp->execute([OperationStatus::CANCELLED->value, $operationId]);
                    }
                } else {
                     // There are remaining transactions. Do not touch operation status!
                     // Earlier code was unconditionally updating without checking count.
                }
            }

            $this->pdo->commit();
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Delete the whole operation and all linked bank transactions.
     */
    public function deleteOperationWithTransactions(int $operationId): void
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("DELETE FROM bank_transactions WHERE operation_id = ?");
            $stmt->execute([$operationId]);

            $stmtOp = $this->pdo->prepare("DELETE FROM operations WHERE id = ?");
            $stmtOp->execute([$operationId]);

            $this->pdo->commit();
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Delete one transaction inside an operation.
     * Returns true if the parent operation is deleted because no transactions remain.
     */
    public function deleteTransactionFromOperation(int $operationId, int $transactionId): bool
    {
        $this->pdo->beginTransaction();
        try {
            $stmtCheck = $this->pdo->prepare("SELECT id FROM bank_transactions WHERE id = ? AND operation_id = ?");
            $stmtCheck->execute([$transactionId, $operationId]);

            if (!$stmtCheck->fetchColumn()) {
                throw new \RuntimeException('Transaction not found in this operation.');
            }

            $stmtDeleteTx = $this->pdo->prepare("DELETE FROM bank_transactions WHERE id = ?");
            $stmtDeleteTx->execute([$transactionId]);

            $stmtCount = $this->pdo->prepare("SELECT COUNT(*) FROM bank_transactions WHERE operation_id = ?");
            $stmtCount->execute([$operationId]);
            $remaining = (int)$stmtCount->fetchColumn();

            $operationDeleted = false;
            if ($remaining === 0) {
                $stmtDeleteOp = $this->pdo->prepare("DELETE FROM operations WHERE id = ?");
                $stmtDeleteOp->execute([$operationId]);
                $operationDeleted = true;
            }

            $this->pdo->commit();
            return $operationDeleted;
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Inserisce fondi forzatamente tramite interfaccia admin
     */
    public function executeAdminAdjustment(int $adminId, int $targetUserId, SystemRole $targetRole, float $amount, string $sign = '+'): int
    {
        $this->pdo->beginTransaction();
        try {
            $desc = $sign === '+' ? 'Admin addition' : 'Admin deduction';
            $stmt = $this->pdo->prepare("INSERT INTO operations (type, status, created_by, description) VALUES (?, ?, ?, ?) RETURNING id");
            $stmt->execute([OperationType::ADMIN_ADJUSTMENT->value, OperationStatus::COMPLETED->value, $adminId, $desc]);
            $operationId = (int)$stmt->fetchColumn();

            $this->transactionService->createTransaction(
                $adminId,
                TransactionType::ADJUSTMENT,
                $amount,
                $sign,
                $desc,
                TransactionStatus::COMPLETED,
                $targetUserId,
                $targetRole,
                SystemRole::ADMIN,
                $operationId
            );

            $this->pdo->commit();
            return $operationId;
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }


    /**
     * Recupera un'operazione per ID, includendo fetch delle transazioni collegate
     */
    public function getOperationById(int $operationId): ?\App\Model\Operation
    {
        $stmt = $this->pdo->prepare("SELECT * FROM operations WHERE id = ?");
        $stmt->execute([$operationId]);
        $stmt->setFetchMode(\PDO::FETCH_CLASS, \App\Model\Operation::class);
        /** @var \App\Model\Operation|false $operation */
        $operation = $stmt->fetch();

        if (!$operation) {
            return null;
        }

        // Fetch user who created
        if ($operation->created_by) {
            $uStmt = $this->pdo->prepare("SELECT username FROM users WHERE id = ?");
            $uStmt->execute([$operation->created_by]);
            $operation->created_by_username = $uStmt->fetchColumn() ?: null;
        }

        // Fetch transactions
        $stmtTx = $this->pdo->prepare("
            SELECT bt.*, 
                   iu.username as initiator_username, 
                   tu.username as target_username
            FROM bank_transactions bt
            LEFT JOIN users iu ON iu.id = bt.initiator_user_id
            LEFT JOIN users tu ON tu.id = bt.target_user_id
            WHERE bt.operation_id = ?
            ORDER BY bt.id ASC
        ");
        $stmtTx->execute([$operationId]);
        $operation->transactions = $stmtTx->fetchAll(\PDO::FETCH_CLASS, \App\Model\Transaction::class);

        // Fetch asset_logs
        $stmtLog = $this->pdo->prepare("
            SELECT al.*, 
                   ui.username AS initiator_username, 
                   ut.username AS target_username
            FROM asset_logs al
            LEFT JOIN users ui ON al.initiator_id = ui.id
            LEFT JOIN users ut ON al.target_id = ut.id
            WHERE al.operation_id = ?
            ORDER BY al.id ASC
        ");
        $stmtLog->execute([$operationId]);
        $operation->asset_logs = array_map(fn($row) => new \App\Model\AssetLog($row), $stmtLog->fetchAll(\PDO::FETCH_ASSOC));

        $this->populateManagerForOperation($operation, $operation->transactions);

        return $operation;
    }

    public function createAssetOperation(
        int $userId,
        \App\Enum\OperationType $type,
        \App\Enum\OperationStatus $status,
        string $notes = '',
        ?string $managerRole = null,
        ?int $managerUserId = null
    ): int {
        $ownTxn = !$this->pdo->inTransaction();
        if ($ownTxn) {
            $this->pdo->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare("INSERT INTO operations (type, status, created_by, description, manager_role, manager_user_id) VALUES (?, ?, ?, ?, ?, ?) RETURNING id");
            $stmt->execute([
                $type->value,
                $status->value,
                $userId,
                $notes,
                $managerRole,
                $managerUserId
            ]);
            $operationId = (int)$stmt->fetchColumn();
            if ($ownTxn) {
                $this->pdo->commit();
            }
            return $operationId;
        } catch (\Exception $e) {
            if ($ownTxn) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function populateManagerForOperation(\App\Model\Operation $operation, array $transactions = []): void
    {
        // 1. sync back managerRole and managerUserId from DB columns if assigned (immutable)
        if (!empty($operation->manager_role)) {
            $operation->manager_role = $operation->manager_role;
            if (!empty($operation->manager_user_id)) {
                $operation->manager_user_id = $operation->manager_user_id;
            }
            if ($operation->manager_user_id !== null && empty($operation->manager_username)) {
                $stmtU = $this->pdo->prepare("SELECT username FROM users WHERE id = :id");
                $stmtU->execute([':id' => $operation->manager_user_id]);
                $operation->manager_username = $stmtU->fetchColumn() ?: null;
            }
            return; // Already resolved and stored
        }

        // 2. Fallback to dynamic legacy evaluation if columns are NULL

        // For asset operations, manager_role NULL means "any systemrole can handle it" — don't default to BANKER
        // EVENT is in both bank and asset types — treat it as a bank type for manager resolution
        $assetTypes = \App\Enum\OperationType::getAssetTypes();
        $bankTypes = \App\Enum\OperationType::getBankTypes();
        if (in_array($operation->type, $assetTypes, true) && !in_array($operation->type, $bankTypes, true)) {
            // Leave manager_role as NULL — no specific role manager for asset operations
            // The manager_user_id may still be set (e.g., the donor for a donation)
            if ($operation->manager_user_id !== null && empty($operation->manager_username)) {
                $stmtU = $this->pdo->prepare("SELECT username FROM users WHERE id = :id");
                $stmtU->execute([':id' => $operation->manager_user_id]);
                $operation->manager_username = $stmtU->fetchColumn() ?: null;
            }
            return;
        }

        // For EVENT operations with NULL manager_role, resolve from linked event
        if ($operation->type === \App\Enum\OperationType::EVENT->value) {
            $eventService = new \App\Service\EventService();
            $relatedEvents = $eventService->getEventsByOperationId($operation->id);
            $sellGroupEvents = $eventService->getEventsBySellGroup() ?? [];

            $primaryEvent = !empty($relatedEvents) ? reset($relatedEvents) : (!empty($sellGroupEvents) ? reset($sellGroupEvents) : null);

            if ($primaryEvent) {
                $evManagerRole = null;
                if (!empty($primaryEvent['category_roles'])) {
                    $decoded = json_decode($primaryEvent['category_roles'], true);
                    if (is_array($decoded) && !empty($decoded)) {
                        $evManagerRole = strtolower(trim($decoded[0]));
                    }
                }

                if (empty($evManagerRole)) {
                    // Empty category → org event, manager is BANKER with no specific user
                    $operation->manager_role = \App\Enum\SystemRole::BANKER->value;
                    $operation->manager_user_id = null;
                    $this->updateOperationManagerInDb($operation->id, $operation->manager_role, null);
                    return;
                }

                // Category has a role
                $resolvedRole = $evManagerRole;
                $operation->manager_user_id = (int)$primaryEvent['creator_id'];
                
                if ($operation->manager_user_id > 0) {
                    $stmtU = $this->pdo->prepare("SELECT username FROM users WHERE id = :id");
                    $stmtU->execute([':id' => $operation->manager_user_id]);
                    $operation->manager_username = $stmtU->fetchColumn() ?: null;
                }

                if ($resolvedRole === \App\Enum\SystemRole::UNIT_ROLE->value) {
                    // UNIT_ROLE (Personal): keep manager_role NULL in both DB and memory.
                    // Only persist manager_user_id. The NULL manager_role signals "Personal"
                    // to templates and permission logic.
                    $this->updateOperationManagerInDb($operation->id, null, $operation->manager_user_id);
                } else {
                    // Other roles: set manager_role in memory and persist both to DB
                    $operation->manager_role = $resolvedRole;
                    $this->updateOperationManagerInDb($operation->id, $operation->manager_role, $operation->manager_user_id);
                }
                return;
            }
        }

        // For EVENT_PAYMENT and SALARY_PAYMENT with NULL manager_role, NULL means UNIT_ROLE (Personal).
        // These types inherit their manager from a source EVENT operation — NULL is intentional.
        // Do NOT fall through to the BANKER default. Just populate the username if needed.
        $paymentTypes = [\App\Enum\OperationType::EVENT_PAYMENT->value, \App\Enum\OperationType::SALARY_PAYMENT->value];
        if (in_array($operation->type, $paymentTypes, true)) {
            if ($operation->manager_user_id !== null && empty($operation->manager_username)) {
                $stmtU = $this->pdo->prepare("SELECT username FROM users WHERE id = :id");
                $stmtU->execute([':id' => $operation->manager_user_id]);
                $operation->manager_username = $stmtU->fetchColumn() ?: null;
            }
            return;
        }

        // Default fallback for non-event or unlinked operations: BANKER
        $operation->manager_role = \App\Enum\SystemRole::BANKER->value;
        
        // If not a department event, or no event linked, Manager is the structured role who APPROVED or INITIATED the transaction.
        $structuredRoles = [
            \App\Enum\SystemRole::BANKER->value,
            \App\Enum\SystemRole::CAPTAIN->value,
            \App\Enum\SystemRole::MERCHANT->value,
            \App\Enum\SystemRole::STOREKEEPER->value,
        ];
        
        $managerFound = false;
        foreach ($transactions as $txn) {
            if ($txn->status === \App\Enum\TransactionStatus::COMPLETED->value) {
                if (in_array($txn->target_role_context, $structuredRoles, true) && $txn->target_user_id) {
                    $operation->manager_role = $txn->target_role_context;
                    $operation->manager_username = $txn->target_username;
                    $operation->manager_user_id = $txn->target_user_id;
                    $managerFound = true;
                    break;
                } elseif (in_array($txn->initiator_role_context, $structuredRoles, true) && $txn->initiator_user_id) {
                    $operation->manager_role = $txn->initiator_role_context;
                    $operation->manager_username = $txn->initiator_username;
                    $operation->manager_user_id = $txn->initiator_user_id;
                    $managerFound = true;
                    break;
                }
            }
        }

        if ($managerFound) {
            $this->updateOperationManagerInDb($operation->id, $operation->manager_role, $operation->manager_user_id);
        }
    }

    private function updateOperationManagerInDb(int $operationId, ?string $role, ?int $userId): void {
        $stmt = $this->pdo->prepare("UPDATE operations SET manager_role = ?, manager_user_id = ? WHERE id = ?");
        $stmt->execute([$role, $userId, $operationId]);
    }

    /**
     * Conditionally update an operation's status.
     *
     * The update is only applied if the operation is currently PENDING, mirroring
     * the safety check used by AssetService. The method does NOT open a new
     * transaction; it relies on the caller's active transaction (or runs an
     * implicit single statement if no transaction is active).
     *
     * @return bool true when a row was updated, false when the operation is missing
     *              or not in PENDING state.
     */
    public function updateOperationStatus(int $operationId, OperationStatus $newStatus): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE operations
             SET status = :newStatus, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id AND status = :pendingStatus"
        );
        $stmt->execute([
            ':newStatus'    => $newStatus->value,
            ':id'           => $operationId,
            ':pendingStatus' => OperationStatus::PENDING->value,
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Force update operation status regardless of current state.
     * Used for workflow transitions where the operation may not be in PENDING state
     * (e.g., cancelling a SHARED_REQUEST that has moved to AVAILABLE).
     */
    public function forceUpdateOperationStatus(int $operationId, OperationStatus $newStatus): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE operations
             SET status = :newStatus, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id"
        );
        $stmt->execute([
            ':newStatus' => $newStatus->value,
            ':id'        => $operationId,
        ]);

        return $stmt->rowCount() > 0;
    }
}
