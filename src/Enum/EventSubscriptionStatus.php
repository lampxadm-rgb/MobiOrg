<?php

namespace App\Enum;

enum EventSubscriptionStatus: string
{
    case ACCEPTED = 'ACCEPTED';
    case MAYBE = 'MAYBE';
    case DECLINED = 'DECLINED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return trans('events.subscription_status.' . strtolower($this->value));
    }
}