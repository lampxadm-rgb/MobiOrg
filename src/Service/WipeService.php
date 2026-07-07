<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\AbstractRepository;
use App\Enum\AssetAction;
use App\Enum\AssetStatus;
use App\Enum\AssetType;
use App\Enum\BackupStatus;
use App\Enum\CreditSourceType;
use App\Enum\CreditStatus;
use App\Enum\OperationStatus;
use App\Enum\OperationType;
use App\Enum\SystemRole;
use App\Enum\TransactionStatus;
use App\Enum\TransactionType;
use App\Enum\WipeOperation;
use PDO;

/**
 * WipeService
 *
 * Orchestrates the database wipe / periodic-close operations.
 *
 * Two entry points:
 *  - preview(): returns a WipePreview DTO with affected row counts and sample
 *    balances WITHOUT modifying the DB (mandatory dry-run before execute).
 *  - execute(): runs the operation inside a DB transaction, archiving data
 *    via BackupService and performing the destructive action.
 *
 * Each operation mirrors a Star Citizen in-game wipe scenario or the annual
 * financial close. See .github/domains/admin.md § "Wipe System" for details.
 */
class WipeService extends AbstractRepository
{
    private BackupService $backupService;
    private CreditService $creditService;

    public function __construct(BackupService $backupService, CreditService $creditService)
    {
        parent::__construct();
        $this->backupService = $backupService;
        $this->creditService = $creditService;
    }

    // -----------------------------------------------------------------
    // Preview
    // -----------------------------------------------------------------

    /**
     * Build a preview (dry-run) for a wipe operation without modifying the DB.
     *
     * @param array $options op-specific options (e.g. ['keep_credits' => true])
     */
    public function preview(WipeOperation $op, array $options = []): WipePreview
    {
        return match ($op) {
            WipeOperation::AUEC_GAME_WIPE        => $this->previewAuecWipe(),
            WipeOperation::AUEC_FINANCIAL_CLOSE  => $this->previewAuecClose(),
            WipeOperation::ASSETS_GAME_WIPE      => $this->previewAssetsWipe(),
            WipeOperation::ASSETS_COMMODITY_WIPE => $this->previewCommodityWipe(),
            WipeOperation::ASSETS_FINANCIAL_CLOSE => $this->previewAssetsClose(),
            WipeOperation::CREDITS_WIPE          => $this->previewCreditsWipe(),
            WipeOperation::CREDITS_FINANCIAL_CLOSE => $this->previewCreditsClose($options),
            WipeOperation::VEHICLES_GAME_WIPE    => $this->previewVehiclesWipe(),
            WipeOperation::EVENTS_FINANCIAL_CLOSE => $this->previewEventsClose(),
            WipeOperation::SESSIONS_LOGS_CLEANUP  => $this->previewSessionsLogs(),
        };
    }

    /**
     * Build a combined preview for the coordinated annual close (1b + 2c +
     * 3b + 5 + 6). Aggregates the summaries and affected accounts from each
     * sub-operation into a single WipePreview.
     *
     * @param array $options annual close options (e.g. ['keep_credits' => true])
     */
    public function previewAnnualClose(array $options = []): WipePreview
    {
        $summaries = [];
        $accounts  = [];
        $keep = (bool)($options['keep_credits'] ?? false);

        $steps = [
            [WipeOperation::AUEC_FINANCIAL_CLOSE,    fn() => $this->previewAuecClose()],
            [WipeOperation::ASSETS_FINANCIAL_CLOSE,  fn() => $this->previewAssetsClose()],
            [WipeOperation::CREDITS_FINANCIAL_CLOSE, fn() => $this->previewCreditsClose(['keep_credits' => $keep])],
            [WipeOperation::EVENTS_FINANCIAL_CLOSE,  fn() => $this->previewEventsClose()],
            [WipeOperation::SESSIONS_LOGS_CLEANUP,   fn() => $this->previewSessionsLogs()],
        ];

        foreach ($steps as [$op, $fn]) {
            $sub = $fn();
            foreach ($sub->summaries as $label => $count) {
                $summaries[$op->value . ' — ' . $label] = $count;
            }
            foreach ($sub->affectedAccounts as $acct) {
                $accounts[] = array_merge($acct, ['_source' => $op->value]);
            }
        }

        $notes = $keep
            ? 'Chiusura annuale coordinata (1b aUEC + 2c assets + 3b crediti con mantenimento + 5 eventi + 6 sessioni/log). Un solo backup, transazione unica.'
            : 'Chiusura annuale coordinata (1b aUEC + 2c assets + 3b crediti senza mantenimento + 5 eventi + 6 sessioni/log). Un solo backup, transazione unica.';

        return new WipePreview(
            operation: WipeOperation::AUEC_FINANCIAL_CLOSE,
            summaries: $summaries,
            affectedAccounts: $accounts,
            options: ['annual' => true, 'keep_credits' => $keep],
            notes: $notes,
        );
    }

    // -----------------------------------------------------------------
    // Execute
    // -----------------------------------------------------------------

    /**
     * Execute a single wipe operation. Returns the backup_id (0 when no
     * backup is produced, e.g. AUEC_GAME_WIPE / ASSETS_COMMODITY_WIPE).
     *
     * @param array $options op-specific options
     */
    public function executeOperation(WipeOperation $op, array $options, int $adminUserId): int
    {
        return match ($op) {
            WipeOperation::AUEC_GAME_WIPE        => $this->wipeAuec($adminUserId),
            WipeOperation::AUEC_FINANCIAL_CLOSE  => $this->closeAuec($adminUserId),
            WipeOperation::ASSETS_GAME_WIPE      => $this->wipeAssets($adminUserId),
            WipeOperation::ASSETS_COMMODITY_WIPE => $this->wipeCommodities($adminUserId),
            WipeOperation::ASSETS_FINANCIAL_CLOSE => $this->closeAssets($adminUserId),
            WipeOperation::CREDITS_WIPE          => $this->wipeCredits($adminUserId),
            WipeOperation::CREDITS_FINANCIAL_CLOSE => $this->closeCredits($adminUserId, $options),
            WipeOperation::VEHICLES_GAME_WIPE    => $this->wipeVehicles($adminUserId),
            WipeOperation::EVENTS_FINANCIAL_CLOSE => $this->closeEvents($adminUserId),
            WipeOperation::SESSIONS_LOGS_CLEANUP  => $this->cleanupSessionsLogs($adminUserId),
        };
    }

    /**
     * Execute the coordinated annual close (1b + 2c + 3b + 5 + 6) inside a
     * single DB transaction, producing one db_backups record.
     *
     * @param array $options annual close options (e.g. ['keep_credits' => true])
     */
    public function executeAnnualClose(array $options, int $adminUserId): int
    {
        $keepCredits = (bool)($options['keep_credits'] ?? false);
        $year = (int)date('Y');

        $this->pdo()->beginTransaction();
        try {
            $backupId = $this->backupService->createBackup(
                WipeOperation::AUEC_FINANCIAL_CLOSE,
                "Chiusura annuale {$year}",
                $adminUserId,
                true,
                "Chiusura annuale coordinata (aUEC, assets, crediti, eventi, sessioni/log)"
            );

            // 1. Compute all balances BEFORE any delete (events still present).
            $auecBalances = $this->computeAllAuecBalances();
            $creditBalances = $this->computeAllLedgerCredits();

            // 2. Archive all affected tables.
            $archived = 0;
            $archived += $this->backupService->archiveTable('bank_transactions', '', [], $backupId);
            $archived += $this->backupService->archiveTable('operations', '', [], $backupId);
            $archived += $this->backupService->archiveTable('asset_logs', '', [], $backupId);
            $archived += $this->backupService->archiveTable('user_credits', '', [], $backupId);
            $archived += $this->backupService->archiveEventsTree($backupId);
            $archived += $this->backupService->archiveTable('notifications', '', [], $backupId);
            $archived += $this->backupService->archiveTable('system_logs', '', [], $backupId);

            // 3. TRUNCATE everything (CASCADE to respect FKs).
            $this->pdo()->exec(
                "TRUNCATE TABLE
                    bank_transactions,
                    operations,
                    asset_logs,
                    user_credits,
                    discord_event_assignments,
                    discord_event_signups,
                    discord_event_squad_members,
                    discord_event_squads,
                    discord_events,
                    notifications,
                    system_logs,
                    user_sessions,
                    login_security
                 RESTART IDENTITY CASCADE"
            );

            // 4. Recreate opening data.
            $this->recreateAuecOpening($auecBalances, $adminUserId, "Saldo iniziale chiusura annuale {$year}");
            $this->recreateAssetsInit($adminUserId, "History iniziale chiusura annuale {$year}");
            if ($keepCredits) {
                $this->recreateCreditsOpening($creditBalances, $adminUserId, "Crediti iniziali chiusura annuale {$year}");
            }

            $this->backupService->finalizeBackup($backupId, BackupStatus::COMPLETED, $archived);
            $this->pdo()->commit();
            return $backupId;
        } catch (\Throwable $e) {
            $this->pdo()->rollBack();
            throw $e;
        }
    }

    // -----------------------------------------------------------------
    // 1a — AUEC_GAME_WIPE
    // -----------------------------------------------------------------

    public function previewAuecWipe(): WipePreview
    {
        $balances = $this->computeAllAuecBalances();
        $nonZero  = array_filter($balances, fn($b) => $b['balance'] != 0);
        return new WipePreview(
            operation: WipeOperation::AUEC_GAME_WIPE,
            summaries: [
                'bank_transactions' => (int)$this->fetchColumn("SELECT COUNT(*) FROM bank_transactions"),
            ],
            affectedAccounts: array_values($nonZero),
            notes: 'Verrà creata una transazione di compensazione WIPE_AUEC per ogni account con saldo != 0. Lo storico è conservato.',
        );
    }

    private function wipeAuec(int $adminUserId): int
    {
        $this->pdo()->beginTransaction();
        try {
            $balances = $this->computeAllAuecBalances();
            $count = 0;
            foreach ($balances as $acct) {
                $balance = (int)$acct['balance'];
                if ($balance === 0) {
                    continue;
                }
                $this->insertCompensatingTransaction($acct, $balance, $adminUserId);
                $count++;
            }
            $this->pdo()->commit();
            return 0; // no backup produced
        } catch (\Throwable $e) {
            $this->pdo()->rollBack();
            throw $e;
        }
    }

    /**
     * Insert one compensating operation + bank_transaction that zeroes the
     * account balance.
     */
    private function insertCompensatingTransaction(array $acct, int $balance, int $adminUserId): void
    {
        $opId = $this->createOperation($adminUserId, OperationType::ADMIN_ADJUSTMENT, "aUEC game wipe - compensazione");
        $sign = $balance > 0 ? '-' : '+';
        $amount = abs($balance);
        $this->execute(
            "INSERT INTO bank_transactions
                (transaction_type, initiator_user_id, initiator_role_context, amount, sign, status,
                 target_user_id, target_role_context, notes, operation_id, created_at, updated_at)
             VALUES (:tt, :uid, :irc, :amt, :sign, :st, :tuid, :trc, :notes, :opid, NOW(), NOW())",
            [
                'tt'    => TransactionType::WIPE_AUEC->value,
                'uid'   => $adminUserId,
                'irc'   => SystemRole::ADMIN->value,
                'amt'   => $amount,
                'sign'  => $sign,
                'st'    => TransactionStatus::COMPLETED->value,
                'tuid'  => $acct['target_user_id'],
                'trc'   => $acct['target_role_context'],
                'notes' => 'Wipe aUEC compensazione',
                'opid'  => $opId,
            ]
        );
    }

    // -----------------------------------------------------------------
    // 1b — AUEC_FINANCIAL_CLOSE
    // -----------------------------------------------------------------

    public function previewAuecClose(): WipePreview
    {
        $balances = $this->computeAllAuecBalances();
        $nonZero  = array_filter($balances, fn($b) => $b['balance'] != 0);
        return new WipePreview(
            operation: WipeOperation::AUEC_FINANCIAL_CLOSE,
            summaries: [
                'bank_transactions'      => (int)$this->fetchColumn("SELECT COUNT(*) FROM bank_transactions"),
                'operations (bank types)' => (int)$this->fetchColumn(
                    "SELECT COUNT(*) FROM operations WHERE type IN (" . $this->bankTypeList() . ")"
                ),
            ],
            affectedAccounts: array_values($nonZero),
            notes: 'Archivia bank_transactions e operazioni di tipo bank, poi ricrea un saldo iniziale OPENING_BALANCE per ogni account != 0.',
        );
    }

    private function closeAuec(int $adminUserId): int
    {
        $this->pdo()->beginTransaction();
        try {
            $backupId = $this->backupService->createBackup(
                WipeOperation::AUEC_FINANCIAL_CLOSE, 'aUEC', $adminUserId
            );
            $balances = $this->computeAllAuecBalances();
            $bankTypes = OperationType::getBankTypes();

            $archived  = $this->backupService->archiveTable('bank_transactions', '', [], $backupId);
            $archived += $this->backupService->archiveTable(
                'operations',
                'type IN (' . $this->bankTypeList() . ')',
                [],
                $backupId
            );

            // Delete children first, then bank-type operations.
            $this->pdo()->exec("DELETE FROM bank_transactions");
            $placeholders = implode(',', array_fill(0, count($bankTypes), '?'));
            $stmt = $this->pdo()->prepare("DELETE FROM operations WHERE type IN ($placeholders)");
            $stmt->execute($bankTypes);

            $this->recreateAuecOpening($balances, $adminUserId, 'Saldo iniziale chiusura finanziaria aUEC');

            $this->backupService->finalizeBackup($backupId, BackupStatus::COMPLETED, $archived);
            $this->pdo()->commit();
            return $backupId;
        } catch (\Throwable $e) {
            $this->pdo()->rollBack();
            throw $e;
        }
    }

    // -----------------------------------------------------------------
    // 2a — ASSETS_GAME_WIPE
    // -----------------------------------------------------------------

    public function previewAssetsWipe(): WipePreview
    {
        return new WipePreview(
            operation: WipeOperation::ASSETS_GAME_WIPE,
            summaries: [
                'assets'     => (int)$this->fetchColumn("SELECT COUNT(*) FROM assets"),
                'asset_logs' => (int)$this->fetchColumn("SELECT COUNT(*) FROM asset_logs"),
            ],
            notes: 'Archivia e cancella TUTTI gli assets e asset_logs.',
        );
    }

    private function wipeAssets(int $adminUserId): int
    {
        $this->pdo()->beginTransaction();
        try {
            $backupId = $this->backupService->createBackup(
                WipeOperation::ASSETS_GAME_WIPE, 'assets', $adminUserId
            );
            $archived  = $this->backupService->archiveTable('assets', '', [], $backupId);
            $archived += $this->backupService->archiveTable('asset_logs', '', [], $backupId);

            $this->pdo()->exec("TRUNCATE TABLE asset_logs, assets RESTART IDENTITY CASCADE");

            $this->backupService->finalizeBackup($backupId, BackupStatus::COMPLETED, $archived);
            $this->pdo()->commit();
            return $backupId;
        } catch (\Throwable $e) {
            $this->pdo()->rollBack();
            throw $e;
        }
    }

    // -----------------------------------------------------------------
    // 2b — ASSETS_COMMODITY_WIPE
    // -----------------------------------------------------------------

    public function previewCommodityWipe(): WipePreview
    {
        $count = (int)$this->fetchColumn(
            "SELECT COUNT(*) FROM assets WHERE asset_type = :t",
            ['t' => AssetType::COMMODITY->value]
        );
        return new WipePreview(
            operation: WipeOperation::ASSETS_COMMODITY_WIPE,
            summaries: ['assets (commodity)' => $count],
            notes: 'Imposta quantity=0 e status=EMPTY su tutti gli asset di tipo COMMODITY. Gli ITEM non sono toccati.',
        );
    }

    private function wipeCommodities(int $adminUserId): int
    {
        $this->pdo()->beginTransaction();
        try {
            // Fetch commodity assets before updating.
            $commodities = $this->fetchAllAssoc(
                "SELECT id, quantity FROM assets WHERE asset_type = :t",
                ['t' => AssetType::COMMODITY->value]
            );

            // Update all commodities to EMPTY/0.
            $this->executeUpdate(
                "UPDATE assets SET quantity = 0, status = :st, updated_at = NOW()
                 WHERE asset_type = :t",
                ['st' => AssetStatus::EMPTY->value, 't' => AssetType::COMMODITY->value]
            );

            // One operation + one asset_log per commodity to record the wipe.
            foreach ($commodities as $c) {
                $opId = $this->createOperation($adminUserId, OperationType::ASSET_REMOVAL, 'Wipe commodities patch');
                $this->execute(
                    "INSERT INTO asset_logs
                        (asset_id, initiator_id, initiator_role_context, action, quantity, notes, operation_id, created_at)
                     VALUES (:aid, :uid, :rc, :act, :qty, :notes, :opid, NOW())",
                    [
                        'aid'   => $c['id'],
                        'uid'   => $adminUserId,
                        'rc'    => SystemRole::ADMIN->value,
                        'act'   => AssetAction::REMOVE->value,
                        'qty'   => $c['quantity'],
                        'notes' => 'Wipe commodities patch',
                        'opid'  => $opId,
                    ]
                );
            }

            $this->pdo()->commit();
            return 0; // no archive backup for commodity wipe
        } catch (\Throwable $e) {
            $this->pdo()->rollBack();
            throw $e;
        }
    }

    // -----------------------------------------------------------------
    // 2c — ASSETS_FINANCIAL_CLOSE
    // -----------------------------------------------------------------

    public function previewAssetsClose(): WipePreview
    {
        return new WipePreview(
            operation: WipeOperation::ASSETS_FINANCIAL_CLOSE,
            summaries: [
                'asset_logs'             => (int)$this->fetchColumn("SELECT COUNT(*) FROM asset_logs"),
                'operations (asset types)' => (int)$this->fetchColumn(
                    "SELECT COUNT(*) FROM operations WHERE type IN (" . $this->assetTypeList() . ")"
                ),
                'assets (surviving)'     => (int)$this->fetchColumn("SELECT COUNT(*) FROM assets"),
            ],
            notes: 'Archivia asset_logs e operazioni ASSET*. Ricrea un log INIT per ogni asset superstite.',
        );
    }

    private function closeAssets(int $adminUserId): int
    {
        $this->pdo()->beginTransaction();
        try {
            $backupId = $this->backupService->createBackup(
                WipeOperation::ASSETS_FINANCIAL_CLOSE, 'assets', $adminUserId
            );
            $assetTypes = OperationType::getAssetTypes();

            $archived  = $this->backupService->archiveTable('asset_logs', '', [], $backupId);
            $archived += $this->backupService->archiveTable(
                'operations',
                'type IN (' . $this->assetTypeList() . ')',
                [],
                $backupId
            );

            // Delete logs then asset-type operations.
            $this->pdo()->exec("DELETE FROM asset_logs");
            $placeholders = implode(',', array_fill(0, count($assetTypes), '?'));
            $stmt = $this->pdo()->prepare("DELETE FROM operations WHERE type IN ($placeholders)");
            $stmt->execute($assetTypes);

            // Recreate one INIT log per surviving asset.
            $this->recreateAssetsInit($adminUserId, 'History iniziale chiusura assets');

            $this->backupService->finalizeBackup($backupId, BackupStatus::COMPLETED, $archived);
            $this->pdo()->commit();
            return $backupId;
        } catch (\Throwable $e) {
            $this->pdo()->rollBack();
            throw $e;
        }
    }

    // -----------------------------------------------------------------
    // 3a — CREDITS_WIPE
    // -----------------------------------------------------------------

    public function previewCreditsWipe(): WipePreview
    {
        $ledger = (int)$this->fetchColumn("SELECT COUNT(*) FROM user_credits");
        $usersWithEventCredits = $this->fetchAllAssoc(
            "SELECT DISTINCT s.user_id
             FROM discord_event_signups s
             JOIN discord_events e ON s.event_id = e.id
             WHERE s.status = 'accepted' AND e.attendance_checked = 1"
        );
        $offsets = 0;
        foreach ($usersWithEventCredits as $row) {
            $e = $this->creditService->calculateTotalEventCredits((int)$row['user_id']);
            if ($e != 0) {
                $offsets++;
            }
        }
        return new WipePreview(
            operation: WipeOperation::CREDITS_WIPE,
            summaries: [
                'user_credits (ledger rows)'      => $ledger,
                'users with dynamic event credits' => count($usersWithEventCredits),
                'offset rows to create'            => $offsets,
            ],
            notes: 'Archivia + elimina user_credits. Per ogni utente con crediti eventi dinamici (E != 0) crea una riga MANUAL_ADJUSTMENT = -E per azzerare il saldo.',
        );
    }

    private function wipeCredits(int $adminUserId): int
    {
        $this->pdo()->beginTransaction();
        try {
            $backupId = $this->backupService->createBackup(
                WipeOperation::CREDITS_WIPE, 'credits', $adminUserId
            );
            $archived = $this->backupService->archiveTable('user_credits', '', [], $backupId);

            // Compute dynamic event credits per user BEFORE deleting signups/etc.
            // (signups are NOT deleted here, so event credits still resolve; we just
            //  insert an offset so getUserBalance = E + (-E) = 0.)
            $users = $this->fetchAllAssoc(
                "SELECT DISTINCT s.user_id
                 FROM discord_event_signups s
                 JOIN discord_events e ON s.event_id = e.id
                 WHERE s.status = 'accepted' AND e.attendance_checked = 1"
            );
            foreach ($users as $row) {
                $uid = (int)$row['user_id'];
                $e = $this->creditService->calculateTotalEventCredits($uid);
                if (abs($e) < 0.005) {
                    continue;
                }
                $opId = $this->createOperation($adminUserId, OperationType::ADMIN_ADJUSTMENT, 'Wipe crediti');
                $this->execute(
                    "INSERT INTO user_credits
                        (user_id, amount, source_type, source_id, status, note, operation_id, created_at, updated_at)
                     VALUES (:uid, :amt, :st, NULL, :status, :note, :opid, NOW(), NOW())",
                    [
                        'uid'    => $uid,
                        'amt'    => -round($e, 2),
                        'st'     => CreditSourceType::MANUAL_ADJUSTMENT->value,
                        'status' => CreditStatus::CONFIRMED->value,
                        'note'   => 'Wipe crediti - offset crediti dinamici eventi',
                        'opid'   => $opId,
                    ]
                );
            }

            // Now delete the ledger rows.
            $this->pdo()->exec("DELETE FROM user_credits");

            $this->backupService->finalizeBackup($backupId, BackupStatus::COMPLETED, $archived);
            $this->pdo()->commit();
            return $backupId;
        } catch (\Throwable $e) {
            $this->pdo()->rollBack();
            throw $e;
        }
    }

    // -----------------------------------------------------------------
    // 3b — CREDITS_FINANCIAL_CLOSE
    // -----------------------------------------------------------------

    public function previewCreditsClose(array $options): WipePreview
    {
        $keep = (bool)($options['keep_credits'] ?? false);
        $ledger = (int)$this->fetchColumn("SELECT COUNT(*) FROM user_credits");
        $balances = $this->computeAllLedgerCredits();
        $nonZero = array_filter($balances, fn($b) => abs($b['balance']) >= 0.005);
        return new WipePreview(
            operation: WipeOperation::CREDITS_FINANCIAL_CLOSE,
            summaries: [
                'user_credits (ledger rows)'        => $ledger,
                'users with nonzero ledger balance' => count($nonZero),
            ],
            affectedAccounts: array_values($nonZero),
            options: ['keep_credits' => $keep],
            notes: $keep
                ? 'Archivia + elimina user_credits. Ricrea una riga MANUAL_ADJUSTMENT per utente != 0.'
                : 'Archivia + elimina user_credits. Nessun credito mantenuto.',
        );
    }

    private function closeCredits(int $adminUserId, array $options): int
    {
        $keep = (bool)($options['keep_credits'] ?? false);
        $this->pdo()->beginTransaction();
        try {
            $backupId = $this->backupService->createBackup(
                WipeOperation::CREDITS_FINANCIAL_CLOSE, 'credits', $adminUserId
            );

            $balances = $this->computeAllLedgerCredits();

            // Archive user_credits + related operations (those referenced by user_credits.operation_id).
            $archived  = $this->backupService->archiveTable('user_credits', '', [], $backupId);
            $archived += $this->backupService->archiveTable(
                'operations',
                'id IN (SELECT operation_id FROM user_credits WHERE operation_id IS NOT NULL)',
                [],
                $backupId
            );

            // Delete user_credits then orphaned operations.
            $this->pdo()->exec("DELETE FROM user_credits");
            $this->pdo()->exec(
                "DELETE FROM operations WHERE id NOT IN (SELECT operation_id FROM bank_transactions WHERE operation_id IS NOT NULL)
                 AND id NOT IN (SELECT operation_id FROM asset_logs WHERE operation_id IS NOT NULL)"
            );

            if ($keep) {
                $this->recreateCreditsOpening($balances, $adminUserId, 'Crediti iniziali chiusura crediti');
            }

            $this->backupService->finalizeBackup($backupId, BackupStatus::COMPLETED, $archived);
            $this->pdo()->commit();
            return $backupId;
        } catch (\Throwable $e) {
            $this->pdo()->rollBack();
            throw $e;
        }
    }

    // -----------------------------------------------------------------
    // 4 — VEHICLES_GAME_WIPE
    // -----------------------------------------------------------------

    public function previewVehiclesWipe(): WipePreview
    {
        $count = (int)$this->fetchColumn("SELECT COUNT(*) FROM users_vehicles WHERE pledge = 0");
        return new WipePreview(
            operation: WipeOperation::VEHICLES_GAME_WIPE,
            summaries: ['users_vehicles (pledge=0)' => $count],
            notes: 'Archivia e cancella i veicoli acquistati in-game (pledge=0). I veicoli pledge sono conservati.',
        );
    }

    private function wipeVehicles(int $adminUserId): int
    {
        $this->pdo()->beginTransaction();
        try {
            $backupId = $this->backupService->createBackup(
                WipeOperation::VEHICLES_GAME_WIPE, 'vehicles', $adminUserId
            );
            $archived = $this->backupService->archiveTable(
                'users_vehicles', 'pledge = 0', [], $backupId
            );
            $this->executeUpdate("DELETE FROM users_vehicles WHERE pledge = 0");
            $this->backupService->finalizeBackup($backupId, BackupStatus::COMPLETED, $archived);
            $this->pdo()->commit();
            return $backupId;
        } catch (\Throwable $e) {
            $this->pdo()->rollBack();
            throw $e;
        }
    }

    // -----------------------------------------------------------------
    // 5 — EVENTS_FINANCIAL_CLOSE
    // -----------------------------------------------------------------

    public function previewEventsClose(): WipePreview
    {
        return new WipePreview(
            operation: WipeOperation::EVENTS_FINANCIAL_CLOSE,
            summaries: [
                'discord_events'              => (int)$this->fetchColumn("SELECT COUNT(*) FROM discord_events"),
                'discord_event_squads'        => (int)$this->fetchColumn("SELECT COUNT(*) FROM discord_event_squads"),
                'discord_event_squad_members' => (int)$this->fetchColumn("SELECT COUNT(*) FROM discord_event_squad_members"),
                'discord_event_signups'       => (int)$this->fetchColumn("SELECT COUNT(*) FROM discord_event_signups"),
                'discord_event_assignments'    => (int)$this->fetchColumn("SELECT COUNT(*) FROM discord_event_assignments"),
                'operations (event types)'    => (int)$this->fetchColumn(
                    "SELECT COUNT(*) FROM operations WHERE type IN ('EVENT','EVENT_PAYMENT')"
                ),
            ],
            notes: 'Archivia l\'intero albero degli eventi e le operazioni EVENT/EVENT_PAYMENT, poi tronca. discord_events_category è conservata.',
        );
    }

    private function closeEvents(int $adminUserId): int
    {
        $this->pdo()->beginTransaction();
        try {
            $backupId = $this->backupService->createBackup(
                WipeOperation::EVENTS_FINANCIAL_CLOSE, 'events', $adminUserId
            );
            $archived = $this->backupService->archiveEventsTree($backupId);
            // Also archive EVENT/EVENT_PAYMENT operations.
            $archived += $this->backupService->archiveTable(
                'operations',
                "type IN ('EVENT','EVENT_PAYMENT')",
                [],
                $backupId
            );

            $this->pdo()->exec(
                "DELETE FROM operations WHERE type IN ('EVENT','EVENT_PAYMENT')"
            );
            $this->pdo()->exec(
                "TRUNCATE TABLE
                    discord_event_assignments,
                    discord_event_signups,
                    discord_event_squad_members,
                    discord_event_squads,
                    discord_events
                 RESTART IDENTITY CASCADE"
            );

            $this->backupService->finalizeBackup($backupId, BackupStatus::COMPLETED, $archived);
            $this->pdo()->commit();
            return $backupId;
        } catch (\Throwable $e) {
            $this->pdo()->rollBack();
            throw $e;
        }
    }

    // -----------------------------------------------------------------
    // 6 — SESSIONS_LOGS_CLEANUP
    // -----------------------------------------------------------------

    public function previewSessionsLogs(): WipePreview
    {
        return new WipePreview(
            operation: WipeOperation::SESSIONS_LOGS_CLEANUP,
            summaries: [
                'user_sessions'    => (int)$this->fetchColumn("SELECT COUNT(*) FROM user_sessions"),
                'login_security'   => (int)$this->fetchColumn("SELECT COUNT(*) FROM login_security"),
                'notifications'    => (int)$this->fetchColumn("SELECT COUNT(*) FROM notifications"),
                'system_logs'      => (int)$this->fetchColumn("SELECT COUNT(*) FROM system_logs"),
            ],
            notes: 'Tronca user_sessions (logout forzato) e login_security. Archivia e tronca notifications e system_logs.',
        );
    }

    private function cleanupSessionsLogs(int $adminUserId): int
    {
        $this->pdo()->beginTransaction();
        try {
            $backupId = $this->backupService->createBackup(
                WipeOperation::SESSIONS_LOGS_CLEANUP, 'sessions_logs', $adminUserId
            );
            $archived  = $this->backupService->archiveTable('notifications', '', [], $backupId);
            $archived += $this->backupService->archiveTable('system_logs', '', [], $backupId);

            $this->pdo()->exec(
                "TRUNCATE TABLE notifications, system_logs, user_sessions, login_security RESTART IDENTITY CASCADE"
            );

            $this->backupService->finalizeBackup($backupId, BackupStatus::COMPLETED, $archived);
            $this->pdo()->commit();
            return $backupId;
        } catch (\Throwable $e) {
            $this->pdo()->rollBack();
            throw $e;
        }
    }

    // -----------------------------------------------------------------
    // Helpers — balance computation & opening rows
    // -----------------------------------------------------------------

    /**
     * Compute the current aUEC balance for every account (grouped by
     * target_user_id + target_role_context) from COMPLETED bank_transactions.
     *
     * @return array<int, array{target_user_id: int, target_role_context: ?string, balance: int}>
     */
    private function computeAllAuecBalances(): array
    {
        // Only role accounts (target_role_context IS NOT NULL) are considered.
        // Personal accounts (NULL role context) are for statistics only and
        // do not represent real org balances — they are never wiped or closed.
        $rows = $this->fetchAllAssoc(
            "SELECT
                target_user_id,
                target_role_context,
                COALESCE(SUM(CASE WHEN sign = '+' THEN amount ELSE -amount END), 0) AS balance
             FROM bank_transactions
             WHERE status = :st
               AND target_role_context IS NOT NULL
             GROUP BY target_user_id, target_role_context",
            ['st' => TransactionStatus::COMPLETED->value]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'target_user_id'      => (int)$r['target_user_id'],
                'target_role_context' => $r['target_role_context'],
                'balance'             => (int)$r['balance'],
            ];
        }
        return $out;
    }

    /**
     * Compute the CONFIRMED ledger credit balance per user (the ledger half
     * of getUserBalance, excluding dynamic event credits).
     *
     * @return array<int, array{user_id: int, balance: float}>
     */
    private function computeAllLedgerCredits(): array
    {
        $rows = $this->fetchAllAssoc(
            "SELECT user_id, COALESCE(SUM(amount), 0) AS balance
             FROM user_credits
             WHERE status = :st
               AND source_type IN (:m, :p, :d, :e)
             GROUP BY user_id",
            [
                'st' => CreditStatus::CONFIRMED->value,
                'm'  => CreditSourceType::MANUAL_ADJUSTMENT->value,
                'p'  => CreditSourceType::ASSET_PURCHASE->value,
                'd'  => CreditSourceType::DONATION_CREDIT->value,
                'e'  => CreditSourceType::EVENT_USE_CREDIT->value,
            ]
        );
        $out = [];
        foreach ($rows as $r) {
            $bal = round((float)$r['balance'], 2);
            if (abs($bal) >= 0.005) {
                $out[] = ['user_id' => (int)$r['user_id'], 'balance' => $bal];
            }
        }
        return $out;
    }

    /**
     * Recreate opening-balance operations + transactions for nonzero aUEC accounts.
     *
     * @param array<int, array{target_user_id: int, target_role_context: ?string, balance: int}> $balances
     */
    private function recreateAuecOpening(array $balances, int $adminUserId, string $note): void
    {
        foreach ($balances as $acct) {
            $balance = (int)$acct['balance'];
            if ($balance === 0) {
                continue;
            }
            $opId = $this->createOperation($adminUserId, OperationType::OPENING_BALANCE, $note);
            $sign = $balance > 0 ? '+' : '-';
            $this->execute(
                "INSERT INTO bank_transactions
                    (transaction_type, initiator_user_id, initiator_role_context, amount, sign, status,
                     target_user_id, target_role_context, notes, operation_id, created_at, updated_at)
                 VALUES (:tt, :uid, :irc, :amt, :sign, :st, :tuid, :trc, :notes, :opid, NOW(), NOW())",
                [
                    'tt'    => TransactionType::OPENING_BALANCE->value,
                    'uid'   => $adminUserId,
                    'irc'   => SystemRole::ADMIN->value,
                    'amt'   => abs($balance),
                    'sign'  => $sign,
                    'st'    => TransactionStatus::COMPLETED->value,
                    'tuid'  => $acct['target_user_id'],
                    'trc'   => $acct['target_role_context'],
                    'notes' => $note,
                    'opid'  => $opId,
                ]
            );
        }
    }

    /**
     * Recreate one INIT asset_log + ASSET_ADDITION operation for each surviving asset.
     */
    private function recreateAssetsInit(int $adminUserId, string $note): void
    {
        $assets = $this->fetchAllAssoc("SELECT id, quantity, owner_id, role_context FROM assets");
        foreach ($assets as $a) {
            $opId = $this->createOperation($adminUserId, OperationType::ASSET_ADDITION, $note);
            $this->execute(
                "INSERT INTO asset_logs
                    (asset_id, initiator_id, initiator_role_context, target_id, target_role_context,
                     action, quantity, notes, operation_id, created_at)
                 VALUES (:aid, :uid, :irc, :tid, :trc, :act, :qty, :notes, :opid, NOW())",
                [
                    'aid'   => $a['id'],
                    'uid'   => $adminUserId,
                    'irc'   => SystemRole::ADMIN->value,
                    'tid'   => $a['owner_id'],
                    'trc'   => $a['role_context'],
                    'act'   => AssetAction::INIT->value,
                    'qty'   => $a['quantity'],
                    'notes' => $note,
                    'opid'  => $opId,
                ]
            );
        }
    }

    /**
     * Recreate one MANUAL_ADJUSTMENT user_credit per user with nonzero balance.
     *
     * @param array<int, array{user_id: int, balance: float}> $balances
     */
    private function recreateCreditsOpening(array $balances, int $adminUserId, string $note): void
    {
        foreach ($balances as $b) {
            $amount = round((float)$b['balance'], 2);
            if (abs($amount) < 0.005) {
                continue;
            }
            $opId = $this->createOperation($adminUserId, OperationType::ADMIN_ADJUSTMENT, $note);
            $this->execute(
                "INSERT INTO user_credits
                    (user_id, amount, source_type, source_id, status, note, operation_id, created_at, updated_at)
                 VALUES (:uid, :amt, :st, NULL, :status, :note, :opid, NOW(), NOW())",
                [
                    'uid'    => $b['user_id'],
                    'amt'    => $amount,
                    'st'     => CreditSourceType::MANUAL_ADJUSTMENT->value,
                    'status' => CreditStatus::CONFIRMED->value,
                    'note'   => $note,
                    'opid'   => $opId,
                ]
            );
        }
    }

    /**
     * Insert a new operation row and return its id.
     */
    private function createOperation(int $userId, OperationType $type, string $description): int
    {
        return (int)$this->insertReturning(
            "INSERT INTO operations (type, status, created_by, description, manager_role, manager_user_id)
             VALUES (:t, :st, :uid, :desc, :mrole, :muid)
             RETURNING id",
            [
                't'     => $type->value,
                'st'    => OperationStatus::COMPLETED->value,
                'uid'   => $userId,
                'desc'  => $description,
                'mrole' => SystemRole::ADMIN->value,
                'muid'  => $userId,
            ]
        );
    }

    /**
     * Comma-separated, SQL-safe list of quoted bank operation type values
     * (used in IN (...) clauses where binding an array is not practical).
     */
    private function bankTypeList(): string
    {
        return implode(',', array_map(fn($t) => $this->pdo()->quote($t), OperationType::getBankTypes()));
    }

    private function assetTypeList(): string
    {
        return implode(',', array_map(fn($t) => $this->pdo()->quote($t), OperationType::getAssetTypes()));
    }
}