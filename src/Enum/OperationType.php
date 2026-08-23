<?php

namespace App\Enum;

enum OperationType: string
{
    case FUNDS_TRANSFER = 'FUNDS_TRANSFER';
    case EXPENSE = 'EXPENSE';
    case DONATION = 'DONATION';
    case INCOME = 'INCOME';
    case SALARY_PAYMENT = 'SALARY_PAYMENT';
    case ADMIN_ADJUSTMENT = 'ADMIN_ADJUSTMENT';

    case ASSET_DONATION = 'ASSET_DONATION';
    case ASSET_TRANSFER = 'ASSET_TRANSFER';
    case ASSET_REQUEST = 'ASSET_REQUEST';
    case ASSET_ADDITION = 'ASSET_ADDITION';
    case ASSET_REMOVAL = 'ASSET_REMOVAL';
    case ASSET_PURCHASE = 'ASSET_PURCHASE';
    case CROSS_ORG_PURCHASE = 'CROSS_ORG_PURCHASE';
    case CROSS_ORG_SALE = 'CROSS_ORG_SALE';

    case EVENT = 'EVENT';
    case EVENT_PAYMENT = 'EVENT_PAYMENT';

    // Wipe / periodic close
    case OPENING_BALANCE = 'OPENING_BALANCE';

    public function label(): string
    {
        return trans('operations.type_labels.' . strtolower($this->value));
    }

    /**
     * @return string[]
     */
    public static function getBankTypes(): array
    {
        return [
            self::FUNDS_TRANSFER->value,
            self::EXPENSE->value,
            self::DONATION->value,
            self::INCOME->value,
            self::SALARY_PAYMENT->value,
            self::ADMIN_ADJUSTMENT->value,
            self::EVENT->value,
            self::EVENT_PAYMENT->value,
            self::OPENING_BALANCE->value,
        ];
    }

    /**
     * @return string[]
     */
    public static function getAssetTypes(): array
    {
        return [
            self::ASSET_DONATION->value,
            self::ASSET_TRANSFER->value,
            self::ASSET_REQUEST->value,
            self::ASSET_ADDITION->value,
            self::ASSET_REMOVAL->value,
            self::CROSS_ORG_PURCHASE->value,
            self::CROSS_ORG_SALE->value,
            self::ASSET_PURCHASE->value,
            self::EVENT->value,
        ];
    }
}