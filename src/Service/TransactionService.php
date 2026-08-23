<?php

namespace App\Service;

use App\Core\Database;
use App\Enum\TransactionType;
use App\Enum\TransactionStatus;
use App\Enum\SystemRole;
use PDO;

class TransactionService
{
    private PDO $pdo;
    private SystemSettingService $settingService;

    public function __construct(?SystemSettingService $settingService = null)
    {
        $this->pdo = Database::getInstance()->getConnection();
        $this->settingService = $settingService ?? new SystemSettingService();
    }

    public function getTaxPercentage(): float
    {
        // return (float)($this->settingService->get('bank_transfer_tax_percentage', '0.5'));
        return (float)($this->settingService->getTaxPercentage());
    }

    public function getUserTransactions(int $userId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT t.*, ui.username as initiator_username, ut.username as target_username
            FROM bank_transactions t
            LEFT JOIN users ui ON t.initiator_user_id = ui.id
            LEFT JOIN users ut ON t.target_user_id = ut.id
            WHERE t.initiator_user_id = :uid OR t.target_user_id = :uid
            ORDER BY t.created_at DESC
        ");
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll(\PDO::FETCH_CLASS, \App\Model\Transaction::class);
    }

    public function getUserInitiatedTransactions(int $userId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT t.*, ui.username as initiator_username, ut.username as target_username
            FROM bank_transactions t
            LEFT JOIN users ui ON t.initiator_user_id = ui.id
            LEFT JOIN users ut ON t.target_user_id = ut.id
            WHERE t.initiator_user_id = :uid AND t.initiator_role_context IS NULL
            ORDER BY t.created_at DESC
        ");
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll(\PDO::FETCH_CLASS, \App\Model\Transaction::class);
    }

    public function getTransactionsByRoleContext(string $role, ?int $userId = null): array
    {
        if ($userId !== null) {
            $stmt = $this->pdo->prepare("
                SELECT t.*, ui.username as initiator_username, ut.username as target_username
                FROM bank_transactions t
                LEFT JOIN users ui ON t.initiator_user_id = ui.id
                LEFT JOIN users ut ON t.target_user_id = ut.id
                WHERE (t.initiator_role_context = :role AND t.initiator_user_id = :uid)
                   OR (t.target_role_context = :role AND t.target_user_id = :uid)
                ORDER BY t.created_at DESC
            ");
            $stmt->execute([':role' => $role, ':uid' => $userId]);
        } else {
            $stmt = $this->pdo->prepare("
                SELECT t.*, ui.username as initiator_username, ut.username as target_username
                FROM bank_transactions t
                LEFT JOIN users ui ON t.initiator_user_id = ui.id
                LEFT JOIN users ut ON t.target_user_id = ut.id
                WHERE t.initiator_role_context = :role OR t.target_role_context = :role
                ORDER BY t.created_at DESC
            ");
            $stmt->execute([':role' => $role]);
        }
        return $stmt->fetchAll(\PDO::FETCH_CLASS, \App\Model\Transaction::class);
    }

    public function getAllTransactions(): array
    {
        $stmt = $this->pdo->prepare("
            SELECT t.*, ui.username as initiator_username, ut.username as target_username
            FROM bank_transactions t
            LEFT JOIN users ui ON t.initiator_user_id = ui.id
            LEFT JOIN users ut ON t.target_user_id = ut.id
            ORDER BY t.created_at DESC
        ");
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_CLASS, \App\Model\Transaction::class);
    }

    public function getRoleTransactions(): array
    {
        $stmt = $this->pdo->prepare("
            SELECT t.*, ui.username as initiator_username, ut.username as target_username
            FROM bank_transactions t
            LEFT JOIN users ui ON t.initiator_user_id = ui.id
            LEFT JOIN users ut ON t.target_user_id = ut.id
            WHERE t.initiator_role_context IS NOT NULL OR t.target_role_context IS NOT NULL
            ORDER BY t.created_at DESC
        ");
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_CLASS, \App\Model\Transaction::class);
    }

    public function getPendingTransactions(): array
    {
        $stmt = $this->pdo->prepare("
            SELECT t.*, u.username as initiator_username
            FROM bank_transactions t
            LEFT JOIN users u ON t.initiator_user_id = u.id
            WHERE t.status = :status
            ORDER BY t.created_at DESC
        ");
        $stmt->execute([':status' => TransactionStatus::PENDING->value]);
        return $stmt->fetchAll(\PDO::FETCH_CLASS, \App\Model\Transaction::class);
    }
    
        public function getTransactionById(int $transactionId): ?\App\Model\Transaction
        {
            $stmt = $this->pdo->prepare("
                SELECT t.*, ui.username as initiator_username, ut.username as target_username
                FROM bank_transactions t
                LEFT JOIN users ui ON t.initiator_user_id = ui.id
                LEFT JOIN users ut ON t.target_user_id = ut.id
                WHERE t.id = :id
                LIMIT 1
            ");
            $stmt->execute([':id' => $transactionId]);
            $transaction = $stmt->fetchObject(\App\Model\Transaction::class);
        
            return $transaction ?: null;
        }

    public function getRoleFunds(SystemRole $role): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(CASE WHEN sign = '+' THEN amount ELSE -amount END), 0) as total
            FROM bank_transactions
            WHERE status = :status AND target_role_context = :role
        ");
        $stmt->execute([
            ':status' => TransactionStatus::COMPLETED->value,
            ':role' => $role->value,
        ]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Get the signed net cash of an operation's approved transactions.
     *
     * Sums COMPLETED + CONFIRMED bank_transactions for the operation, applying
     * the sign ('+' adds, '-' subtracts). Mirrors the inline calculation in
     * templates/operation/_event_summary.php ($operationCashNet) and the SQL
     * pattern in getRoleFunds(). Positive = surplus, negative = deficit.
     */
    public function getOperationCashTotal(int $operationId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(CASE WHEN sign = '+' THEN amount ELSE -amount END), 0) AS total
            FROM bank_transactions
            WHERE operation_id = :operation_id
              AND status IN ('COMPLETED', 'CONFIRMED')
        ");
        $stmt->execute([':operation_id' => $operationId]);
        return (int)$stmt->fetchColumn();
    }

    public function getUserRoleFunds(int $userId, ?SystemRole $role): int
    {
        if ($role === null) {
            $stmt = $this->pdo->prepare("
                SELECT COALESCE(SUM(CASE WHEN sign = '+' THEN amount ELSE -amount END), 0) as total
                FROM bank_transactions
                WHERE status = :status AND target_role_context IS NULL AND target_user_id = :target_user_id
            ");
            $stmt->execute([
                ':status' => TransactionStatus::COMPLETED->value,
                ':target_user_id' => $userId,
            ]);
        } else {
            $stmt = $this->pdo->prepare("
                SELECT COALESCE(SUM(CASE WHEN sign = '+' THEN amount ELSE -amount END), 0) as total
                FROM bank_transactions
                WHERE status = :status AND target_role_context = :role AND target_user_id = :target_user_id
            ");
            $stmt->execute([
                ':status' => TransactionStatus::COMPLETED->value,
                ':role' => $role->value,
                ':target_user_id' => $userId,
            ]);
        }
        return (int)$stmt->fetchColumn();
    }

    /**
     * Throws a RuntimeException if the user does not have enough funds for a given role (or personal balance).
     * Use this before any COMPLETED outgoing transaction tied to a role.
     */
    public function assertSufficientRoleFunds(int $userId, ?SystemRole $role, int $amountNeeded): void
    {
        $current = $this->getUserRoleFunds($userId, $role);
        if ($amountNeeded > $current) {
            $roleName = $role ? $role->value : 'PERSONAL';
            throw new \RuntimeException(
                trans('bank.errors.insufficient_role_funds_detail', [
                    'role' => strtoupper($roleName),
                    'available' => number_format($current, 0, ',', '.'),
                    'required' => number_format($amountNeeded, 0, ',', '.'),
                ])
            );
        }
    }

    public function getFundsGroupedByUser(SystemRole $role): array
    {
        $stmt = $this->pdo->prepare("
            SELECT u.id as user_id, u.username,
                   COALESCE(SUM(CASE WHEN bt.sign = '+' THEN bt.amount ELSE -bt.amount END), 0) as total
            FROM bank_transactions bt
            JOIN users u ON bt.target_user_id = u.id
            WHERE bt.status = :status AND bt.target_role_context = :role
            GROUP BY u.id, u.username
            ORDER BY total DESC
        ");
        $stmt->execute([
            ':status' => TransactionStatus::COMPLETED->value,
            ':role' => $role->value,
        ]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function createTransaction(
        int $initiatorId,
        TransactionType $type,
        int $amount,
        string $sign,
        ?string $notes,
        TransactionStatus $status = TransactionStatus::PENDING,
        ?int $targetUserId = null,
        ?SystemRole $targetRole = null,
        ?SystemRole $initiatorRole = null,
        ?int $operationId = null
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO bank_transactions
            (transaction_type, initiator_user_id, initiator_role_context, amount, sign, status, notes, target_user_id, target_role_context, operation_id)
            VALUES (:type, :initiator, :initiator_role, :amount, :sign, :status, :notes, :target, :target_role, :operation_id)
        ");
        $stmt->execute([
            ':type' => $type->value,
            ':initiator' => $initiatorId,
            ':initiator_role' => $initiatorRole?->value,
            ':amount' => $amount,
            ':sign' => $sign,
            ':status' => $status->value,
            ':notes' => $notes,
            ':target' => $targetUserId,
            ':target_role' => $targetRole?->value,
            ':operation_id' => $operationId,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function updateTransactionStatus(
        int $transactionId, 
        TransactionStatus $status, 
        ?int $targetUserId = null, 
        ?SystemRole $targetRole = null,
        bool $forceNullRole = false
    ): void {
        $sql = "UPDATE bank_transactions SET status = :status, updated_at = CURRENT_TIMESTAMP";
        $params = [':status' => $status->value, ':id' => $transactionId];

        if ($targetUserId !== null) {
            $sql .= ", target_user_id = :target_user_id";
            $params[':target_user_id'] = $targetUserId;
        }

        if ($targetRole !== null) {
            $sql .= ", target_role_context = :target_role";
            $params[':target_role'] = $targetRole->value;
        } elseif ($forceNullRole) {
            $sql .= ", target_role_context = NULL";
        }

        $sql .= " WHERE id = :id";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
    }
    public function deleteTransaction(int $transactionId): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM bank_transactions WHERE id = :id");
        $stmt->execute([':id' => $transactionId]);
    }

    public function updateTransactionAmount(int $transactionId, int $amount): void
    {
        $stmt = $this->pdo->prepare("UPDATE bank_transactions SET amount = :amount, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $stmt->execute([':amount' => $amount, ':id' => $transactionId]);
    }

    public function countTransactionsByOperationId(int $operationId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM bank_transactions WHERE operation_id = :operation_id");
        $stmt->execute([':operation_id' => $operationId]);
        return (int)$stmt->fetchColumn();
    }

    public function deleteTransactionsByOperationId(int $operationId): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM bank_transactions WHERE operation_id = :operation_id");
        $stmt->execute([':operation_id' => $operationId]);
    }

    public function transactionExistsInOperation(int $transactionId, int $operationId): bool
    {
        $stmt = $this->pdo->prepare("SELECT id FROM bank_transactions WHERE id = :id AND operation_id = :operation_id");
        $stmt->execute([':id' => $transactionId, ':operation_id' => $operationId]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Check if a viewer has access to an operation via bank_transactions.
     * Access is granted if the viewer is a personal initiator, or a role-based initiator/target
     * with a matching role context.
     */
    public function viewerCanAccessOperation(int $operationId, int $viewerUserId, array $viewerRoles): bool
    {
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

        return (bool)$stmtAccess->fetchColumn();
    }

    /**
     * Fetch all transactions for an operation with username joins.
     *
     * @return array<int, \App\Model\Transaction>
     */
    public function getTransactionsByOperationId(int $operationId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT bt.*, ui.username AS initiator_username, ut.username AS target_username
             FROM bank_transactions bt
             LEFT JOIN users ui ON ui.id = bt.initiator_user_id
             LEFT JOIN users ut ON ut.id = bt.target_user_id
             WHERE bt.operation_id = :operation_id
             ORDER BY bt.created_at ASC, bt.id ASC"
        );
        $stmt->execute([':operation_id' => $operationId]);
        return $stmt->fetchAll(\PDO::FETCH_CLASS, \App\Model\Transaction::class);
    }

    /**
     * Fetch pending EVENT_OUTGO/EVENT_PROFIT transactions by IDs within an operation.
     *
     * @param array<int,int> $transactionIds
     * @return array<int, array<string, mixed>>
     */
    public function getPendingEventTransactionsForBatch(int $operationId, array $transactionIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $transactionIds), static fn(int $v): bool => $v > 0)));
        if (empty($ids)) {
            return [];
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
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
}
