<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Enum\OperationType;
use App\Enum\OperationStatus;
use App\Enum\TransactionType;
use App\Enum\TransactionStatus;
use App\Enum\SystemRole;
use PDO;

class PaymentService
{
    private PDO $pdo;
    private OperationService $operationService;
    private TransactionService $transactionService;
    private EventService $eventService;
    private EventCategoryService $eventCategoryService;
    private SystemSettingService $systemSettingService;
    private RoleService $roleService;
    private UserService $userService;

    public function __construct(
        ?OperationService $operationService = null,
        ?TransactionService $transactionService = null,
        ?EventService $eventService = null,
        ?EventCategoryService $eventCategoryService = null,
        ?SystemSettingService $systemSettingService = null,
        ?RoleService $roleService = null,
        ?UserService $userService = null
    ) {
        $this->pdo = Database::getInstance()->getConnection();
        $this->operationService = $operationService ?? new OperationService();
        $this->transactionService = $transactionService ?? new TransactionService();
        $this->eventService = $eventService ?? new EventService();
        $this->eventCategoryService = $eventCategoryService ?? new EventCategoryService();
        $this->systemSettingService = $systemSettingService ?? new SystemSettingService();
        $this->roleService = $roleService ?? new RoleService();
        $this->userService = $userService ?? new UserService();
    }

    /**
     * Calculate event payment distribution for an EVENT operation.
     *
     * Algorithm:
     * 1. Get operation and linked events (or unassigned sell_group events)
     * 2. Determine org tax rate from highest category percentage
     * 3. Calculate operation total from COMPLETED/CONFIRMED transactions
     * 4. Get finalized participants with minutes_present
     * 5. Distribute using time-based or equal mode
     * 6. Remainder goes to the operation manager
     *
     * @param int $operationId The source EVENT operation ID
     * @return array Distribution result or error
     */
    public function calculateEventPayment(int $operationId): array
    {
        // 1. Get operation
        $operation = $this->operationService->getOperationById($operationId);
        if (!$operation) {
            return ['error' => trans('payment.errors.operation_not_found')];
        }

        // 2. Get linked events
        $events = $this->eventService->getEventsByOperationId($operationId);

        // 3. If no linked events, get unassigned sell_group events
        if (empty($events)) {
            $events = $this->eventService->getEventsBySellGroup() ?? [];
        }

        // 4. If still no events, return error
        if (empty($events)) {
            return ['error' => trans('payment.errors.no_events')];
        }

        // 5. Get category info for each event — collect percentage values
        $orgTaxRate = 0.0;
        $eventIds = [];
        $eventCategoryIds = [];

        foreach ($events as $event) {
            $eventId = (int)$event['id'];
            $eventIds[] = $eventId;

            // Get the category FK from the event row
            // getEventsByOperationId / getEventsBySellGroup don't return e.category,
            // so we query it directly
            $categoryId = $this->getEventCategoryId($eventId);
            if ($categoryId !== null) {
                $eventCategoryIds[$eventId] = $categoryId;
                $category = $this->eventCategoryService->getById($categoryId);
                if ($category && $category->percentage > $orgTaxRate) {
                    $orgTaxRate = (float)$category->percentage;
                }
            }
        }

        // 6. Get calculation mode and tax rate
        // bank_calculation_mode: true (enabled)  => equal parts among all participants
        //                        false (disabled) => proportional to presence minutes (default)
        $equalMode = $this->systemSettingService->getBankCalculationMode();
        $isTimeBased = !$equalMode;
        $calculationMode = $isTimeBased ? 'time' : 'equal';
        $transferTaxRate = $this->systemSettingService->getTaxPercentage() / 100;

        // 7. Calculate operation total: sum of COMPLETED/CONFIRMED transactions
        $operationTotal = $this->calculateOperationTotal($operationId);

        // 8. If total <= 0, return error
        if ($operationTotal <= 0) {
            return ['error' => trans('payment.errors.zero_amount')];
        }

        // 9. Get participants
        $participants = $this->eventService->getFinalizedEventParticipantsForEvents($eventIds);

        // 10. Validate: need at least 2 participants
        if (count($participants) < 2) {
            return ['error' => trans('payment.errors.insufficient_participants')];
        }

        // 11. Calculate org tax
        // Org tax is always deducted from the distributable amount — it's the org's earnings
        // that stay in the bank. When manager is BANKER, no transfer transactions are needed
        // because the money is already in the right account, but the amount is still deducted.
        $orgTax = (int)floor($operationTotal * $orgTaxRate / 100);
        $distributable = $operationTotal - $orgTax;

        // Resolve manager role (same as createEventPaymentOperation)
        $managerRole = $operation->manager_role ?? null;
        $resolvedManagerRole = $managerRole
            ? (SystemRole::tryFrom($managerRole) ?? SystemRole::BANKER)
            : SystemRole::UNIT_ROLE;

        // 12. Get manager user ID for tax exemption (self-transfers don't incur transfer tax)
        $managerUserId = $operation->manager_user_id ?? null;

        // Check if manager user has BANKER system role (even though their manager_role for
        // this operation may be a different role). If so, the org tax can be auto-completed
        // with the gross amount and no transfer fee — the manager IS a banker, so no in-game
        // transfer is needed (same user, different role context). Mirrors the
        // createUserIncome() $autoApproveBanker pattern and createEventPaymentOperation()'s
        // tier-2 logic so the preview matches the created transactions exactly.
        $managerUser = $managerUserId ? $this->userService->find((int)$managerUserId) : null;
        $isManagerBanker = $managerUser
            && $this->roleService->hasSystemRole($managerUser->getRolesArray(), SystemRole::BANKER);

        // Org tax: gross when the manager role is BANKER or the manager user is a banker
        // (no in-game transfer needed); net (with transfer fee deducted) when the manager
        // is not a banker.
        $orgTaxFee = 0;
        $netOrgTax = $orgTax;
        if ($resolvedManagerRole !== SystemRole::BANKER && !$isManagerBanker && $orgTax > 0) {
            $orgTaxFee = (int)floor($orgTax * $transferTaxRate);
            $netOrgTax = $orgTax - $orgTaxFee;
        }

        // 13. Distribute based on mode
        //     The distributable pool must cover BOTH net payouts AND transfer taxes, so that
        //     Σ(amount + tax) = distributable exactly. The `k` formula is designed so that the
        //     sum of (amount + tax) over all users equals distributable; the remainder block
        //     below reconciles the floor() rounding gap on both amount and tax.
        $distributions = [];
        $totalDistributed = 0; // Σ amount (net payouts)
        $totalTax = 0;         // Σ tax (transfer taxes)

        if ($isTimeBased) {
            // Time-based mode: distribute by minutes_present
            // When the manager is also a participant, their distribution is tax-exempt
            // because no in-game transfer is needed (money stays in the same account).
            // Formula: k = distributable / (tax_exempt_minutes + taxable_minutes * (1 + tax_rate))
            $taxExemptMinutes = 0;
            $taxableMinutes = 0;
            foreach ($participants as $p) {
                if ($managerUserId !== null && (int)$p['user_id'] === $managerUserId) {
                    $taxExemptMinutes += $p['minutes_present'];
                } else {
                    $taxableMinutes += $p['minutes_present'];
                }
            }

            $totalMinutes = $taxExemptMinutes + $taxableMinutes;
            if ($totalMinutes <= 0) {
                return ['error' => trans('payment.errors.zero_amount')];
            }

            $k = $distributable / ($taxExemptMinutes + $taxableMinutes * (1 + $transferTaxRate));

            foreach ($participants as $p) {
                $amount = (int)floor($k * $p['minutes_present']);
                $isSelf = $managerUserId !== null && (int)$p['user_id'] === $managerUserId;
                $tax = $isSelf ? 0 : (int)floor($amount * $transferTaxRate);
                $distributions[] = [
                    'user_id' => $p['user_id'],
                    'username' => $p['username'],
                    'shares' => $p['minutes_present'],
                    'amount' => $amount,
                    'tax' => $tax,
                    'is_self' => $isSelf,
                ];
                $totalDistributed += $amount;
                $totalTax += $tax;
            }
        } else {
            // Equal mode: distribute by event participation count
            // When the manager is also a participant, their distribution is tax-exempt.
            // Formula: k = distributable / (tax_exempt_shares + taxable_shares * (1 + tax_rate))
            $userEventCounts = $this->getUserEventCounts($eventIds);
            $taxExemptShares = 0;
            $taxableShares = 0;
            foreach ($participants as $p) {
                $count = $userEventCounts[$p['user_id']] ?? 1;
                if ($managerUserId !== null && (int)$p['user_id'] === $managerUserId) {
                    $taxExemptShares += $count;
                } else {
                    $taxableShares += $count;
                }
            }

            $totalShares = $taxExemptShares + $taxableShares;
            if ($totalShares <= 0) {
                return ['error' => trans('payment.errors.zero_amount')];
            }

            $k = $distributable / ($taxExemptShares + $taxableShares * (1 + $transferTaxRate));

            foreach ($participants as $p) {
                $shares = $userEventCounts[$p['user_id']] ?? 1;
                $amount = (int)floor($k * $shares);
                $isSelf = $managerUserId !== null && (int)$p['user_id'] === $managerUserId;
                $tax = $isSelf ? 0 : (int)floor($amount * $transferTaxRate);
                $distributions[] = [
                    'user_id' => $p['user_id'],
                    'username' => $p['username'],
                    'shares' => $shares,
                    'amount' => $amount,
                    'tax' => $tax,
                    'is_self' => $isSelf,
                ];
                $totalDistributed += $amount;
                $totalTax += $tax;
            }
        }

        // 14. Remainder from floor() rounding goes to the first user.
        //     This is intentional for EVENT_PAYMENT: participation is time-based and
        //     unequal shares are acceptable. The first user (typically the manager/organizer)
        //     receives the small remainder so the total is exactly consumed.
        //     Note: This differs from SALARY_PAYMENT where all users must receive exactly equal amounts.
        //
        //     The remainder accounts for BOTH amount and tax floor() rounding: it is computed
        //     as `distributable - (totalDistributed + totalTax)`, i.e. the true shortfall of the
        //     outgoing pool. The remainder is added to `distributions[0]['amount']` ONLY — the
        //     first user's tax is NOT recalculated, because the remainder is pool leftover that
        //     goes to the first user tax-free. This guarantees:
        //         Σ(amount) + Σ(tax) = (totalDistributed + remainder) + totalTax = distributable
        //     so the manager's total outgoing transactions sum exactly to `distributable`.
        $remainder = $distributable - ($totalDistributed + $totalTax);
        if ($remainder > 0 && !empty($distributions)) {
            // Add the remainder to the first user's net amount without recalculating tax.
            // The remainder is the pool's leftover from floor() on amount and tax; assigning it
            // to the first user (tax-free) keeps Σ(amount + tax) = distributable exact.
            $distributions[0]['amount'] += $remainder;
            $totalDistributed += $remainder;
        }

        return [
            'operation_total' => $operationTotal,
            'org_tax_rate' => $orgTaxRate,
            'org_tax' => $orgTax,
            'org_tax_fee' => $orgTaxFee,
            'net_org_tax' => $netOrgTax,
            'distributable' => $distributable,
            'calculation_mode' => $calculationMode,
            'tax_rate' => $transferTaxRate,
            'distributions' => $distributions,
            'total_distributed' => $totalDistributed,
            'total_tax' => $totalTax,
            'total_outgoing' => $totalDistributed + $totalTax, // Σ(amount + tax) = distributable
            'remainder' => 0, // Remainder is included in the first user's amount (acceptable for events)
            'remainder_recipient' => 'manager',
        ];
    }

    /**
     * Calculate salary payment distribution.
     *
     * Algorithm:
     * 1. Get salary-eligible roles from system settings
     * 2. Collect users with those roles
     * 3. Calculate net distributable, accounting for transfer tax exemption
     *    when the banker (creator) is also an eligible recipient
     * 4. Divide equally among eligible users
     *
     * @param float $amount Manual total amount to distribute
     * @param int|null $userId The banker creating the payment (for tax exemption check)
     * @param array $excludedUserIds User IDs to exclude from the distribution (removed by the banker during preview)
     * @return array Distribution result or error
     */
    public function calculateSalaryPayment(float $amount, ?int $userId = null, array $excludedUserIds = []): array
    {
        $totalAmount = (int)floor($amount);

        if ($totalAmount <= 0) {
            return ['error' => trans('payment.errors.zero_amount')];
        }

        // Normalize excluded user IDs to a set of integers
        $excludedSet = [];
        foreach ($excludedUserIds as $exId) {
            $excludedSet[(int)$exId] = true;
        }

        // 1. Get salary-eligible roles
        $rolesString = $this->systemSettingService->get('salary_eligible_roles', SystemRole::UNIT_ROLE->value);
        $roleValues = array_filter(array_map('trim', explode(',', $rolesString)));

        // 2. Collect users for each role, deduplicate by id
        $eligibleUsers = [];
        $seenUserIds = [];

        foreach ($roleValues as $roleValue) {
            $systemRole = SystemRole::tryFrom($roleValue);
            if ($systemRole !== null) {
                // System role — resolve via SystemRole enum
                $users = $this->roleService->getUsersByRole($systemRole);
            } else {
                // Non-system Discord role — query by discord_role_id directly
                $users = $this->roleService->getUsersByDiscordRoleId($roleValue);
            }
            foreach ($users as $user) {
                $uid = (int)$user['id'];
                if (!isset($seenUserIds[$uid])) {
                    $seenUserIds[$uid] = true;
                    $eligibleUsers[] = [
                        'user_id' => $uid,
                        'username' => $user['username'],
                    ];
                }
            }
        }

        // 3. Remove excluded users (banker removed them during preview)
        if (!empty($excludedSet)) {
            $eligibleUsers = array_values(array_filter(
                $eligibleUsers,
                fn($eu) => !isset($excludedSet[(int)$eu['user_id']])
            ));
        }

        // 4. If no eligible users, return error
        if (empty($eligibleUsers)) {
            return ['error' => trans('payment.errors.no_eligible_users')];
        }

        // 5. Calculate distribution
        // When the banker (userId) is also an eligible recipient, their share is
        // tax-exempt because no in-game transfer is needed (money stays in same account).
        $transferTaxRate = $this->systemSettingService->getTaxPercentage() / 100;
        $userCount = count($eligibleUsers);

        // Count tax-exempt and taxable users
        $taxExemptCount = 0;
        $taxableCount = 0;
        foreach ($eligibleUsers as $eu) {
            if ($userId !== null && (int)$eu['user_id'] === $userId) {
                $taxExemptCount++;
            } else {
                $taxableCount++;
            }
        }

        // k = totalAmount / (tax_exempt_count + taxable_count * (1 + tax_rate))
        // Each taxable user costs: k * (1 + tax_rate) from the total pool
        // Each tax-exempt user costs: k from the total pool
        // All users receive exactly k — the remainder stays in the bank.
        $denominator = $taxExemptCount + $taxableCount * (1 + $transferTaxRate);
        $perUser = (int)floor($totalAmount / $denominator);

        // Calculate the actual remainder: what's left after all payouts and their transfer taxes
        // This amount stays in the banker's account and is NOT distributed to any user.
        $totalPayouts = $taxExemptCount * $perUser + $taxableCount * $perUser;
        $totalTransferTaxes = $taxableCount * (int)floor($perUser * $transferTaxRate);
        $remainder = $totalAmount - ($totalPayouts + $totalTransferTaxes);

        // Every user gets exactly the same net amount (perUser), regardless of position
        foreach ($eligibleUsers as &$user) {
            $user['amount'] = $perUser;
            $isSelf = $userId !== null && (int)$user['user_id'] === $userId;
            $user['tax'] = $isSelf ? 0 : (int)floor($perUser * $transferTaxRate);
            $user['is_self'] = $isSelf;
        }
        unset($user);

        return [
            'total_amount' => $totalAmount,
            'tax_rate' => $transferTaxRate,
            'net_distributable' => $totalAmount - $remainder, // Amount actually distributed
            'eligible_users' => $eligibleUsers,
            'per_user' => $perUser,
            'remainder' => $remainder, // Leftover that stays in the bank
        ];
    }

    /**
     * Create an EVENT_PAYMENT operation with paired incoming/outgoing transactions.
     *
     * For each distribution, creates:
     * - Incoming (sign='+'): money arrives to recipient's personal account, amount=net payout
     * - Outgoing (sign='-'): money leaves manager's role account, amount=net payout + transfer tax
     *
     * For org tax, creates:
     * - Incoming (sign='+'): money arrives to BANKER role account, amount=org_tax
     * - Outgoing (sign='-'): money leaves manager's role account, amount=org_tax (only if manager is NOT BANKER)
     *
     * All transactions are created as PENDING. Confirmation simply sets them to COMPLETED.
     *
     * @param int $userId The manager creating the payment
     * @param array $calculation Result from calculateEventPayment()
     * @param int $sourceOperationId The source EVENT operation ID
     * @return int New EVENT_PAYMENT operation ID
     */
    public function createEventPaymentOperation(int $userId, array $calculation, int $sourceOperationId): int
    {
        // Check if a payment already exists for this source operation
        if ($this->getExistingPaymentOperationId($sourceOperationId) !== null) {
            throw new \RuntimeException(trans('operations.payment_already_exists'));
        }

        // Get the source operation — populateManagerForOperation() resolves the manager
        // correctly for all types including EVENT_PAYMENT/SALARY_PAYMENT with NULL manager_role.
        $sourceOperation = $this->operationService->getOperationById($sourceOperationId);

        // Resolve manager role from the source operation:
        // - BANKER (org event): manager_role='banker', manager_user_id=NULL
        // - UNIT_ROLE (Personal): manager_role=NULL, manager_user_id=creator_id
        // - Other roles: manager_role=role, manager_user_id=creator_id
        if (!empty($sourceOperation->manager_role)) {
            $resolvedRole = SystemRole::tryFrom($sourceOperation->manager_role) ?? SystemRole::BANKER;
            $managerUserId = $sourceOperation->manager_user_id;
        } else {
            // manager_role is NULL — this means UNIT_ROLE (Personal)
            $resolvedRole = SystemRole::UNIT_ROLE;
            $managerUserId = $sourceOperation->manager_user_id;
        }

        // Transaction context: the role used for fund tracking in transactions.
        // UNIT_ROLE uses personal funds (NULL context). Other roles use role-specific funds.
        $transactionRole = ($resolvedRole === SystemRole::UNIT_ROLE) ? null : $resolvedRole;

        // For UNIT_ROLE, store NULL as manager_role in DB (resolved dynamically at runtime).
        // For org roles, store the actual role value.
        $dbManagerRole = ($resolvedRole === SystemRole::UNIT_ROLE) ? null : $resolvedRole->value;
        $dbManagerUserId = $managerUserId;

        $transferTaxRate = $this->systemSettingService->getTaxPercentage() / 100;

        $this->pdo->beginTransaction();
        try {
            // 1. Create operation with source_operation_id link
            $stmt = $this->pdo->prepare("
                INSERT INTO operations (type, status, created_by, description, manager_role, manager_user_id, source_operation_id)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                RETURNING id
            ");
            $stmt->execute([
                OperationType::EVENT_PAYMENT->value,
                OperationStatus::PENDING->value,
                $userId,
                trans('operations.event_payment_description', ['id' => $sourceOperationId]),
                $dbManagerRole,
                $dbManagerUserId,
                $sourceOperationId,
            ]);
            $newOperationId = (int)$stmt->fetchColumn();

            // 2. Create paired incoming/outgoing transactions for each distribution.
            //    The transfer tax is taken from the pre-computed `tax` field of the distribution
            //    (calculated by calculateEventPayment()) rather than recalculated here. This is
            //    critical for correctness: the remainder reconciliation in calculateEventPayment()
            //    adds the pool leftover to the first user's `amount` WITHOUT recalculating their
            //    tax, so recalculating here would break the invariant Σ(amount + tax) = distributable.
            //    When the recipient is the same user as the manager (self-transfer), no transfer
            //    tax is needed because no in-game transfer actually occurs.
            foreach ($calculation['distributions'] as $distribution) {
                $payoutAmount = $distribution['amount'];
                $transferTax = (int)($distribution['tax'] ?? 0);
                $outgoingAmount = $payoutAmount + $transferTax;

                // Skip zero-amount distributions: no point creating transactions that transfer nothing.
                // The preview (calculateEventPayment) still shows these rows for transparency, but
                // the actual payment operation should only contain transactions that move money.
                // When payoutAmount is 0, transferTax is also 0 (tax = floor(amount * rate)), so
                // outgoingAmount is 0 too — the guard safely skips both sides of the pair.
                if ($payoutAmount <= 0) {
                    continue;
                }

                // Incoming: money arrives to the recipient's personal account
                $this->transactionService->createTransaction(
                    $userId,
                    TransactionType::EVENT_PAYOUT,
                    $payoutAmount,
                    '+',
                    trans('operations.event_payout_note', ['username' => $distribution['username']]),
                    TransactionStatus::PENDING,
                    $distribution['user_id'],
                    null,
                    $transactionRole,
                    $newOperationId
                );

                // Outgoing: money leaves the manager's role/personal account
                // Self-transfers: no transfer tax (money stays in same account)
                // Non-self transfers: includes transfer tax (in-game transfer cost)
                $this->transactionService->createTransaction(
                    $userId,
                    TransactionType::EVENT_PAYOUT,
                    $outgoingAmount,
                    '-',
                    trans('operations.event_payout_note', ['username' => $distribution['username']]),
                    TransactionStatus::PENDING,
                    $managerUserId,
                    $transactionRole,
                    $transactionRole,
                    $newOperationId
                );
            }

            // 3. If org_tax > 0 and manager is NOT BANKER, create org tax transactions
            //    (if manager is BANKER, org tax stays in the same account — no transfer needed)
            $orgTax = $calculation['org_tax'] ?? 0;
            if ($orgTax > 0 && $resolvedRole !== SystemRole::BANKER) {
                // Check if the manager user has the BANKER system role (even though their
                // manager_role for this operation is a different role). If so, the org tax
                // can be auto-completed with the gross amount and no transfer fee — the
                // manager IS a banker, so no in-game transfer is needed (same user, different
                // role context). Mirrors the createUserIncome() $autoApproveBanker pattern.
                $managerUser = $managerUserId ? $this->userService->find((int)$managerUserId) : null;
                $isManagerBanker = $managerUser
                    && $this->roleService->hasSystemRole($managerUser->getRolesArray(), SystemRole::BANKER);

                if ($isManagerBanker) {
                    // Tier 2: Manager user is a banker — auto-complete with gross, no fee.
                    // The incoming target is the manager (who is a banker) rather than null,
                    // because the org tax already lives in their banker account. Both sides use
                    // the gross orgTax and are marked COMPLETED (no banker confirmation needed).
                    // The operation itself stays PENDING — it has user payout transactions that
                    // still need confirmation. confirmPayout() step 7 only auto-completes the
                    // operation when ALL transactions are COMPLETED; this auto-completed org tax
                    // pair counts as done, the user payouts remain PENDING until confirmed.
                    $this->transactionService->createTransaction(
                        $userId,
                        TransactionType::EVENT_WITHHOLDING,
                        $orgTax,
                        '+',
                        trans('operations.org_tax_note'),
                        TransactionStatus::COMPLETED,
                        $managerUserId,        // target = the manager (who is a banker)
                        SystemRole::BANKER,
                        $transactionRole,
                        $newOperationId
                    );
                    $this->transactionService->createTransaction(
                        $userId,
                        TransactionType::EVENT_PAYOUT,
                        $orgTax,
                        '-',
                        trans('operations.org_tax_note'),
                        TransactionStatus::COMPLETED,
                        $managerUserId,
                        $transactionRole,
                        $transactionRole,
                        $newOperationId
                    );
                } else {
                    // Tier 3: Manager is NOT a banker — deduct transfer fee, PENDING.
                    // Both sides use the net amount so the initiator sees the exact amount to
                    // transfer in-game. The fee is the in-game UEC transfer cost, lost in transit.
                    //
                    // Accounting: calculateEventPayment() deducted the full gross orgTax from
                    // the distributable pool. Here only netOrgTax is transferred to the banker.
                    // The difference (fee) evaporates as the in-game transfer cost. The books
                    // balance: distributable + netOrgTax + fee
                    //   = (operationTotal - orgTax) + (orgTax - fee) + fee = operationTotal
                    $fee = (int)floor($orgTax * $transferTaxRate);
                    $netOrgTax = $orgTax - $fee;

                    // Incoming: money arrives to BANKER role account (withholding/tax, net of fee)
                    $this->transactionService->createTransaction(
                        $userId,
                        TransactionType::EVENT_WITHHOLDING,
                        $netOrgTax,
                        '+',
                        trans('operations.org_tax_note'),
                        TransactionStatus::PENDING,
                        null,
                        SystemRole::BANKER,
                        $transactionRole,
                        $newOperationId
                    );

                    // Outgoing: money leaves the manager's role/personal account (net to transfer)
                    $this->transactionService->createTransaction(
                        $userId,
                        TransactionType::EVENT_PAYOUT,
                        $netOrgTax,
                        '-',
                        trans('operations.org_tax_note'),
                        TransactionStatus::PENDING,
                        $managerUserId,
                        $transactionRole,
                        $transactionRole,
                        $newOperationId
                    );
                }
            }

            // 4. Mark source events as paid
            $sourceEvents = $this->eventService->getEventsByOperationId($sourceOperationId);
            if (!empty($sourceEvents)) {
                // Regular EVENT operation: events are already linked to the operation
                $sourceEventIds = array_map(fn($e) => (int)$e['id'], $sourceEvents);
                $this->markEventsAsPaid($sourceEventIds);
            } else {
                // Org EVENT operation: no linked events, use sell_group events instead.
                // Link them to the source operation and mark them as paid.
                $sellGroupEvents = $this->eventService->getEventsBySellGroup();
                if (!empty($sellGroupEvents)) {
                    $stmtLink = $this->pdo->prepare("
                        UPDATE discord_events
                        SET operation_id = :source_op_id
                        WHERE id = :event_id
                    ");
                    $sourceEventIds = [];
                    foreach ($sellGroupEvents as $event) {
                        $eventId = (int)$event['id'];
                        $stmtLink->execute([
                            ':source_op_id' => $sourceOperationId,
                            ':event_id' => $eventId,
                        ]);
                        $sourceEventIds[] = $eventId;
                    }
                    $this->markEventsAsPaid($sourceEventIds);
                }
            }

            $this->pdo->commit();
            return $newOperationId;
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Create a SALARY_PAYMENT operation with paired incoming/outgoing transactions.
     *
     * For each eligible user, creates:
     * - Incoming (sign='+'): money arrives to recipient's personal account, amount=net payout
     * - Outgoing (sign='-'): money leaves manager's role account, amount=net payout + transfer tax
     *
     * All transactions are created as PENDING. Confirmation simply sets them to COMPLETED.
     *
     * @param int $userId The banker creating the payment
     * @param float $amount Total amount to distribute
     * @param array $calculation Result from calculateSalaryPayment()
     * @return int New SALARY_PAYMENT operation ID
     */
    public function createSalaryPaymentOperation(int $userId, float $amount, array $calculation): int
    {
        $transferTaxRate = $this->systemSettingService->getTaxPercentage() / 100;

        $this->pdo->beginTransaction();
        try {
            // 1. Create operation
            $stmt = $this->pdo->prepare("
                INSERT INTO operations (type, status, created_by, description, manager_role, manager_user_id)
                VALUES (?, ?, ?, ?, ?, ?)
                RETURNING id
            ");
            $stmt->execute([
                OperationType::SALARY_PAYMENT->value,
                OperationStatus::PENDING->value,
                $userId,
                'Salary payment: ' . number_format($amount, 0, ',', '.') . ' aUEC',
                SystemRole::BANKER->value,
                $userId,
            ]);
            $newOperationId = (int)$stmt->fetchColumn();

            // 2. Create paired incoming/outgoing transactions for each eligible user
            //    All users receive exactly the same net amount (perUser from calculation).
            //    When the recipient is the same user as the banker (self-transfer),
            //    no transfer tax is needed because no in-game transfer actually occurs.
            foreach ($calculation['eligible_users'] as $eligibleUser) {
                $payoutAmount = $eligibleUser['amount'];
                $isSelf = (int)$eligibleUser['user_id'] === $userId;
                $transferTax = $isSelf ? 0 : (int)floor($payoutAmount * $transferTaxRate);
                $outgoingAmount = $payoutAmount + $transferTax;

                // Skip zero-amount distributions: no point creating transactions that transfer nothing.
                // The preview (calculateSalaryPayment) still shows these rows for transparency, but
                // the actual payment operation should only contain transactions that move money.
                if ($payoutAmount <= 0) {
                    continue;
                }

                // Incoming: money arrives to the recipient's personal account
                $this->transactionService->createTransaction(
                    $userId,
                    TransactionType::SALARY_PAYOUT,
                    $payoutAmount,
                    '+',
                    'Salary payout to ' . $eligibleUser['username'],
                    TransactionStatus::PENDING,
                    $eligibleUser['user_id'],
                    null,
                    SystemRole::BANKER,
                    $newOperationId
                );

                // Outgoing: money leaves the banker's role account
                // Self-transfers: no transfer tax (money stays in same account)
                // Non-self transfers: includes transfer tax (in-game transfer cost)
                $this->transactionService->createTransaction(
                    $userId,
                    TransactionType::SALARY_PAYOUT,
                    $outgoingAmount,
                    '-',
                    'Salary payout to ' . $eligibleUser['username'],
                    TransactionStatus::PENDING,
                    $userId,
                    SystemRole::BANKER,
                    SystemRole::BANKER,
                    $newOperationId
                );
            }

            $this->pdo->commit();
            return $newOperationId;
        } catch (\Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Confirm a PENDING EVENT_PAYOUT or SALARY_PAYOUT transaction and its paired counterpart.
     *
     * Since both incoming and outgoing transactions are created at operation creation time,
     * confirming one should confirm its pair. Pairs are matched by: same operation_id,
     * same transaction_type, same notes, opposite sign.
     *
     * Note: When manager is BANKER, org tax transactions are not created at all
     * (see createEventPaymentOperation), so no special handling is needed here.
     *
     * If all transactions in the operation are COMPLETED, auto-close to COMPLETED.
     *
     * @param int $transactionId The PENDING payout transaction to confirm
     * @param int $confirmedBy The user ID confirming the transaction
     */
    public function confirmPayout(int $transactionId, int $confirmedBy): void
    {
        // 1. Get the PENDING transaction
        $transaction = $this->transactionService->getTransactionById($transactionId);
        if (!$transaction) {
            throw new \RuntimeException(trans('payment.errors.transaction_not_found'));
        }

        // 2. Validate it's an EVENT_PAYOUT, EVENT_WITHHOLDING, or SALARY_PAYOUT with status PENDING
        $validTypes = [TransactionType::EVENT_PAYOUT->value, TransactionType::EVENT_WITHHOLDING->value, TransactionType::SALARY_PAYOUT->value];
        if (!in_array($transaction->transaction_type, $validTypes, true)) {
            throw new \RuntimeException(trans('payment.errors.not_payout_type'));
        }
        if ($transaction->status !== TransactionStatus::PENDING->value) {
            throw new \RuntimeException(trans('payment.errors.not_pending_status'));
        }

        // 3. Get the operation to find manager info
        $operationId = $transaction->operation_id;
        if ($operationId === null) {
            throw new \RuntimeException(trans('payment.errors.no_associated_operation'));
        }

        $operation = $this->operationService->getOperationById($operationId);
        if (!$operation) {
            throw new \RuntimeException(trans('payment.errors.operation_not_found'));
        }

        // 4. Find the paired transaction (same operation, opposite sign)
        // For EVENT_WITHHOLDING (org tax incoming), the paired outgoing is EVENT_PAYOUT
        // with the same notes. For other types, the pair shares the same transaction_type.
        $oppositeSign = $transaction->sign === '+' ? '-' : '+';
        $isWithholding = $transaction->transaction_type === TransactionType::EVENT_WITHHOLDING->value;
        if ($isWithholding) {
            // Pair: same operation, same notes, opposite sign, EVENT_PAYOUT type
            $stmtPair = $this->pdo->prepare("
                SELECT id FROM bank_transactions
                WHERE operation_id = :op_id
                  AND transaction_type = :tx_type
                  AND sign = :opposite_sign
                  AND notes = :notes
                  AND status = :pending_status
                LIMIT 1
            ");
            $stmtPair->execute([
                ':op_id' => $operationId,
                ':tx_type' => TransactionType::EVENT_PAYOUT->value,
                ':opposite_sign' => $oppositeSign,
                ':notes' => $transaction->notes,
                ':pending_status' => TransactionStatus::PENDING->value,
            ]);
        } else {
            $stmtPair = $this->pdo->prepare("
                SELECT id FROM bank_transactions
                WHERE operation_id = :op_id
                  AND transaction_type = :tx_type
                  AND sign = :opposite_sign
                  AND notes = :notes
                  AND status = :pending_status
                LIMIT 1
            ");
            $stmtPair->execute([
                ':op_id' => $operationId,
                ':tx_type' => $transaction->transaction_type,
                ':opposite_sign' => $oppositeSign,
                ':notes' => $transaction->notes,
                ':pending_status' => TransactionStatus::PENDING->value,
            ]);
        }
        $pairedId = $stmtPair->fetchColumn();

        $this->pdo->beginTransaction();
        try {
            // 5. Confirm the primary transaction
            // If this is an org tax incoming transaction (sign='+', target_role_context=BANKER,
            // target_user_id=null), set target_user_id to the confirming banker's user ID
            $primaryTargetUserId = null;
            $primaryTargetRole = null;
            if ($transaction->sign === '+'
                && (string)($transaction->target_role_context ?? '') === SystemRole::BANKER->value
                && ($transaction->target_user_id === null || $transaction->target_user_id === 0)
            ) {
                $primaryTargetUserId = $confirmedBy;
                $primaryTargetRole = SystemRole::BANKER;
            }
            $this->transactionService->updateTransactionStatus(
                $transactionId,
                TransactionStatus::COMPLETED,
                $primaryTargetUserId,
                $primaryTargetRole
            );

            // 6. Confirm the paired transaction
            if ($pairedId) {
                // Check if the paired transaction is also a banker-targeted org tax outgoing
                // that should have its target_user_id set (this would be the case when
                // the paired outgoing is also targeted at BANKER role with no user assigned)
                $pairedTargetUserId = null;
                $pairedTargetRole = null;
                // For paired transactions, we don't typically need to set target_user_id
                // because the outgoing side already has a target_user_id (the manager who pays)
                $this->transactionService->updateTransactionStatus(
                    (int)$pairedId,
                    TransactionStatus::COMPLETED,
                    $pairedTargetUserId,
                    $pairedTargetRole
                );
            }

            // 7. Check if ALL remaining transactions in the operation are COMPLETED
            $stmtCheck = $this->pdo->prepare("
                SELECT COUNT(*) as total,
                       COUNT(*) FILTER (WHERE status = :completed_status) as done_count
                FROM bank_transactions
                WHERE operation_id = :op_id
            ");
            $stmtCheck->execute([
                ':completed_status' => TransactionStatus::COMPLETED->value,
                ':op_id' => $operationId,
            ]);
            $result = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if ($result && (int)$result['total'] > 0 && (int)$result['total'] === (int)$result['done_count']) {
                // Complete the payment operation itself
                $stmtOp = $this->pdo->prepare("
                    UPDATE operations
                    SET status = :status, updated_at = CURRENT_TIMESTAMP
                    WHERE id = :id
                ");
                $stmtOp->execute([
                    ':status' => OperationStatus::COMPLETED->value,
                    ':id' => $operationId,
                ]);

                // If this is an EVENT_PAYMENT, also complete the source EVENT operation
                if ($operation->type === OperationType::EVENT_PAYMENT->value) {
                    $sourceOperationId = $this->getSourceOperationId($operationId);
                    if ($sourceOperationId !== null) {
                        $stmtSourceOp = $this->pdo->prepare("
                            UPDATE operations
                            SET status = :status, updated_at = CURRENT_TIMESTAMP
                            WHERE id = :id AND status = :pending_status
                        ");
                        $stmtSourceOp->execute([
                            ':status' => OperationStatus::COMPLETED->value,
                            ':id' => $sourceOperationId,
                            ':pending_status' => OperationStatus::PENDING->value,
                        ]);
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
     * Check if an operation has any PENDING transactions.
     * Payment creation should be blocked until all transactions are COMPLETED/CONFIRMED.
     */
    public function hasPendingTransactions(int $operationId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM bank_transactions
            WHERE operation_id = :op_id AND status = :pending
        ");
        $stmt->execute([
            ':op_id' => $operationId,
            ':pending' => TransactionStatus::PENDING->value,
        ]);
        return (int)$stmt->fetchColumn() > 0;
    }

    /**
     * Check if an operation has any PENDING asset logs (e.g., EVENT_USE requests
     * awaiting manager confirmation). Payment creation should be blocked until
     * all asset logs are resolved.
     */
    public function hasPendingAssetLogs(int $operationId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM asset_logs
            WHERE operation_id = :op_id AND status = :pending
        ");
        $stmt->execute([
            ':op_id' => $operationId,
            ':pending' => \App\Enum\AssetStatus::PENDING->value,
        ]);
        return (int)$stmt->fetchColumn() > 0;
    }

    /**
     * Calculate the net total of an operation from COMPLETED/CONFIRMED transactions.
     * Positive sign adds, negative sign subtracts.
     */
    private function calculateOperationTotal(int $operationId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COALESCE(SUM(
                CASE
                    WHEN sign = '+' THEN amount
                    WHEN sign = '-' THEN -amount
                    ELSE 0
                END
            ), 0) as total
            FROM bank_transactions
            WHERE operation_id = :op_id
              AND status IN (:completed, :confirmed)
        ");
        $stmt->execute([
            ':op_id' => $operationId,
            ':completed' => TransactionStatus::COMPLETED->value,
            ':confirmed' => TransactionStatus::CONFIRMED->value,
        ]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Get the category FK ID for a given event.
     */
    private function getEventCategoryId(int $eventId): ?int
    {
        $stmt = $this->pdo->prepare("SELECT category FROM discord_events WHERE id = :id");
        $stmt->execute([':id' => $eventId]);
        $result = $stmt->fetchColumn();
        return $result !== false ? (int)$result : null;
    }

    /**
     * Count how many of the given events each user participated in.
     * Returns [user_id => event_count].
     */
    private function getUserEventCounts(array $eventIds): array
    {
        if (empty($eventIds)) {
            return [];
        }

        $placeholders = implode(',', array_map(fn(int $i): string => ":eid{$i}", range(0, count($eventIds) - 1)));
        $params = [];
        foreach ($eventIds as $i => $eid) {
            $params["eid{$i}"] = (int)$eid;
        }
        $params['status'] = \App\Enum\EventSubscriptionStatus::ACCEPTED->value;

        $stmt = $this->pdo->prepare("
            SELECT user_id, COUNT(DISTINCT event_id) as event_count
            FROM discord_event_signups
            WHERE event_id IN ({$placeholders}) AND status = :status
            GROUP BY user_id
        ");
        $stmt->execute($params);

        $counts = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $counts[(int)$row['user_id']] = (int)$row['event_count'];
        }
        return $counts;
    }

    /**
     * Mark events as paid (is_paid = 1).
     */
    private function markEventsAsPaid(array $eventIds): void
    {
        if (empty($eventIds)) {
            return;
        }

        $placeholders = implode(',', array_map(fn(int $i): string => ":eid{$i}", range(0, count($eventIds) - 1)));
        $params = [];
        foreach ($eventIds as $i => $eid) {
            $params["eid{$i}"] = (int)$eid;
        }

        $stmt = $this->pdo->prepare("
            UPDATE discord_events SET is_paid = 1 WHERE id IN ({$placeholders})
        ");
        $stmt->execute($params);
    }

    /**
     * Get the salary-eligible roles as a human-readable string.
     * Returns comma-separated role labels for display in the salary form.
     */
    public function getSalaryEligibleRolesString(): string
    {
        $rolesString = $this->systemSettingService->get('salary_eligible_roles', SystemRole::UNIT_ROLE->value);
        $roleValues = array_filter(array_map('trim', explode(',', $rolesString)));

        $labels = [];
        foreach ($roleValues as $roleValue) {
            $systemRole = SystemRole::tryFrom($roleValue);
            if ($systemRole !== null) {
                $labels[] = $systemRole->label();
            } else {
                // Non-system Discord role — look up the name from role_configurations
                $roleName = $this->roleService->getDiscordRoleName($roleValue);
                $labels[] = $roleName ?? $roleValue;
            }
        }

        return implode(', ', $labels);
    }

    /**
     * Check if a payment operation already exists for a given source EVENT operation.
     * Returns the EVENT_PAYMENT operation ID if found, or null if none exists.
     *
     * @param int $sourceOperationId The source EVENT operation ID
     * @return int|null The EVENT_PAYMENT operation ID, or null if none exists
     */
    public function getExistingPaymentOperationId(int $sourceOperationId): ?int
    {
        $stmt = $this->pdo->prepare("
            SELECT id FROM operations
            WHERE source_operation_id = ? AND type IN (?, ?)
            LIMIT 1
        ");
        $stmt->execute([
            $sourceOperationId,
            OperationType::EVENT_PAYMENT->value,
            OperationType::SALARY_PAYMENT->value,
        ]);
        $result = $stmt->fetchColumn();
        return $result !== false ? (int)$result : null;
    }

    /**
     * Get the source EVENT operation ID for a given EVENT_PAYMENT/SALARY_PAYMENT operation.
     * Returns the source operation ID if found, or null if this operation has no source link.
     *
     * @param int $paymentOperationId The EVENT_PAYMENT/SALARY_PAYMENT operation ID
     * @return int|null The source EVENT operation ID, or null
     */
    public function getSourceOperationId(int $paymentOperationId): ?int
    {
        $stmt = $this->pdo->prepare("
            SELECT source_operation_id FROM operations WHERE id = ?
        ");
        $stmt->execute([$paymentOperationId]);
        $result = $stmt->fetchColumn();
        return $result !== false && $result !== null ? (int)$result : null;
    }
}