<?php

namespace App\Enums;

/**
 * How the guest chose to pay at checkout (bookings.payment_plan, step 63):
 *   full     the whole total (the only plan for sailings 90 days away or less)
 *   deposit  config cruise.deposit.percentage (15%) now, which fixes the price; the balance by
 *            bookings.balance_due_date (60 days before departure). Offered only when departure is more than
 *            config cruise.deposit.min_days (90) days away, Cairo time (App\Services\DepositPlan).
 */
enum PaymentPlan: string
{
    case Full = 'full';
    case Deposit = 'deposit';
}
