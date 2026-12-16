<?php

namespace App\Enums;

/**
 * bookings.payment_status, kept by Booking::syncPaymentTotals() from the recorded payments:
 *   unpaid        nothing received
 *   partial       something received, less than what the plan asks for now (full plan: less than the total;
 *                 deposit plan: less than the deposit)
 *   deposit_paid  deposit plan: the deposit (config cruise.deposit.percentage) or more received, the balance still
 *                 due by bookings.balance_due_date (step 63)
 *   overdue       deposit plan: balance_due_date has passed and the balance is still due (step 63)
 *   paid          paid in full
 *   refunded      refunded (fully, or a cancelled booking refunded minus its penalty)
 */
enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Partial = 'partial';
    case DepositPaid = 'deposit_paid';
    case Overdue = 'overdue';
    case Paid = 'paid';
    case Refunded = 'refunded';

    /** Something is still to be collected on a confirmed booking with these (admin follow-up, reports). */
    public static function awaiting(): array
    {
        return [self::Unpaid, self::Partial, self::DepositPaid, self::Overdue];
    }
}
