<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Deposit booking rules (step 63), config cruise.deposit:
 *
 *   eligible        the sailing departs more than min_days (90) days after today, counted in Cairo time
 *                   (config cruise.hold_timezone) on dates only: departure date − today's Cairo date > 90
 *   deposit         percentage (15) % of the booking's net total (after offers, promo code and port taxes), to the
 *                   cent, in USD like every amount stored (the guest sees it in the currency they booked in)
 *   remaining       net total − deposit
 *   balance due     departure date − balance_days (60) days
 *
 * One place for the rules: the checkout (ConfirmBookingRequest, BookingService, SC_DATA.deposit for booking.js),
 * the booking (Booking::syncPaymentTotals() for "overdue") and the daily reminders (bookings:balance-reminders).
 */
class DepositPlan
{
    public function percentage(): float
    {
        return max(0.0, min(100.0, (float) config('cruise.deposit.percentage')));
    }

    /** The deposit option is on at all (a percentage between 0 and 100). */
    public function enabled(): bool
    {
        $p = $this->percentage();

        return $p > 0 && $p < 100;
    }

    public function minDays(): int
    {
        return (int) config('cruise.deposit.min_days', 90);
    }

    public function balanceDays(): int
    {
        return (int) config('cruise.deposit.balance_days', 60);
    }

    /** Today's date in Cairo, at 00:00 (the app's own timezone may differ). */
    public static function today(?\DateTimeInterface $at = null): CarbonImmutable
    {
        $date = CarbonImmutable::instance($at ?? now())->setTimezone(config('cruise.hold_timezone', 'Africa/Cairo'))->toDateString();

        return CarbonImmutable::parse($date);
    }

    /** Whole days from today (Cairo) to the departure date: 91 for a sailing 91 days away, 0 on the day itself. */
    public function daysUntil(CarbonInterface|string $departure, ?\DateTimeInterface $at = null): int
    {
        $departure = CarbonImmutable::parse(is_string($departure) ? $departure : $departure->toDateString());

        return (int) round(self::today($at)->diffInDays($departure, false));
    }

    /** The guest may choose the deposit: the option is on and departure is more than min_days days away. */
    public function isEligible(CarbonInterface|string $departure, ?\DateTimeInterface $at = null): bool
    {
        return $this->enabled() && $this->daysUntil($departure, $at) > $this->minDays();
    }

    public function balanceDueDate(CarbonInterface|string $departure): CarbonImmutable
    {
        return CarbonImmutable::parse(is_string($departure) ? $departure : $departure->toDateString())->subDays($this->balanceDays());
    }

    /** The deposit of a net total (USD), to the cent. */
    public function depositFor(float|int|string $total): float
    {
        return round((float) $total * $this->percentage() / 100, 2);
    }

    /**
     * The booking columns of a plan, for BookingService::confirm(): payment_plan, deposit_percentage,
     * deposit_amount, remaining_amount and balance_due_date.
     */
    public function columns(bool $deposit, float $total, CarbonInterface $departure): array
    {
        return $deposit ? [
            'payment_plan' => \App\Enums\PaymentPlan::Deposit,
            'deposit_percentage' => $this->percentage(),
            'deposit_amount' => $this->depositFor($total),
            'remaining_amount' => round($total, 2),
            'balance_due_date' => $this->balanceDueDate($departure)->toDateString(),
        ] : [
            'payment_plan' => \App\Enums\PaymentPlan::Full,
            'deposit_percentage' => null,
            'deposit_amount' => null,
            'remaining_amount' => round($total, 2),
            'balance_due_date' => null,
        ];
    }

    /** SC_DATA.deposit (booking.js): the rules, and today in Cairo so the page counts the days the same way. */
    public function toScript(): array
    {
        return [
            'enabled' => $this->enabled(),
            'percentage' => $this->percentage(),
            'minDays' => $this->minDays(),
            'balanceDays' => $this->balanceDays(),
            'today' => self::today()->toDateString(),
        ];
    }
}
