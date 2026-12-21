<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Exceptions\OnlinePaymentException;
use App\Mail\PaymentReceived;
use App\Models\Booking;
use App\Models\OnlinePayment;
use App\Support\TestAccounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Paying a booking online through EasyKash (step 63).
 *
 *   start()     what is due now (Booking::amountPayableNow(): the deposit, the balance or the full total) becomes an
 *               OnlinePayment row and an EasyKash page in the currency the guest booked in; the guest is sent there
 *   complete()  EasyKash confirmed it (signed callback, or the inquiry when the guest comes back): the payment is
 *               recorded on the booking (method "online", in USD like every payment), the totals and payment status
 *               follow (Booking::syncPaymentTotals(): a deposit makes it "deposit_paid" and ends the 24-hour hold,
 *               since only bookings with nothing paid are cancelled), and the guest and the team are emailed
 *
 * Every confirmation runs under a lock on the OnlinePayment row, so the callback and the guest's return arriving at
 * the same moment record it once. Money EasyKash took is always recorded, even on a booking cancelled or paid
 * since: the team notes say so, for a refund or a restore.
 */
class OnlinePayments
{
    public function __construct(private EasyKash $easyKash) {}

    public function enabled(): bool
    {
        return $this->easyKash->enabled();
    }

    /**
     * @throws OnlinePaymentException nothing_due, cancelled, unavailable (off, or EasyKash refused / unreachable)
     */
    public function start(Booking $booking): OnlinePayment
    {
        if (! $this->enabled()) {
            throw new OnlinePaymentException('unavailable');
        }
        $booking->refresh();
        if ($booking->status === BookingStatus::Cancelled) {
            throw new OnlinePaymentException('cancelled');
        }
        $amount = $booking->amountPayableNow();
        if ($amount <= 0) {
            throw new OnlinePaymentException('nothing_due');
        }

        // The balance in full: the same amount the voucher shows as "Remaining balance" (Booking::dueCharge())
        $charge = $booking->payableCharge();
        $attempt = $booking->onlinePayments()->create([
            'provider' => 'easykash',
            'purpose' => $booking->paymentPurposeNow(),
            'amount' => $amount,
            'charge_amount' => $charge['amount'],
            'charge_currency' => $charge['currency'],
            'status' => OnlinePayment::PENDING,
        ]);
        // Unique, and the same shape whatever the booking: the prefix (staging / live) and the row's number
        $attempt->forceFill(['customer_reference' => config('services.easykash.reference_prefix').(100000 + $attempt->id)])->save();

        $guest = $booking->loadMissing('travellers')->primaryTraveller();
        try {
            $url = $this->easyKash->createLink([
                'amount' => (float) $charge['amount'],
                'currency' => $charge['currency'],
                'name' => $guest ? trim($guest->first_name.' '.$guest->last_name) : $booking->contact_email,
                'email' => $booking->contact_email,
                'mobile' => trim($booking->contact_dial).preg_replace('/\D+/', '', (string) $booking->contact_phone),
                // EasyKash adds ?status=…&customerReference=… to it
                'redirectUrl' => route('booking.payment.return', $booking),
                'customerReference' => $attempt->customer_reference,
            ]);
        } catch (Throwable $e) {
            report($e);
            $attempt->forceFill(['status' => OnlinePayment::FAILED, 'payload' => ['error' => mb_substr($e->getMessage(), 0, 500)]])->save();

            throw new OnlinePaymentException('unavailable', $e);
        }

        $attempt->forceFill(['redirect_url' => $url])->save();

        return $attempt;
    }

    /**
     * The signed callback from EasyKash. Returns the HTTP status to answer with: 403 bad signature, 404 unknown
     * reference, 200 otherwise (also for a payment already recorded, so EasyKash stops sending it).
     */
    public function handleCallback(array $payload): int
    {
        if (! $this->easyKash->verify($payload)) {
            Log::warning('EasyKash callback with a bad signature', ['customerReference' => $payload['customerReference'] ?? null]);

            return 403;
        }
        $attempt = OnlinePayment::where('customer_reference', (string) ($payload['customerReference'] ?? ''))->first();
        if (! $attempt) {
            Log::warning('EasyKash callback for an unknown customerReference', ['customerReference' => $payload['customerReference'] ?? null]);

            return 404;
        }
        if (strtoupper((string) ($payload['status'] ?? '')) === 'PAID') {
            $this->complete($attempt, $payload, 'callback');
        }

        return 200;
    }

    /**
     * Asks EasyKash where a pending attempt stands (the guest is back from its page): PAID → complete(); FAILED,
     * EXPIRED, CANCELED → failed. Anything else (NEW: a cash voucher not paid yet, or no answer) stays pending, and
     * the callback completes it later.
     */
    public function refresh(OnlinePayment $attempt): OnlinePayment
    {
        if (! $attempt->isPending() || ! $attempt->customer_reference || ! $this->enabled()) {
            return $attempt;
        }
        $answer = $this->easyKash->inquire($attempt->customer_reference);
        $status = strtoupper((string) ($answer['status'] ?? ''));

        if ($status === 'PAID') {
            $this->complete($attempt, $answer, 'inquiry');
        } elseif (in_array($status, ['FAILED', 'EXPIRED', 'CANCELED', 'CANCELLED'], true)) {
            OnlinePayment::whereKey($attempt->id)->where('status', OnlinePayment::PENDING)
                ->update(['status' => OnlinePayment::FAILED, 'payload' => json_encode($answer)]);
        }

        return $attempt->refresh();
    }

    /**
     * Record a payment EasyKash confirmed. True when it was recorded now; false when it already was.
     *
     * @param  array<string, mixed>  $data  the callback or inquiry answer (Amount, PaymentMethod, easykashRef, …)
     */
    public function complete(OnlinePayment $attempt, array $data, string $source): bool
    {
        $booking = DB::transaction(function () use ($attempt, $data, $source) {
            $locked = OnlinePayment::query()->whereKey($attempt->id)->lockForUpdate()->first();
            if (! $locked || $locked->isPaid()) {
                return null;
            }
            $booking = Booking::query()->whereKey($locked->booking_id)->lockForUpdate()->firstOrFail();

            $reported = isset($data['Amount']) ? (float) $data['Amount'] : null;
            $chargeText = $locked->charge_currency.' '.number_format((float) $locked->charge_amount, 2);
            $payment = $booking->payments()->create([
                'type' => PaymentType::Payment,
                'method' => PaymentMethod::Online,
                'amount' => $locked->amount,
                'currency' => $booking->currency,
                'reference' => mb_substr((string) ($data['easykashRef'] ?? $locked->customer_reference), 0, 255),
                'notes' => mb_substr(trim('EasyKash '.$locked->purpose.' payment, '.($data['PaymentMethod'] ?? 'online')
                    .". Charged {$chargeText} (ref. {$locked->customer_reference}, confirmed by {$source})."), 0, 2000),
                'received_at' => now(),
                'recorded_by' => null,
            ]);
            $booking->syncPaymentTotals();

            $locked->forceFill([
                'status' => OnlinePayment::PAID,
                'payment_id' => $payment->id,
                'paid_at' => now(),
                'provider_reference' => isset($data['easykashRef']) ? mb_substr((string) $data['easykashRef'], 0, 60) : null,
                'provider_method' => isset($data['PaymentMethod']) ? mb_substr((string) $data['PaymentMethod'], 0, 60) : null,
                'payload' => array_diff_key($data, ['signatureHash' => true]),
            ])->save();

            // The team notes: what came in, and anything to act on
            $money = fn ($usd) => config('cruise.currency_symbol').number_format((float) $usd, 2);
            $lines = ['['.now()->format('j M Y, H:i').'] Paid online via EasyKash ('.$locked->purpose.'): '.$money($locked->amount)
                .", charged {$chargeText}, ref. ".($locked->provider_reference ?? $locked->customer_reference).'.'];
            if ($reported !== null && abs($reported - (float) $locked->charge_amount) >= 1) {
                $lines[] = "EasyKash reported an amount of {$reported}, not {$chargeText}: please check it in EasyKash.";
            }
            if ($booking->status === BookingStatus::Cancelled) {
                $lines[] = 'The booking is cancelled: restore it or refund this payment.';
            }
            $over = round((float) $booking->amount_paid - (float) $booking->grand_total, 2);
            if ($over > 0) {
                $lines[] = 'Received '.$money($over).' more than the total: refund the difference.';
            }
            $booking->forceFill(['admin_notes' => trim(($booking->admin_notes ? $booking->admin_notes."\n" : '').implode(' ', $lines))])->save();

            $attempt->setRawAttributes($locked->getAttributes(), true);

            return $booking;
        });

        if (! $booking) {
            return false;
        }

        $this->sendEmails($booking, $attempt);

        return true;
    }

    /** The guest's receipt and the team's copy; a failure is reported, the payment stays recorded. */
    private function sendEmails(Booking $booking, OnlinePayment $attempt): void
    {
        try {
            $charge = $attempt->charge_currency.' '.number_format((float) $attempt->charge_amount, 2);
            Mail::to($booking->contact_email)->send(new PaymentReceived($booking, (float) $attempt->amount, $attempt->purpose, charge: $charge));
            if ($team = TestAccounts::teamEmail($booking)) {
                Mail::to($team)->send(new PaymentReceived($booking, (float) $attempt->amount, $attempt->purpose, team: true, charge: $charge));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
