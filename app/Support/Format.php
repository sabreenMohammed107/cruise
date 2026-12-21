<?php

namespace App\Support;

use App\Enums\AgentRequestStatus;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\SailingStatus;
use App\Models\Booking;
use DateTimeInterface;

/**
 * Display helpers for Blade (admin panel). Money matches SC.money() in core.js: "$2,310".
 */
final class Format
{
    public static function money(float|int|string|null $amount, int $decimals = 0): string
    {
        $amount = (float) $amount;

        return ($amount < 0 ? '−' : '').config('cruise.currency_symbol').number_format(abs($amount), $decimals);
    }

    public static function date(?DateTimeInterface $date, string $format = 'j M Y'): string
    {
        return $date ? $date->format($format) : '—';
    }

    /**
     * [tag class, label] for a status badge. A booking shows where it stands (Booking::stage()): New while nothing
     * is paid, Pending balance while part paid, Confirmed once paid in full, or Cancelled; its status alone is
     * "confirmed" for all but Cancelled.
     */
    public static function badge(Booking|BookingStatus|PaymentStatus|SailingStatus|AgentRequestStatus $status): array
    {
        if ($status instanceof Booking) {
            return match ($status->stage()) {
                'new' => ['tag-sun', 'New'],
                'part_paid' => ['tag-ocean', 'Pending balance'],
                'confirmed' => ['tag-lagoon', 'Confirmed'],
                default => ['tag-sun', 'Cancelled'],
            };
        }

        return match ($status) {
            AgentRequestStatus::Pending => ['tag-sun', 'Pending'],
            AgentRequestStatus::Reviewing => ['tag-ocean', 'Under review'],
            AgentRequestStatus::Accepted => ['tag-lagoon', 'Accepted'],
            AgentRequestStatus::Rejected => ['bg-[#FDF0F0] text-[#8E1F1F]', 'Rejected'],
            BookingStatus::Confirmed => ['tag-lagoon', 'Confirmed'],
            BookingStatus::Cancelled => ['tag-sun', 'Cancelled'],
            PaymentStatus::Unpaid => ['tag-sun', 'Unpaid'],
            PaymentStatus::Partial => ['tag-sun', 'Part paid'],
            // Step 63, deposit bookings
            PaymentStatus::DepositPaid => ['tag-ocean', 'Deposit paid ('.rtrim(rtrim(number_format((float) config('cruise.deposit.percentage'), 2), '0'), '.').'%)'],
            PaymentStatus::Overdue => ['bg-[#FDF0F0] text-[#8E1F1F]', 'Balance overdue'],
            PaymentStatus::Paid => ['tag-lagoon', __('admin_payments.paid_in_full')], // step 46
            PaymentStatus::Refunded => ['tag-ocean', 'Refunded'],
            SailingStatus::Open => ['tag-lagoon', 'Open'],
            SailingStatus::Closed => ['tag-ocean', 'Closed'],
            SailingStatus::Cancelled => ['tag-sun', 'Cancelled'],
        };
    }

    public static function guests(int $adults, int $children, int $infants): string
    {
        return collect([
            $adults ? $adults.' '.($adults === 1 ? 'adult' : 'adults') : null,
            $children ? $children.' '.($children === 1 ? 'child' : 'children') : null,
            $infants ? $infants.' '.($infants === 1 ? 'infant' : 'infants') : null,
        ])->filter()->join(' + ');
    }
}
