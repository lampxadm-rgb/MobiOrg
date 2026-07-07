<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Enum\CreditSourceType;
use App\Enum\CreditStatus;
use App\Model\UserCredit;
use PDO;

class CreditService
{
    private PDO $pdo;
    private SystemSettingService $settingService;

    public function __construct(?SystemSettingService $settingService = null)
    {
        $this->pdo = Database::getInstance()->getConnection();
        $this->settingService = $settingService ?? new SystemSettingService();
    }

    /**
     * Hybrid balance calculation.
     *
     * Event credits are computed dynamically from discord_event_signups.
     * Donation credits, manual adjustments and asset purchases are all read
     * from the user_credits ledger (CONFIRMED rows).  Donation credit rows are
     * created by OperationService hooks at the time a donation is confirmed,
     * so the ledger is the authoritative source.
     *
     *   balance = calculateTotalEventCredits(userId)   // dynamic
     *           + SUM(user_credits DONATION_CREDIT    CONFIRMED)
     *           + SUM(user_credits MANUAL_ADJUSTMENT  CONFIRMED)
     *           + SUM(user_credits ASSET_PURCHASE     CONFIRMED)   // negative
     */
    public function getUserBalance(int $userId): float
    {
        $eventCredits = $this->calculateTotalEventCredits($userId);

        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(amount), 0)
            FROM user_credits
            WHERE user_id = :uid
              AND status = :status
              AND source_type IN (:manual, :purchase, :donation, :eventUse)
        ");
        $stmt->execute([
            ':uid' => $userId,
            ':status' => CreditStatus::CONFIRMED->value,
            ':manual' => CreditSourceType::MANUAL_ADJUSTMENT->value,
            ':purchase' => CreditSourceType::ASSET_PURCHASE->value,
            ':donation' => CreditSourceType::DONATION_CREDIT->value,
            ':eventUse' => CreditSourceType::EVENT_USE_CREDIT->value,
        ]);
        $ledgerAmount = (float)$stmt->fetchColumn();

        return round($eventCredits + $ledgerAmount, 2);
    }

    /**
     * Pending balance: sum of all PENDING credit rows (asset purchases + donation credits).
     *
     * ASSET_PURCHASE rows are negative (credits being spent, awaiting confirmation).
     * DONATION_CREDIT rows are positive (credits earned from donations, awaiting banker approval).
     *
     * Legacy EVENT_CREDIT PENDING rows are ignored — events are now computed
     * dynamically and never produce pending ledger rows.
     */
    public function getPendingBalance(int $userId): float
    {
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(amount), 0)
            FROM user_credits
            WHERE user_id = :uid
              AND status = :status
              AND source_type IN (:purchase, :donation, :eventUse)
        ");
        $stmt->execute([
            ':uid' => $userId,
            ':status' => CreditStatus::PENDING->value,
            ':purchase' => CreditSourceType::ASSET_PURCHASE->value,
            ':donation' => CreditSourceType::DONATION_CREDIT->value,
            ':eventUse' => CreditSourceType::EVENT_USE_CREDIT->value,
        ]);
        return (float)$stmt->fetchColumn();
    }

    /**
     * Delete a user_credits ledger row by ID.
     *
     * CreditService owns user_credits — only it should DELETE from that table.
     * Operation lifecycle (deleting the parent operation when empty) is
     * delegated to OperationService::purgeOperationIfEmpty().
     */
    public function deleteCredit(int $creditId): void
    {
        $this->pdo->prepare("DELETE FROM user_credits WHERE id = :id")
            ->execute([':id' => $creditId]);
    }

    /**
     * Dynamically calculate the total event credits earned by a user across
     * all finalized events (attendance_checked = 1).
     *
     * Based on legacy get_user_credits logic (points_lib.php):
     *   earned = category.credits × (minutes_present / event_duration)
     * capped to the [0, 1] percentage range.
     *
     * Categories whose roles contain "unit_role" are skipped, as are
     * categories with non-positive base credits.
     */
    public function calculateTotalEventCredits(int $userId): float
    {
        $stmt = $this->pdo->prepare("
            SELECT e.id, e.start_time, e.end_time, s.minutes_present, c.credits, c.roles
            FROM discord_event_signups s
            JOIN discord_events e ON s.event_id = e.id
            LEFT JOIN discord_events_category c ON e.category = c.id
            WHERE s.user_id = :uid
              AND s.status = 'accepted'
              AND e.attendance_checked = 1
        ");
        $stmt->execute([':uid' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $total = 0.0;
        foreach ($rows as $row) {
            // Skip categories whose roles contain "unit_role"
            $roles = $row['roles'] ?? '';
            if ($roles !== null && stripos($roles, 'unit_role') !== false) {
                continue;
            }

            $baseCredits = (float)($row['credits'] ?? 0);
            if ($baseCredits <= 0) {
                continue;
            }

            $start = strtotime($row['start_time']);
            $end = strtotime($row['end_time']);
            if ($start === false || $end === false) {
                continue;
            }
            $durationMinutes = ($end - $start) / 60;
            if ($durationMinutes <= 0) {
                continue;
            }

            $minutesPresent = (float)($row['minutes_present'] ?? 0);
            $percentage = $minutesPresent / $durationMinutes;
            if ($percentage > 1) {
                $percentage = 1.0;
            }
            if ($percentage < 0) {
                $percentage = 0.0;
            }

            $total += round($baseCredits * $percentage, 2);
        }

        return round($total, 2);
    }

    /**
     * Total donation credits earned by a user, read from the user_credits ledger.
     *
     * Donation credit rows (DONATION_CREDIT) are created by OperationService
     * hooks when a donation transaction is confirmed/completed.  The amount is
     * computed at creation time as total_auec / bank_credit_value and stored
     * directly in the ledger row, so here we simply sum the CONFIRMED rows.
     *
     * PENDING rows (donations awaiting banker approval) are excluded — they are
     * accounted for in getPendingBalance().
     */
    public function calculateTotalDonationCredits(int $userId): float
    {
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(amount), 0)
            FROM user_credits
            WHERE user_id = :uid
              AND source_type = :type
              AND status = :status
        ");
        $stmt->execute([
            ':uid' => $userId,
            ':type' => CreditSourceType::DONATION_CREDIT->value,
            ':status' => CreditStatus::CONFIRMED->value,
        ]);
        return (float)$stmt->fetchColumn();
    }

    /**
     * Total credits earned from the user_credits ledger (non-event sources).
     *
     * Sums all CONFIRMED rows for DONATION_CREDIT, MANUAL_ADJUSTMENT, and
     * EVENT_USE_CREDIT source types.  Event credits are excluded (they are
     * computed dynamically — see calculateTotalEventCredits()).  Asset purchases
     * are excluded (they are shown separately as "Total Spent").
     *
     * Balance formula:
     *   balance = Total Event Credits + Total Ledger Earned − Total Spent
     */
    public function getTotalLedgerEarnedCredits(int $userId): float
    {
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(amount), 0)
            FROM user_credits
            WHERE user_id = :uid
              AND status = :status
              AND source_type IN (:donation, :manual, :eventUse)
        ");
        $stmt->execute([
            ':uid' => $userId,
            ':status' => CreditStatus::CONFIRMED->value,
            ':donation' => CreditSourceType::DONATION_CREDIT->value,
            ':manual' => CreditSourceType::MANUAL_ADJUSTMENT->value,
            ':eventUse' => CreditSourceType::EVENT_USE_CREDIT->value,
        ]);
        return (float)$stmt->fetchColumn();
    }

    /**
     * Detailed breakdown of event credits earned by a user.
     *
     * Returns one row per finalized event (attendance_checked = 1,
     * signup status = 'accepted') with the category name, event name,
     * formatted date and the credits earned.
     *
     * Categories whose roles contain "unit_role" are skipped, as are
     * categories with non-positive base credits — consistent with
     * calculateTotalEventCredits().
     *
     * @return array<int, array{category: string, event_name: string, event_date: string, credits: float}>
     */
    public function getEventCreditBreakdown(int $userId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT e.id, e.name, e.start_time, e.end_time,
                   s.minutes_present, c.credits, c.roles, c.category AS category_name
            FROM discord_event_signups s
            JOIN discord_events e ON s.event_id = e.id
            LEFT JOIN discord_events_category c ON e.category = c.id
            WHERE s.user_id = :uid
              AND s.status = 'accepted'
              AND e.attendance_checked = 1
            ORDER BY e.start_time DESC
        ");
        $stmt->execute([':uid' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $breakdown = [];
        foreach ($rows as $row) {
            // Skip categories whose roles contain "unit_role"
            $roles = $row['roles'] ?? '';
            if ($roles !== null && stripos($roles, 'unit_role') !== false) {
                continue;
            }

            $baseCredits = (float)($row['credits'] ?? 0);
            if ($baseCredits <= 0) {
                continue;
            }

            $start = strtotime($row['start_time']);
            $end = strtotime($row['end_time']);
            if ($start === false || $end === false) {
                continue;
            }
            $durationMinutes = ($end - $start) / 60;
            if ($durationMinutes <= 0) {
                continue;
            }

            $minutesPresent = (float)($row['minutes_present'] ?? 0);
            $percentage = $minutesPresent / $durationMinutes;
            if ($percentage > 1) {
                $percentage = 1.0;
            }
            if ($percentage < 0) {
                $percentage = 0.0;
            }

            $credits = round($baseCredits * $percentage, 2);

            $breakdown[] = [
                'category'   => ucfirst((string)($row['category_name'] ?? '')),
                'event_name' => (string)($row['name'] ?? ''),
                'event_date' => date('d/m/Y', $start),
                'credits'    => $credits,
            ];
        }

        return $breakdown;
    }

    /**
     * Total credits spent by a user on confirmed asset purchases.
     *
     * Returns the absolute value of the sum of ASSET_PURCHASE rows in
     * CONFIRMED status (amounts are stored as negative in the ledger).
     */
    public function getTotalSpentCredits(int $userId): float
    {
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(amount), 0)
            FROM user_credits
            WHERE user_id = :uid
              AND status = :status
              AND source_type = :purchase
        ");
        $stmt->execute([
            ':uid' => $userId,
            ':status' => CreditStatus::CONFIRMED->value,
            ':purchase' => CreditSourceType::ASSET_PURCHASE->value,
        ]);
        return abs((float)$stmt->fetchColumn());
    }

    /**
     * Get all credit rows associated with an operation, newest first.
     * Joins users table to get the username.
     *
     * @return UserCredit[]
     */
    public function getCreditsByOperationId(int $operationId): array
    {
        $sql = "
            SELECT uc.*, u.username
            FROM user_credits uc
            LEFT JOIN users u ON uc.user_id = u.id
            WHERE uc.operation_id = :opId
            ORDER BY uc.created_at DESC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':opId' => $operationId]);
        return $stmt->fetchAll(PDO::FETCH_CLASS | PDO::FETCH_PROPS_LATE, UserCredit::class, [[]]);
    }

    /**
     * Check whether a user has any user_credits rows linked to the given
     * operation. Used by OperationService to grant view access on credit-only
     * operations (e.g. wipe/annual-close MANUAL_ADJUSTMENT rows) to the user
     * who owns those credit rows.
     */
    public function userHasCreditsInOperation(int $operationId, int $userId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM user_credits WHERE operation_id = :opId AND user_id = :uid LIMIT 1"
        );
        $stmt->execute([':opId' => $operationId, ':uid' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Credit history for a user, newest first.
     *
     * @return UserCredit[]
     */
    public function getUserCreditHistory(int $userId, ?int $limit = null): array
    {
        $sql = "
            SELECT uc.*, u.username
            FROM user_credits uc
            LEFT JOIN users u ON uc.user_id = u.id
            WHERE uc.user_id = :uid
            ORDER BY uc.created_at DESC
        ";
        if ($limit !== null && $limit > 0) {
            $sql .= ' LIMIT ' . (int)$limit;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_CLASS | PDO::FETCH_PROPS_LATE, UserCredit::class, [[]]);
    }

    /**
     * Create a DONATION_CREDIT row in PENDING status. Returns the new row ID.
     */
    public function addDonationCredit(int $userId, int $transactionId, float $amount, ?string $note = null, ?int $operationId = null): int
    {
        return $this->insertCredit(
            $userId,
            $amount,
            CreditSourceType::DONATION_CREDIT,
            $transactionId,
            CreditStatus::PENDING,
            $note,
            $operationId
        );
    }

    /**
     * Create a DONATION_CREDIT row directly in CONFIRMED status.
     *
     * Used when the underlying bank transaction is already confirmed (e.g.
     * banker auto-approve or manual approval) so the credits are immediately
     * available to the user.  Returns the new row ID, or 0 when a credit row
     * for the same transaction already exists (duplicate prevention).
     */
    public function addConfirmedDonationCredit(int $userId, int $transactionId, float $amount, ?string $note = null, ?int $operationId = null): int
    {
        if ($this->hasDonationCreditForTransaction($transactionId)) {
            return 0;
        }

        return $this->insertCredit(
            $userId,
            $amount,
            CreditSourceType::DONATION_CREDIT,
            $transactionId,
            CreditStatus::CONFIRMED,
            $note,
            $operationId
        );
    }

    /**
     * Check whether a DONATION_CREDIT row already exists for the given bank
     * transaction id (any status).  Prevents duplicate credit rows when the
     * same donation is confirmed more than once.
     */
    public function hasDonationCreditForTransaction(int $transactionId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT 1
            FROM user_credits
            WHERE source_type = :type AND source_id = :tid
            LIMIT 1
        ");
        $stmt->execute([
            ':type' => CreditSourceType::DONATION_CREDIT->value,
            ':tid'  => $transactionId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Get the configured credit value awarded per unit when an asset is used
     * in an event. Returns 0.0 when not configured (no credits awarded).
     */
    public function getEventAssetCreditValue(): float
    {
        return $this->settingService->getEventAssetCreditValue();
    }

    /**
     * Create an EVENT_USE_CREDIT row in PENDING status. Returns the new row ID.
     *
     * Awarded when a user uses an asset in an event. The credit is confirmed
     * when the operation manager confirms the asset use, and deleted if the
     * request is denied or cancelled.
     */
    public function addEventUseCredit(int $userId, int $assetLogId, float $amount, ?string $note = null, ?int $operationId = null): int
    {
        return $this->insertCredit(
            $userId,
            $amount,
            CreditSourceType::EVENT_USE_CREDIT,
            $assetLogId,
            CreditStatus::PENDING,
            $note,
            $operationId
        );
    }

    /**
     * Check whether an EVENT_USE_CREDIT row already exists for the given
     * asset_log id (any status). Prevents duplicate credit rows.
     */
    public function hasEventUseCreditForLog(int $assetLogId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT 1
            FROM user_credits
            WHERE source_type = :type AND source_id = :logId
            LIMIT 1
        ");
        $stmt->execute([
            ':type' => CreditSourceType::EVENT_USE_CREDIT->value,
            ':logId'  => $assetLogId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Create a spend row (negative amount) in PENDING status. Returns the new row ID.
     */
    public function spendCredits(int $userId, float $amount, string $sourceType, int $sourceId, ?string $note = null, ?int $operationId = null): int
    {
        $type = CreditSourceType::tryFrom($sourceType) ?? CreditSourceType::OTHER;
        return $this->insertCredit(
            $userId,
            -abs($amount),
            $type,
            $sourceId,
            CreditStatus::PENDING,
            $note,
            $operationId
        );
    }

    /**
     * Move a credit row from PENDING to CONFIRMED.
     */
    public function confirmCredit(int $creditId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE user_credits
            SET status = :status, updated_at = CURRENT_TIMESTAMP
            WHERE id = :id AND status = :pending
        ");
        $stmt->execute([
            ':status' => CreditStatus::CONFIRMED->value,
            ':id' => $creditId,
            ':pending' => CreditStatus::PENDING->value,
        ]);
    }

    /**
     * Reject a pending credit by deleting it.
     */
    public function rejectCredit(int $creditId): void
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM user_credits
            WHERE id = :id AND status = :pending
        ");
        $stmt->execute([
            ':id' => $creditId,
            ':pending' => CreditStatus::PENDING->value,
        ]);
    }

    /**
     * Check whether the user's confirmed balance covers the given amount.
     *
     * Uses the hybrid getUserBalance() which computes event and donation
     * credits dynamically and reads only manual adjustments and asset
     * purchases from the ledger.
     */
    public function hasSufficientCredits(int $userId, float $amount): bool
    {
        return $this->getUserBalance($userId) >= $amount;
    }

    /**
     * Calculate credits earned by a user for a specific event.
     *
     * Based on legacy get_user_credits logic:
     *   base_credits (from discord_events_category.credits)
     *   × percentage (minutes_present / event duration, capped 0..1)
     *
     * Categories whose roles contain "unit_role" are skipped.
     */
    public function calculateEventCredits(int $userId, int $eventId): float
    {
        $stmt = $this->pdo->prepare("
            SELECT e.id, e.start_time, e.end_time, e.category,
                   s.minutes_present, c.credits, c.roles
            FROM discord_event_signups s
            JOIN discord_events e ON s.event_id = e.id
            LEFT JOIN discord_events_category c ON e.category = c.id
            WHERE s.user_id = :uid
              AND s.event_id = :eid
              AND s.status = 'accepted'
              AND e.attendance_checked = 1
            LIMIT 1
        ");
        $stmt->execute([
            ':uid' => $userId,
            ':eid' => $eventId,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return 0.0;
        }

        // Skip categories whose roles contain "unit_role"
        $roles = $row['roles'] ?? '';
        if ($roles !== null && stripos($roles, 'unit_role') !== false) {
            return 0.0;
        }

        $baseCredits = (float)($row['credits'] ?? 0);
        if ($baseCredits <= 0) {
            return 0.0;
        }

        $start = strtotime($row['start_time']);
        $end = strtotime($row['end_time']);
        if ($start === false || $end === false) {
            return 0.0;
        }
        $durationMinutes = ($end - $start) / 60;
        if ($durationMinutes <= 0) {
            return 0.0;
        }

        $minutesPresent = (float)($row['minutes_present'] ?? 0);
        $percentage = $minutesPresent / $durationMinutes;
        if ($percentage > 1) {
            $percentage = 1.0;
        }
        if ($percentage < 0) {
            $percentage = 0.0;
        }

        return round($baseCredits * $percentage, 2);
    }

    /**
     * Calculate credits from donations: totalAuec / bank_credit_value.
     *
     * The bank_credit_value is read from SystemSettingService. If the value
     * is 0 (or missing) no credits are generated.
     */
    public function calculateDonationCredits(int $userId, float $totalAuec): float
    {
        $creditValue = $this->settingService->getBankCreditValue();
        if ($creditValue <= 0 || $totalAuec <= 0) {
            return 0.0;
        }
        return round($totalAuec / $creditValue, 2);
    }

    /**
     * Manual admin adjustment — created directly in CONFIRMED status.
     * Amount may be positive (credit) or negative (debit).
     */
    public function adjustCredits(int $userId, float $amount, string $note): int
    {
        return $this->insertCredit(
            $userId,
            $amount,
            CreditSourceType::MANUAL_ADJUSTMENT,
            null,
            CreditStatus::CONFIRMED,
            $note
        );
    }

    /**
     * Find a single credit row by ID.
     */
    public function findById(int $id): ?UserCredit
    {
        $stmt = $this->pdo->prepare("
            SELECT uc.*, u.username
            FROM user_credits uc
            LEFT JOIN users u ON uc.user_id = u.id
            WHERE uc.id = :id
        ");
        $stmt->execute([':id' => $id]);
        $stmt->setFetchMode(PDO::FETCH_CLASS | PDO::FETCH_PROPS_LATE, UserCredit::class, [[]]);
        $result = $stmt->fetch();
        return $result instanceof UserCredit ? $result : null;
    }

    /**
     * All credit rows for a user (any status), newest first.
     *
     * @return UserCredit[]
     */
    public function findByUser(int $userId): array
    {
        return $this->getUserCreditHistory($userId);
    }

    /**
     * Internal helper to insert a credit row.
     */
    private function insertCredit(
        int $userId,
        float $amount,
        CreditSourceType $sourceType,
        ?int $sourceId,
        CreditStatus $status,
        ?string $note,
        ?int $operationId = null
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO user_credits
                (user_id, amount, source_type, source_id, status, note, operation_id)
            VALUES
                (:user_id, :amount, :source_type, :source_id, :status, :note, :operation_id)
        ");
        $stmt->execute([
            ':user_id' => $userId,
            ':amount' => $amount,
            ':source_type' => $sourceType->value,
            ':source_id' => $sourceId,
            ':status' => $status->value,
            ':note' => $note,
            ':operation_id' => $operationId,
        ]);
        return (int)$this->pdo->lastInsertId();
    }
}