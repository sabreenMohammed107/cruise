<?php

namespace App\Enums;

/** When a promo code works (App\Models\PromoCode::windowAt()), in Africa/Cairo time. */
enum PromoSchedule: string
{
    /** From starts_at to ends_at (either may be empty: open-ended). */
    case OneTime = 'one_time';

    /** Every week on recurring_days, daily_start_time → daily_end_time, between valid_from and valid_until. */
    case RecurringWeekly = 'recurring_weekly';
}
