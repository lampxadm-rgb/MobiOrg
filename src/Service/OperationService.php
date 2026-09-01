<?php

namespace App\Service;

use App\Core\Database;
use PDO;
use App\Enum\SystemRole;
use App\Enum\OperationType;
use App\Enum\OperationStatus;
use App\Service\AssetService;
use App\Service\CreditService;
use App\Enum\TransactionType;
use App\Enum\TransactionStatus;
use App\Enum\CreditSourceType;
use App\Enum\CreditStatus;

class OperationService
{
    private PDO $pdo;
    private TransactionService $transactionService;
    private UserService $userService;
    private AssetService $assetService;
    private CreditService $creditService;

    public function __construct(?TransactionService $transactionService = null, ?UserService $userService = null, ?AssetService $assetService = null, ?CreditService $creditService = null)
    {
        $this->pdo = Database::getInstance()->getConnection();
        $this->transactionService = $transactionService ?? new TransactionService();
        $this->userService = $userService ?? new UserService();
        $this->assetService = $assetService ?? new AssetService();
        $this->creditService = $creditService ?? new CreditService();
    }

    /**
     * @return array<int, \App\Model\Operation>
     */
    public function getAdminHistoryOperations(int $viewerUserId = 0, bool $prioritizeOwnPendingEvent = false): array
    {
        return $this->getHistoryOperationsByMatch('1=1', [':viewer_user_id' => $viewerUserId], $prioritizeOwnPendingEvent);
    }

    /**
     * Personal history: operations where the user is initiator/target without a role
     * context, or is the personal (UNIT_ROLE/NULL-role) manager.
     *
     * EVENT operations where the user is only the initiator (not the manager) are
     * excluded once COMPLETED — their transactions have moved to a role account
     * (e.g. CAPTAIN/BANKER) and no longer concern the user's personal balance.
     * They remain visible while PENDING (the user still has skin in the game) or
     * when the user is the manager (they need to see the total they manage).
     *
     * @return array<int, \App\Model\Operation>
     */
    public function getPersonalHistoryOperations(int $userId): array
    {
        return $this->getHistoryOperationsByMatch(
            '(bt.initiator_user_id = :user_id AND bt.initiator_role_context IS NULL) OR (bt.target_user_id = :user_id AND bt.target_role_context IS NULL)',
            [':user_id' => $userId, ':viewer_user_id' => $userId],
            true,
            "o.manager_user_id = :user_id AND (o.manager_role = '" . SystemRole::UNIT_ROLE->value . "' OR o.manager_role IS NULL)",
            // Exclude EVENT operations that are COMPLETED and no longer concern the
            // viewer's personal account. Once an event's transactions are completed on
            // a role account (CAPTAIN/BANKER) or the event has no bank transactions at
            // all, they no longer affect the viewer's personal balance. PENDING events
            // remain visible (the viewer still has pending skin in the game), as do
            // events where the viewer is the target of a completed personal transaction.
            // See .github/domains/operations.md "Personal History Filtering".
            "o.type = '" . OperationType::EVENT->value . "'"
            . " AND o.status = '" . OperationStatus::COMPLETED->value . "'"
            . " AND NOT EXISTS ("
            . "     SELECT 1 FROM bank_transactions bt_ex"
            . "     WHERE bt_ex.operation_id = o.id"
            . "       AND bt_ex.target_user_id = :user_id"
            . "       AND bt_ex.target_role_context IS NULL"
            . " )"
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
    public function getAllRoleContextOperations(int $viewerUserId = 0, bool $prioritizeOwnPendingEvent = false, ?SystemRole $roleContext = null): array
    {
        $params = [':viewer_user_id' => $viewerUserId];
        if ($roleContext !== null) {
            $params[':role'] = $roleContext->value;
        }
        return $this->getHistoryOperationsByMatch(
            'bt.initiator_role_context IS NOT NULL OR bt.target_role_context IS NOT NULL',
            $params,
            $prioritizeOwnPendingEvent
        );
    }

    /**
     * Get all pending operations (operations with PENDING status and unassigned transactions).
     * These are operations waiting for banker approval to assign target role/user.
     *
     * @return array<int, \App\Model\Operation>
     */
    public function getPendingOperationsForBanker(int $viewerUserId = 0, bool $prioritizeOwnPendingEvent = false, ?SystemRole $roleContext = null): array
    {
        $params = [
            ':status' => OperationStatus::PENDING->value,
            ':tx_status' => TransactionStatus::PENDING->value,
            ':viewer_user_id' => $viewerUserId,
        ];
        if ($roleContext !== null) {
            $params[':role'] = $roleContext->value;
        }
        // The managerCondition OR-branch surfaces PENDING operations whose manager
        // role matches (including the unassigned-manager case where manager_user_id
        // IS NULL) even when the EXISTS subquery does not match a transaction.
        // The EXISTS subquery already constrains o.status = :status, but the
        // managerCondition branch is OR'd at the top level — WITHOUT the status
        // guard it would pull in COMPLETED/CONFIRMED operations managed by this
        // role, causing them to appear in the pending list with display amount 0
        // (the LATERAL JOIN finds no transaction matching the pending matchDisplay
        // and falls through to COALESCE(dt.amount, 0) = 0). Re-asserting
        // o.status = :status on the managerCondition branch ensures only genuinely
        // PENDING operations are returned. See .github/domains/operations.md
        // "Display Amount Logic" and .github/domains/bank.md.
        $managerCondition = $roleContext !== null
            ? "o.manager_role = :role AND o.status = :status"
            : 'FALSE';
        return $this->getHistoryOperationsByMatch(
            'o.status = :status AND bt.status = :tx_status AND bt.target_user_id IS NULL AND bt.target_role_context IS NULL',
            $params,
            $prioritizeOwnPendingEvent,
            $managerCondition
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
     * Find the single generic EVENT PENDING operation (not linked to any event).
     *
     * A "generic" operation is an EVENT-type PENDING operation with no rows in
     * discord_events referencing it via operation_id. This is the shared
     * "Sell Group" operation that sell_group events (operation_id IS NULL)
     * contribute movements to until one of them is assigned to it via
     * EventService::assignOperationToEvent().
     *
     * By design there is at most ONE such operation at any time. If a bug
     * temporarily allows multiple, ORDER BY id DESC LIMIT 1 returns the most
     * recent (the bug is tracked for a future fix).
     *
     * @return int|null  Operation id, or null if no generic PENDING operation exists.
     */
    public function getGenericPendingEventOperation(): ?int
    {
        $stmt = $this->pdo->prepare(
            "SELECT o.id
             FROM operations o
             WHERE o.type = :type
               AND o.status = :status
               AND NOT EXISTS (
                   SELECT 1 FROM discord_events de WHERE de.operation_id = o.id
               )
             ORDER BY o.id DESC
             LIMIT 1"
        );
        $stmt->execute([
            ':type'   => OperationType::EVENT->value,
            ':status' => OperationStatus::PENDING->value,
        ]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int)$id : null;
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

        $isManager = false;

        if (!$canViewAll) {
            // The operation's assigned manager always has access to view their own operation,
            // even if they have not submitted any transaction or asset log themselves.
            $isManager = (int)($operation->manager_user_id ?? 0) === $viewerUserId;

            $hasBankAccess = $isManager || $this->transactionService->viewerCanAccessOperation($operationId, $viewerUserId, $viewerRoles);

            if (!$hasBankAccess) {
                // Also grant access via asset_logs (asset-only operations):
                // creator, or any initiator/target across all log rows for this operation.
                if (!$isManager && !$this->assetService->userHasLogsInOperation($operationId, $viewerUserId)) {
                    // Also grant access to systemrole holders who are eligible to claim a
                    // PENDING asset donation. A personal donation creates an operation with no
                    // manager, no bank transactions, and a single PENDING DONATION log row whose
                    // only participant is the donor — so the claimer has no log rows yet. Once
                    // claimed, the claimer appears as target_id in a new CLAIM log row and is
                    // covered by userHasLogsInOperation() above. This path only covers the
                    // pre-claim PENDING state. Eligible roles match the donation claim UI
                    // ($hasAnyOrgRole set in templates/operation/_asset_logs.php).
                    if (!$this->viewerCanClaimPendingDonation($operation, $viewerRoles)) {
                        // Also grant access via user_credits (credit-only operations, e.g. wipe
                        // MANUAL_ADJUSTMENT opening rows): the user who owns the credit row can
                        // view the operation even if they have no bank_transactions or asset_logs.
                        if (!$this->creditService->userHasCreditsInOperation($operationId, $viewerUserId)) {
                            // Final fallback: payment operations (EVENT_PAYMENT / SALARY_PAYMENT) are
                            // linked to a parent EVENT operation via source_operation_id. A viewer who
                            // can access the parent EVENT operation (e.g. they submitted transactions
                            // to it) should also be able to view the generated payment operation.
                            if (!$this->viewerCanAccessPaymentViaSourceOperation($operation, $viewerUserId, $viewerRoles)) {
                                return null;
                            }
                        }
                    }
                }
            }
        }

        $transactions = $this->transactionService->getTransactionsByOperationId($operationId);
        $assetLogs = $this->assetService->getOperationLogs($operationId);
        $creditMovements = $this->creditService->getCreditsByOperationId($operationId);

        $this->populateManagerForOperation($operation, $transactions);

        // For EVENT operations, if a non-privileged viewer has own pending transactions,
        // show only those pending entries in detail. The assigned manager is excluded from
        // this filter so they see ALL transactions needed to manage/approve the operation.
        if (
            !$canViewAll
            && !$isManager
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
            'credit_movements' => $creditMovements,
        ];
    }

    /**
     * Grant access to a payment operation (EVENT_PAYMENT / SALARY_PAYMENT) when the
     * viewer can access the parent/source EVENT operation.
     *
     * Payment operations are created by a manager from an EVENT operation and linked via
     * the source_operation_id column. A participant who submitted transactions to the
     * parent EVENT operation has no direct transactions in the payment operation, so the
     * standard access check denies them. This fallback re-runs the bank-transaction and
     * asset-log access checks against the parent operation, so such participants can view
     * the payment that was generated from their event.
     *
     * @param \App\Model\Operation $operation The payment operation being viewed
     * @param int $viewerUserId The authenticated viewer's user ID
     * @param array<int, string> $viewerRoles Roles the viewer holds
     * @return bool True if access should be granted via the parent operation
     */
    private function viewerCanAccessPaymentViaSourceOperation(
        \App\Model\Operation $operation,
        int $viewerUserId,
        array $viewerRoles
    ): bool {
        // Only payment-type operations carry a source_operation_id link.
        $paymentTypes = [
            OperationType::EVENT_PAYMENT->value,
            OperationType::SALARY_PAYMENT->value,
        ];
        if (!in_array((string)$operation->type, $paymentTypes, true)) {
            return false;
        }

        $sourceOperationId = (int)($operation->source_operation_id ?? 0);
        if ($sourceOperationId <= 0) {
            return false;
        }

        // Re-run the same access checks against the parent EVENT operation.
        if ($this->transactionService->viewerCanAccessOperation($sourceOperationId, $viewerUserId, $viewerRoles)) {
            return true;
        }

        if ($this->assetService->userHasLogsInOperation($sourceOperationId, $viewerUserId)) {
            return true;
        }

        return false;
    }

    /**
     * Grant view access to a PENDING asset donation operation for systemrole holders who
     * are eligible to claim it.
     *
     * A personal asset donation (manager_role = NULL) creates an operation whose only
     * participant in asset_logs is the donor (initiator_id). BANKER already sees all
     * operations via $canViewAll, but STOREKEEPER, CAPTAIN, and MERCHANT — who are meant to
     * be able to claim pending donations (see the claim button in
     * templates/operation/_asset_logs.php guarded by $hasAnyOrgRole) — have no other access
     * path. Once a donation is claimed, the claimer appears as target_id in a new CLAIM log
     * row and is covered by userHasLogsInOperation(); this helper only needs to cover the
     * pre-claim PENDING state.
     *
     * Eligible roles: BANKER, STOREKEEPER, CAPTAIN, MERCHANT (matches the $hasAnyOrgRole
     * set used by the donation claim UI). ADMIN is handled separately via $canViewAll.
     *
     * @param \App\Model\Operation $operation The operation being viewed
     * @param array<int, string> $viewerRoles SystemRole values the viewer holds
     * @return bool True if access should be granted for a claimable pending donation
     */
    private function viewerCanClaimPendingDonation(
        \App\Model\Operation $operation,
        array $viewerRoles
    ): bool {
        if ((string)$operation->type !== OperationType::ASSET_DONATION->value) {
            return false;
        }
        if ((string)$operation->status !== OperationStatus::PENDING->value) {
            return false;
        }
        if (empty($viewerRoles)) {
            return false;
        }

        $eligibleClaimRoles = [
            SystemRole::BANKER->value,
            SystemRole::STOREKEEPER->value,
            SystemRole::CAPTAIN->value,
            SystemRole::MERCHANT->value,
        ];

        return !empty(array_intersect($viewerRoles, $eligibleClaimRoles));
    }

    /**
     * @return array<int, \App\Model\Operation>
     */
    private function getHistoryOperationsByMatch(
        string $matchCondition,
        array $params = [],
        bool $prioritizeOwnPendingEvent = false,
        string $managerCondition = 'FALSE',
        string $excludeCondition = 'FALSE'
    ): array
    {
        $params = $this->normalizeViewerParam($params, $prioritizeOwnPendingEvent);
        $sql = $this->buildHistoryQuerySql($matchCondition, $params, $prioritizeOwnPendingEvent, $managerCondition, $excludeCondition);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(\PDO::FETCH_CLASS, \App\Model\Operation::class);
    }

    /**
     * Ensure :viewer_user_id is bound when prioritizeOwnPendingEvent is true and
     * absent otherwise. Pure: returns a new params array (no mutation of input).
     */
    private function normalizeViewerParam(array $params, bool $prioritize): array
    {
        if ($prioritize && !isset($params[':viewer_user_id'])) {
            $params[':viewer_user_id'] = 0;
        }
        if (!$prioritize && isset($params[':viewer_user_id'])) {
            unset($params[':viewer_user_id']);
        }
        return $params;
    }

    /**
     * LATERAL display-row ORDER BY priority: when a :role is bound, rank rows
     * targeting that role first; otherwise rank by the banker/initiator/target
     * hierarchy.
     */
    private function buildRolePriorityClause(array $params): string
    {
        if (isset($params[':role'])) {
            return "CASE WHEN btd.target_role_context = :role THEN 0 ELSE 1 END,";
        }
        return "CASE 
                   WHEN btd.target_role_context = '" . SystemRole::BANKER->value . "' THEN 0 
                   WHEN btd.target_role_context = btd.initiator_role_context THEN 1
                   WHEN btd.target_role_context IS NOT NULL THEN 2 
                   ELSE 3 
               END,";
    }

    /**
     * LATERAL display-row ORDER BY: own pending EVENT transactions first when
     * prioritizeOwnPendingEvent is true; otherwise a no-op constant.
     */
    private function buildEventPendingPriorityOrder(bool $prioritize): string
    {
        if (!$prioritize) {
            return "CASE WHEN 1=1 THEN 0 END";
        }
        return "CASE
                   WHEN o.type = '" . OperationType::EVENT->value . "'
                        AND btd.status = '" . TransactionStatus::PENDING->value . "'
                        AND btd.initiator_user_id = :viewer_user_id
                   THEN 0
                   ELSE 1
               END";
    }

    /**
     * Amount sub-expression for the EVENT branch of the display-amount CASE.
     *
     * - prioritize=true (personal view): manager sees sum of COMPLETED/CONFIRMED;
     *   non-manager sees sum of their own PENDING.
     * - prioritize=false (role/admin view): sum of COMPLETED/CONFIRMED.
     */
    private function buildEventAmountExpression(bool $prioritize): string
    {
        $terminal = "'" . TransactionStatus::COMPLETED->value . "', '" . TransactionStatus::CONFIRMED->value . "'";
        if (!$prioritize) {
            return "ABS(COALESCE((
                                     SELECT SUM(CASE WHEN bt_sum.sign = '+' THEN bt_sum.amount ELSE -bt_sum.amount END)
                                     FROM bank_transactions bt_sum
                                     WHERE bt_sum.operation_id = o.id
                                         AND bt_sum.status IN ($terminal)
                             ), 0))";
        }
        return "CASE WHEN o.manager_user_id = :viewer_user_id THEN
                                     ABS(COALESCE((
                                         SELECT SUM(CASE WHEN bt_sum.sign = '+' THEN bt_sum.amount ELSE -bt_sum.amount END)
                                         FROM bank_transactions bt_sum
                                         WHERE bt_sum.operation_id = o.id
                                             AND bt_sum.status IN ($terminal)
                                     ), 0))
                                 ELSE
                                     ABS(COALESCE((
                                         SELECT SUM(CASE WHEN bt_sum.sign = '+' THEN bt_sum.amount ELSE -bt_sum.amount END)
                                         FROM bank_transactions bt_sum
                                         WHERE bt_sum.operation_id = o.id
                                             AND bt_sum.status = '" . TransactionStatus::PENDING->value . "'
                                             AND bt_sum.initiator_user_id = :viewer_user_id
                                     ), 0))
                             END";
    }

    /**
     * Sign sub-expression for the EVENT branch of the display-sign CASE.
     * Mirrors buildEventAmountExpression(): derived from the same SUM, just
     * projecting the sign of the net amount.
     */
    private function buildEventSignExpression(bool $prioritize): string
    {
        $terminal = "'" . TransactionStatus::COMPLETED->value . "', '" . TransactionStatus::CONFIRMED->value . "'";
        if (!$prioritize) {
            return "CASE
                                     WHEN COALESCE((
                                             SELECT SUM(CASE WHEN bt_sum.sign = '+' THEN bt_sum.amount ELSE -bt_sum.amount END)
                                             FROM bank_transactions bt_sum
                                             WHERE bt_sum.operation_id = o.id
                                                 AND bt_sum.status IN ($terminal)
                                     ), 0) < 0 THEN '-'
                                     ELSE '+'
                             END";
        }
        return "CASE WHEN o.manager_user_id = :viewer_user_id THEN
                                     CASE
                                         WHEN COALESCE((
                                                 SELECT SUM(CASE WHEN bt_sum.sign = '+' THEN bt_sum.amount ELSE -bt_sum.amount END)
                                                 FROM bank_transactions bt_sum
                                                 WHERE bt_sum.operation_id = o.id
                                                     AND bt_sum.status IN ($terminal)
                                         ), 0) < 0 THEN '-'
                                         ELSE '+'
                                     END
                                 ELSE
                                     CASE
                                         WHEN COALESCE((
                                                 SELECT SUM(CASE WHEN bt_sum.sign = '+' THEN bt_sum.amount ELSE -bt_sum.amount END)
                                                 FROM bank_transactions bt_sum
                                                 WHERE bt_sum.operation_id = o.id
                                                     AND bt_sum.status = '" . TransactionStatus::PENDING->value . "'
                                                     AND bt_sum.initiator_user_id = :viewer_user_id
                                         ), 0) < 0 THEN '-'
                                         ELSE '+'
                                     END
                             END";
    }

    /**
     * Account filter for the PAYMENT (SALARY_PAYMENT / EVENT_PAYMENT) branch:
     * when a :role is bound, filter by that role's account; otherwise filter by
     * the operation manager's account (role-based or personal).
     */
    private function buildPaymentAccountFilter(array $params): string
    {
        if (isset($params[':role'])) {
            return "bt_sum.target_role_context = :role";
        }
        return "(o.manager_role IS NOT NULL AND bt_sum.target_role_context = o.manager_role) "
            . "OR (o.manager_role IS NULL AND bt_sum.target_user_id = o.manager_user_id AND bt_sum.target_role_context IS NULL)";
    }

    /**
     * Amount sub-expression for the SALARY_PAYMENT / EVENT_PAYMENT branch.
     *
     * - prioritize=true (personal view): sum of viewer's own COMPLETED/CONFIRMED
     *   incoming (no role context).
     * - prioritize=false (role/admin view): sum of COMPLETED/CONFIRMED concerning
     *   the relevant account (paymentAccountFilter).
     */
    private function buildPaymentAmountExpression(bool $prioritize, array $params): string
    {
        $terminal = "'" . TransactionStatus::COMPLETED->value . "', '" . TransactionStatus::CONFIRMED->value . "'";
        if ($prioritize) {
            return "ABS(COALESCE((
                    SELECT SUM(CASE WHEN bt_sum.sign = '+' THEN bt_sum.amount ELSE -bt_sum.amount END)
                     FROM bank_transactions bt_sum
                     WHERE bt_sum.operation_id = o.id
                       AND bt_sum.target_user_id = :viewer_user_id
                       AND bt_sum.target_role_context IS NULL
                       AND bt_sum.status IN ($terminal)
               ), 0))";
        }
        $accountFilter = $this->buildPaymentAccountFilter($params);
        return "ABS(COALESCE((
                    SELECT SUM(CASE WHEN bt_sum.sign = '+' THEN bt_sum.amount ELSE -bt_sum.amount END)
                     FROM bank_transactions bt_sum
                     WHERE bt_sum.operation_id = o.id
                       AND ($accountFilter)
                       AND bt_sum.status IN ($terminal)
               ), 0))";
    }

    /**
     * Sign sub-expression for the SALARY_PAYMENT / EVENT_PAYMENT branch.
     * Mirrors buildPaymentAmountExpression(): same SUM, projecting the sign.
     */
    private function buildPaymentSignExpression(bool $prioritize, array $params): string
    {
        $terminal = "'" . TransactionStatus::COMPLETED->value . "', '" . TransactionStatus::CONFIRMED->value . "'";
        if ($prioritize) {
            return "CASE
                    WHEN COALESCE((
                        SELECT SUM(CASE WHEN bt_sum.sign = '+' THEN bt_sum.amount ELSE -bt_sum.amount END)
                         FROM bank_transactions bt_sum
                         WHERE bt_sum.operation_id = o.id
                           AND bt_sum.target_user_id = :viewer_user_id
                           AND bt_sum.target_role_context IS NULL
                           AND bt_sum.status IN ($terminal)
                    ), 0) < 0 THEN '-'
                    ELSE '+'
               END";
        }
        $accountFilter = $this->buildPaymentAccountFilter($params);
        return "CASE
                    WHEN COALESCE((
                        SELECT SUM(CASE WHEN bt_sum.sign = '+' THEN bt_sum.amount ELSE -bt_sum.amount END)
                         FROM bank_transactions bt_sum
                         WHERE bt_sum.operation_id = o.id
                           AND ($accountFilter)
                           AND bt_sum.status IN ($terminal)
                    ), 0) < 0 THEN '-'
                    ELSE '+'
               END";
    }

    /**
     * Role-aware amount sub-expression for non-EVENT / non-PAYMENT operations
     * (used only when :role is bound): net flow on that role's account from all
     * transactions of the operation.
     *
     * Constant string (no dynamic input) — the gating (:role IS NOT NULL AND
     * o.manager_role = :role) is applied by the caller (buildAmountSignCaseExpressions).
     */
    private function buildRoleAwareAmountExpression(): string
    {
        $statuses = "'" . TransactionStatus::PENDING->value . "','" . TransactionStatus::CONFIRMED->value . "','" . TransactionStatus::COMPLETED->value . "'";
        return "ABS(COALESCE((
                    SELECT SUM(CASE
                        WHEN bt_sum.target_role_context = :role THEN bt_sum.amount * CASE WHEN bt_sum.sign = '-' THEN -1 ELSE 1 END
                        WHEN bt_sum.initiator_role_context = :role THEN -bt_sum.amount * CASE WHEN bt_sum.sign = '-' THEN -1 ELSE 1 END
                        WHEN bt_sum.target_role_context IS NULL AND o.manager_role = :role THEN bt_sum.amount * CASE WHEN bt_sum.sign = '-' THEN -1 ELSE 1 END
                        ELSE 0
                    END)
                    FROM bank_transactions bt_sum
                    WHERE bt_sum.operation_id = o.id
                      AND bt_sum.status IN ($statuses)
               ), 0))";
    }

    /**
     * Role-aware sign sub-expression for non-EVENT / non-PAYMENT operations.
     * Mirrors buildRoleAwareAmountExpression(): same SUM, projecting the sign.
     */
    private function buildRoleAwareSignExpression(): string
    {
        $statuses = "'" . TransactionStatus::PENDING->value . "','" . TransactionStatus::CONFIRMED->value . "','" . TransactionStatus::COMPLETED->value . "'";
        return "CASE
                    WHEN COALESCE((
                        SELECT SUM(CASE
                            WHEN bt_sum.target_role_context = :role THEN bt_sum.amount * CASE WHEN bt_sum.sign = '-' THEN -1 ELSE 1 END
                            WHEN bt_sum.initiator_role_context = :role THEN -bt_sum.amount * CASE WHEN bt_sum.sign = '-' THEN -1 ELSE 1 END
                            WHEN bt_sum.target_role_context IS NULL AND o.manager_role = :role THEN bt_sum.amount * CASE WHEN bt_sum.sign = '-' THEN -1 ELSE 1 END
                            ELSE 0
                        END)
                        FROM bank_transactions bt_sum
                        WHERE bt_sum.operation_id = o.id
                          AND bt_sum.status IN ($statuses)
                    ), 0) < 0 THEN '-'
                    ELSE '+'
               END";
    }

    /**
     * Assemble the display-amount and display-sign CASE expressions.
     *
     * Branches:
     *   1. EVENT          → eventAmount/eventSign
     *   2. *_PAYMENT      → paymentAmount/paymentSign
     *   3. role-aware     → roleAmount/roleSign  (only when :role is bound; gated
     *      at SQL level to operations managed by the bound role)
     *   4. ELSE           → COALESCE(dt.amount, 0) / COALESCE(dt.sign, '+')
     *
     * @return array{amount:string, sign:string}
     */
    private function buildAmountSignCaseExpressions(array $params, bool $prioritize): array
    {
        $eventAmount = $this->buildEventAmountExpression($prioritize);
        $eventSign   = $this->buildEventSignExpression($prioritize);
        $paymentAmount = $this->buildPaymentAmountExpression($prioritize, $params);
        $paymentSign   = $this->buildPaymentSignExpression($prioritize, $params);

        $amountCase = "CASE
                           WHEN o.type = '" . OperationType::EVENT->value . "' THEN $eventAmount
                           WHEN o.type IN ('" . OperationType::SALARY_PAYMENT->value . "', '" . OperationType::EVENT_PAYMENT->value . "') THEN $paymentAmount";
        $signCase = "CASE
                           WHEN o.type = '" . OperationType::EVENT->value . "' THEN $eventSign
                           WHEN o.type IN ('" . OperationType::SALARY_PAYMENT->value . "', '" . OperationType::EVENT_PAYMENT->value . "') THEN $paymentSign";

        if (isset($params[':role'])) {
            // Gate the role-aware branch to operations actually managed by the bound role.
            $roleAmount = $this->buildRoleAwareAmountExpression();
            $roleSign   = $this->buildRoleAwareSignExpression();
            $amountCase .= " WHEN :role IS NOT NULL AND o.manager_role = :role THEN $roleAmount";
            $signCase   .= " WHEN :role IS NOT NULL AND o.manager_role = :role THEN $roleSign";
        }

        $amountCase .= " ELSE COALESCE(dt.amount, 0) END AS display_transaction_amount";
        $signCase   .= " ELSE COALESCE(dt.sign, '+') END AS display_transaction_sign";

        return ['amount' => $amountCase, 'sign' => $signCase];
    }

    /**
     * Build the full history-query SQL string.
     *
     * Orchestrates the fragment builders into the final query: LATERAL display
     * row, amount/sign CASE expressions, WHERE (EXISTS match OR managerCondition),
     * type filter and ORDER BY. Pure (no DB access, no params mutation).
     */
    private function buildHistoryQuerySql(
        string $matchCondition,
        array $params,
        bool $prioritizeOwnPendingEvent,
        string $managerCondition,
        string $excludeCondition = 'FALSE'
    ): string {
        $matchExists  = str_replace('bt.', 'bt0.', $matchCondition);
        $matchDisplay = str_replace('bt.', 'btd.', $matchCondition);

        $rolePriority           = $this->buildRolePriorityClause($params);
        $eventPendingPriority   = $this->buildEventPendingPriorityOrder($prioritizeOwnPendingEvent);
        ['amount' => $amountCase, 'sign' => $signCase] = $this->buildAmountSignCaseExpressions($params, $prioritizeOwnPendingEvent);

        $bankTypes = implode("','", array_merge(OperationType::getBankTypes(), [
            OperationType::ASSET_PURCHASE->value,
            OperationType::CROSS_ORG_PURCHASE->value,
            OperationType::CROSS_ORG_SALE->value,
        ]));

        return "SELECT o.*, u.username AS created_by_username, mu.username AS manager_username,
                       dt.id AS display_transaction_id,
                       dt.transaction_type AS display_transaction_type,
                       $amountCase,
                       $signCase,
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
                    ORDER BY $eventPendingPriority, $rolePriority btd.created_at ASC, btd.id ASC
                    LIMIT 1
                ) dt ON TRUE
                WHERE (
                    EXISTS (
                        SELECT 1
                        FROM bank_transactions bt0
                        WHERE bt0.operation_id = o.id
                    )
                    OR EXISTS (
                        SELECT 1
                        FROM asset_logs al0
                        WHERE al0.operation_id = o.id
                    )
                )
                AND (
                    EXISTS (
                        SELECT 1
                        FROM bank_transactions bt0
                        WHERE bt0.operation_id = o.id
                          AND ($matchExists)
                    )
                    OR ($managerCondition)
                )
                AND o.type IN ('" . $bankTypes . "')
                AND o.status != '" . OperationStatus::DRAFT->value . "'
                AND NOT ($excludeCondition)
                ORDER BY o.created_at DESC, o.id DESC";
    }

    /**
     * Resolve the acting manager role and manager user ID for an event movement.
     *
     * Extracted from BankController::createEventMovement() (Phase 2 follow-up).
     * Centralizes the decision logic:
     *   - Existing operation: inherit its manager_role/manager_user_id
     *   - Event with category roles:
     *     - UNIT_ROLE → actingManagerRole=null (Personal), managerUserId=creator
     *     - Other roles → actingManagerRole=role, managerUserId=creator
     *   - Event with empty category (org event) → actingManagerRole=banker, managerUserId=null
     *   - No specific event (sell_group) → actingManagerRole=banker, managerUserId=null
     *
     * @param int|null $operationId
     * @param int|null $eventId
     * @return array{actingManagerRole: string|null, managerUserId: int|null}
     */
    public function resolveEventManagerRole(?int $operationId, ?int $eventId): array
    {
        $actingManagerRole = null;
        $managerUserId = null;

        if ($operationId !== null && $operationId > 0) {
            $op = $this->getOperationById($operationId);
            if ($op) {
                if (!empty($op->manager_role)) {
                    $actingManagerRole = $op->manager_role;
                    $managerUserId = $op->manager_user_id;
                } elseif ($op->manager_user_id !== null) {
                    // UNIT_ROLE (Personal): manager_role is NULL, inherit manager_user_id
                    $actingManagerRole = null;
                    $managerUserId = $op->manager_user_id;
                }
            }
        } elseif ($eventId !== null && $eventId > 0) {
            $eventService = new \App\Service\EventService();
            $ev = $eventService->getEventById($eventId);
            if ($ev) {
                $evManagerRole = null;
                if (!empty($ev['category_roles'])) {
                    $decoded = json_decode($ev['category_roles'], true);
                    if (is_array($decoded) && !empty($decoded)) {
                        $evManagerRole = strtolower(trim($decoded[0]));
                    }
                }

                if (empty($evManagerRole)) {
                    // Empty category → org event, manager is BANKER with no specific user
                    $actingManagerRole = SystemRole::BANKER->value;
                    $managerUserId = null;
                } elseif ($evManagerRole === SystemRole::UNIT_ROLE->value) {
                    // UNIT_ROLE → Personal, manager_role stays null in DB
                    $actingManagerRole = null;
                    $managerUserId = (int)$ev['creator_id'];
                } else {
                    $roleEnum = SystemRole::tryFrom($evManagerRole);
                    if ($roleEnum) {
                        $actingManagerRole = $evManagerRole;
                        $managerUserId = (int)$ev['creator_id'];
                    }
                }
            }
        } else {
            // Generic operation with no specific event bound (sell_group) → BANKER
            $actingManagerRole = SystemRole::BANKER->value;
            $managerUserId = null;
        }

        return [
            'actingManagerRole' => $actingManagerRole,
            'managerUserId' => $managerUserId,
        ];
    }

    /**
     * Resolve transfer type to from/to roles, calculate tax, check funds, and execute the transfer.
     *
     * Extracted from BankController::transferFunds() (Phase 2 follow-up).
     * Centralizes: transfer-type→role mapping, tax percentage calc, funds sufficiency check.
     *
     * @param int $initiatorId
     * @param string $transferType  One of: 'banker_to_captain', 'banker_to_merchant', 'merchant_to_banker'
     * @param int $amount
     * @param string $actionType    'transfer' or 'convert'
     * @param int|null $targetUserId
     * @param string $notes
     * @return array{operation_id: int}|never  Returns array on success, throws on failure
     * @throws \RuntimeException  On invalid transfer type, insufficient funds, or missing permissions
     */
    public function resolveAndExecuteTransfer(
        int $initiatorId,
        string $transferType,
        int $amount,
        string $actionType,
        ?int $targetUserId,
        string $notes = ''
    ): array {
        // Map transfer type to from/to roles
        $fromRole = null;
        $toRole = null;

        if ($transferType === 'banker_to_captain') {
            if (!user_can(SystemRole::BANKER)) {
                throw new \RuntimeException(trans('bank.errors.missing_banker_permission'));
            }
            $fromRole = SystemRole::BANKER;
            $toRole = SystemRole::CAPTAIN;
        } elseif ($transferType === 'banker_to_merchant') {
            if (!user_can(SystemRole::BANKER)) {
                throw new \RuntimeException(trans('bank.errors.missing_banker_permission'));
            }
            $fromRole = SystemRole::BANKER;
            $toRole = SystemRole::MERCHANT;
        } elseif ($transferType === 'merchant_to_banker') {
            if (!user_can(SystemRole::MERCHANT)) {
                throw new \RuntimeException(trans('bank.errors.missing_merchant_permission'));
            }
            $fromRole = SystemRole::MERCHANT;
            $toRole = SystemRole::BANKER;
        } else {
            throw new \RuntimeException(trans('bank.errors.invalid_transfer_type'));
        }

        // Calculate Tax
        $taxPercentage = $this->transactionService->getTaxPercentage();
        $taxFactor = ($taxPercentage / 100);
        $taxAmount = (int)round($amount * $taxFactor);

        if ($actionType === 'convert') {
            $incomeAmount = $amount - $taxAmount;
            $expenseAmount = $amount;
        } else {
            $incomeAmount = $amount;
            $expenseAmount = $amount + $taxAmount;
        }

        // Check if fromRole has enough funds
        $currentFunds = $this->transactionService->getUserRoleFunds($initiatorId, $fromRole);
        if ($expenseAmount > $currentFunds) {
            throw new \RuntimeException(trans('bank.errors.insufficient_funds_detail', [
                'role' => $fromRole->value,
                'required' => number_format($expenseAmount, 0, ',', '.'),
                'tax' => number_format($taxAmount, 0, ',', '.'),
                'available' => number_format($currentFunds, 0, ',', '.'),
            ]));
        }

        $operationId = $this->executeTransfer(
            $initiatorId,
            $fromRole,
            $toRole,
            $incomeAmount,
            $expenseAmount,
            $targetUserId,
            $notes
        );

        return ['operation_id' => $operationId];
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

            $transactionId = $this->transactionService->createTransaction(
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

            // When a DONATION is auto-approved (banker), award credits immediately.
            if ($type === TransactionType::DONATION && $autoApproveBanker) {
                $this->awardDonationCredits($userId, $transactionId, (float)$amount, $operationId);
            }

            // When a DONATION is NOT auto-approved, create a PENDING credit row
            // that will be confirmed when the banker approves the transaction
            // (mirrors the asset purchase PENDING credit pattern).
            if ($type === TransactionType::DONATION && !$autoApproveBanker) {
                $this->createPendingDonationCredit($userId, $transactionId, (float)$amount, $operationId);
            }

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
            throw new \InvalidArgumentException(trans('operations.errors.invalid_event_type'));
        }

        if ($amount <= 0) {
            throw new \InvalidArgumentException(trans('operations.errors.amount_positive'));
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
                    throw new \RuntimeException(trans('operations.errors.invalid_operation_selected'));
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
            $transaction = $this->transactionService->getTransactionById($transactionId);
            $operationId = $transaction?->operation_id ?? null;
            $originalAmount = $transaction ? (int)$transaction->amount : 0;
            $transactionType = $transaction?->transaction_type ?? '';
            $transactionSign = (string)($transaction?->sign ?? '+');

            // If calculated_amount provided, update the transaction amount (for EVENT transactions)
            if ($calculatedAmount > 0 && $calculatedAmount !== $originalAmount) {
                $this->transactionService->updateTransactionAmount($transactionId, $calculatedAmount);
            }

            // Fund check for single EVENT_OUTGO approval (banker pays out)
            $isEventTransaction = in_array($transactionType, [TransactionType::EVENT_OUTGO->value, TransactionType::EVENT_PROFIT->value], true);
            if ($isEventTransaction && $transactionSign === '-' && $targetUserId !== null) {
                $effectiveAmount = $calculatedAmount > 0 ? $calculatedAmount : $originalAmount;
                $this->transactionService->assertSufficientRoleFunds($targetUserId, $targetRole, $effectiveAmount);
            }

            // Update transaction status to COMPLETED with target user/role
            // Force nullifying target_role_context when target is personal (UNIT_ROLE / sell_group)
            $forceNullRole = ($targetRole === null);
            $this->transactionService->updateTransactionStatus($transactionId, TransactionStatus::COMPLETED, $targetUserId, $targetRole, $forceNullRole);

            // Only update operation status to COMPLETED for non-EVENT, non-ASSET_PURCHASE transactions.
            // EVENT transactions keep the operation in PENDING state for banker review.
            // ASSET_PURCHASE transactions are managed by the asset workflow phases (see below).
            $isAssetPurchaseTransaction = ($transactionType === TransactionType::ASSET_PURCHASE->value);
            if ($operationId) {
                if (!$isEventTransaction && !$isAssetPurchaseTransaction) {
                    // For non-EVENT, non-ASSET_PURCHASE transactions (DONATION, PAYOUT, etc.), mark operation as COMPLETED
                    $stmtOp = $this->pdo->prepare("UPDATE operations SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                    $stmtOp->execute([OperationStatus::COMPLETED->value, $operationId]);

                    // Persist manager_user_id for bank operations if not already assigned
                    // (manager_role is already set at creation time)
                    $this->assignManagerIfEmpty($operationId, $targetUserId);
                } elseif ($isEventTransaction) {
                    // EVENT transactions keep the operation in PENDING state for banker review,
                    // but the first banker to approve a movement claims the manager role.
                    $this->assignManagerIfEmpty($operationId, $targetUserId);
                }
            }

            // Confirm donation credits when a DONATION transaction is confirmed.
            // Try to confirm an existing PENDING credit row first (created at
            // donation submission time).  If no PENDING row exists (edge case:
            // legacy donation created before this change), fall back to creating
            // a CONFIRMED row directly.
            if ($transactionType === TransactionType::DONATION->value && $transaction !== null) {
                $donationUserId = (int)$transaction->initiator_user_id;
                $confirmed = $this->confirmPendingDonationCreditForTransaction($transactionId);
                if (!$confirmed) {
                    $this->awardDonationCredits($donationUserId, $transactionId, (float)$originalAmount, $operationId);
                }
            }

            // Phase 4 of ASSET_PURCHASE: when the banker confirms the aUEC
            // payment transaction, only complete the operation if the asset
            // workflow has already reached COMPLETED state (Phase 3 done).
            // If Phase 3 hasn't happened yet, just mark the transaction as
            // COMPLETED and leave the operation PENDING — credits will be
            // confirmed and the operation completed in Phase 3.
            if ($isAssetPurchaseTransaction && $operationId) {
                if ($this->assetService->isAssetWorkflowCompleted($operationId)) {
                    // Phase 3 (receipt) already done → confirm any remaining
                    // PENDING credits and complete the operation.
                    $this->confirmPendingCreditsForOperation($operationId);

                    $stmtOp = $this->pdo->prepare("UPDATE operations SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                    $stmtOp->execute([OperationStatus::COMPLETED->value, $operationId]);
                }
                // else: Phase 3 hasn't happened yet — transaction is confirmed
                // but operation stays PENDING. Credits will be confirmed in Phase 3.
            }

            $this->pdo->commit();
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Award donation credits to a user based on the donated aUEC amount.
     *
     * Uses CreditService::calculateDonationCredits() with the bank_credit_value
     * system setting.  When the value is 0 (or the calculated credits are 0)
     * no credit row is created.  The credit row is created directly in
     * CONFIRMED status because the donation transaction has already been
     * confirmed.  Duplicate rows for the same transaction are prevented inside
     * CreditService::addConfirmedDonationCredit().
     */
    private function awardDonationCredits(int $userId, int $transactionId, float $amountAuec, ?int $operationId = null): void
    {
        if ($userId <= 0 || $transactionId <= 0 || $amountAuec <= 0) {
            return;
        }

        $credits = $this->creditService->calculateDonationCredits($userId, $amountAuec);
        if ($credits <= 0) {
            return;
        }

        $this->creditService->addConfirmedDonationCredit(
            $userId,
            $transactionId,
            $credits,
            trans('credits.donation_note', ['amount' => number_format($amountAuec, 0, '', '.')]),
            $operationId
        );
    }

    /**
     * Create a PENDING DONATION_CREDIT row for a donation awaiting banker
     * approval.  Mirrors the asset purchase pattern where credits are PENDING
     * until confirmed.
     */
    private function createPendingDonationCredit(int $userId, int $transactionId, float $amountAuec, int $operationId): void
    {
        if ($userId <= 0 || $transactionId <= 0 || $amountAuec <= 0) {
            return;
        }

        $credits = $this->creditService->calculateDonationCredits($userId, $amountAuec);
        if ($credits <= 0) {
            return;
        }

        // Check if a credit row already exists for this transaction (avoid duplicates)
        if ($this->creditService->hasDonationCreditForTransaction($transactionId)) {
            return;
        }

        $this->creditService->addDonationCredit(
            $userId,
            $transactionId,
            $credits,
            trans('credits.donation_note', ['amount' => number_format($amountAuec, 0, '', '.')]),
            $operationId
        );
    }

    /**
     * Confirm a PENDING DONATION_CREDIT row for a transaction.
     * Returns true if a row was found and confirmed, false otherwise.
     */
    private function confirmPendingDonationCreditForTransaction(int $transactionId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT id FROM user_credits
            WHERE source_type = :type AND source_id = :tid AND status = :pending
            LIMIT 1
        ");
        $stmt->execute([
            ':type' => CreditSourceType::DONATION_CREDIT->value,
            ':tid' => $transactionId,
            ':pending' => CreditStatus::PENDING->value,
        ]);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            return false;
        }
        $this->creditService->confirmCredit((int)$id);
        return true;
    }

    /**
     * Reject (delete) any PENDING DONATION_CREDIT row for a transaction.
     * Safe to call when no pending row exists.
     */
    private function rejectPendingDonationCreditForTransaction(int $transactionId): void
    {
        $stmt = $this->pdo->prepare("
            SELECT id FROM user_credits
            WHERE source_type = :type AND source_id = :tid AND status = :pending
            LIMIT 1
        ");
        $stmt->execute([
            ':type' => CreditSourceType::DONATION_CREDIT->value,
            ':tid' => $transactionId,
            ':pending' => CreditStatus::PENDING->value,
        ]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            $this->creditService->rejectCredit((int)$id);
        }
    }

    /**
     * Reject all PENDING DONATION_CREDIT rows for all transactions in an
     * operation.  Used when the entire operation is deleted.
     *
     * DONATION_CREDIT rows store the bank transaction ID in source_id (not the
     * operation ID), so we JOIN via bank_transactions to find them.  Newer
     * donation rows may also have operation_id populated, but the JOIN covers
     * legacy rows where it is NULL.
     */
    private function rejectPendingDonationCreditsForOperation(int $operationId): void
    {
        $stmt = $this->pdo->prepare("
            SELECT uc.id
            FROM user_credits uc
            INNER JOIN bank_transactions bt ON uc.source_id = bt.id
            WHERE uc.source_type = :type
              AND uc.status = :pending
              AND bt.operation_id = :opId
        ");
        $stmt->execute([
            ':type' => CreditSourceType::DONATION_CREDIT->value,
            ':pending' => CreditStatus::PENDING->value,
            ':opId' => $operationId,
        ]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $this->creditService->rejectCredit((int)$row['id']);
        }
    }

    /**
     * Reject ALL PENDING user_credits rows linked to an operation, regardless
     * of source_type (ASSET_PURCHASE, EVENT_USE_CREDIT, DONATION_CREDIT when
     * operation_id is populated).  This is the broader cleanup used when an
     * operation is deleted or cancelled directly (bypassing the asset workflow).
     *
     * Step 1: reject every PENDING row with operation_id = :opId — catches
     *         ASSET_PURCHASE, EVENT_USE_CREDIT, and DONATION_CREDIT rows where
     *         operation_id was set at creation time.
     * Step 2: delegate to rejectPendingDonationCreditsForOperation() which
     *         JOINs via bank_transactions to catch legacy DONATION_CREDIT rows
     *         that have operation_id = NULL.
     *
     * Only PENDING rows are deleted; CONFIRMED rows are left untouched.
     */
    private function rejectPendingCreditsForOperation(int $operationId): void
    {
        $stmt = $this->pdo->prepare("
            SELECT id FROM user_credits
            WHERE operation_id = :opId
              AND status = :pending
        ");
        $stmt->execute([
            ':opId' => $operationId,
            ':pending' => CreditStatus::PENDING->value,
        ]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $this->creditService->rejectCredit((int)$row['id']);
        }

        // Fallback for legacy DONATION_CREDIT rows with NULL operation_id.
        $this->rejectPendingDonationCreditsForOperation($operationId);
    }

    /**
     * Reject ALL PENDING user_credits rows linked to a specific transaction,
     * regardless of source_type.  Currently only DONATION_CREDIT rows reference
     * a transaction via source_id, but this is kept generic for future proofing.
     *
     * Only PENDING rows are deleted; CONFIRMED rows are left untouched.
     */
    private function rejectPendingCreditsForTransaction(int $transactionId): void
    {
        $stmt = $this->pdo->prepare("
            SELECT id FROM user_credits
            WHERE source_id = :tid
              AND status = :pending
        ");
        $stmt->execute([
            ':tid' => $transactionId,
            ':pending' => CreditStatus::PENDING->value,
        ]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $this->creditService->rejectCredit((int)$row['id']);
        }
    }

    /**
     * Confirm all PENDING ASSET_PURCHASE credit rows for an operation.
     *
     * Called during Phase 4 of the asset purchase workflow: when the banker
     * confirms the aUEC payment transaction, any PENDING credit spending
     * rows that belong to the same operation are also confirmed.
     */
    private function confirmPendingCreditsForOperation(int $operationId): void
    {
        $stmt = $this->pdo->prepare("
            SELECT id FROM user_credits
            WHERE source_id = :opId
              AND source_type = 'ASSET_PURCHASE'
              AND status = 'PENDING'
        ");
        $stmt->execute([':opId' => $operationId]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $this->creditService->confirmCredit((int)$row['id']);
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
            throw new \RuntimeException(trans('operations.errors.no_valid_transactions'));
        }

        $rows = $this->transactionService->getPendingEventTransactionsForBatch($operationId, $ids);

        if (empty($rows)) {
            throw new \RuntimeException(trans('operations.errors.no_pending_event_transactions'));
        }

        $firstInitiatorId = (int)($rows[0]['initiator_user_id'] ?? 0);
        foreach ($rows as $row) {
            if ((int)($row['initiator_user_id'] ?? 0) !== $firstInitiatorId) {
                throw new \RuntimeException(trans('operations.errors.batch_same_initiator'));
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
                        $this->transactionService->updateTransactionAmount((int)$adjustTx['id'], $newAmount);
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
                        $this->transactionService->updateTransactionAmount((int)$adjustTx['id'], $newAmount);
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
            $this->assignManagerIfEmpty($operationId, $targetUserId);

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
            $transaction = $this->transactionService->getTransactionById($transactionId);
            $operationId = $transaction?->operation_id ?? null;

            $this->transactionService->deleteTransaction($transactionId);

            if ($operationId) {
                // Check if this operation has any remaining transactions.
                $remainingTx = $this->transactionService->countTransactionsByOperationId($operationId);

                if ($remainingTx === 0) {
                    // Check if it's an EVENT operation. If so, leave it PENDING maybe?
                    // Actually, if it has 0 transactions, we can cancel it or leave it. 
                    // Let's modify the behavior specifically.
                    
                    $stmtOpType = $this->pdo->prepare("SELECT type FROM operations WHERE id = ?");
                    $stmtOpType->execute([$operationId]);
                    $opType = $stmtOpType->fetchColumn();
                    
                    if ($opType === OperationType::EVENT->value) {
                         // EVENT operations serve as folders for multiple tx, they should remain PENDING until approved.
                         // However, if ALL movements are gone (no tx, no asset_logs, no user_credits), the operation
                         // is genuinely empty and should be DELETED to avoid becoming an invisible orphan.
                         if ($this->operationHasNoMovements($operationId)) {
                             $this->rejectPendingCreditsForOperation($operationId);
                             $stmtDel = $this->pdo->prepare("DELETE FROM operations WHERE id = ?");
                             $stmtDel->execute([$operationId]);
                         }
                         // Otherwise leave it PENDING (current behavior — still has asset_logs or credits).
                    } else {
                         // For other single-tx operations, if the last tx is gone, check
                         // whether any asset_logs or user_credits still reference this
                         // operation. Only cancel it when it is genuinely empty.
                         if ($this->operationHasNoMovements($operationId)) {
                             $stmtOp = $this->pdo->prepare("UPDATE operations SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                             $stmtOp->execute([OperationStatus::CANCELLED->value, $operationId]);

                             // Clean up any PENDING ASSET_PURCHASE / EVENT_USE_CREDIT
                             // credit rows linked to the now-cancelled operation.
                             $this->rejectPendingCreditsForOperation($operationId);
                         }
                         // Otherwise leave the operation as-is — asset_logs or
                         // user_credits are still present and may need management.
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
     * Returns true when the operation has no bank_transactions, no asset_logs,
     * and no user_credits rows — i.e. it is genuinely empty.
     */
    private function operationHasNoMovements(int $operationId): bool
    {
        $tables = ['bank_transactions', 'asset_logs', 'user_credits'];
        foreach ($tables as $table) {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE operation_id = ?");
            $stmt->execute([$operationId]);
            if ((int)$stmt->fetchColumn() > 0) {
                return false;
            }
        }
        return true;
    }

    /**
     * Get PENDING operations that have no bank_transactions, asset_logs, or user_credits.
     * These are orphaned operations (e.g. EVENT ops whose last tx was deleted) that
     * would otherwise be invisible in all list views.
     *
     * @param SystemRole|null $roleContext Filter by manager_role (e.g. BANKER). Null = all.
     * @return array<int, \App\Model\Operation>
     */
    public function getEmptyPendingOperations(?SystemRole $roleContext = null): array
    {
        $sql = "SELECT o.*, u.username AS created_by_username, mu.username AS manager_username
                FROM operations o
                LEFT JOIN users u ON u.id = o.created_by
                LEFT JOIN users mu ON mu.id = o.manager_user_id
                WHERE o.status = :status
                  AND NOT EXISTS (SELECT 1 FROM bank_transactions bt WHERE bt.operation_id = o.id)
                  AND NOT EXISTS (SELECT 1 FROM asset_logs al WHERE al.operation_id = o.id)
                  AND NOT EXISTS (SELECT 1 FROM user_credits uc WHERE uc.operation_id = o.id)";

        $params = [':status' => OperationStatus::PENDING->value];

        if ($roleContext !== null) {
            $sql .= " AND o.manager_role = :role";
            $params[':role'] = $roleContext->value;
        }

        $sql .= " ORDER BY o.created_at DESC, o.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(\PDO::FETCH_CLASS, \App\Model\Operation::class);
    }

    /**
     * Delete the whole operation and ALL movements linked to it.
     *
     * This is the admin-level destructive "delete entire operation" action.
     * It performs a FULL wipe of every movement inside the operation before
     * removing the operation row itself:
     *
     *   1. user_credits rows (BOTH PENDING and CONFIRMED, all source_types)
     *      linked via operation_id — CONFIRMED rows MUST be removed too,
     *      otherwise the user's balance stays inflated with stale credits from
     *      the deleted operation (DONATION_CREDIT, EVENT_USE_CREDIT,
     *      ASSET_PURCHASE, MANUAL_ADJUSTMENT).
     *   2. user_credits rows for legacy DONATION_CREDIT rows that reference the
     *      operation only via bank_transactions.source_id (operation_id NULL).
     *      These MUST be deleted BEFORE the bank_transactions are removed, since
     *      they JOIN through bank_transactions.
     *   3. bank_transactions (via TransactionService::deleteTransactionsByOperationId).
     *   4. asset_logs linked to the operation.
     *   5. The operation row itself.
     *
     * Unlike rejectPendingCreditsForOperation() (which only rejects PENDING
     * rows), this deletes ALL statuses because the admin is destroying the
     * whole operation — confirmed credits no longer belong to anything.
     *
     * Admin-only action; caller is responsible for permission checks.
     */
    public function deleteOperationWithTransactions(int $operationId): void
    {
        $this->pdo->beginTransaction();
        try {
            // 1. Delete ALL user_credits rows linked via operation_id (every
            //    status, every source_type). Covers ASSET_PURCHASE,
            //    EVENT_USE_CREDIT, MANUAL_ADJUSTMENT and newer DONATION_CREDIT
            //    rows that have operation_id populated.
            $stmtCredits = $this->pdo->prepare("DELETE FROM user_credits WHERE operation_id = ?");
            $stmtCredits->execute([$operationId]);

            // 2. Delete legacy DONATION_CREDIT rows that reference the operation
            //    only through bank_transactions.source_id (operation_id NULL).
            //    Must run BEFORE bank_transactions are deleted (step 3).
            $stmtLegacyCredits = $this->pdo->prepare("
                DELETE FROM user_credits
                WHERE source_type = :type
                  AND source_id IN (SELECT id FROM bank_transactions WHERE operation_id = :opId)
            ");
            $stmtLegacyCredits->execute([
                ':type' => CreditSourceType::DONATION_CREDIT->value,
                ':opId' => $operationId,
            ]);

            // 3. Delete all bank_transactions linked to the operation.
            $this->transactionService->deleteTransactionsByOperationId($operationId);

            // 4. Delete all asset_logs linked to the operation. The per-asset
            //    EVENT_USE_CREDIT rows were already removed in step 1 (they
            //    carry operation_id), so a direct bulk delete is safe here.
            $stmtLogs = $this->pdo->prepare("DELETE FROM asset_logs WHERE operation_id = ?");
            $stmtLogs->execute([$operationId]);

            // 5. Finally delete the operation itself.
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
            if (!$this->transactionService->transactionExistsInOperation($transactionId, $operationId)) {
                throw new \RuntimeException('Transaction not found in this operation.');
            }

            // Reject any PENDING credit rows tied to this transaction
            // before deleting the transaction itself.  Only DONATION_CREDIT
            // rows reference a transaction via source_id; ASSET_PURCHASE /
            // EVENT_USE_CREDIT rows are linked via operation_id and are cleaned
            // up only when the whole operation is deleted/cancelled.
            $this->rejectPendingCreditsForTransaction($transactionId);

            $this->transactionService->deleteTransaction($transactionId);

            $remaining = $this->transactionService->countTransactionsByOperationId($operationId);

            $operationDeleted = false;
            if ($remaining === 0 && $this->operationHasNoMovements($operationId)) {
                // The deleted transaction was the very last movement across all
                // types (bank_transactions, asset_logs, user_credits). Remove the
                // now-empty operation entirely.
                $stmtDeleteOp = $this->pdo->prepare("DELETE FROM operations WHERE id = ?");
                $stmtDeleteOp->execute([$operationId]);
                $operationDeleted = true;
            }
            // If remaining === 0 but asset_logs or user_credits still exist,
            // leave the operation alive — those movements are still active.

            $this->pdo->commit();
            return $operationDeleted;
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Delete an operation if it has no remaining movements (bank_transactions,
     * asset_logs, user_credits). Rejects any PENDING user_credits rows first.
     *
     * Called after a movement (asset_log, bank_transaction) is removed by its
     * domain service. This method only handles the operation lifecycle — it
     * does NOT delete movement records (those belong to their respective
     * services: AssetService for asset_logs, TransactionService for
     * bank_transactions).
     *
     * @param int $operationId The operation to purge if empty.
     * @return bool True if the operation was deleted, false if it remains.
     */
    public function purgeOperationIfEmpty(int $operationId): bool
    {
        $ownTxn = !$this->pdo->inTransaction();
        if ($ownTxn) {
            $this->pdo->beginTransaction();
        }
        try {
            // If no movements remain across all three movement tables,
            // delete the now-empty operation entirely.
            // Clean up any PENDING user_credits still linked to the operation
            // (safety net — e.g. legacy rows not tied to a specific asset_log).
            // Only when the operation is genuinely empty, so we don't wipe
            // PENDING EVENT_USE_CREDIT rows belonging to other asset uses
            // that are still active in this operation.
            $operationDeleted = false;
            if ($this->operationHasNoMovements($operationId)) {
                $this->rejectPendingCreditsForOperation($operationId);
                $stmtDelOp = $this->pdo->prepare("DELETE FROM operations WHERE id = ?");
                $stmtDelOp->execute([$operationId]);
                $operationDeleted = true;
            }

            if ($ownTxn) {
                $this->pdo->commit();
            }
            return $operationDeleted;
        } catch (\Exception $e) {
            if ($ownTxn) {
                $this->pdo->rollBack();
            }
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
            $createdByUser = $this->userService->find($operation->created_by);
            $operation->created_by_username = $createdByUser?->username;
        }

        // Fetch transactions
        $operation->transactions = $this->transactionService->getTransactionsByOperationId($operationId);

        // Fetch asset_logs
        $operation->asset_logs = $this->assetService->getOperationLogs($operationId);

        $this->populateManagerForOperation($operation, $operation->transactions);

        return $operation;
    }

    public function createAssetOperation(
        int $userId,
        OperationType $type,
        OperationStatus $status,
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
                $user = $this->userService->find($operation->manager_user_id);
                $operation->manager_username = $user?->username;
            }
            return; // Already resolved and stored
        }

        // 1b. If manager_user_id is set but manager_role is NULL, this is an intentional
        // "Personal" (UNIT_ROLE) assignment (e.g., after a manager change). Treat as
        // immutable — do not re-resolve from the linked event.
        if (!empty($operation->manager_user_id)) {
            if (empty($operation->manager_username)) {
                $user = $this->userService->find($operation->manager_user_id);
                $operation->manager_username = $user?->username;
            }
            return;
        }

        // 2. Fallback to dynamic legacy evaluation if columns are NULL

        // For asset operations, manager_role NULL means "any systemrole can handle it" — don't default to BANKER
        // EVENT is in both bank and asset types — treat it as a bank type for manager resolution
        $assetTypes = OperationType::getAssetTypes();
        $bankTypes = OperationType::getBankTypes();
        if (in_array($operation->type, $assetTypes, true) && !in_array($operation->type, $bankTypes, true)) {
            // Leave manager_role as NULL — no specific role manager for asset operations
            // The manager_user_id may still be set (e.g., the donor for a donation)
            if ($operation->manager_user_id !== null && empty($operation->manager_username)) {
                $user = $this->userService->find($operation->manager_user_id);
                $operation->manager_username = $user?->username;
            }
            return;
        }

        // For EVENT operations with NULL manager_role, resolve from linked event
        if ($operation->type === OperationType::EVENT->value) {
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
                    $operation->manager_role = SystemRole::BANKER->value;
                    $operation->manager_user_id = null;
                    $this->updateOperationManagerInDb($operation->id, $operation->manager_role, null);
                    return;
                }

                // Category has a role
                $resolvedRole = $evManagerRole;
                $operation->manager_user_id = (int)$primaryEvent['creator_id'];
                
                if ($operation->manager_user_id > 0) {
                    $user = $this->userService->find($operation->manager_user_id);
                    $operation->manager_username = $user?->username;
                }

                if ($resolvedRole === SystemRole::UNIT_ROLE->value) {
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
        $paymentTypes = [OperationType::EVENT_PAYMENT->value, OperationType::SALARY_PAYMENT->value];
        if (in_array($operation->type, $paymentTypes, true)) {
            if ($operation->manager_user_id !== null && empty($operation->manager_username)) {
                $user = $this->userService->find($operation->manager_user_id);
                $operation->manager_username = $user?->username;
            }
            return;
        }

        // Default fallback for non-event or unlinked operations: BANKER
        $operation->manager_role = SystemRole::BANKER->value;
        
        // If not a department event, or no event linked, Manager is the structured role who APPROVED or INITIATED the transaction.
        $structuredRoles = [
            SystemRole::BANKER->value,
            SystemRole::CAPTAIN->value,
            SystemRole::MERCHANT->value,
            SystemRole::STOREKEEPER->value,
        ];
        
        $managerFound = false;
        foreach ($transactions as $txn) {
            if ($txn->status === TransactionStatus::COMPLETED->value) {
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
     * Assign the given user as the operation manager if no manager_user_id is
     * already set (i.e. the operation is unclaimed — typical for org EVENT
     * operations created with manager_role='banker' and manager_user_id=NULL).
     *
     * The first banker to approve/confirm a movement on the operation claims
     * the manager role. Subsequent calls are no-ops once manager_user_id is set.
     */
    public function assignManagerIfEmpty(int $operationId, int $userId): void {
        $op = $this->getOperationById($operationId);
        if ($op && empty($op->manager_user_id)) {
            $this->updateOperationManagerInDb($operationId, $op->manager_role, $userId);
        }
    }

    /**
     * Check whether an operation has any completed/finalized movements.
     *
     * A "completed movement" is either:
     *  - a bank transaction with status COMPLETED or CONFIRMED, or
     *  - an asset log with a finalized status (COMPLETED, APPROVED, AVAILABLE,
     *    CLAIMED is NOT considered finalized — only terminal success states).
     *
     * The finalized asset statuses are: COMPLETED, APPROVED, AVAILABLE.
     * (CLAIMED/PENDING are intermediate; DENIED/CANCELLED are not "completed".)
     *
     * @param int $operationId The operation to inspect.
     * @return bool True if at least one completed movement exists.
     */
    public function hasCompletedMovements(int $operationId): bool
    {
        // 1. Check bank transactions for COMPLETED / CONFIRMED status
        $stmtTx = $this->pdo->prepare(
            "SELECT 1 FROM bank_transactions
             WHERE operation_id = :op
               AND status IN (:completed, :confirmed)
             LIMIT 1"
        );
        $stmtTx->execute([
            ':op'        => $operationId,
            ':completed' => TransactionStatus::COMPLETED->value,
            ':confirmed' => TransactionStatus::CONFIRMED->value,
        ]);
        if ((bool)$stmtTx->fetchColumn()) {
            return true;
        }

        // 2. Check asset_logs for finalized statuses
        //    COMPLETED  — regular log finalized / workflow completed
        //    APPROVED  — shared request approved by owner (committed)
        //    AVAILABLE — asset made available (committed step)
        //    These represent movements that have been carried out and cannot be undone
        //    without breaking the audit trail.
        $finalizedAssetStatuses = [
            \App\Enum\AssetStatus::COMPLETED->value,
            \App\Enum\AssetStatus::APPROVED->value,
            \App\Enum\AssetStatus::AVAILABLE->value,
        ];
        $placeholders = [];
        foreach ($finalizedAssetStatuses as $i => $st) {
            $placeholders[] = ':st' . $i;
        }
        $sqlAl = "SELECT 1 FROM asset_logs
                  WHERE operation_id = :op
                    AND status IN (" . implode(', ', $placeholders) . ")
                  LIMIT 1";
        $stmtAl = $this->pdo->prepare($sqlAl);
        $stmtAl->bindValue(':op', $operationId, \PDO::PARAM_INT);
        foreach ($finalizedAssetStatuses as $i => $st) {
            $stmtAl->bindValue(':st' . $i, $st, \PDO::PARAM_STR);
        }
        $stmtAl->execute();
        if ((bool)$stmtAl->fetchColumn()) {
            return true;
        }

        return false;
    }

    /**
     * Check whether an operation has any PENDING movements across all three
     * movement tables (bank_transactions, asset_logs, user_credits).
     *
     * A "pending movement" is a row whose status is 'PENDING' — meaning it
     * still awaits an action (approval, confirmation, denial, etc.).
     *
     * @param int $operationId The operation to inspect.
     * @return bool True if at least one PENDING movement exists.
     */
    public function hasPendingMovements(int $operationId): bool
    {
        // 1. bank_transactions — PENDING status
        $stmtTx = $this->pdo->prepare(
            "SELECT 1 FROM bank_transactions
             WHERE operation_id = :op AND status = :pending
             LIMIT 1"
        );
        $stmtTx->execute([
            ':op'      => $operationId,
            ':pending' => TransactionStatus::PENDING->value,
        ]);
        if ((bool)$stmtTx->fetchColumn()) {
            return true;
        }

        // 2. asset_logs — PENDING status (intermediate workflow state)
        $stmtAl = $this->pdo->prepare(
            "SELECT 1 FROM asset_logs
             WHERE operation_id = :op AND status = :pending
             LIMIT 1"
        );
        $stmtAl->execute([
            ':op'      => $operationId,
            ':pending' => \App\Enum\AssetStatus::PENDING->value,
        ]);
        if ((bool)$stmtAl->fetchColumn()) {
            return true;
        }

        // 3. user_credits — PENDING status
        $stmtUc = $this->pdo->prepare(
            "SELECT 1 FROM user_credits
             WHERE operation_id = :op AND status = :pending
             LIMIT 1"
        );
        $stmtUc->execute([
            ':op'      => $operationId,
            ':pending' => \App\Enum\CreditStatus::PENDING->value,
        ]);
        if ((bool)$stmtUc->fetchColumn()) {
            return true;
        }

        return false;
    }

    /**
     * Check whether a PENDING EVENT_PAYMENT (or SALARY_PAYMENT) operation
     * exists for the given source EVENT operation.
     *
     * If a payment operation is still PENDING, the source EVENT operation
     * cannot be manually completed — the user must first confirm all payouts
     * (which auto-completes both) or delete the payment operation.
     *
     * @param int $sourceOperationId The source EVENT operation id.
     * @return bool True if a PENDING payment operation exists.
     */
    public function hasPendingEventPayment(int $sourceOperationId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM operations
             WHERE source_operation_id = :src
               AND type IN (:event_payment, :salary_payment)
               AND status = :pending
             LIMIT 1"
        );
        $stmt->execute([
            ':src'           => $sourceOperationId,
            ':event_payment' => OperationType::EVENT_PAYMENT->value,
            ':salary_payment'=> OperationType::SALARY_PAYMENT->value,
            ':pending'       => OperationStatus::PENDING->value,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Check whether an EVENT operation has completed/confirmed bank transactions
     * (aUEC movements) that still need to be distributed via an EVENT_PAYMENT.
     *
     * If completed aUEC movements exist, the operation should NOT be manually
     * completed — the user must first generate the EVENT_PAYMENT (via
     * "Calculate Payments") and confirm all payouts, which auto-completes both
     * the EVENT_PAYMENT and the source EVENT operation.
     *
     * This blocks the manual complete button when there is money to distribute,
     * preventing the manager from skipping the payment workflow.
     *
     * @param int $operationId The operation to inspect.
     * @return bool True if there are completed/confirmed bank transactions.
     */
    public function hasDistributableAuecMovements(int $operationId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM bank_transactions
             WHERE operation_id = :op
               AND status IN (:completed, :confirmed)
             LIMIT 1"
        );
        $stmt->execute([
            ':op'        => $operationId,
            ':completed' => TransactionStatus::COMPLETED->value,
            ':confirmed' => TransactionStatus::CONFIRMED->value,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Check whether an EVENT operation can be manually completed.
     *
     * Conditions:
     *  - The operation exists and is type EVENT with status PENDING.
     *  - There are NO pending movements (all movements are in a terminal state).
     *  - There is NO PENDING EVENT_PAYMENT/SALARY_PAYMENT linked to it.
     *
     * @param int $operationId The operation to inspect.
     * @return bool True if the operation can be manually completed.
     */
    public function canCompleteEventOperation(int $operationId): bool
    {
        $op = $this->getOperationById($operationId);
        if ($op === null) {
            return false;
        }
        if ($op->type !== OperationType::EVENT->value) {
            return false;
        }
        if ($op->status !== OperationStatus::PENDING->value) {
            return false;
        }
        if ($this->hasPendingMovements($operationId)) {
            return false;
        }
        if ($this->hasPendingEventPayment($operationId)) {
            return false;
        }
        // If there are completed/confirmed aUEC movements, the payment workflow
        // (EVENT_PAYMENT) must be generated and completed instead of skipping
        // it with a manual completion.
        if ($this->hasDistributableAuecMovements($operationId)) {
            return false;
        }
        return true;
    }

    /**
     * Manually complete an EVENT operation.
     *
     * This is used when an EVENT operation has no aUEC movements (and thus no
     * EVENT_PAYMENT is created) or when all movements are already in a terminal
     * state but the operation was never auto-completed. The operation is set
     * to COMPLETED status.
     *
     * Re-validates all conditions (defense in depth) before completing.
     *
     * @param int $operationId The EVENT operation to complete.
     * @throws \RuntimeException If the operation cannot be completed.
     */
    public function completeEventOperation(int $operationId): void
    {
        $op = $this->getOperationById($operationId);
        if ($op === null) {
            throw new \RuntimeException(trans('operations.errors.not_found'));
        }
        if ($op->type !== OperationType::EVENT->value) {
            throw new \RuntimeException(trans('operations.change_manager_event_only'));
        }
        if ($op->status !== OperationStatus::PENDING->value) {
            throw new \RuntimeException(trans('operations.errors.not_pending'));
        }
        if ($this->hasPendingEventPayment($operationId)) {
            throw new \RuntimeException(trans('operations.errors.event_payment_pending'));
        }
        if ($this->hasDistributableAuecMovements($operationId)) {
            throw new \RuntimeException(trans('operations.errors.has_distributable_auec'));
        }
        if ($this->hasPendingMovements($operationId)) {
            throw new \RuntimeException(trans('operations.errors.has_pending_movements'));
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                "UPDATE operations
                 SET status = :status, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND status = :pending_status"
            );
            $stmt->execute([
                ':status'        => OperationStatus::COMPLETED->value,
                ':id'            => $operationId,
                ':pending_status'=> OperationStatus::PENDING->value,
            ]);
            $this->pdo->commit();
        } catch (\Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Change the manager of an EVENT operation.
     *
     * Rules enforced:
     *  - The operation MUST be an EVENT operation.
     *  - There must be NO completed movements (bank transactions or asset logs).
     *  - The new manager role must not be ADMIN (ADMIN is not a valid event manager role).
     *  - The new manager role must not be UNIT_ROLE (Personal is implied by selecting a user
     *    with a NULL role — UNIT_ROLE is never stored explicitly as manager_role).
     *  - At least one of role or user must be provided.
     *  - If a role is provided, it must be a valid system role (BANKER, CAPTAIN, MERCHANT, STOREKEEPER).
     *  - If a user is provided, it must exist.
     *
     * @param int      $operationId      The operation to update.
     * @param string|null $newManagerRole The new manager system role (null = Personal/user-only).
     * @param int|null   $newManagerUserId The new manager user id (null = role-only).
     * @param int      $actingUserId     The user performing the change (for logging).
     * @return bool True on success.
     * @throws \InvalidArgumentException When validation fails.
     * @throws \RuntimeException When the operation is not found or not an EVENT operation.
     */
    public function changeOperationManager(int $operationId, ?string $newManagerRole, ?int $newManagerUserId, int $actingUserId): bool
    {
        // Normalize inputs
        $newManagerRole = ($newManagerRole !== null && $newManagerRole !== '') ? strtolower(trim($newManagerRole)) : null;
        $newManagerUserId = ($newManagerUserId !== null && $newManagerUserId > 0) ? $newManagerUserId : null;

        // Must assign to someone (role and/or user)
        if ($newManagerRole === null && $newManagerUserId === null) {
            throw new \InvalidArgumentException(trans('operations.change_manager_no_target'));
        }

        // Validate role
        $validManagerRoles = [
            SystemRole::BANKER->value,
            SystemRole::CAPTAIN->value,
            SystemRole::MERCHANT->value,
            SystemRole::STOREKEEPER->value,
        ];
        if ($newManagerRole !== null) {
            if ($newManagerRole === SystemRole::ADMIN->value) {
                throw new \InvalidArgumentException(trans('operations.change_manager_admin_blocked'));
            }
            if ($newManagerRole === SystemRole::UNIT_ROLE->value) {
                // UNIT_ROLE (Personal) is implied by selecting a user with NULL role.
                // Convert to null — manager_user_id carries the assignment.
                $newManagerRole = null;
            } elseif (!in_array($newManagerRole, $validManagerRoles, true)) {
                throw new \InvalidArgumentException(trans('operations.change_manager_invalid_role'));
            }
        }

        // If role is null, a user must be provided (Personal assignment)
        if ($newManagerRole === null && $newManagerUserId === null) {
            throw new \InvalidArgumentException(trans('operations.change_manager_no_target'));
        }

        // Validate user exists if provided
        if ($newManagerUserId !== null) {
            $user = $this->userService->find($newManagerUserId);
            if ($user === null) {
                throw new \InvalidArgumentException(trans('operations.change_manager_user_not_found'));
            }
        }

        // Fetch the operation
        $operation = $this->getOperationById($operationId);
        if ($operation === null) {
            throw new \RuntimeException(trans('operations.errors.not_found'));
        }

        // Must be an EVENT operation
        if ($operation->type !== OperationType::EVENT->value) {
            throw new \RuntimeException(trans('operations.change_manager_event_only'));
        }

        // Must have no completed movements
        if ($this->hasCompletedMovements($operationId)) {
            throw new \RuntimeException(trans('operations.change_manager_blocked_completed'));
        }

        // Persist the change
        $this->updateOperationManagerInDb($operationId, $newManagerRole, $newManagerUserId);

        return true;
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

    /**
     * Build the full operation context for the viewer: detail, related events, and permissions.
     *
     * Extracted from OperationController::getOperationContext() (Phase 2 follow-up).
     * Centralizes the permission calculation logic (manage, delete, asset-manage,
     * banker-target approval, change-manager) so it can be reused by other controllers
     * (e.g., BankController::operation() forwards here).
     *
     * @param int $operationId
     * @param \App\Model\User $viewer
     * @return array{detail: array, relatedEvents: array, sellGroupEvents: array, unassignedEvents: array, permissions: array}|null
     */
    public function getOperationContext(int $operationId, $viewer): ?array
    {
        $canViewAll = user_can(SystemRole::ADMIN) || user_can(SystemRole::BANKER);

        $viewerRoles = [];
        foreach (SystemRole::cases() as $role) {
            if (user_can($role)) {
                $viewerRoles[] = $role->value;
            }
        }

        $detail = $this->getOperationDetailForViewer($operationId, $viewer->id, $canViewAll, $viewerRoles);
        if ($detail === null) {
            return null;
        }

        $eventService = new \App\Service\EventService();
        $relatedEvents = [];
        $sellGroupEvents = [];
        $unassignedEvents = [];

        $operation = $detail['operation'];
        $permissions = [
            'is_admin' => user_can(SystemRole::ADMIN),
            'is_banker' => user_can(SystemRole::BANKER),
            'can_manage' => false,
            'can_delete' => false,
            'manager_role' => $operation->manager_role,
            'manager_username' => $operation->manager_username,
            'manager_user_id' => $operation->manager_user_id,
            'is_pending_op' => ($operation->status === OperationStatus::PENDING->value),
            'is_event_op' => ($operation->type === OperationType::EVENT->value),
            'is_asset_op'  => in_array($operation->type, OperationType::getAssetTypes(), true),
            'can_manage_asset' => false,
        ];

        // 1) Fetch Related events for UI (if any)
        if ($permissions['is_event_op']) {
            $relatedEvents = $eventService->getEventsByOperationId($operationId);
            $sellGroupEvents = $eventService->getEventsBySellGroup();

            if ($permissions['is_admin'] || $permissions['is_banker']) {
                $unassignedEvents = $eventService->getAllUnassignedEvents();
            } else {
                $unassignedEvents = $eventService->getUnassignedEventsByCreatorOrParticipants($viewer->id);
            }
        }

        // 2) Apply Manage / Delete Rules
        if ($permissions['is_admin']) {
            $permissions['can_delete'] = true;
        }

        if ($permissions['manager_role'] !== SystemRole::BANKER->value) {
            // DEPT EVENT RULE or PERSONAL (UNIT_ROLE): Managed by the Event Creator
            $effectiveRole = $permissions['manager_role'] ?? SystemRole::UNIT_ROLE->value;
            $reqRole = SystemRole::tryFrom($effectiveRole);
            if ($viewer->id === $permissions['manager_user_id'] && $reqRole && user_can($reqRole)) {
                $permissions['can_manage'] = true;
                if ($permissions['is_pending_op']) {
                    $permissions['can_delete'] = true;
                }
            } elseif ($viewer->id === $permissions['manager_user_id'] && $permissions['is_event_op']) {
                $permissions['can_manage'] = true;
                if ($permissions['is_pending_op']) {
                    $permissions['can_delete'] = true;
                }
            }
        } else {
            // ORG OR NON-EVENT RULE: Managed by Bankers
            if ($permissions['is_banker']) {
                if ($permissions['manager_user_id']) {
                    if ($viewer->id === $permissions['manager_user_id']) {
                        $permissions['can_manage'] = true;
                    }
                } else {
                    $permissions['can_manage'] = true;
                }

                if ($permissions['can_manage'] && $permissions['is_pending_op']) {
                    $permissions['can_delete'] = true;
                }
            }
        }

        // Asset-operation permissions (only for PENDING asset ops)
        if ($permissions['is_asset_op'] && $permissions['is_pending_op']) {
            if (user_can(SystemRole::ADMIN)) {
                $permissions['can_manage_asset'] = true;
            } else {
                foreach (($detail['asset_logs'] ?? []) as $al) {
                    if ((int)($al->initiator_id ?? 0) === (int)$viewer->id
                        || (int)($al->target_id   ?? 0) === (int)$viewer->id) {
                        $permissions['can_manage_asset'] = true;
                        break;
                    }
                }
                if (!$permissions['can_manage_asset']
                    && (int)($operation->created_by ?? 0) === (int)$viewer->id) {
                    $permissions['can_manage_asset'] = true;
                }
                if (!$permissions['can_manage_asset'] && $permissions['can_manage']) {
                    $permissions['can_manage_asset'] = true;
                }
                // Pending asset donations can be claimed by BANKER, STOREKEEPER, CAPTAIN,
                // and MERCHANT holders (the $hasAnyOrgRole set in the claim UI). A personal
                // donation has no manager and the donor is the only log participant, so the
                // eligible claimer matches none of the paths above — grant here so the claim
                // button renders. Once claimed, the claimer appears in asset_logs (target_id)
                // and is covered by the loop above. ADMIN is handled by the $canViewAll branch.
                if (!$permissions['can_manage_asset']
                    && $this->viewerCanClaimPendingDonation($operation, $viewerRoles)) {
                    $permissions['can_manage_asset'] = true;
                }
            }
        }

        // Banker-targeted transaction permissions
        $permissions['can_manage_as_target_banker'] = false;
        $permissions['can_delete_as_target_banker'] = false;
        if ($permissions['is_banker'] && $permissions['is_pending_op']) {
            foreach (($detail['transactions'] ?? []) as $tx) {
                if (
                    (string)($tx->status ?? '') === TransactionStatus::PENDING->value
                    && (string)($tx->target_role_context ?? '') === SystemRole::BANKER->value
                    && ($tx->target_user_id === null || $tx->target_user_id === 0)
                ) {
                    $permissions['can_manage_as_target_banker'] = true;
                    $permissions['can_delete_as_target_banker'] = true;
                    break;
                }
            }
        }

        // Change-manager permission
        $permissions['can_change_manager'] = false;
        if ($permissions['is_event_op'] && ($permissions['can_manage'] || $permissions['is_admin'])) {
            $permissions['can_change_manager'] = !$this->hasCompletedMovements($operationId);
        }

        // Manual complete-event permission (only the assigned manager, not admin)
        $permissions['can_complete_event'] = false;
        if ($permissions['is_event_op'] && $permissions['is_pending_op'] && $permissions['can_manage']) {
            $permissions['can_complete_event'] = $this->canCompleteEventOperation($operationId);
        }

        return [
            'detail' => $detail,
            'relatedEvents' => $relatedEvents,
            'sellGroupEvents' => $sellGroupEvents,
            'unassignedEvents' => $unassignedEvents,
            'permissions' => $permissions
        ];
    }
}
