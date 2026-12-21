<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\User;
use App\Services\BookingPayments;
use App\Support\ScDataPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Step 46: Admin → Bookings → a booking. Payments never go past what is still due (nor refunds past what was
 * received), checked again on the locked booking; and the admin discount (fixed or percent, with a reason) brings
 * the net total down, never below what was already received.
 *
 * SC2611-K4P2Q is set to a $2,000 total, nothing paid.
 */
class BookingPaymentsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-11 10:00');
        $this->booking = Booking::where('reference', 'SC2611-K4P2Q')->firstOrFail();
        $this->booking->forceFill(['grand_total' => 2000])->save();
        $this->booking->syncPaymentTotals();
    }

    private function staff(string $email = 'admin@safercruise.test'): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function pay(float $amount, string $type = 'payment', ?User $as = null)
    {
        return $this->actingAs($as ?? $this->staff(), 'admin')
            ->from(route('admin.bookings.show', $this->booking))
            ->post(route('admin.bookings.payments.store', $this->booking), [
                'type' => $type, 'method' => 'bank_transfer', 'amount' => $amount, 'received_at' => today()->toDateString(),
            ]);
    }

    private function discount(string $type, float $value, string $reason = 'Price adjustment', ?User $as = null)
    {
        return $this->actingAs($as ?? $this->staff(), 'admin')
            ->from(route('admin.bookings.show', $this->booking))
            ->put(route('admin.bookings.discount.apply', $this->booking), ['discount_type' => $type, 'discount_value' => $value, 'discount_reason' => $reason]);
    }

    private function fresh(): Booking
    {
        return $this->booking->fresh();
    }

    public function test_a_payment_is_at_most_what_is_still_due_and_none_once_paid_in_full(): void
    {
        // The form says how much is left and caps the field there
        $this->actingAs($this->staff(), 'admin')->get(route('admin.bookings.show', $this->booking))->assertOk()
            ->assertSee('max="2000"', false)->assertSee('At most $2,000.00 (still due).');

        // Over the balance: refused, nothing recorded
        $this->pay(2000.01)->assertSessionHasErrors(['amount' => 'This payment of $2,000.01 is more than what is still due ($2,000.00). Enter at most $2,000.00.']);
        $this->assertSame(0, $this->booking->payments()->count());
        $this->pay(0)->assertSessionHasErrors('amount');

        // Part, then the rest exactly: unpaid → partial → paid
        $this->pay(1500)->assertSessionHasNoErrors();
        $this->assertSame([PaymentStatus::Partial, 500.0], [$this->fresh()->payment_status, $this->fresh()->amountDue()]);
        $this->pay(500.01)->assertSessionHasErrors('amount');
        $this->pay(500)->assertSessionHasNoErrors();
        $this->assertSame([PaymentStatus::Paid, 0.0, '2000.00'], [$this->fresh()->payment_status, $this->fresh()->amountDue(), $this->fresh()->amount_paid]);

        // Paid in full: no more payments, the page shows the badge and only offers a refund
        $this->pay(1)->assertSessionHasErrors(['amount' => 'This booking is already paid in full ($2,000.00): no more payments can be recorded.']);
        $this->assertSame(2, $this->booking->payments()->count());
        $this->actingAs($this->staff(), 'admin')->get(route('admin.bookings.show', $this->booking))->assertOk()
            ->assertSee('data-paid-in-full', false)->assertSee('Paid in full')->assertSee('Record a refund')
            ->assertDontSee('<option value="payment"', false)->assertSee('<option value="refund"', false);

        // A refund: at most what was received
        $this->pay(2000.5, 'refund')->assertSessionHasErrors(['amount' => 'A refund can\'t be more than what was received ($2,000.00).']);
        $this->pay(300, 'refund')->assertSessionHasNoErrors();
        $this->assertSame([PaymentStatus::Partial, 300.0], [$this->fresh()->payment_status, $this->fresh()->amountDue()]);
    }

    public function test_the_limit_is_checked_again_on_the_locked_booking(): void
    {
        // Two staff members open the page at the same time: both see $2,000 due
        $first = Booking::find($this->booking->id);
        $second = Booking::find($this->booking->id);
        $payments = app(BookingPayments::class);
        $data = ['type' => 'payment', 'method' => 'cash', 'received_at' => today()->toDateString()];

        $payments->record($first, $data + ['amount' => 1500], $this->staff());
        // The second still holds the old figures (nothing paid), but the booking is read again under the lock
        $this->assertSame('0.00', $second->amount_paid);
        try {
            $payments->record($second, $data + ['amount' => 1500], $this->staff('supervisor@safercruise.test'));
            $this->fail('The second payment should have been refused.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('still due ($500.00)', $e->errors()['amount'][0]);
        }
        $this->assertSame(['1500.00', 1], [$this->fresh()->amount_paid, $this->booking->payments()->count()]);
    }

    public function test_an_admin_discount_settles_the_last_30_and_is_shown_with_its_reason_and_author(): void
    {
        // $2,000, $1,970 received; a $30 discount → net $1,970, nothing due, paid
        $this->pay(1970);
        $this->assertSame(PaymentStatus::Partial, $this->fresh()->payment_status);

        $this->discount('fixed', 30, 'Rounding agreed with the guest')->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Admin discount of $30.00 saved. Net total $1,970.00, still due $0.00.');
        $b = $this->fresh();
        $this->assertSame(['fixed', '30.00', '30.00', '1970.00', 2000.0, 0.0, PaymentStatus::Paid], [$b->admin_discount_type->value, $b->admin_discount_value, $b->admin_discount_amount, $b->grand_total, $b->totalBeforeAdminDiscount(), $b->amountDue(), $b->payment_status]);
        $this->assertSame([$this->staff()->id, 'Rounding agreed with the guest'], [$b->admin_discounted_by, $b->admin_discount_reason]);
        $this->assertNotNull($b->paid_at);
        $this->assertStringContainsString('Admin discount $30.00 ($30.00) by', $b->admin_notes);

        $this->actingAs($this->staff(), 'admin')->get(route('admin.bookings.show', $this->booking))->assertOk()
            ->assertSee('data-admin-discount', false)->assertSee('Rounding agreed with the guest')->assertSee('by '.$this->staff()->name, false)
            ->assertSeeInOrder(['Total before discount', '$2,000.00', 'Admin discount', '− $30.00', 'Net total', '$1,970.00'])
            ->assertSee('Edit admin discount')->assertSee('Paid in full');

        // The guest's account shows the discount; the receivables follow the net total
        $this->assertSame(30.0, app(ScDataPresenter::class)->booking($b)['adminDiscount']);
        $this->assertSame(1970.0, app(ScDataPresenter::class)->booking($b)['amountDue']);
    }

    public function test_a_percentage_is_of_the_total_before_discount_and_can_be_changed_or_removed(): void
    {
        $this->discount('percentage', 5)->assertSessionHasNoErrors();
        $this->assertSame(['100.00', '1900.00'], [$this->fresh()->admin_discount_amount, $this->fresh()->grand_total]);

        // Changed: still on the $2,000 before discount, not on the $1,900 (no discount on the discount)
        $this->discount('percentage', 10)->assertSessionHasNoErrors()->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Admin discount changed to $200.00.'));
        $this->assertSame(['200.00', '1800.00'], [$this->fresh()->admin_discount_amount, $this->fresh()->grand_total]);
        $this->discount('percentage', 12.345)->assertSessionHasNoErrors();
        $this->assertSame('246.90', $this->fresh()->admin_discount_amount); // 2000 × 12.345% = 246.90

        // Removed: back to $2,000, a line in the notes for each change
        $this->actingAs($this->staff(), 'admin')->delete(route('admin.bookings.discount.remove', $this->booking))->assertSessionHasNoErrors();
        $b = $this->fresh();
        $this->assertSame(['2000.00', '0.00', null, null], [$b->grand_total, $b->admin_discount_amount, $b->admin_discount_type, $b->admin_discount_reason]);
        $this->assertSame(4, substr_count($b->admin_notes, 'Admin discount'));
    }

    public function test_a_discount_never_goes_below_what_was_received_nor_takes_the_whole_total(): void
    {
        $this->pay(1950);

        // Net would be $1,900 < $1,950 received
        $this->discount('fixed', 100)->assertSessionHasErrors(['discount_value' => 'With this discount the net total would be $1,900.00, below the $1,950.00 already received. Give at most $50.00, or refund the difference first.']);
        $this->discount('percentage', 3)->assertSessionHasErrors('discount_value'); // $60
        $this->discount('fixed', 50)->assertSessionHasNoErrors();
        $this->assertSame([PaymentStatus::Paid, '1950.00'], [$this->fresh()->payment_status, $this->fresh()->grand_total]);

        // Refunded first: then a bigger discount fits
        $this->pay(150, 'refund');
        $this->discount('fixed', 200)->assertSessionHasNoErrors();
        $this->assertSame(['1800.00', PaymentStatus::Paid], [$this->fresh()->grand_total, $this->fresh()->payment_status]);

        // The whole total, more than 100%, nothing, no reason: refused
        $this->discount('fixed', 2000)->assertSessionHasErrors('discount_value');
        $this->discount('fixed', 2500)->assertSessionHasErrors('discount_value');
        $this->discount('percentage', 100)->assertSessionHasErrors('discount_value');
        $this->discount('percentage', 101)->assertSessionHasErrors(['discount_value' => 'A percentage discount can be at most 100.']);
        $this->discount('fixed', 0)->assertSessionHasErrors('discount_value');
        $this->discount('fixed', 10, '')->assertSessionHasErrors(['discount_reason' => 'Write the reason for the discount.']);
        $this->discount('other', 10)->assertSessionHasErrors('discount_type');
        $this->assertSame('200.00', $this->fresh()->admin_discount_amount);
    }

    public function test_only_admins_give_discounts_and_never_on_a_cancelled_booking(): void
    {
        $supervisor = $this->staff('supervisor@safercruise.test');
        $this->discount('fixed', 10, 'x', $supervisor)->assertForbidden();
        $this->actingAs($supervisor, 'admin')->get(route('admin.bookings.show', $this->booking))->assertOk()
            ->assertDontSee('Add admin discount')->assertDontSee('id="discount-dialog"', false);
        $this->actingAs($this->staff(), 'admin')->get(route('admin.bookings.show', $this->booking))->assertOk()
            ->assertSee('Add admin discount')->assertSee('id="discount-dialog"', false)->assertSee('data-discount-preview', false);

        $this->booking->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
        $this->discount('fixed', 10)->assertSessionHasErrors(['discount_value' => 'This booking is cancelled: a discount can\'t be given on it.']);
        $this->assertSame('0.00', $this->fresh()->admin_discount_amount);
    }

    /** Payment or refund after departure, with or without "Accept a late payment" (late_payment=1). */
    private function payLate(float $amount, string $type = 'payment', ?User $as = null, bool $late = true, string $notes = '')
    {
        return $this->actingAs($as ?? $this->staff(), 'admin')
            ->from(route('admin.bookings.show', $this->booking))
            ->post(route('admin.bookings.payments.store', $this->booking), array_filter([
                'type' => $type, 'method' => 'cash', 'amount' => $amount, 'received_at' => today()->toDateString(),
                'late_payment' => $late ? 1 : null, 'notes' => $notes ?: null,
            ], fn ($v) => $v !== null));
    }

    public function test_nothing_is_recorded_once_the_sailing_has_departed(): void
    {
        // $500 received before departure (sailing SCW-261105 departs 5 Nov 2026), $1,500 still due
        $this->pay(500)->assertSessionHasNoErrors();
        $this->assertFalse($this->booking->payments()->first()->after_departure);

        // From 00:00 on the departure day, as for restoring
        $this->travelTo('2026-11-05 00:00');
        $refused = 'The sailing has already departed (5 Nov 2026): no payments or refunds can be recorded.';
        // The seller sees the booking once it is assigned to them
        $this->booking->forceFill(['seller_id' => $this->staff('seller@safercruise.test')->id])->save();
        foreach (['supervisor@safercruise.test', 'seller@safercruise.test'] as $email) {
            $staff = $this->staff($email);
            $this->payLate(100, 'payment', $staff, late: false)->assertSessionHasErrors(['amount' => $refused]);
            $this->payLate(100, 'payment', $staff)->assertSessionHasErrors(['amount' => $refused]); // not theirs to unlock
            $this->payLate(100, 'refund', $staff)->assertSessionHasErrors(['amount' => $refused]);
        }
        // An admin too, without pressing "Accept a late payment" (e.g. a page opened before departure); no refund at all
        $this->payLate(100, 'payment', late: false)->assertSessionHasErrors(['amount' => $refused]);
        $this->payLate(100, 'refund')->assertSessionHasErrors(['amount' => $refused]);
        $this->payLate(100, 'refund', late: false)->assertSessionHasErrors(['amount' => $refused]);

        $this->assertSame(1, $this->booking->payments()->count());
        $this->assertEqualsWithDelta(500, $this->fresh()->amount_paid, 0.001);
    }

    public function test_an_admin_accepts_a_late_payment_marked_after_departure(): void
    {
        $this->pay(500)->assertSessionHasNoErrors();
        $this->travelTo('2026-11-08 10:00');

        $this->payLate(300, notes: 'Guest was abroad')->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Late payment (after departure) of $300.00 recorded'));

        $late = \App\Models\Payment::where('booking_id', $this->booking->id)->latest('id')->first();
        $this->assertSame('300.00', $late->amount);
        $this->assertTrue($late->after_departure);
        $booking = $this->fresh();
        $this->assertEqualsWithDelta(800, $booking->amount_paid, 0.001);
        $this->assertSame(PaymentStatus::Partial, $booking->payment_status);
        $this->assertStringContainsString('Late payment of $300.00 accepted after the sailing departed (5 Nov 2026) by', $booking->admin_notes);
        $this->assertStringContainsString('— Guest was abroad', $booking->admin_notes);

        // Still at most what is due, late or not
        $this->payLate(1300)->assertSessionHasErrors('amount');

        $this->actingAs($this->staff(), 'admin')->get(route('admin.bookings.show', $this->booking))->assertOk()
            ->assertSee('data-after-departure', false)->assertSee('After departure');
    }

    public function test_the_page_after_departure(): void
    {
        $this->pay(500)->assertSessionHasNoErrors();
        $this->travelTo('2026-11-06 10:00');
        $page = route('admin.bookings.show', $this->booking);
        // The button and the form themselves (the page's script names them too)
        $button = 'justify-self-start" data-late-unlock';
        $form = 'bg-page/60" data-payment-form';

        // Supervisor: the note only, no form, no button
        $this->actingAs($this->staff('supervisor@safercruise.test'), 'admin')->get($page)->assertOk()
            ->assertSee('The sailing departed on 5 Nov 2026: no payments or refunds can be recorded')
            ->assertDontSee($button, false)->assertDontSee($form, false)
            ->assertDontSee('<option value="refund"', false)->assertDontSee('<option value="payment"', false);

        // Admin: the note and the button; the form is there but hidden, a late payment only, no refund
        $admin = $this->actingAs($this->staff(), 'admin')->get($page)->assertOk()
            ->assertSee('payments are closed to everyone')
            ->assertSee($button, false)->assertSee('Accept a late payment (with excuse)')
            ->assertSee('name="late_payment" value="1"', false)
            ->assertSee('Late payment received (after departure)')
            ->assertDontSee('<option value="refund"', false);
        $this->assertMatchesRegularExpression('/bg-page\/60" data-payment-form\s+hidden/', $admin->getContent());

        // Paid in full: nothing left to accept, no button
        $this->booking->forceFill(['grand_total' => 500])->save();
        $this->booking->syncPaymentTotals();
        $this->actingAs($this->staff(), 'admin')->get($page)->assertOk()
            ->assertSee('no payments or refunds can be recorded')
            ->assertDontSee($button, false)->assertDontSee($form, false);
    }

    public function test_before_departure_nothing_changes(): void
    {
        $this->travelTo('2026-11-04 23:59');
        $this->actingAs($this->staff('supervisor@safercruise.test'), 'admin')->get(route('admin.bookings.show', $this->booking))->assertOk()
            ->assertDontSee('data-departed-note', false)->assertSee('<option value="payment"', false);
        $this->pay(100, 'payment', $this->staff('supervisor@safercruise.test'))->assertSessionHasNoErrors();
        $this->pay(50, 'refund')->assertSessionHasNoErrors();
        $this->assertFalse((bool) $this->booking->payments()->where('after_departure', true)->exists());
        $this->assertEqualsWithDelta(50, $this->fresh()->amount_paid, 0.001);
    }

    public function test_the_words_exist_in_english_and_arabic(): void
    {
        $flat = fn (string $lang) => array_keys(\Illuminate\Support\Arr::dot(require lang_path("$lang/admin_payments.php")));
        $this->assertSame($flat('en'), $flat('ar'));
        foreach (['en', 'ar'] as $lang) {
            $this->assertNotSame('site.account.admin_discount', trans('site.account.admin_discount', [], $lang));
            $this->assertNotSame('emails.admin_discount', trans('emails.admin_discount', [], $lang));
        }
        $this->assertSame('مدفوعة بالكامل', trans('admin_payments.paid_in_full', [], 'ar'));
    }
}
