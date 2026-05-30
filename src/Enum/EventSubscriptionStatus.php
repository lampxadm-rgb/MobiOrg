<?php

namespace App\Enum;

enum EventSubscriptionStatus: string
{
    case ACCEPTED = 'accepted';
    case MAYBE = 'maybe';
    case DECLINED = 'declined';
    case REMOVED = 'removed';

    public function label(): string
    {
        return trans('events.subscription_status.' . strtolower($this->value));
    }
}