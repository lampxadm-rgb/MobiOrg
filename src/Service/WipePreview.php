<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\WipeOperation;

/**
 * Immutable DTO returned by WipeService::preview().
 *
 * @phpstan-type SummaryEntry array{table: string, count: int}
 * @phpstan-type AccountEntry array<string, mixed>
 */
final class WipePreview
{
    /**
     * @param WipeOperation                $operation
     * @param array<string,int>           $summaries        table/label => row count
     * @param array<AccountEntry>          $affectedAccounts  accounts/balances that will be reset (empty if n/a)
     * @param array<string,mixed>          $options           op-specific options snapshot
     * @param string|null                  $notes             human-readable explanation
     */
    public function __construct(
        public readonly WipeOperation $operation,
        public readonly array $summaries = [],
        public readonly array $affectedAccounts = [],
        public readonly array $options = [],
        public readonly ?string $notes = null,
    ) {}
}