<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Lifecycle status of a db_backups record.
 */
enum BackupStatus: string
{
    case RUNNING = 'RUNNING';
    case COMPLETED = 'COMPLETED';
    case FAILED = 'FAILED';
}