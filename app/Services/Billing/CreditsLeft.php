<?php

namespace App\Services\Billing;

use App\Models\Admin\BillingDetail;
use App\Models\User;

/** How long a customer's credits last with the servers they have now. */
class CreditsLeft
{
    /** Whole days, as the hourly charge counts them this month; null when that says nothing. */
    public function days(User $user): ?int
    {
        // Postpaid: the credits go below zero until the bill comes, so they have no end.
        if ((float) $user->credits <= 0 || BillingDetail::query()->value('billing_mode') !== 'prepaid') {
            return null;
        }

        $monthly = (float) $user->subscriptions()->where('type', 'hourly')->whereHas('server')->sum('monthly_price');

        return $monthly > 0 ? (int) floor((float) $user->credits * now()->daysInMonth / $monthly) : null;
    }
}
