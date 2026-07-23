<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\AbstractRepository;
use App\Enum\BackupStatus;
use App\Enum\WipeOperation;
use PDO;

/**
 * BackupService
 *
 * Manages db_backups metadata records and archives rows from source tables
 * into the corresponding archive_* tables. Each archive row is tagged with
 * the backup_id that produced it, so the admin UI can browse archived data
 * per backup.
 *
 * Archive tables live in the dedicated `archive` schema (separate from the
 * `public` schema where live data resides). They share the exact column set
 * of their source table plus a `backup_id` column. The `archive` schema is
 * created by migration/archive_schema_move.sql (existing DBs) or by the
 * regenerated setup_db.sql (new containers).
 */
class BackupService extends AbstractRepository
{
    /** @var array<string,string> source table => archive table */
    private const ARCHIVE_MAP = [
        'bank_transactions'              => 'archive_bank_transactions',
        'operations'                     => 'archive_operations',
        'asset_logs'                     => 'archive_asset_logs',
        'assets'                          => 'archive_assets',
        'user_credits'                   => 'archive_user_credits',
        'users_vehicles'                 => 'archive_users_vehicles',
        'discord_events'                 => 'archive_discord_events',
        'discord_event_squads'           => 'archive_discord_event_squads',
        'discord_event_squad_members'    => 'archive_discord_event_squad_members',
        'discord_event_signups'          => 'archive_discord_event_signups',
        'discord_event_assignments'      => 'archive_discord_event_assignments',
        'notifications'                  => 'archive_notifications',
        'system_logs'                    => 'archive_system_logs',
    ];

    /**
     * Create a new db_backups record (status=RUNNING) and return its id.
     */
    public function createBackup(
        WipeOperation $op,
        string $scope,
        ?int $adminUserId,
        bool $isAnnual = false,
        ?string $notes = null
    ): int {
        return (int)$this->insertReturning(
            "INSERT INTO archive.db_backups (created_by, operation_type, scope, notes, status, is_annual)
             VALUES (:uid, :op, :scope, :notes, :status, :annual)
             RETURNING id",
            [
                'uid'    => $adminUserId,
                'op'     => $op->value,
                'scope'  => $scope,
                'notes'  => $notes,
                'status' => BackupStatus::RUNNING->value,
                'annual' => $isAnnual ? 't' : 'f',
            ]
        );
    }

    /**
     * Finalize a backup record (set status + row_count).
     */
    public function finalizeBackup(int $backupId, BackupStatus $status, int $rowCount, ?string $error = null): void
    {
        $notes = $error;
        $this->executeUpdate(
            "UPDATE archive.db_backups SET status = :status, row_count = :count, notes = COALESCE(:notes, notes)
             WHERE id = :id",
            [
                'id'     => $backupId,
                'status' => $status->value,
                'count'  => $rowCount,
                'notes'  => $notes,
            ]
        );
    }

    /**
     * Archive all rows from a source table matching the given WHERE clause
     * into the corresponding archive table, tagging them with backup_id.
     *
     * @param string $table        source table name (must be in ARCHIVE_MAP)
     * @param string $conditionSql optional WHERE clause body (without "WHERE"), can be "" for all rows
     * @param array  $params       bind params for the condition
     * @param int    $backupId
     * @return int  number of archived rows
     */
    public function archiveTable(string $table, string $conditionSql, array $params, int $backupId): int
    {
        if (!isset(self::ARCHIVE_MAP[$table])) {
            throw new \InvalidArgumentException("No archive mapping for table: $table");
        }
        $archiveTable = self::ARCHIVE_MAP[$table];

        $columns = $this->getTableColumns($table);
        if (empty($columns)) {
            throw new \RuntimeException("No columns found for table: $table");
        }
        $colList = implode(', ', array_map(fn($c) => '"' . $c . '"', $columns));

        $where = $conditionSql !== '' ? " WHERE " . $conditionSql : "";
        // Bind backup_id last to avoid name collisions with condition params.
        $sql = sprintf(
            'INSERT INTO archive.%s (%s, backup_id) SELECT %s, :b__backup_id FROM %s%s',
            $archiveTable,
            $colList,
            $colList,
            $table,
            $where
        );
        $params['b__backup_id'] = $backupId;
        $stmt = $this->execute($sql, $params);
        return $stmt->rowCount();
    }

    /**
     * Archive the full events tree (events + squads + squad_members + signups +
     * assignments) preserving old→new id mappings so relationships remain
     * browsable in the archive.
     *
     * @return int total archived rows
     */
    public function archiveEventsTree(int $backupId): int
    {
        $total = 0;

        // 1. events (no FK)
        $eventCols = $this->getTableColumns('discord_events');
        $eventColList = implode(', ', array_map(fn($c) => '"' . $c . '"', $eventCols));
        $sql = sprintf(
            'INSERT INTO archive.archive_discord_events (%s, backup_id) SELECT %s, :bid FROM discord_events RETURNING id, (xmax = 0) AS inserted',
            $eventColList,
            $eventColList
        );
        // We need old→new id mapping. Easier: archive then read mapping from archive.
        $this->execute($sql, ['bid' => $backupId]);

        // Build old_event_id -> new_event_id map by joining source (still present) with archive rows just inserted.
        // Since archive_discord_events has the same id as source (id is the same value, no serial default),
        // we can simply keep the id. The archive tables preserve the original id.
        // (We drop the DEFAULT on id in the migration, but we insert the original id value explicitly.)
        $eventIds = $this->fetchAllAssoc("SELECT id FROM discord_events");
        $total += count($eventIds);

        // 2. squads (FK to events)
        $total += $this->archiveTable('discord_event_squads', '', [], $backupId);

        // 3. squad_members (FK to squads)
        $total += $this->archiveTable('discord_event_squad_members', '', [], $backupId);

        // 4. signups (FK to events)
        $total += $this->archiveTable('discord_event_signups', '', [], $backupId);

        // 5. assignments (FK to events)
        $total += $this->archiveTable('discord_event_assignments', '', [], $backupId);

        return $total;
    }

    /**
     * Ensure all archive tables exist (idempotent safety net beyond migration).
     */
    public function ensureArchiveTablesExist(): void
    {
        // The migration already creates them with CREATE TABLE IF NOT EXISTS.
        // This is a no-op placeholder; kept for future schema-evolution hooks.
    }

    /**
     * List all backup records (most recent first).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listBackups(int $limit = 100, int $offset = 0): array
    {
        return $this->fetchAllAssoc(
            "SELECT b.*, u.username AS created_by_username
             FROM archive.db_backups b
             LEFT JOIN users u ON b.created_by = u.id
             ORDER BY b.created_at DESC
             LIMIT :limit OFFSET :offset",
            ['limit' => $limit, 'offset' => $offset]
        );
    }

    public function countBackups(): int
    {
        return (int)$this->fetchColumn("SELECT COUNT(*) FROM archive.db_backups");
    }

    /**
     * Get a single backup record (with creator username).
     *
     * @return array<string, mixed>|null
     */
    public function getBackup(int $id): ?array
    {
        return $this->fetchAssoc(
            "SELECT b.*, u.username AS created_by_username
             FROM archive.db_backups b
             LEFT JOIN users u ON b.created_by = u.id
             WHERE b.id = :id",
            ['id' => $id]
        );
    }

    /**
     * For a given backup, return which archive tables have rows and how many.
     *
     * @return array<int, array{table: string, label: string, row_count: int}>
     */
    public function getArchiveTables(int $backupId): array
    {
        $out = [];
        foreach (self::ARCHIVE_MAP as $source => $archive) {
            $count = (int)$this->fetchColumn(
                "SELECT COUNT(*) FROM archive.$archive WHERE backup_id = :bid",
                ['bid' => $backupId]
            );
            if ($count > 0) {
                $out[] = [
                    'table'     => $archive,
                    'label'     => $source,
                    'row_count' => $count,
                ];
            }
        }
        return $out;
    }

    /**
     * Browse archived rows from one archive table, paginated.
     *
     * @return array{rows: array<int, array<string, mixed>>, total: int}
     */
    public function browseArchive(string $archiveTable, int $backupId, int $page, int $perPage): array
    {
        if (!in_array($archiveTable, self::ARCHIVE_MAP, true)) {
            throw new \InvalidArgumentException("Unknown archive table: $archiveTable");
        }
        $offset = max(0, ($page - 1) * $perPage);
        $total = (int)$this->fetchColumn(
            "SELECT COUNT(*) FROM archive.$archiveTable WHERE backup_id = :bid",
            ['bid' => $backupId]
        );
        $rows = $this->fetchAllAssoc(
            "SELECT * FROM archive.$archiveTable WHERE backup_id = :bid
             ORDER BY id ASC
             LIMIT :limit OFFSET :offset",
            ['bid' => $backupId, 'limit' => $perPage, 'offset' => $offset]
        );
        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Total rows archived for a backup (across all archive tables).
     */
    public function totalArchivedRows(int $backupId): int
    {
        $total = 0;
        foreach (self::ARCHIVE_MAP as $source => $archive) {
            $total += (int)$this->fetchColumn(
                "SELECT COUNT(*) FROM archive.$archive WHERE backup_id = :bid",
                ['bid' => $backupId]
            );
        }
        return $total;
    }

    /**
     * Get the ordered column names of a table (excluding any backup_id if present).
     *
     * @return string[]
     */
    private function getTableColumns(string $table): array
    {
        $rows = $this->fetchAllAssoc(
            "SELECT column_name FROM information_schema.columns
             WHERE table_name = :t
               AND table_schema = 'public'
               AND column_name <> 'backup_id'
             ORDER BY ordinal_position",
            ['t' => $table]
        );
        return array_map(fn($r) => $r['column_name'], $rows);
    }
}