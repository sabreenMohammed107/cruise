<?php

namespace Tests\Feature;

use App\Enums\PaymentPlan;
use App\Enums\PaymentStatus;
use App\Http\Controllers\BookingController;
use App\Mail\BalanceReminder;
use App\Mail\BookingConfirmed;
use App\Mail\PaymentReceived;
use App\Models\Booking;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\DepositPlan;
use App\Services\EasyKash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Step 63: deposit booking. On a sailing more than 90 days away (Cairo) the guest may pay 15% now and the balance by
 * 60 days before departure; reminders 7 and 3 days before that date; "overdue" after it. Online payment through
 * EasyKash (pay link, signed callback, inquiry on return).
 *
 * Sailing RSD-261213 departs 13 Dec 2026: 1 Sep 2026 is 103 days before (deposit offered), 14 Sep 90 days (not).
 * Its balance is due 14 Oct 2026.
 */
class DepositBookingTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const SECRET = 'test-hmac-secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-09-01 10:00:00');
        Mail::fake();
        Http::preventStrayRequests();
        // Manual rate, so EGP never calls the rate API: 1 USD = 50 EGP
        SiteSetting::create(['key' => 'currency_mode', 'value' => 'manual']);
        SiteSetting::create(['key' => 'manual_exchange_rate', 'value' => '50']);
    }

    private function payload(string $plan = 'deposit'): array
    {
        return [
            'sailing' => 'RSD-261213',
            'cabins' => [['cabin' => 'balcony', 'guests' => ['adult' => 2, 'child' => 0, 'infant' => 0], 'travellers' => [
                'adult-1' => ['first' => 'Noura', 'last' => 'Alqahtani', 'dob' => '1991-03-02', 'gender' => 'Female', 'nationality' => 'Saudi Arabia'],
                'adult-2' => ['first' => 'Khalid', 'last' => 'Alqahtani', 'dob' => '1988-07-19', 'gender' => 'Male', 'nationality' => 'Saudi Arabia'],
            ]]],
            'contact' => ['email' => 'noura@example.com', 'dial' => '+966', 'phone' => '055 123 4567'],
            'paymentPlan' => $plan,
            'agreed' => true,
        ];
    }

    private function book(string $plan = 'deposit', ?string $currency = null): Booking
    {
        $request = $currency ? $this->withSession(['currency' => $currency]) : $this;
        $ref = $request->postJson('/booking/confirm', $this->payload($plan))->assertCreated()->json('reference');

        return Booking::where('reference', $ref)->firstOrFail();
    }

    private function pay(Booking $booking, float $amount): void
    {
        Payment::create(['booking_id' => $booking->id, 'type' => 'payment', 'method' => 'bank_transfer', 'amount' => $amount, 'currency' => 'USD', 'received_at' => now()]);
        $booking->syncPaymentTotals();
    }

    private function enableEasyKash(): void
    {
        config(['services.easykash.api_key' => 'test-key', 'services.easykash.hmac_secret' => self::SECRET]);
    }

    private function signedCallback(OnlinePayment $attempt, array $override = []): array
    {
        $data = [
            'ProductCode' => 'EDV4471', 'Amount' => (string) $attempt->charge_amount, 'ProductType' => 'Direct Pay',
            'PaymentMethod' => 'Credit & Debit Card', 'BuyerName' => 'Noura', 'BuyerEmail' => 'noura@example.com',
            'BuyerMobile' => '+966551234567', 'status' => 'PAID', 'Timestamp' => (string) now()->timestamp,
            'easykashRef' => '2911105009', 'VoucherData' => 'Cruise', 'customerReference' => $attempt->customer_reference,
        ];
        $data = array_merge($data, $override);

        return $data + ['signatureHash' => EasyKash::signature($data, self::SECRET)];
    }

    /* ---------- Rules ---------- */

    public function test_the_deposit_is_offered_only_more_than_90_days_before_departure_in_cairo(): void
    {
        $plan = app(DepositPlan::class);

        $this->assertTrue($plan->isEligible('2026-12-13', now()->setDate(2026, 9, 13)));  // 91 days
        $this->assertFalse($plan->isEligible('2026-12-13', now()->setDate(2026, 9, 14))); // 90 days
        $this->assertSame('2026-10-14', $plan->balanceDueDate('2026-12-13')->toDateString());
        $this->assertSame(346.5, $plan->depositFor(2310));
        // 23:30 on 13 Sep in Riyadh is still 13 Sep in Cairo (both UTC+3 in summer): 91 days
        $this->assertSame(91, $plan->daysUntil('2026-12-13', \Carbon\Carbon::parse('2026-09-13 23:30:00', 'Asia/Riyadh')));
    }

    public function test_a_deposit_booking_saves_its_plan_and_amounts(): void
    {
        $booking = $this->book('deposit');

        $this->assertSame(PaymentPlan::Deposit, $booking->payment_plan);
        $this->assertSame('15.00', $booking->deposit_percentage);
        $this->assertEquals(round((float) $booking->grand_total * 0.15, 2), (float) $booking->deposit_amount);
        $this->assertEquals((float) $booking->grand_total, (float) $booking->remaining_amount);
        $this->assertSame('2026-10-14', $booking->balance_due_date->toDateString());
        $this->assertSame(PaymentStatus::Unpaid, $booking->payment_status);
        $this->assertNotNull($booking->hold_until, 'held 24 hours until the deposit is paid');
        $this->assertSame('deposit', $booking->paymentPurposeNow());
        $this->assertEquals((float) $booking->deposit_amount, $booking->amountPayableNow());
    }

    public function test_the_full_plan_stays_the_default(): void
    {
        $payload = $this->payload();
        unset($payload['paymentPlan']);
        $ref = $this->postJson('/booking/confirm', $payload)->assertCreated()->json('reference');
        $booking = Booking::where('reference', $ref)->first();

        $this->assertSame(PaymentPlan::Full, $booking->payment_plan);
        $this->assertNull($booking->deposit_amount);
        $this->assertNull($booking->balance_due_date);
        $this->assertSame('full', $booking->paymentPurposeNow());
    }

    public function test_the_deposit_is_refused_90_days_or_less_before_departure(): void
    {
        $this->travelTo('2026-09-14 10:00:00');

        $before = Booking::count();
        $this->postJson('/booking/confirm', $this->payload('deposit'))
            ->assertStatus(422)->assertJsonValidationErrors(['paymentPlan']);
        $this->assertSame($before, Booking::count());

        $this->postJson('/booking/confirm', $this->payload('full'))->assertCreated();
    }

    public function test_paying_the_deposit_confirms_the_booking_ends_the_hold_and_paying_the_rest_pays_it_in_full(): void
    {
        $booking = $this->book('deposit');
        $deposit = (float) $booking->deposit_amount;

        $this->pay($booking, $deposit - 10);
        $this->assertSame(PaymentStatus::Partial, $booking->fresh()->payment_status);

        $this->pay($booking, 10);
        $booking->refresh();
        $this->assertSame(PaymentStatus::DepositPaid, $booking->payment_status);
        // Deposit in, balance still due: pending, not confirmed until paid in full
        $this->assertSame('part_paid', $booking->stage());
        $this->assertNull($booking->heldUntil(), 'no more 24-hour hold once something is paid');
        $this->assertEquals(round((float) $booking->grand_total - $deposit, 2), (float) $booking->remaining_amount);
        $this->assertSame('balance', $booking->paymentPurposeNow());
        $this->assertTrue(Booking::query()->awaitingPayment()->whereKey($booking->id)->exists());

        $this->pay($booking, (float) $booking->remaining_amount);
        $booking->refresh();
        $this->assertSame(PaymentStatus::Paid, $booking->payment_status);
        $this->assertEquals(0, (float) $booking->remaining_amount);
        $this->assertSame('confirmed', $booking->stage());
    }

    public function test_my_bookings_gets_the_deposit_with_its_hold_then_the_balance_only(): void
    {
        $booking = $this->book('deposit');
        $deposit = (float) $booking->deposit_amount;
        $presenter = app(\App\Support\ScDataPresenter::class);

        // Nothing paid: the deposit within the hold (its end in Cairo time), then the balance by its due date
        $row = $presenter->booking($booking->fresh());
        $this->assertSame('new', $row['stage']);
        $this->assertSame('unpaid', $row['paymentStatus']);
        $this->assertEquals($deposit, $row['depositOutstanding']);
        $this->assertSame('2026-10-14', $row['balanceDueDate']);
        $until = $booking->fresh()->hold_until->setTimezone('Africa/Cairo');
        $this->assertSame(['hours' => (int) config('cruise.hold_hours'), 'date' => $until->toDateString(), 'time' => $until->format('H:i')], $row['hold']);

        // Deposit in: no hold, nothing left of the deposit, only the balance is still due
        $this->pay($booking, $deposit);
        $row = $presenter->booking($booking->fresh());
        $this->assertSame('deposit_paid', $row['paymentStatus']);
        $this->assertEquals(0, $row['depositOutstanding']);
        $this->assertNull($row['hold']);
        $this->assertEquals(round((float) $booking->fresh()->grand_total - $deposit, 2), $row['remaining']);

        // The card's words, both languages
        $this->assertSame('متاح دفع عربون', __('ui.card.deposit_available', [], 'ar'));
        $this->assertSame('Deposit Available', __('ui.card.deposit_available', [], 'en'));
        $this->assertSame('دفع العربون', __('site.account.schedule_deposit', [], 'ar'));
        $this->assertSame('دفع الدفعة الثانية (المتبقي)', __('site.account.schedule_balance', [], 'ar'));
    }

    public function test_the_voucher_and_email_show_the_deposit_the_balance_due_date_and_the_deposit_policy(): void
    {
        $booking = $this->book('deposit');
        $this->pay($booking, (float) $booking->deposit_amount);
        $booking->refresh();

        $this->get(BookingController::signedConfirmationUrl($booking))->assertOk()
            ->assertSee('Deposit paid · Awaiting the balance')->assertDontSee('</i> Confirmed</span>', false)
            ->assertSee('Payment summary')
            ->assertSee('Deposit (15%)')
            ->assertSee('14 Oct 2026 (60 days before departure)')
            ->assertSee('Cancellation policy for your deposit booking')
            ->assertSee('The full deposit (15%) is kept')
            ->assertSee('If the remaining balance is not paid 60 days before departure, the booking is cancelled and the deposit is kept.')
            // Online payment is off here: no Pay button, the team arranges it
            ->assertDontSee('id="pay-now"', false)
            ->assertSee('Our team will contact you to arrange payment');

        Mail::assertSent(BookingConfirmed::class, function (BookingConfirmed $mail) {
            $html = $mail->render();

            return str_contains($html, 'Your deposit plan') && str_contains($html, 'Deposit (15%)')
                && str_contains($html, '14 October 2026 (60 days before departure)')
                && str_contains($html, 'Cancellation policy for your deposit booking')
                && str_contains($html, 'No cancellation fee: the deposit is refunded in full');
        });
    }

    public function test_arabic_voucher_and_checkout_words(): void
    {
        $booking = $this->book('deposit');

        $this->withUnencryptedCookie('sc_lang', 'ar')->get(BookingController::signedConfirmationUrl($booking))->assertOk()
            ->assertSee('الملخص المالي')
            ->assertSee('العربون (15%)')
            ->assertSee('يُخصم كامل مبلغ العربون (15%)');
        $this->assertSame('ادفع عربون :percent% الآن وثبّت السعر', trans('site.booking.plan_deposit_title', [], 'ar'));
    }

    /* ---------- Reminders and overdue ---------- */

    public function test_balance_reminders_go_7_and_3_days_before_the_due_date_once_each(): void
    {
        $booking = $this->book('deposit');
        $this->pay($booking, (float) $booking->deposit_amount);

        $this->travelTo('2026-10-06 09:00:00'); // 8 days before 14 Oct
        $this->artisan('bookings:balance-reminders')->assertSuccessful();
        Mail::assertNotSent(BalanceReminder::class);

        $this->travelTo('2026-10-07 09:00:00'); // 7 days
        $this->artisan('bookings:balance-reminders')->assertSuccessful();
        $this->artisan('bookings:balance-reminders')->assertSuccessful(); // twice the same day: sent once
        Mail::assertSent(BalanceReminder::class, fn (BalanceReminder $m) => ! $m->team && $m->days === 7 && $m->hasTo('noura@example.com'));
        Mail::assertSent(BalanceReminder::class, 1 + 1); // guest + team

        $this->travelTo('2026-10-11 09:00:00'); // 3 days
        $this->artisan('bookings:balance-reminders')->assertSuccessful();
        Mail::assertSent(BalanceReminder::class, fn (BalanceReminder $m) => ! $m->team && $m->days === 3);
        Mail::assertSent(BalanceReminder::class, 4);
        $this->assertSame(['7', '3'], $booking->fresh()->balance_reminders);
        Mail::assertSent(BalanceReminder::class, fn (BalanceReminder $m) => ! $m->team
            && str_contains($m->render(), 'The remaining balance of your booking '.$m->booking->reference.' is due by 14 October 2026, 3 days from today.'));
    }

    public function test_a_missed_run_sends_only_the_nearest_reminder(): void
    {
        $booking = $this->book('deposit');
        $this->pay($booking, (float) $booking->deposit_amount);

        $this->travelTo('2026-10-12 09:00:00'); // 2 days before: never got the 7-day one
        $this->artisan('bookings:balance-reminders')->assertSuccessful();
        $this->artisan('bookings:balance-reminders')->assertSuccessful();

        Mail::assertSent(BalanceReminder::class, fn (BalanceReminder $m) => ! $m->team && $m->days === 2);
        Mail::assertSent(BalanceReminder::class, 2); // guest + team, once
    }

    public function test_after_the_due_date_an_unpaid_balance_cancels_the_booking_and_the_deposit_is_kept(): void
    {
        $booking = $this->book('deposit');
        $this->pay($booking, (float) $booking->deposit_amount);
        $paidInFull = $this->book('deposit');
        $this->pay($paidInFull, (float) $paidInFull->grand_total);

        // On the due date itself (14 Oct) the guest still has the day: nothing happens
        $this->travelTo('2026-10-14 09:00:00');
        $this->artisan('bookings:balance-reminders')->assertSuccessful();
        $this->assertSame(\App\Enums\BookingStatus::Confirmed, $booking->fresh()->status);

        $this->travelTo('2026-10-15 09:00:00');
        $this->artisan('bookings:balance-reminders')->assertSuccessful();
        $this->artisan('bookings:balance-reminders')->assertSuccessful();

        $booking->refresh();
        $this->assertSame(\App\Enums\BookingStatus::Cancelled, $booking->status);
        $this->assertNotNull($booking->cancelled_at);
        // The deposit stays received: no refund is recorded
        $this->assertEquals((float) $booking->deposit_amount, (float) $booking->amount_paid);
        $this->assertSame(0, $booking->payments()->where('type', 'refund')->count());
        $this->assertStringContainsString('Cancelled automatically: the balance of', $booking->admin_notes);
        $this->assertStringContainsString('kept under the deposit policy (no refund)', $booking->admin_notes);
        // Paid in full: untouched
        $this->assertSame(\App\Enums\BookingStatus::Confirmed, $paidInFull->fresh()->status);

        Mail::assertSent(\App\Mail\BookingCancelled::class, 1);
        Mail::assertSent(\App\Mail\BookingCancelled::class, fn ($m) => $m->reason === 'balance' && $m->hasTo('noura@example.com')
            && str_contains($m->render(), 'was due by 14 October 2026 (60 days before departure) and was not received')
            && str_contains($m->render(), 'is not refunded'));
        Mail::assertSent(BalanceReminder::class, fn (BalanceReminder $m) => $m->team && $m->overdue && $m->booking->is($booking)
            && str_contains($m->envelope()->subject, '[Cancelled · balance not paid]'));
        // The team's cancellation notice once (the 3-day reminder of the 14th, sent on the day, is separate)
        $this->assertCount(1, Mail::sent(BalanceReminder::class, fn (BalanceReminder $m) => $m->overdue));
    }

    public function test_the_balance_recorded_before_the_run_keeps_the_booking(): void
    {
        $booking = $this->book('deposit');
        $this->pay($booking, (float) $booking->deposit_amount);

        $this->travelTo('2026-10-15 08:00:00');
        $this->pay($booking, (float) $booking->fresh()->remaining_amount);
        $this->travelTo('2026-10-15 09:00:00');
        $this->artisan('bookings:balance-reminders')->assertSuccessful();

        $this->assertSame(\App\Enums\BookingStatus::Confirmed, $booking->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $booking->fresh()->payment_status);
        Mail::assertNotSent(\App\Mail\BookingCancelled::class);
    }

    public function test_a_booking_restored_by_staff_after_its_due_date_is_not_cancelled_again(): void
    {
        $booking = $this->book('deposit');
        $this->pay($booking, (float) $booking->deposit_amount);
        $this->travelTo('2026-10-15 09:00:00');
        $this->artisan('bookings:balance-reminders')->assertSuccessful();
        $this->assertSame(\App\Enums\BookingStatus::Cancelled, $booking->fresh()->status);

        $admin = User::where('email', 'admin@safercruise.test')->firstOrFail();
        $this->travelTo('2026-10-15 11:00:00');
        $this->actingAs($admin, 'admin')->post(route('admin.bookings.restore', $booking))->assertRedirect();
        $this->assertSame(\App\Enums\BookingStatus::Confirmed, $booking->fresh()->status);

        $this->travelTo('2026-10-16 09:00:00');
        $this->artisan('bookings:balance-reminders')->assertSuccessful();
        $this->assertSame(\App\Enums\BookingStatus::Confirmed, $booking->fresh()->status);
    }

    public function test_staff_record_the_deposit_and_the_guest_gets_a_receipt_with_the_balance_and_due_date(): void
    {
        $booking = $this->book('deposit');
        $admin = User::where('email', 'admin@safercruise.test')->firstOrFail();
        $deposit = (float) $booking->deposit_amount;

        // The box is ticked by default on a deposit booking
        $this->actingAs($admin, 'admin')->get(route('admin.bookings.show', $booking))->assertOk()
            ->assertSee('Email the guest a receipt')
            ->assertSee('name="notify_guest" value="1" class="check mt-0.5" checked', false);

        $this->actingAs($admin, 'admin')->post(route('admin.bookings.payments.store', $booking), [
            'type' => 'payment', 'method' => 'bank_transfer', 'amount' => $deposit, 'received_at' => now()->toDateString(), 'notify_guest' => '1',
        ])->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'Receipt emailed to noura@example.com'));

        $booking->refresh();
        $this->assertSame(PaymentStatus::DepositPaid, $booking->payment_status);
        Mail::assertSent(PaymentReceived::class, fn (PaymentReceived $m) => $m->purpose === 'deposit' && ! $m->team && $m->hasTo('noura@example.com')
            && str_contains($html = $m->render(), 'We received your deposit of')
            && str_contains($html, 'due by 14 October 2026')
            && str_contains($html, 'If the remaining balance is not paid 60 days before departure, the booking is cancelled and the deposit is kept.'));

        // Unticked: no email
        $this->actingAs($admin, 'admin')->post(route('admin.bookings.payments.store', $booking), [
            'type' => 'payment', 'method' => 'cash', 'amount' => 100, 'received_at' => now()->toDateString(),
        ])->assertRedirect();
        Mail::assertSent(PaymentReceived::class, 1);
    }

    public function test_the_guest_receipt_is_in_arabic_for_an_arabic_booking(): void
    {
        $ref = $this->withCredentials()->withUnencryptedCookie('sc_lang', 'ar')->postJson('/booking/confirm', $this->payload('deposit'))->assertCreated()->json('reference');
        $booking = Booking::where('reference', $ref)->firstOrFail();
        $admin = User::where('email', 'admin@safercruise.test')->firstOrFail();

        $this->actingAs($admin, 'admin')->post(route('admin.bookings.payments.store', $booking), [
            'type' => 'payment', 'method' => 'bank_transfer', 'amount' => (float) $booking->deposit_amount, 'received_at' => now()->toDateString(), 'notify_guest' => '1',
        ])->assertRedirect();

        Mail::assertSent(PaymentReceived::class, fn (PaymentReceived $m) => str_contains($m->render(), 'استلمنا العربون'));
    }

    /* ---------- Admin ---------- */

    public function test_the_admin_sees_the_deposit_badge_the_due_date_and_can_filter_balance_due(): void
    {
        $deposit = $this->book('deposit');
        $this->pay($deposit, (float) $deposit->deposit_amount);
        $full = $this->book('full');
        $admin = User::where('email', 'admin@safercruise.test')->firstOrFail();

        $this->actingAs($admin, 'admin')->get(route('admin.bookings.index', ['stage' => 'all', 'plan' => 'balance']))->assertOk()
            ->assertSee($deposit->reference)->assertDontSee($full->reference)
            ->assertSee('Deposit paid (15%)')
            ->assertSee('by 14 Oct 2026');

        $this->actingAs($admin, 'admin')->get(route('admin.bookings.index', ['stage' => 'all', 'payment' => 'deposit_paid']))->assertOk()
            ->assertSee($deposit->reference)->assertDontSee($full->reference);

        $this->actingAs($admin, 'admin')->get(route('admin.bookings.show', $deposit))->assertOk()
            ->assertSee('Deposit booking (15%)')
            ->assertSee('Balance due by');
    }

    /* ---------- EasyKash ---------- */

    public function test_with_easykash_on_confirming_sends_the_guest_to_pay_the_deposit_in_the_booked_currency(): void
    {
        $this->enableEasyKash();
        Http::fake(['back.easykash.net/api/directpayv1/pay' => Http::response(['redirectUrl' => 'https://www.easykash.net/DirectPayV1/ABC123'])]);

        $response = $this->withSession(['currency' => 'EGP'])->postJson('/booking/confirm', $this->payload('deposit'))->assertCreated();
        $booking = Booking::where('reference', $response->json('reference'))->firstOrFail();

        $response->assertJsonPath('redirect', 'https://www.easykash.net/DirectPayV1/ABC123');
        $attempt = $booking->onlinePayments()->firstOrFail();
        $this->assertSame('deposit', $attempt->purpose);
        $this->assertEquals((float) $booking->deposit_amount, (float) $attempt->amount);
        $this->assertSame('EGP', $attempt->charge_currency);
        $this->assertEquals(round((float) $booking->deposit_amount * 50), (float) $attempt->charge_amount);

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://back.easykash.net/api/directpayv1/pay'
            && $r->hasHeader('authorization', 'test-key')
            && $r['currency'] === 'EGP'
            && (float) $r['amount'] === (float) $attempt->charge_amount
            && $r['customerReference'] === $attempt->customer_reference
            && $r['redirectUrl'] === route('booking.payment.return', $booking)
            && $r['email'] === 'noura@example.com');
    }

    public function test_when_easykash_is_down_the_booking_stands_and_the_voucher_says_so(): void
    {
        $this->enableEasyKash();
        Http::fake(['back.easykash.net/*' => Http::response(['message' => 'error'], 500)]);

        $response = $this->postJson('/booking/confirm', $this->payload('deposit'))->assertCreated();
        $booking = Booking::where('reference', $response->json('reference'))->firstOrFail();

        $response->assertJsonPath('redirect', route('booking.confirmation', $booking));
        $this->get(route('booking.confirmation', $booking))->assertOk()
            ->assertSee('Online payment is not available right now')
            ->assertSee('id="pay-now"', false);
    }

    public function test_a_signed_callback_records_the_payment_once_and_emails_guest_and_team(): void
    {
        $this->enableEasyKash();
        Http::fake(['back.easykash.net/api/directpayv1/pay' => Http::response(['redirectUrl' => 'https://www.easykash.net/DirectPayV1/ABC123'])]);
        $booking = $this->book('deposit');
        $attempt = $booking->onlinePayments()->firstOrFail();

        // No CSRF token: the signature is the proof
        $this->postJson('/payments/easykash/callback', $this->signedCallback($attempt))->assertOk();
        $this->postJson('/payments/easykash/callback', $this->signedCallback($attempt))->assertOk();

        $booking->refresh();
        $this->assertSame(PaymentStatus::DepositPaid, $booking->payment_status);
        $this->assertEquals((float) $booking->deposit_amount, (float) $booking->amount_paid);
        $this->assertSame(1, $booking->payments()->count());
        $payment = $booking->payments()->first();
        $this->assertSame(\App\Enums\PaymentMethod::Online, $payment->method);
        $this->assertSame('2911105009', $payment->reference);
        $this->assertTrue($attempt->fresh()->isPaid());
        $this->assertStringContainsString('Paid online via EasyKash (deposit)', $booking->admin_notes);
        Mail::assertSent(PaymentReceived::class, 2);
        Mail::assertSent(PaymentReceived::class, fn (PaymentReceived $m) => ! $m->team && $m->hasTo('noura@example.com')
            && str_contains($m->render(), 'We received your deposit of'));
    }

    public function test_a_callback_with_a_bad_signature_or_unknown_reference_records_nothing(): void
    {
        $this->enableEasyKash();
        Http::fake(['back.easykash.net/api/directpayv1/pay' => Http::response(['redirectUrl' => 'https://www.easykash.net/DirectPayV1/ABC123'])]);
        $booking = $this->book('deposit');
        $attempt = $booking->onlinePayments()->firstOrFail();

        $forged = $this->signedCallback($attempt);
        $forged['Amount'] = '1'; // changed after signing
        $this->postJson('/payments/easykash/callback', $forged)->assertForbidden();

        $unknown = $this->signedCallback($attempt, ['customerReference' => '999999']);
        $this->postJson('/payments/easykash/callback', $unknown)->assertNotFound();

        $this->assertSame(0, $booking->payments()->count());
        $this->assertSame(PaymentStatus::Unpaid, $booking->fresh()->payment_status);
    }

    public function test_back_from_easykash_the_payment_is_checked_with_the_inquiry_api(): void
    {
        $this->enableEasyKash();
        Http::fake([
            'back.easykash.net/api/directpayv1/pay' => Http::response(['redirectUrl' => 'https://www.easykash.net/DirectPayV1/ABC123']),
            'back.easykash.net/api/cash-api/inquire' => Http::response(['status' => 'PAID', 'Amount' => '0', 'PaymentMethod' => 'Mobile Wallet', 'easykashRef' => '777']),
        ]);
        $booking = $this->book('deposit');
        $attempt = $booking->onlinePayments()->firstOrFail();

        $this->get(route('booking.payment.return', $booking).'?status=success&customerReference='.$attempt->customer_reference)
            ->assertRedirect(route('booking.confirmation', $booking));
        $this->followingRedirects()->get(route('booking.confirmation', $booking))->assertOk();

        $booking->refresh();
        $this->assertSame(PaymentStatus::DepositPaid, $booking->payment_status);
        $this->assertSame('777', $booking->payments()->first()->reference);

        // Then "Pay the remaining balance now" asks EasyKash for the balance
        $this->get(route('booking.confirmation', $booking))->assertSee('Pay the remaining balance now');
        $this->post(route('booking.pay', $booking))->assertRedirect('https://www.easykash.net/DirectPayV1/ABC123');
        $balance = $booking->onlinePayments()->latest('id')->first();
        $this->assertSame('balance', $balance->purpose);
        $this->assertEquals((float) $booking->remaining_amount, (float) $balance->amount);
    }

    public function test_a_failed_payment_leaves_the_booking_unpaid_and_offers_to_try_again(): void
    {
        $this->enableEasyKash();
        Http::fake([
            'back.easykash.net/api/directpayv1/pay' => Http::response(['redirectUrl' => 'https://www.easykash.net/DirectPayV1/ABC123']),
            'back.easykash.net/api/cash-api/inquire' => Http::response(['status' => 'FAILED']),
        ]);
        $booking = $this->book('deposit');
        $attempt = $booking->onlinePayments()->firstOrFail();

        $this->get(route('booking.payment.return', $booking).'?status=failed&customerReference='.$attempt->customer_reference)
            ->assertRedirect(route('booking.confirmation', $booking));
        $this->get(route('booking.confirmation', $booking))
            ->assertSee('The payment was not completed')
            ->assertSee('Pay the deposit now');
        $this->assertSame(OnlinePayment::FAILED, $attempt->fresh()->status);
        $this->assertSame(0, $booking->payments()->count());
    }

    public function test_only_someone_who_may_open_the_voucher_can_start_a_payment(): void
    {
        $this->enableEasyKash();
        Http::fake(['back.easykash.net/api/directpayv1/pay' => Http::response(['redirectUrl' => 'https://www.easykash.net/DirectPayV1/ABC123'])]);
        $booking = $this->book('deposit');

        // Another browser, without the email's signed link
        $this->flushSession();
        $this->post(route('booking.pay', $booking))->assertNotFound();

        // The email's link lets that browser pay
        $this->get(BookingController::signedConfirmationUrl($booking))->assertOk();
        $this->post(route('booking.pay', $booking))->assertRedirect('https://www.easykash.net/DirectPayV1/ABC123');
    }
}
