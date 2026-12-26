<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Mail\ReconfirmDeclined;
use App\Models\AgentRate;
use App\Models\Booking;
use App\Models\SailingCabinPrice;
use App\Models\User;
use App\Notifications\ReconfirmRequestedNotification;
use App\Support\Format;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Admin → Bookings → Reconfirm requests: the cancelled bookings whose agent asked to reconfirm them (agent portal,
 * App\Services\AgentReconfirm), with a count on the tab, when they asked and whether today's price is the booked
 * one. An admin approves (restores the booking) or declines the request from the booking page; either way the
 * booking leaves the tab and the bell notifications of that request are marked read. The bell opens the booking.
 */
class AdminReconfirmRequestsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-30 10:00:00');
        Mail::fake();
        AgentRate::create(['percent' => 10]);
    }

    private function agent(): User
    {
        $agent = User::factory()->create(['email' => 'agent@redsea.example', 'first_name' => 'Omar', 'last_name' => 'Saleh', 'company_name' => 'Red Sea Travel']);
        $agent->forceFill(['role' => UserRole::Agent])->save();

        return $agent;
    }

    private function staff(string $role = 'admin'): User
    {
        return User::where('email', "{$role}@safercruise.test")->firstOrFail();
    }

    /** Booked by $agent (one balcony cabin, nothing paid), cancelled automatically, then the agent asks to reconfirm it. */
    private function requested(User $agent, array $request = []): Booking
    {
        $ref = $this->actingAs($agent, 'web')->postJson('/booking/confirm', [
            'sailing' => 'RSD-261213',
            'cabins' => [['cabin' => 'balcony', 'guests' => ['adult' => 2, 'child' => 0, 'infant' => 0], 'travellers' => [
                'adult-1' => ['first' => 'Noura', 'last' => 'Alqahtani', 'dob' => '1991-03-02', 'gender' => 'Female', 'nationality' => 'Saudi Arabia'],
                'adult-2' => ['first' => 'Khalid', 'last' => 'Alqahtani', 'dob' => '1988-07-19', 'gender' => 'Male', 'nationality' => 'Saudi Arabia'],
            ]]],
            'contact' => ['email' => 'guest@example.com', 'dial' => '+966', 'phone' => '055 123 4567'],
            'agreed' => true,
        ])->assertCreated()->json('reference');

        $this->travelTo('2026-12-01 10:05:00');
        $this->artisan('bookings:cancel-unpaid')->assertSuccessful();
        $booking = Booking::where('reference', $ref)->firstOrFail();
        $this->assertSame(BookingStatus::Cancelled, $booking->status);

        $this->actingAs($agent, 'web')->post(route('agent.bookings.reconfirm', $booking), $request + ['note' => 'The guest paid by transfer'])
            ->assertSessionHasNoErrors();

        return $booking->refresh();
    }

    private function unreadRequestNotifications(Booking $booking): int
    {
        return $this->staff()->unreadNotifications()->where('type', ReconfirmRequestedNotification::class)->get()
            ->filter(fn ($n) => ($n->data['booking_reference'] ?? null) === $booking->reference)->count();
    }

    public function test_the_tab_lists_pending_requests_with_a_count_the_time_and_the_price(): void
    {
        $booking = $this->requested($this->agent());
        $admin = $this->staff();

        // On every tab: the count, highlighted while something waits; not part of New (the 24-hour hold)
        $this->actingAs($admin, 'admin')->get(route('admin.bookings.index'))->assertOk()
            ->assertSeeText('Reconfirm requests 1')
            ->assertSee('bg-sun-600 text-white"  data-reconfirm-count', false)
            ->assertDontSee(route('admin.bookings.show', $booking), false);

        $this->actingAs($admin, 'admin')->get(route('admin.bookings.index', ['stage' => 'reconfirm']))->assertOk()
            ->assertSee($booking->reference)
            ->assertSee('data-reconfirm-row="'.$booking->reference.'"', false)
            ->assertSeeText('Asked '.Format::date($booking->reconfirm_requested_at->copy()->setTimezone(config('cruise.hold_timezone')), 'j M, H:i'))
            ->assertSee('data-reconfirm-price="same"', false)
            ->assertSeeText('Same price '.Format::money($booking->grand_total, 2))
            ->assertSeeText('The guest paid by transfer')
            // The seed's other cancelled booking was never requested
            ->assertDontSee('SC2605-T9R3B');

        // The Cancelled tab marks it too
        $this->actingAs($admin, 'admin')->get(route('admin.bookings.index', ['stage' => 'cancelled']))->assertOk()
            ->assertSee($booking->reference)->assertSee('data-reconfirm-tag', false)->assertSee('SC2605-T9R3B');
    }

    public function test_a_changed_price_is_marked_on_the_tab_and_the_booking_page(): void
    {
        $booking = $this->requested($this->agent());
        // The price goes up after the request
        $price = SailingCabinPrice::where('sailing_id', $booking->sailing_id)->where('cabin_category_id', $booking->cabin_category_id)->firstOrFail();
        $price->update(['price_double' => (float) $price->price_double + 200]);

        $this->actingAs($this->staff(), 'admin')->get(route('admin.bookings.index', ['stage' => 'reconfirm']))->assertOk()
            ->assertSee('data-reconfirm-price="changed"', false)->assertSeeText('Price changed +');
        $this->actingAs($this->staff(), 'admin')->get(route('admin.bookings.show', $booking))->assertOk()
            ->assertSee('data-reconfirm-price="changed"', false)
            // Approving opens the price dialog first
            ->assertSee('data-restore-price-open data-reconfirm-approve', false);
    }

    public function test_the_bell_opens_the_booking_page_with_the_badge_and_both_actions(): void
    {
        $booking = $this->requested($this->agent());
        $admin = $this->staff();

        $item = collect($this->actingAs($admin, 'admin')->getJson(route('admin.notifications.index'))->assertOk()->json('items'))
            ->firstWhere('type', 'reconfirm_requested');
        $this->assertNotNull($item);
        $this->assertSame(route('admin.bookings.show', $booking), $item['url']);

        $this->actingAs($admin, 'admin')->get($item['url'])->assertOk()
            ->assertSee('data-reconfirm-badge', false)->assertSeeText('Reconfirm requested')
            ->assertSee('data-reconfirm-request', false)
            ->assertSee('data-reconfirm-price="same"', false)
            ->assertSee('form="restore-form" class="btn btn-primary btn-sm" data-reconfirm-approve', false)
            ->assertSee(route('admin.bookings.reconfirm.decline', $booking), false)
            // Back to the tab from the breadcrumb
            ->assertSee(route('admin.bookings.index', ['stage' => 'reconfirm']), false);

        // Supervisors see the request, without the buttons
        $this->actingAs($this->staff('supervisor'), 'admin')->get($item['url'])->assertOk()
            ->assertSee('data-reconfirm-badge', false)->assertSee('data-reconfirm-request', false)
            ->assertDontSee('data-reconfirm-actions', false);
    }

    public function test_approving_restores_the_booking_and_it_leaves_the_tab(): void
    {
        $booking = $this->requested($this->agent());
        $admin = $this->staff();
        $this->assertSame(1, $this->unreadRequestNotifications($booking));

        $this->actingAs($admin, 'admin')->post(route('admin.bookings.restore', $booking))
            ->assertRedirect(route('admin.bookings.show', $booking))
            ->assertSessionHas('status', fn (string $s) => str_contains($s, 'reconfirm request is approved'));

        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertNull($booking->reconfirm_requested_at);
        $this->assertStringContainsString("Agent's reconfirm request approved.", $booking->admin_notes);
        $this->assertSame(0, $this->unreadRequestNotifications($booking));

        $this->actingAs($admin, 'admin')->get(route('admin.bookings.index', ['stage' => 'reconfirm']))->assertOk()
            ->assertSeeText('Reconfirm requests 0')->assertDontSee('data-reconfirm-row', false)->assertSeeText('No reconfirm requests waiting.');
    }

    public function test_declining_keeps_it_cancelled_tells_the_agent_and_it_leaves_the_tab(): void
    {
        $agent = $this->agent();
        $booking = $this->requested($agent);
        $admin = $this->staff();

        $this->actingAs($admin, 'admin')->post(route('admin.bookings.reconfirm.decline', $booking), ['decline_reason' => 'The cabins are sold out.'])
            ->assertRedirect(route('admin.bookings.show', $booking))
            ->assertSessionHas('status', fn (string $s) => str_contains($s, 'The agent was emailed (agent@redsea.example)'))
            ->assertSessionMissing('error');

        // The agent is emailed, with the reason; not the guest
        Mail::assertSent(ReconfirmDeclined::class, fn (ReconfirmDeclined $m) => $m->hasTo('agent@redsea.example')
            && $m->booking->is($booking) && $m->reason === 'The cabins are sold out.');
        Mail::assertNotSent(ReconfirmDeclined::class, fn (ReconfirmDeclined $m) => $m->hasTo('guest@example.com'));
        Mail::assertSent(ReconfirmDeclined::class, 1);

        $booking->refresh();
        $this->assertSame(BookingStatus::Cancelled, $booking->status);
        $this->assertNull($booking->reconfirm_requested_at);
        $this->assertNotNull($booking->reconfirm_declined_at);
        $this->assertSame('The cabins are sold out.', $booking->reconfirm_decline_reason);
        $this->assertStringContainsString('reconfirm request declined by', $booking->admin_notes);
        $this->assertStringContainsString('Decline email sent to the agent (agent@redsea.example).', $booking->admin_notes);
        $this->assertSame(0, $this->unreadRequestNotifications($booking));

        $this->actingAs($admin, 'admin')->get(route('admin.bookings.index', ['stage' => 'reconfirm']))->assertOk()
            ->assertSeeText('Reconfirm requests 0')->assertDontSee('data-reconfirm-row', false);
        $this->actingAs($admin, 'admin')->get(route('admin.bookings.show', $booking))->assertOk()
            ->assertDontSee('data-reconfirm-badge', false)->assertSee('data-reconfirm-declined', false)->assertSee('The cabins are sold out.');
        // Twice: nothing to decline any more
        $this->actingAs($admin, 'admin')->post(route('admin.bookings.reconfirm.decline', $booking))->assertSessionHas('error');

        // The agent sees the decline and the reason, and can't ask again
        $this->actingAs($agent, 'web')->get(route('agent.bookings.show', $booking))->assertOk()
            ->assertSee('data-reconfirm-declined', false)->assertSee('The cabins are sold out.')->assertDontSee('data-reconfirm-form', false);
        $this->actingAs($agent, 'web')->get(route('agent.bookings'))->assertSee('data-reconfirm-declined-tag', false);
        $this->actingAs($agent, 'web')->post(route('agent.bookings.reconfirm', $booking))
            ->assertSessionHasErrors(['reconfirm' => __('agent.reconfirm.refused.declined')]);
        $this->actingAs($agent, 'web')->get('/agent')->assertDontSee('data-todo-item="reconfirm"', false);

        // The team can still restore it afterwards: the decline no longer applies
        $this->actingAs($admin, 'admin')->post(route('admin.bookings.restore', $booking))->assertRedirect();
        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertNull($booking->reconfirm_declined_at);
        $this->assertNull($booking->reconfirm_decline_reason);
    }

    public function test_the_decline_email_says_why_and_links_to_the_agent_portal_in_the_booking_language(): void
    {
        $booking = $this->requested($this->agent());

        $html = (new ReconfirmDeclined($booking, 'The cabins are sold out.'))->render();
        $this->assertStringContainsString(__('emails.reconfirm_declined_title', [], 'en'), $html);
        $this->assertStringContainsString($booking->reference, $html);
        $this->assertStringContainsString('The cabins are sold out.', $html);
        $this->assertStringContainsString(route('agent.bookings.show', $booking), $html);
        $this->assertStringContainsString('Hello Omar,', $html);
        $this->assertSame(__('emails.reconfirm_declined_subject', ['ref' => $booking->reference], 'en'),
            (new ReconfirmDeclined($booking))->envelope()->subject);

        // No reason given: no reason box
        $this->assertStringNotContainsString(__('emails.reconfirm_declined_reason', [], 'en'), (new ReconfirmDeclined($booking))->render());

        // Booked in Arabic: the email is in Arabic, right to left
        $booking->forceFill(['locale' => 'ar'])->save();
        $mail = new ReconfirmDeclined($booking->fresh(), 'الكبائن نفدت');
        $html = $mail->render();
        $this->assertSame('ar', $mail->locale);
        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString(__('emails.reconfirm_declined_title', [], 'ar'), $html);
        $this->assertStringContainsString('الكبائن نفدت', $html);
    }

    public function test_a_failed_decline_email_never_undoes_the_decline_and_the_admin_is_told(): void
    {
        $booking = $this->requested($this->agent());
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $this->actingAs($this->staff(), 'admin')->post(route('admin.bookings.reconfirm.decline', $booking))
            ->assertRedirect(route('admin.bookings.show', $booking))
            ->assertSessionHas('error', 'The decline email could not be sent to agent@redsea.example: let the agent know yourself.');

        $booking->refresh();
        $this->assertNotNull($booking->reconfirm_declined_at);
        $this->assertNull($booking->reconfirm_requested_at);
        $this->assertStringContainsString('Decline email could not be sent to the agent (agent@redsea.example).', $booking->admin_notes);
    }

    public function test_only_admins_decline(): void
    {
        $booking = $this->requested($this->agent());

        $this->actingAs($this->staff('supervisor'), 'admin')->post(route('admin.bookings.reconfirm.decline', $booking))->assertForbidden();
        $this->actingAs($this->staff('seller'), 'admin')->post(route('admin.bookings.reconfirm.decline', $booking))->assertForbidden();
        $this->assertNotNull($booking->fresh()->reconfirm_requested_at);
    }
}
