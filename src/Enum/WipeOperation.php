<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Represents the distinct wipe / periodic-close operations available to
 * administrators. Mirrors the Star Citizen in-game wipe scenarios plus the
 * annual financial close.
 *
 * @see \App\Service\WipeService
 */
enum WipeOperation: string
{
    /** 1a — Reset every aUEC account balance to 0 via compensating transactions (history preserved). */
    case AUEC_GAME_WIPE = 'AUEC_GAME_WIPE';

    /** 1b — Archive + truncate bank_transactions & bank-type operations, recreate opening balances. */
    case AUEC_FINANCIAL_CLOSE = 'AUEC_FINANCIAL_CLOSE';

    /** 2a — Archive + delete all assets and asset_logs (full in-game asset wipe). */
    case ASSETS_GAME_WIPE = 'ASSETS_GAME_WIPE';

    /** 2b — Zero out all commodity assets (quantity=0, status=EMPTY); items untouched. */
    case ASSETS_COMMODITY_WIPE = 'ASSETS_COMMODITY_WIPE';

    /** 2c — Archive + truncate ASSET* operations & asset_logs, recreate init log per surviving asset. */
    case ASSETS_FINANCIAL_CLOSE = 'ASSETS_FINANCIAL_CLOSE';

    /** 3a — Archive + delete user_credits ledger rows + offset dynamic event credits. */
    case CREDITS_WIPE = 'CREDITS_WIPE';

    /** 3b — Archive + truncate user_credits & related operations; optionally carry over balances. */
    case CREDITS_FINANCIAL_CLOSE = 'CREDITS_FINANCIAL_CLOSE';

    /** 4 — Archive + delete users_vehicles rows where pledge = 0. */
    case VEHICLES_GAME_WIPE = 'VEHICLES_GAME_WIPE';

    /** 5 — Archive + truncate the events tree (events, squads, members, signups, assignments). */
    case EVENTS_FINANCIAL_CLOSE = 'EVENTS_FINANCIAL_CLOSE';

    /** 6 — Truncate user_sessions, login_security, notifications, system_logs (last two archived). */
    case SESSIONS_LOGS_CLEANUP = 'SESSIONS_LOGS_CLEANUP';

    public function label(): string
    {
        return trans('wipe.op.' . strtolower($this->value) . '.title');
    }

    public function description(): string
    {
        return trans('wipe.op.' . strtolower($this->value) . '.desc');
    }

    public function warning(): ?string
    {
        $key = 'wipe.op.' . strtolower($this->value) . '.warning';
        $text = trans($key);
        // trans() returns the key itself when missing
        return $text === $key ? null : $text;
    }

    /**
     * Whether this operation archives data into archive_* tables
     * (i.e. produces a browsable backup).
     */
    public function producesBackup(): bool
    {
        return match ($this) {
            self::AUEC_GAME_WIPE, self::ASSETS_COMMODITY_WIPE => false,
            default => true,
        };
    }

    /**
     * Operations that can be included in a coordinated annual close.
     */
    public static function annualCloseOps(): array
    {
        return [
            self::AUEC_FINANCIAL_CLOSE,
            self::ASSETS_FINANCIAL_CLOSE,
            self::CREDITS_FINANCIAL_CLOSE,
            self::EVENTS_FINANCIAL_CLOSE,
            self::SESSIONS_LOGS_CLEANUP,
        ];
    }
}