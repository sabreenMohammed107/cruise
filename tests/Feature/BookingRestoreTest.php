<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Http\Controllers\BookingController;
use App\Mail\BookingCancelled;
use App\Mail\BookingRestored;
use App\Models\Booking;
use App\Models\SailingCabinPrice;
use App\Models\User;
use App\Support\Format;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Restoring a cancelled booking to confirmed (Admin\BookingController::restore()): e.g. one cancelled automatically
 * for non-payment whose guest has since paid. The same people as cancelling (gate cancel-bookings): admins and the
 * super admin. Never on a departed or cancelled sailing; over capacity / sold out only with "Restore anyway".
 */
class BookingRestoreTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-30 10:00:00');
        Mail::fake();
    }

    private function admin(): User
    {
        return User::where('email', 'admin@safercruise.test')->firstOrFail();
    }

    private function superAdmin(): User
    {
        $super = User::factory()->create(['email' => 'dev@example.com']);
        $super->forceFill(['role' => UserRole::SuperAdmin])->save();

        return $super;
    }

    /** A booking of one balcony cabin on the upcoming sailing RSD-261213 (held 24 hours, nothing paid). */
    private function book(string $email = 'noura@example.com', string $locale = 'en'): Booking
    {
        $request = $locale === 'ar' ? $this->withCredentials()->withUnencryptedCookie('sc_lang', 'ar') : $this;
        $ref = $request->postJson('/booking/confirm', [
            'sailing' => 'RSD-261213',
            'cabins' => [['cabin' => 'balcony', 'guests' => ['adult' => 2, 'child' => 0, 'infant' => 0], 'travellers' => [
                'adult-1' => ['first' => 'Noura', 'last' => 'Alqahtani', 'dob' => '1991-03-02', 'gender' => 'Female', 'nationality' => 'Saudi Arabia'],
                'adult-2' => ['first' => 'Khalid', 'last' => 'Alqahtani', 'dob' => '1988-07-19', 'gender' => 'Male', 'nationality' => 'Saudi Arabia'],
            ]]],
            'contact' => ['email' => $email, 'dial' => '+966', 'phone' => '055 123 4567'],
            'agreed' => true,
        ])->assertCreated()->json('reference');

        return Booking::where('reference', $ref)->firstOrFail();
    }

    private function cancelled(): Booking
    {
        $booking = $this->book();
        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.cancel', $booking))->assertRedirect();
        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);

        return $booking->fresh();
    }

    private function pay(Booking $booking, float $amount, User $by): void
    {
        $this->actingAs($by, 'admin')->post(route('admin.bookings.payments.store', $booking), [
            'type' => 'payment', 'method' => 'bank_transfer', 'amount' => $amount, 'received_at' => now()->toDateTimeString(),
        ])->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'The booking is still cancelled: restore it'));
    }

    public function test_admin_restores_a_booking_cancelled_for_non_payment_once_the_guest_pays(): void
    {
        $booking = $this->book();
        // Hold over, nothing paid: cancelled automatically
        $this->travelTo('2026-12-01 10:05:00');
        $this->artisan('bookings:cancel-unpaid')->assertSuccessful();
        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);

        // The guest pays late: recorded, the page reminds the admin to restore it
        $admin = $this->admin();
        $this->pay($booking, 500, $admin);
        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
        $page = route('admin.bookings.show', $booking);
        $this->actingAs($admin, 'admin')->get($page)->assertOk()
            ->assertSee('Restore booking')->assertSee(route('admin.bookings.restore', $booking))
            ->assertSee('restore the booking with “Restore booking” above', false)
            ->assertDontSee('Restore anyway')->assertDontSee('Cancel booking')
            // Same price as when booked: restored straight away, no price dialog
            ->assertDontSee('restore-price-dialog')->assertDontSee('The price has changed');

        $this->actingAs($admin, 'admin')->post(route('admin.bookings.restore', $booking))
            ->assertRedirect($page)->assertSessionHas('status', "Booking {$booking->reference} restored to confirmed. Emailed to noura@example.com.");

        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertNull($booking->cancelled_at);
        // Part paid: kept like any booking with a payment, so no new hold (step 57)
        $this->assertNull($booking->hold_until);
        $this->assertStringContainsString('Already paid in part or in full: no hold.', $booking->admin_notes);
        // The guest is told it is active again, without a deadline
        Mail::assertSent(BookingRestored::class, fn ($m) => $m->hasTo('noura@example.com')
            && $m->envelope()->subject === "Your booking {$booking->reference} is active again"
            && ! str_contains($m->render(), 'hold to complete payment'));
        $this->assertSame(PaymentStatus::Partial, $booking->payment_status);
        $this->assertEquals(500, $booking->amount_paid);
        $this->assertStringContainsString('Cancelled automatically', $booking->admin_notes);
        $this->assertStringContainsString("[1 Dec 2026, 10:05] Restored to confirmed by {$admin->name}.", $booking->admin_notes);

        // Staff restored it on purpose: not cancelled again by the unpaid-hold job
        $this->travelTo('2026-12-02 10:00:00');
        $this->artisan('bookings:cancel-unpaid')->assertSuccessful();
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
        $this->actingAs($admin, 'admin')->get($page)->assertSee('Cancel booking')->assertDontSee('Restore booking');
    }

    public function test_super_admin_restores_and_payment_status_follows_the_payments(): void
    {
        $booking = $this->cancelled();
        $super = $this->superAdmin();
        $this->pay($booking, (float) $booking->grand_total, $super);

        $this->actingAs($super, 'admin')->get(route('admin.bookings.show', $booking))->assertOk()->assertSee('Restore booking');
        $this->actingAs($super, 'admin')->post(route('admin.bookings.restore', $booking))->assertRedirect();

        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame(PaymentStatus::Paid, $booking->payment_status);
        // The hidden super admin is not named
        $this->assertStringContainsString('Restored to confirmed by an administrator.', $booking->admin_notes);
        $this->assertStringNotContainsString($super->name, $booking->admin_notes);
    }

    public function test_an_unpaid_restore_stays_unpaid(): void
    {
        $booking = $this->cancelled();
        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.restore', $booking))->assertRedirect();

        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
        $this->assertSame(PaymentStatus::Unpaid, $booking->fresh()->payment_status);
    }

    /**
     * Step 57: restored with nothing paid → held again for 24 hours from the restore, said everywhere, and cancelled
     * automatically again only once that new hold is over. Riyadh (app.timezone) is an hour ahead of Cairo.
     */
    public function test_an_unpaid_restore_is_held_24_hours_again_and_cancelled_only_after_the_new_hold(): void
    {
        $booking = $this->book();
        $this->travelTo('2026-12-01 10:05:00');
        $this->artisan('bookings:cancel-unpaid')->assertSuccessful();
        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);

        $admin = $this->admin();
        $page = route('admin.bookings.show', $booking);
        $this->actingAs($admin, 'admin')->get($page)->assertSee('The guest is emailed that it is active again')
            ->assertSee('held for 24 hours from the restore');

        $this->travelTo('2026-12-03 14:00:00');
        $this->actingAs($admin, 'admin')->post(route('admin.bookings.restore', $booking))->assertRedirect($page)
            ->assertSessionHas('status', "Booking {$booking->reference} restored to confirmed. Held 24 hours, until 4 Dec 2026, 13:00 Cairo time. Emailed to noura@example.com.");

        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertSame('2026-12-03 14:00:00', $booking->restored_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-04 14:00:00', $booking->hold_until->format('Y-m-d H:i:s'));
        $this->assertSame(['hours' => 24, 'restored' => true], array_intersect_key($booking->holdForDisplay(), ['hours' => 1, 'restored' => 1]));
        $this->assertStringContainsString("[3 Dec 2026, 14:00] Restored to confirmed by {$admin->name}. Nothing paid: held again for 24 hours, until 4 Dec 2026, 13:00 Cairo time, then cancelled automatically if still unpaid.", $booking->admin_notes);
        $this->assertStringContainsString('[3 Dec 2026, 14:00] Restore email sent to noura@example.com.', $booking->admin_notes);

        // The guest's email: active again, same reference, the new hold, the voucher link and the policy
        Mail::assertSent(BookingRestored::class, 1);
        Mail::assertSent(BookingRestored::class, function ($m) use ($booking) {
            $html = $m->render();

            return $m->hasTo('noura@example.com') && $m->envelope()->subject === "Your booking {$booking->reference} is active again"
                && str_contains($html, "our team has restored your booking {$booking->reference}")
                && str_contains($html, 'New 24-hour hold to complete payment')
                && str_contains($html, 'Your booking is held for 24 hours from now, until 4 Dec 2026, 13:00 Cairo time.')
                && str_contains($html, 'View your booking') && str_contains($html, 'Cancellation &amp; Modification Policy');
        });
        // The voucher and the admin page say so too
        $this->get(BookingController::signedConfirmationUrl($booking))->assertOk()
            ->assertSee('This booking was restored and is held again for 24 hours, until 4 Dec 2026, 13:00 Cairo time.');
        $this->actingAs($admin, 'admin')->get($page)
            ->assertSee('Held 24 hours again since it was restored on 3 Dec 2026, 13:00, until 4 Dec 2026, 13:00 Cairo time');

        // Inside the new hold: kept
        $this->travelTo('2026-12-04 13:59:00');
        $this->artisan('bookings:cancel-unpaid')->assertSuccessful();
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);

        // New hold over, still nothing paid: cancelled again, counted from the restore
        $this->travelTo('2026-12-04 14:01:00');
        $this->artisan('bookings:cancel-unpaid')->expectsOutputToContain($booking->reference)->assertSuccessful();
        $booking->refresh();
        $this->assertSame(BookingStatus::Cancelled, $booking->status);
        $this->assertStringContainsString('Cancelled automatically: nothing paid within 24 hours of being restored.', $booking->admin_notes);
        Mail::assertSent(BookingCancelled::class, fn ($m) => $m->booking->is($booking)
            && str_contains($m->render(), 'within 24 hours of it being restored, so it was cancelled automatically'));
    }

    public function test_a_payment_within_the_new_hold_keeps_the_booking(): void
    {
        $booking = $this->cancelled();
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->post(route('admin.bookings.restore', $booking))->assertRedirect();
        $this->assertNotNull($booking->fresh()->hold_until);

        $this->actingAs($admin, 'admin')->post(route('admin.bookings.payments.store', $booking), [
            'type' => 'payment', 'method' => 'bank_transfer', 'amount' => 100, 'received_at' => now()->toDateTimeString(),
        ])->assertRedirect();
        $this->travelTo('2026-12-02 10:00:00');
        $this->artisan('bookings:cancel-unpaid')->assertSuccessful();
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
        $this->assertNull($booking->fresh()->holdForDisplay());
    }

    public function test_the_restore_email_is_in_the_booking_language(): void
    {
        $booking = $this->book(locale: 'ar');
        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.cancel', $booking))->assertRedirect();
        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.restore', $booking))->assertRedirect();

        Mail::assertSent(BookingRestored::class, function ($m) use ($booking) {
            $html = $m->render();

            // Read in the mail's own locale, as sending does (outside a send, envelope() uses the current one)
            return $m->locale === 'ar' && $m->withLocale('ar', fn () => $m->envelope()->subject) === "تمت إعادة تفعيل حجزك {$booking->reference}"
                && str_contains($html, 'مهلة جديدة 24 ساعة لإتمام الدفع')
                && str_contains($html, 'حتى 1 ديسمبر 2026 الساعة 09:00 بتوقيت القاهرة');
        });
        $this->get(BookingController::signedConfirmationUrl($booking))->assertOk()
            ->assertSee('تمت استعادة هذا الحجز وهو معلّق من جديد لمدة 24 ساعة، حتى 1 ديسمبر 2026 الساعة 09:00 بتوقيت القاهرة.');
    }

    public function test_an_agent_booking_emails_the_guest_and_the_agent(): void
    {
        $agent = User::factory()->create(['name' => 'Sami Travel', 'email' => 'agent@example.com']);
        $agent->forceFill(['role' => UserRole::Agent])->save();
        $this->actingAs($agent, 'web');
        $booking = $this->book();
        $this->assertSame($agent->id, $booking->agent_id);
        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.cancel', $booking))->assertRedirect();
        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.restore', $booking))
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'Emailed to noura@example.com and agent@example.com.'));

        Mail::assertSent(BookingRestored::class, 2);
        Mail::assertSent(BookingRestored::class, fn ($m) => $m->hasTo('agent@example.com') && str_contains($m->render(), 'Hello Sami Travel,'));
        Mail::assertSent(BookingRestored::class, fn ($m) => $m->hasTo('noura@example.com') && str_contains($m->render(), 'Hello Noura,'));
    }

    public function test_supervisors_sellers_and_customers_cannot_restore(): void
    {
        $booking = $this->cancelled();
        $seller = User::where('email', 'seller@safercruise.test')->firstOrFail();
        $booking->update(['seller_id' => $seller->id]); // the seller can open it
        $restore = route('admin.bookings.restore', $booking);

        foreach ([User::where('email', 'supervisor@safercruise.test')->firstOrFail(), $seller] as $user) {
            $this->actingAs($user, 'admin')->get(route('admin.bookings.show', $booking))->assertOk()
                ->assertDontSee('Restore booking')->assertDontSee($restore)
                ->assertSee('ask an admin to restore the booking');
            $this->actingAs($user, 'admin')->post($restore)->assertForbidden();
        }

        // A customer is not staff: refused by the panel itself
        $reem = User::where('email', 'reem@example.com')->firstOrFail();
        $this->actingAs($reem, 'admin')->post($restore)->assertForbidden();

        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
    }

    public function test_a_booking_that_is_not_cancelled_is_left_alone(): void
    {
        $booking = $this->book();
        $notes = $booking->admin_notes;

        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.restore', $booking))
            ->assertRedirect(route('admin.bookings.show', $booking))
            ->assertSessionHas('error', "Booking {$booking->reference} is not cancelled: there is nothing to restore.");

        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertNotNull($booking->hold_until);
        $this->assertSame($notes, $booking->admin_notes);
    }

    public function test_over_capacity_needs_restore_anyway(): void
    {
        $booking = $this->cancelled();
        // Its balcony cabin went to another guest, and the last one is now taken
        $this->book('other@example.com');
        $price = SailingCabinPrice::where('sailing_id', $booking->sailing_id)->where('cabin_category_id', $booking->cabin_category_id)->firstOrFail();
        $price->update(['capacity' => 1]);

        $page = route('admin.bookings.show', $booking);
        $this->actingAs($this->admin(), 'admin')->get($page)->assertOk()
            ->assertSee('0 of 1 cabins left, this booking needs 1.')->assertSee('Restore anyway')->assertSee('Restore booking');

        // Without the override: refused, nothing changes
        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.restore', $booking))
            ->assertRedirect($page)->assertSessionHas('error', fn ($e) => str_contains($e, 'was not restored') && str_contains($e, '0 of 1 cabins left'));
        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);

        // Sold out: also refused without the override
        $price->update(['capacity' => null, 'is_sold_out' => true]);
        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.restore', $booking))
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'marked sold out'));
        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);

        // With it: restored, and the note says what was overridden
        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.restore', $booking), ['override_availability' => '1'])
            ->assertRedirect($page)->assertSessionHas('status');
        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertStringContainsString('Availability overridden:', $booking->admin_notes);
        $this->assertStringContainsString('marked sold out', $booking->admin_notes);
    }

    public function test_a_room_left_is_enough_without_override(): void
    {
        $booking = $this->cancelled();
        $this->book('other@example.com');
        // Two balcony cabins: one taken by the other guest, one left for this booking
        SailingCabinPrice::where('sailing_id', $booking->sailing_id)->where('cabin_category_id', $booking->cabin_category_id)->update(['capacity' => 2]);

        $this->actingAs($this->admin(), 'admin')->get(route('admin.bookings.show', $booking))->assertDontSee('Restore anyway');
        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.restore', $booking))->assertSessionHas('status');
        $this->assertSame(BookingStatus::Confirmed, $booking->fresh()->status);
    }

    public function test_a_departed_sailing_cannot_be_restored_even_with_override(): void
    {
        // Seeded: cancelled, sailing departed 22 May 2026
        $booking = Booking::where('reference', 'SC2605-T9R3B')->firstOrFail();

        $this->actingAs($this->admin(), 'admin')->get(route('admin.bookings.show', $booking))->assertOk()
            ->assertSee("It can't be restored: The sailing has already departed (22 May 2026).", false)
            ->assertDontSee('Restore booking');

        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.restore', $booking), ['override_availability' => '1'])
            ->assertSessionHas('error', fn ($e) => str_contains($e, "can't be restored"));
        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
    }

    public function test_a_cancelled_sailing_cannot_be_restored(): void
    {
        $booking = $this->cancelled();
        $booking->sailing->update(['status' => 'cancelled']);

        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.restore', $booking), ['override_availability' => '1'])
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'The sailing was cancelled.'));
        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
    }

    /** Today's double price of the booking's balcony cabin on its sailing, moved by $by. */
    private function changePrice(Booking $booking, float $by): void
    {
        $price = SailingCabinPrice::where('sailing_id', $booking->sailing_id)->where('cabin_category_id', $booking->cabin_category_id)->firstOrFail();
        $price->update(['price_double' => (float) $price->price_double + $by]);
    }

    private static function money(float $usd): string
    {
        return Format::money($usd, 2);
    }

    public function test_a_higher_price_is_shown_and_must_be_approved_before_restoring(): void
    {
        $booking = $this->cancelled();
        $old = (float) $booking->grand_total;
        $cabinFare = (float) $booking->cabins->first()->fare_total;
        $this->changePrice($booking, 200);
        $new = $old + 200;
        $admin = $this->admin();
        $page = route('admin.bookings.show', $booking);
        $restore = route('admin.bookings.restore', $booking);

        // The dialog's own tag carries data-open-on-load (the discount dialog's script names it too)
        $opensOnLoad = '/<dialog id="restore-price-dialog"[^>]*data-open-on-load/';

        // The page shows the change and the approval dialog: old price, new price, difference
        $response = $this->actingAs($admin, 'admin')->get($page)->assertOk()
            ->assertSee('The price has changed since it was booked')
            ->assertSee('id="restore-price-dialog"', false)
            ->assertSee(self::money($old))->assertSee(self::money($new))->assertSee('+'.self::money(200))
            ->assertSee('Approve &amp; restore with new price', false)
            ->assertSee('name="expected_total" value="'.number_format($new, 2, '.', '').'"', false);
        $this->assertDoesNotMatchRegularExpression($opensOnLoad, $response->getContent());

        // Straight to the route, without the approval: refused, nothing changes, the page opens the dialog
        $this->actingAs($admin, 'admin')->post($restore)
            ->assertRedirect($page)->assertSessionHas('restore_price_review', true)
            ->assertSessionHas('error', "Booking {$booking->reference} was not restored: its price has changed (".self::money($old).' when booked, '.self::money($new).' today (+'.self::money(200).')). Approve the new price to restore it.');
        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
        $this->assertEquals($old, $booking->fresh()->grand_total);
        $this->assertMatchesRegularExpression($opensOnLoad, $this->actingAs($admin, 'admin')->withSession(['restore_price_review' => true])->get($page)->getContent());

        // The flag alone, or with a price that is no longer today's: refused too
        foreach ([[], ['expected_total' => $old], ['expected_total' => 'abc']] as $extra) {
            $this->actingAs($admin, 'admin')->post($restore, ['confirm_price_change' => '1'] + $extra)
                ->assertRedirect($page)->assertSessionHas('restore_price_review', true)
                ->assertSessionHas('error', fn ($e) => str_contains($e, 'the price changed again while you were reviewing it'));
        }
        $this->assertSame(BookingStatus::Cancelled, $booking->fresh()->status);
        Mail::assertNotSent(BookingRestored::class);

        // Approved: restored at the new price, said in the notes
        $this->actingAs($admin, 'admin')->post($restore, ['confirm_price_change' => '1', 'expected_total' => number_format($new, 2, '.', '')])
            ->assertRedirect($page)
            ->assertSessionHas('status', fn ($s) => str_contains($s, "Booking {$booking->reference} restored to confirmed. New price ".self::money($new).' (was '.self::money($old).'), still due '.self::money($new).'.'));

        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertEquals($new, $booking->grand_total);
        $this->assertEquals($new, $booking->remaining_amount);
        $this->assertEquals($new, $booking->price_snapshot['total']);
        $this->assertEquals($cabinFare + 200, $booking->cabins->first()->fare_total);
        $this->assertSame(PaymentStatus::Unpaid, $booking->payment_status);
        $this->assertNotNull($booking->hold_until);
        $this->assertStringContainsString('Price changed since booking: '.self::money($old).' → '.self::money($new).' (+'.self::money(200)."), new price approved by {$admin->name}. Received $0.00, still due ".self::money($new).'.', $booking->admin_notes);
        Mail::assertSent(BookingRestored::class, 1);
    }

    public function test_a_lower_price_on_a_part_paid_booking_lowers_what_is_left_to_pay(): void
    {
        $booking = $this->cancelled();
        $admin = $this->admin();
        $this->pay($booking, 500, $admin);
        $old = (float) $booking->grand_total;
        $this->changePrice($booking, -150);
        $new = $old - 150;

        $this->actingAs($admin, 'admin')->get(route('admin.bookings.show', $booking))->assertOk()
            ->assertSee('−'.self::money(150))->assertSee('Still due at the new price')->assertSee(self::money($new - 500));

        $this->actingAs($admin, 'admin')->post(route('admin.bookings.restore', $booking), ['confirm_price_change' => '1', 'expected_total' => $new])
            ->assertSessionHas('status');

        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertEquals($new, $booking->grand_total);
        $this->assertEquals(500, $booking->amount_paid);
        $this->assertEquals($new - 500, $booking->remaining_amount);
        $this->assertSame(PaymentStatus::Partial, $booking->payment_status);
        $this->assertStringContainsString('(−'.self::money(150).')', $booking->admin_notes);
        $this->assertStringContainsString('Received $500.00, still due '.self::money($new - 500).'.', $booking->admin_notes);
    }

    public function test_a_percentage_admin_discount_follows_the_new_price(): void
    {
        $booking = $this->book();
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->put(route('admin.bookings.discount.apply', $booking), [
            'discount_type' => 'percentage', 'discount_value' => 10, 'discount_reason' => 'Loyal guest',
        ])->assertRedirect();
        $this->actingAs($admin, 'admin')->post(route('admin.bookings.cancel', $booking))->assertRedirect();
        $base = $booking->fresh()->totalBeforeAdminDiscount();
        $this->changePrice($booking, 100);
        $newBase = $base + 100;
        $discount = round($newBase * 0.10, 2);

        $this->actingAs($admin, 'admin')->get(route('admin.bookings.show', $booking))
            ->assertSee('Admin discount (kept)')->assertSee(self::money($newBase - $discount));
        $this->actingAs($admin, 'admin')->post(route('admin.bookings.restore', $booking), ['confirm_price_change' => '1', 'expected_total' => $newBase])
            ->assertSessionHas('status');

        $booking->refresh();
        $this->assertEquals($discount, $booking->admin_discount_amount);
        $this->assertEquals(round($newBase - $discount, 2), $booking->grand_total);
        $this->assertEquals($newBase, $booking->totalBeforeAdminDiscount());
    }
}
