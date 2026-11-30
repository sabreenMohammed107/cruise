<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\SailingCabinPrice;
use App\Models\User;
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
    private function book(string $email = 'noura@example.com'): Booking
    {
        $ref = $this->postJson('/booking/confirm', [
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
            ->assertDontSee('Restore anyway')->assertDontSee('Cancel booking');

        $this->actingAs($admin, 'admin')->post(route('admin.bookings.restore', $booking))
            ->assertRedirect($page)->assertSessionHas('status', "Booking {$booking->reference} restored to confirmed.");

        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertNull($booking->cancelled_at);
        $this->assertNull($booking->hold_until);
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
}
