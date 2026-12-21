<?php

namespace App\Services;

use App\Enums\AdminDiscountType;
use App\Enums\BookingStatus;
use App\Enums\PaymentType;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Money recorded on a booking after it was made, from Admin → Bookings (step 46). The booking is the invoice:
 *
 *   total before discount  = the price at booking (after offers and promo code) = grand_total + admin_discount_amount
 *   net total              = total before discount − admin discount             = grand_total
 *   received               = payments − refunds                                 = amount_paid
 *   still due              = net total − received                               (Booking::amountDue())
 *
 * Every change runs in a transaction with the booking row locked (SELECT … FOR UPDATE), and checks the amounts
 * again on the locked row: two staff members recording at the same moment can never take more than the net total,
 * nor give a discount below what was already received. payment_status (unpaid / partial / paid / refunded) follows
 * after each change (Booking::syncPaymentTotals()).
 */
class BookingPayments
{
    /**
     * Record a payment or a refund. A payment is at most what is still due (refused once paid in full); a refund at
     * most what was received. Nothing is recorded once the sailing has departed (today or earlier, as for restoring):
     * no payment, no refund, and what is still due stays overdue. The one exception is a late payment an admin
     * accepted with "Accept a late payment" on the form ($latePayment, gate late-payments): marked after_departure,
     * with a line in the team notes.
     *
     * @param  array{type: string, method: string, amount: float|string, reference?: ?string, notes?: ?string, received_at: string}  $data
     * @param  list<array{path: string, name: string}>  $receipts  files already stored (PaymentReceipt::store())
     *
     * @throws ValidationException on "amount" when it is over the limit, or the sailing has departed
     */
    public function record(Booking $booking, array $data, User $staff, array $receipts = [], bool $latePayment = false): Payment
    {
        return DB::transaction(function () use ($booking, $data, $staff, $receipts, $latePayment) {
            $locked = $this->lock($booking);
            $amount = self::cents($data['amount']);
            $sailing = $locked->sailing;
            $late = false;

            if ($amount <= 0) {
                $this->fail('amount', __('admin_payments.errors.amount_positive'));
            }
            if ($sailing && $sailing->hasDeparted()) {
                $date = $sailing->departure_date?->format('j M Y') ?? '—';
                if ($data['type'] === PaymentType::Refund->value || ! $latePayment || ! $staff->can('late-payments')) {
                    $this->fail('amount', __('admin_payments.errors.departed', ['date' => $date]));
                }
                $late = true;
            }
            if ($data['type'] === PaymentType::Refund->value) {
                $received = self::cents($locked->amount_paid);
                if ($amount > $received) {
                    $this->fail('amount', $received > 0
                        ? __('admin_payments.errors.refund_too_much', ['max' => self::money($received)])
                        : __('admin_payments.errors.refund_nothing'));
                }
            } else {
                $due = $locked->amountDue();
                if ($due <= 0) {
                    $this->fail('amount', __('admin_payments.errors.paid_in_full', ['total' => self::money($locked->grand_total)]));
                }
                if ($amount > $due) {
                    $this->fail('amount', __('admin_payments.errors.payment_too_much', ['amount' => self::money($amount), 'max' => self::money($due)]));
                }
            }

            $payment = $locked->payments()->create(['amount' => $amount] + $data + [
                'currency' => $locked->currency,
                'recorded_by' => $staff->id,
                'after_departure' => $late,
            ]);
            $payment->receipts()->createMany($receipts);
            if ($late) {
                $line = __('admin_payments.note_late', [
                    'when' => now()->format('j M Y, H:i'), 'who' => self::who($staff), 'amount' => self::money($amount), 'date' => $date,
                ]).(filled($data['notes'] ?? null) ? ' — '.$data['notes'] : '');
                $locked->forceFill(['admin_notes' => self::appendNote($locked->admin_notes, $line)])->save();
            }
            $locked->syncPaymentTotals();
            $booking->setRawAttributes($locked->getAttributes(), true);

            return $payment;
        });
    }

    /**
     * Give or change the admin discount: a fixed USD amount, or a percent of the total before discount. Refused
     * when it takes the whole total (cancel the booking instead), when the net total would fall below what was already
     * received (refund the difference first), and on a cancelled booking. Leaves a line in the team notes.
     *
     * @throws ValidationException on "discount_value" / "discount_type"
     */
    public function applyDiscount(Booking $booking, AdminDiscountType $type, float $value, string $reason, User $staff): void
    {
        DB::transaction(function () use ($booking, $type, $value, $reason, $staff) {
            $locked = $this->lock($booking);
            if ($locked->status === BookingStatus::Cancelled) {
                $this->fail('discount_value', __('admin_payments.errors.discount_cancelled'));
            }

            $base = $locked->totalBeforeAdminDiscount();
            $amount = self::discountAmount($base, $type, $value);
            if ($type === AdminDiscountType::Percentage && $value > 100) {
                $this->fail('discount_value', __('admin_payments.errors.percent_max'));
            }
            if ($amount <= 0) {
                $this->fail('discount_value', __('admin_payments.errors.discount_positive'));
            }
            if ($amount >= $base) {
                $this->fail('discount_value', __('admin_payments.errors.discount_too_much', ['total' => self::money($base)]));
            }
            $net = self::cents($base - $amount);
            $received = self::cents($locked->amount_paid);
            if ($net < $received) {
                $this->fail('discount_value', __('admin_payments.errors.below_received', [
                    'net' => self::money($net), 'received' => self::money($received), 'max' => self::money($base - $received),
                ]));
            }

            $label = $type === AdminDiscountType::Percentage ? self::number($value).'%' : self::money($value);
            $note = __('admin_payments.note_set', [
                'when' => now()->format('j M Y, H:i'), 'who' => self::who($staff), 'label' => $label,
                'amount' => self::money($amount), 'base' => self::money($base), 'net' => self::money($net), 'reason' => $reason,
            ]);
            $locked->forceFill([
                'admin_discount_type' => $type,
                'admin_discount_value' => $value,
                'admin_discount_amount' => $amount,
                'admin_discount_reason' => $reason,
                'admin_discounted_by' => $staff->id,
                'admin_discounted_at' => now(),
                'grand_total' => $net,
                'admin_notes' => self::appendNote($locked->admin_notes, $note),
            ]);
            // Deposit plan with nothing paid yet (step 63): the deposit follows the new net total
            $locked->refreshDeposit();
            $locked->save();
            $locked->syncPaymentTotals();
            $booking->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /** Take the admin discount off: the net total goes back to the total before it. */
    public function removeDiscount(Booking $booking, User $staff): void
    {
        DB::transaction(function () use ($booking, $staff) {
            $locked = $this->lock($booking);
            if (! $locked->hasAdminDiscount()) {
                return;
            }
            $base = $locked->totalBeforeAdminDiscount();
            $note = __('admin_payments.note_removed', [
                'when' => now()->format('j M Y, H:i'), 'who' => self::who($staff),
                'amount' => self::money($locked->admin_discount_amount), 'base' => self::money($base),
            ]);
            $locked->forceFill([
                'admin_discount_type' => null,
                'admin_discount_value' => null,
                'admin_discount_amount' => 0,
                'admin_discount_reason' => null,
                'admin_discounted_by' => null,
                'admin_discounted_at' => null,
                'grand_total' => $base,
                'admin_notes' => self::appendNote($locked->admin_notes, $note),
            ]);
            // Deposit plan with nothing paid yet (step 63): the deposit follows the new net total
            $locked->refreshDeposit();
            $locked->save();
            $locked->syncPaymentTotals();
            $booking->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * What the discount takes off a total: a percent of it rounded to the cent, or the fixed amount. Same as the live
     * preview in admin/bookings/show.blade.php.
     */
    public static function discountAmount(float $base, AdminDiscountType $type, float $value): float
    {
        return self::cents($type === AdminDiscountType::Percentage ? $base * $value / 100 : $value);
    }

    public static function cents(float|int|string|null $n): float
    {
        return round((float) $n, 2);
    }

    /** The booking row again, locked until the transaction ends. */
    private function lock(Booking $booking): Booking
    {
        return Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function money(float|int|string|null $usd): string
    {
        return config('cruise.currency_symbol').number_format((float) $usd, 2);
    }

    private static function number(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2), '0'), '.');
    }

    /** The hidden super admin is not named (as on payments and restores). */
    private static function who(User $staff): string
    {
        return $staff->isSuperAdmin() ? __('admin_payments.an_administrator') : $staff->name;
    }

    private static function appendNote(?string $notes, string $line): string
    {
        return trim(($notes ? $notes."\n" : '').$line);
    }
}
