<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Mail\BalanceReminder;
use App\Mail\BookingCancelled;
use App\Mail\BookingEmailData;
use App\Models\Booking;
use App\Support\TestAccounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Step 63: deposit bookings with a balance still to pay (Booking::scopeBalanceDue()), run once a day by
 * bookings:balance-reminders (09:00 Cairo).
 *
 *   reminders  config cruise.deposit.reminder_days (7, 3) days before bookings.balance_due_date, counted in Cairo:
 *              the guest gets App\Mail\BalanceReminder (and the team a copy). A run that was missed catches up with
 *              the nearest reminder only (2 days before: the 3-day one, never the 7-day one after it).
 *   cancelled  the due date (60 days before departure) has passed and the balance is still not paid in full: the
 *              booking is cancelled, its cabins go back on sale, the money received is kept (deposit policy, no
 *              refund), the guest gets App\Mail\BookingCancelled (reason "balance") and the team a notice. A booking
 *              staff restored after its due date is left alone: restoring it was their decision.
 *
 * Payments are recorded by staff in Admin → Bookings; recording the balance before the run keeps the booking.
 * bookings.balance_reminders keeps the reminders sent ("7", "3"), so nothing goes out twice.
 */
class BalanceReminders
{
    /** @return array{reminded: list<string>, cancelled: list<string>} the references reminded / cancelled */
    public function run(): array
    {
        $done = ['reminded' => [], 'cancelled' => []];
        $steps = collect(config('cruise.deposit.reminder_days', [7, 3]))->map(fn ($d) => (int) $d)->filter(fn ($d) => $d >= 0)->sort()->values();

        $bookings = Booking::query()->balanceDue()->whereNotNull('balance_due_date')
            ->with(BookingEmailData::RELATIONS)->orderBy('balance_due_date')->get();

        foreach ($bookings as $booking) {
            $days = $booking->daysUntilBalanceDue();
            $sent = array_map('strval', (array) $booking->balance_reminders);

            if ($days < 0) {
                // Restored by staff after its due date: they chose to keep it
                if ($booking->restored_at && $booking->restored_at->copy()->setTimezone(config('cruise.hold_timezone'))->toDateString() > $booking->balance_due_date->toDateString()) {
                    continue;
                }
                if ($cancelled = $this->cancel($booking)) {
                    $done['cancelled'][] = $cancelled->reference;
                }

                continue;
            }

            // The reminders this booking is now within; the nearest one is sent, the earlier ones are skipped
            $within = $steps->filter(fn (int $step) => $days <= $step)->values();
            if ($within->isEmpty() || in_array((string) $within->first(), $sent, true)) {
                continue;
            }
            if (! $this->toGuest($booking, $days)) {
                continue;
            }
            $this->toTeam($booking, $days);
            $this->mark($booking, $within->map(fn ($s) => (string) $s)->all(),
                "Balance reminder sent to the guest: {$days} day(s) before the due date (".$booking->balance_due_date->format('j M Y').').');
            $done['reminded'][] = $booking->reference;
        }

        return $done;
    }

    /**
     * Cancel a deposit booking whose balance date has passed, under a lock (a payment may have been recorded since the
     * list was read: then it is no longer due, or a restore happened). Emails after the transaction.
     */
    private function cancel(Booking $booking): ?Booking
    {
        $cancelled = DB::transaction(function () use ($booking) {
            $locked = Booking::query()->balanceDue()->lockForUpdate()->find($booking->id);
            if (! $locked || ! $locked->balanceDatePassed()) {
                return null;
            }
            $money = fn ($usd) => config('cruise.currency_symbol').number_format((float) $usd, 2);
            $note = '['.now()->format('j M Y, H:i').'] Cancelled automatically: the balance of '.$money($locked->amountDue())
                .' was not paid by '.$locked->balance_due_date->format('j M Y').' (60 days before departure). '
                .$money($locked->amount_paid).' received is kept under the deposit policy (no refund). The guest and the team were emailed.';
            $locked->forceFill([
                'status' => BookingStatus::Cancelled,
                'cancelled_at' => now(),
                'admin_notes' => trim(($locked->admin_notes ? $locked->admin_notes."\n" : '').$note),
            ])->save();
            $locked->syncPaymentTotals();

            return $locked;
        });
        if (! $cancelled) {
            return null;
        }
        $cancelled->load(BookingEmailData::RELATIONS);

        try {
            Mail::to($cancelled->contact_email)->send(new BookingCancelled($cancelled, reason: 'balance'));
        } catch (Throwable $e) {
            report($e);
        }
        $this->toTeam($cancelled, max(0, (int) -$cancelled->daysUntilBalanceDue()), overdue: true);

        return $cancelled;
    }

    private function toGuest(Booking $booking, int $days): bool
    {
        try {
            Mail::to($booking->contact_email)->send(new BalanceReminder($booking, $days));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function toTeam(Booking $booking, int $days, bool $overdue = false): void
    {
        try {
            if ($team = TestAccounts::teamEmail($booking)) {
                Mail::to($team)->send(new BalanceReminder($booking, $days, team: true, overdue: $overdue));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @param list<string> $keys */
    private function mark(Booking $booking, array $keys, string $note): void
    {
        $booking->forceFill([
            'balance_reminders' => array_values(array_unique([...array_map('strval', (array) $booking->balance_reminders), ...$keys])),
            'admin_notes' => trim(($booking->admin_notes ? $booking->admin_notes."\n" : '').'['.now()->format('j M Y, H:i').'] '.$note),
        ])->save();
    }
}

