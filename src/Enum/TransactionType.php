<?php

namespace App\Enum;

enum TransactionType: string
{
    case DONATION = 'DONATION';
    case PAYOUT = 'PAYOUT';
    case SALARY_PAYOUT = 'SALARY_PAYOUT';
    case EVENT = 'EVENT';
    case EVENT_OUTGO = 'EVENT_OUTGO';
    case EVENT_PROFIT = 'EVENT_PROFIT';
    case EVENT_PAYOUT = 'EVENT_PAYOUT';
    case EVENT_WITHHOLDING = 'EVENT_WITHHOLDING';
    case TRANSFER = 'TRANSFER';
    case OUTGO = 'OUTGO';
    case ADJUSTMENT = 'ADJUSTMENT';
    case ASSET_PURCHASE = 'ASSET_PURCHASE';
    case CROSS_ORG_SALE = 'CROSS_ORG_SALE';

    // Wipe / periodic close
    case WIPE_AUEC = 'WIPE_AUEC';
    case OPENING_BALANCE = 'OPENING_BALANCE';

    public function label(): string
    {
        return trans('bank.transaction_type.' . strtolower($this->value));
    }
}
