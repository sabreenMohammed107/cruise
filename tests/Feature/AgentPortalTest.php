<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Models\AgentRate;
use App\Models\Booking;
use App\Models\SailingCabinPrice;
use App\Models\User;
use App\Notifications\ReconfirmRequestedNotification;
use App\Services\AgentStatement;
use App\Support\Format;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Agent portal (/agent): an agent sees only their own bookings, asks the team to reconfirm one cancelled for
 * non-payment (App\Services\AgentReconfirm: the price and cabins are checked first, an admin restores it), and sees
 * their reports (App\Services\AgentStatement, the same figures as Admin → Agents → View).
 */
class AgentPortalTest extends TestCase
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

    private function agent(string $email = 'agent@redsea.example'): User
    {
        $agent = User::factory()->create(['email' => $email, 'first_name' => 'Omar', 'last_name' => 'Saleh', 'company_name' => 'Red Sea Travel']);
        $agent->forceFill(['role' => UserRole::Agent])->save();

        return $agent;
    }

    private function admin(): User
    {
        return User::where('email', 'admin@safercruise.test')->firstOrFail();
    }

    /** One balcony cabin on RSD-261213, booked by $agent at agent rates (held 24 hours, nothing paid). */
    private function book(User $agent, string $first = 'Noura'): Booking
    {
        $ref = $this->actingAs($agent, 'web')->postJson('/booking/confirm', [
            'sailing' => 'RSD-261213',
            'cabins' => [['cabin' => 'balcony', 'guests' => ['adult' => 2, 'child' => 0, 'infant' => 0], 'travellers' => [
                'adult-1' => ['first' => $first, 'last' => 'Alqahtani', 'dob' => '1991-03-02', 'gender' => 'Female', 'nationality' => 'Saudi Arabia'],
                'adult-2' => ['first' => 'Khalid', 'last' => 'Alqahtani', 'dob' => '1988-07-19', 'gender' => 'Male', 'nationality' => 'Saudi Arabia'],
            ]]],
            'contact' => ['email' => 'guest@example.com', 'dial' => '+966', 'phone' => '055 123 4567'],
            'agreed' => true,
        ])->assertCreated()->json('reference');

        return Booking::where('reference', $ref)->firstOrFail();
    }

    /** Booked by $agent, then cancelled automatically when the hold ran out with nothing paid. */
    private function cancelledForNonPayment(User $agent): Booking
    {
        $booking = $this->book($agent);
        $this->travelTo('2026-12-01 10:05:00');
        $this->artisan('bookings:cancel-unpaid')->assertSuccessful();
        $booking->refresh();
        $this->assertSame(BookingStatus::Cancelled, $booking->status);
        $this->assertSame(Booking::CANCELLED_UNPAID, $booking->cancel_reason);

        return $booking;
    }

    private function changePrice(Booking $booking, float $by): void
    {
        $price = SailingCabinPrice::where('sailing_id', $booking->sailing_id)->where('cabin_category_id', $booking->cabin_category_id)->firstOrFail();
        $price->update(['price_double' => (float) $price->price_double + $by]);
    }

    public function test_only_agents_open_the_portal(): void
    {
        $this->get('/agent/bookings')->assertRedirect(route('login'));
        $this->get('/agent')->assertRedirect(route('login'));
        $this->get('/agent/reports')->assertRedirect(route('login'));

        $customer = User::factory()->create();
        $this->actingAs($customer, 'web')->get('/agent/bookings')->assertForbidden();
        $this->actingAs($customer, 'web')->get('/agent/reports')->assertForbidden();
        // Customers keep "My bookings" in the header, agents get the portal instead
        $this->actingAs($customer, 'web')->get('/')->assertDontSee('data-agent-portal-link', false);

        $agent = $this->agent();
        $this->actingAs($agent, 'web')->get('/agent')->assertOk()
            ->assertSee(__('agent.dashboard.welcome', ['name' => 'Omar']))->assertSee(__('agent.dashboard.todo_none'))
            // Its own dashboard frame: no site footer
            ->assertSee('data-agent-portal', false)->assertDontSee('<footer', false);
        $this->actingAs($agent, 'web')->get('/agent/bookings')->assertOk()->assertSee(__('agent.bookings.empty'));
        $this->actingAs($agent, 'web')->get('/')->assertSee('data-agent-portal-link', false);
    }

    public function test_an_agent_sees_only_their_own_bookings(): void
    {
        $agent = $this->agent();
        $other = $this->agent('other@agency.example');
        $mine = $this->book($agent, 'Noura');
        $theirs = $this->book($other, 'Huda');

        $this->actingAs($agent, 'web')->get('/agent/bookings')->assertOk()
            ->assertSee($mine->reference)->assertDontSee($theirs->reference)
            ->assertSee('Noura Alqahtani')->assertSee(Format::money($mine->grand_total, 2));
        $this->actingAs($agent, 'web')->get(route('agent.bookings.show', $mine))->assertOk()
            ->assertSee($mine->reference)->assertSee(__('agent.booking.no_payments'));
        $this->actingAs($agent, 'web')->get(route('agent.bookings.show', $theirs))->assertNotFound();
        $this->actingAs($agent, 'web')->post(route('agent.bookings.reconfirm', $theirs))->assertNotFound();

        // Search and stage filter
        $this->actingAs($agent, 'web')->get('/agent/bookings?q=noura+alq')->assertSee($mine->reference);
        $this->actingAs($agent, 'web')->get('/agent/bookings?q=nobody')->assertDontSee($mine->reference)->assertSee(__('agent.bookings.empty_filtered'));
        $this->actingAs($agent, 'web')->get('/agent/bookings?stage=new')->assertSee($mine->reference);
        $this->actingAs($agent, 'web')->get('/agent/bookings?stage=cancelled')->assertDontSee($mine->reference);

        // The agent opens the voucher of their booking
        $this->actingAs($agent, 'web')->get(route('booking.confirmation', $mine))->assertOk();
    }

    public function test_the_agent_asks_to_reconfirm_at_an_unchanged_price_and_an_admin_restores_it(): void
    {
        Notification::fake();
        $agent = $this->agent();
        $booking = $this->cancelledForNonPayment($agent);
        $page = route('agent.bookings.show', $booking);

        $this->actingAs($agent, 'web')->get($page)->assertOk()
            ->assertSee('data-reconfirm-price="same"', false)
            ->assertSee(Format::money($booking->grand_total, 2))
            ->assertSee('data-reconfirm-form', false)
            ->assertDontSee('name="accept_price_change"', false);

        $this->actingAs($agent, 'web')->post(route('agent.bookings.reconfirm', $booking), ['note' => 'The guest paid by transfer today'])
            ->assertRedirect($page)->assertSessionHas('status', __('agent.reconfirm.sent', ['ref' => $booking->reference]));

        // Only a request: still cancelled, recorded, the team notified
        $booking->refresh();
        $this->assertSame(BookingStatus::Cancelled, $booking->status);
        $this->assertNotNull($booking->reconfirm_requested_at);
        $this->assertSame('The guest paid by transfer today', $booking->reconfirm_request_note);
        $this->assertStringContainsString('Agent Omar Saleh (Red Sea Travel) asked to reconfirm this booking', $booking->admin_notes);
        $this->assertStringContainsString('Price unchanged', $booking->admin_notes);
        Notification::assertSentTo($this->admin(), ReconfirmRequestedNotification::class,
            fn (ReconfirmRequestedNotification $n) => $n->booking->is($booking) && ! $n->priceChanged);
        Notification::assertNotSentTo($agent, ReconfirmRequestedNotification::class);

        // Not twice
        $this->actingAs($agent, 'web')->get($page)->assertSee('data-reconfirm-requested', false)->assertDontSee('data-reconfirm-form', false);
        $this->actingAs($agent, 'web')->post(route('agent.bookings.reconfirm', $booking))
            ->assertSessionHasErrors(['reconfirm' => __('agent.reconfirm.refused.requested')]);

        // The admin sees the request and restores it: the request is answered
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->get(route('admin.bookings.show', $booking))->assertOk()
            ->assertSee('data-reconfirm-request', false)->assertSee('asked to reconfirm this booking')->assertSee('The guest paid by transfer today');
        $this->actingAs($admin, 'admin')->get(route('admin.bookings.index', ['stage' => 'cancelled']))->assertSee('Reconfirm requested');
        $this->actingAs($admin, 'admin')->post(route('admin.bookings.restore', $booking))->assertRedirect();

        $booking->refresh();
        $this->assertSame(BookingStatus::Confirmed, $booking->status);
        $this->assertNull($booking->reconfirm_requested_at);
        $this->assertNull($booking->reconfirm_request_note);
        $this->assertNull($booking->cancel_reason);
        $this->actingAs($agent, 'web')->get($page)->assertOk()->assertDontSee('data-reconfirm', false);
    }

    public function test_a_changed_price_is_shown_and_must_be_accepted(): void
    {
        Notification::fake();
        $agent = $this->agent();
        $booking = $this->cancelledForNonPayment($agent);
        $old = (float) $booking->grand_total;
        $this->changePrice($booking, 200);
        $page = route('agent.bookings.show', $booking);

        $this->actingAs($agent, 'web')->get($page)->assertOk()
            ->assertSee('data-reconfirm-price="changed"', false)
            ->assertSee(Format::money($old, 2))
            ->assertSee('name="accept_price_change"', false);

        // Without ticking the box: refused, nothing recorded
        $this->actingAs($agent, 'web')->post(route('agent.bookings.reconfirm', $booking))
            ->assertSessionHasErrors(['accept_price_change' => __('agent.reconfirm.accept_required')]);
        $this->assertNull($booking->fresh()->reconfirm_requested_at);
        Notification::assertSentTimes(ReconfirmRequestedNotification::class, 0);

        // Accepted: recorded with old → new for the team
        $this->actingAs($agent, 'web')->post(route('agent.bookings.reconfirm', $booking), ['accept_price_change' => '1'])
            ->assertRedirect($page)->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertNotNull($booking->reconfirm_requested_at);
        $this->assertSame(BookingStatus::Cancelled, $booking->status);
        $this->assertStringContainsString('Price changed since booking: '.Format::money($old, 2).' → ', $booking->admin_notes);
        $this->assertStringContainsString('accepted by the agent', $booking->admin_notes);
        Notification::assertSentTo($this->admin(), ReconfirmRequestedNotification::class, fn ($n) => $n->priceChanged);
    }

    public function test_cabins_no_longer_available_are_a_warning(): void
    {
        $agent = $this->agent();
        $booking = $this->cancelledForNonPayment($agent);
        SailingCabinPrice::where('sailing_id', $booking->sailing_id)->where('cabin_category_id', $booking->cabin_category_id)->update(['is_sold_out' => true]);

        $this->actingAs($agent, 'web')->get(route('agent.bookings.show', $booking))->assertOk()
            ->assertSee('data-reconfirm-unavailable', false)->assertSee('data-reconfirm-form', false);
        $this->actingAs($agent, 'web')->post(route('agent.bookings.reconfirm', $booking))->assertSessionHasNoErrors();
        $this->assertStringContainsString('Its cabins are not available at the moment', $booking->fresh()->admin_notes);
    }

    public function test_bookings_cancelled_by_staff_or_on_a_departed_sailing_cant_be_requested(): void
    {
        Notification::fake();
        $agent = $this->agent();

        // Not cancelled at all
        $live = $this->book($agent);
        $this->actingAs($agent, 'web')->post(route('agent.bookings.reconfirm', $live))
            ->assertSessionHasErrors(['reconfirm' => __('agent.reconfirm.refused.not_cancelled')]);

        // Cancelled by an admin
        $byStaff = $this->book($agent);
        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.cancel', $byStaff))->assertRedirect();
        $this->assertSame(Booking::CANCELLED_BY_STAFF, $byStaff->fresh()->cancel_reason);
        $this->actingAs($agent, 'web')->get(route('agent.bookings.show', $byStaff))->assertOk()
            ->assertSee('data-reconfirm-refused="by_staff"', false)->assertDontSee('data-reconfirm-form', false);
        $this->actingAs($agent, 'web')->post(route('agent.bookings.reconfirm', $byStaff))
            ->assertSessionHasErrors(['reconfirm' => __('agent.reconfirm.refused.by_staff')]);

        // Cancelled for non-payment, but the sailing has since been cancelled
        $unpaid = $this->cancelledForNonPayment($agent);
        $unpaid->sailing->update(['status' => 'cancelled']);
        $this->actingAs($agent, 'web')->get(route('agent.bookings.show', $unpaid))->assertOk()
            ->assertSee('data-reconfirm-refused="blocked"', false);
        $this->actingAs($agent, 'web')->post(route('agent.bookings.reconfirm', $unpaid))
            ->assertSessionHasErrors(['reconfirm' => __('agent.reconfirm.refused.blocked')]);

        $this->assertNull($byStaff->fresh()->reconfirm_requested_at);
        $this->assertNull($unpaid->fresh()->reconfirm_requested_at);
        Notification::assertSentTimes(ReconfirmRequestedNotification::class, 0);
    }

    public function test_the_dashboard_shows_figures_the_chart_and_what_needs_doing(): void
    {
        $agent = $this->agent();
        $unpaid = $this->cancelledForNonPayment($agent);
        $held = $this->book($agent, 'Huda');
        $part = $this->book($agent, 'Sara');
        $this->actingAs($this->admin(), 'admin')->post(route('admin.bookings.payments.store', $part), [
            'type' => 'payment', 'method' => 'bank_transfer', 'amount' => 100, 'received_at' => now()->toDateTimeString(),
        ])->assertRedirect();

        $totals = AgentStatement::totals($agent->agentBookings()->get());
        $this->actingAs($agent, 'web')->get('/agent')->assertOk()
            ->assertSee('data-stat="count">3<', false)
            ->assertSee('data-stat="net">'.Format::money($totals['net'], 2).'<', false)
            ->assertSee('data-stat="due">'.Format::money($totals['due'], 2).'<', false)
            ->assertSee('data-stage-count="new">1<', false)
            ->assertSee('data-stage-count="part_paid">1<', false)
            ->assertSee('data-stage-count="cancelled">1<', false)
            // What needs doing: the held one, the balance, the one to reconfirm
            ->assertSee('data-todo-item="held"', false)->assertSee('data-todo-item="balance"', false)->assertSee('data-todo-item="reconfirm"', false)
            ->assertSee(route('agent.bookings.show', $unpaid))->assertSee($held->reference)
            // The chart: the last 6 months, this one last
            ->assertSee('data-month-chart="dashboard"', false)->assertSee('"keys":["2026-07","2026-08","2026-09","2026-10","2026-11","2026-12"]', false);

        // Once asked to reconfirm, it leaves the list
        $this->actingAs($agent, 'web')->post(route('agent.bookings.reconfirm', $unpaid))->assertSessionHasNoErrors();
        $this->actingAs($agent, 'web')->get('/agent')->assertDontSee('data-todo-item="reconfirm"', false);
    }

    public function test_agents_land_on_their_dashboard_after_signing_in(): void
    {
        $agent = User::factory()->create(['email' => 'omar@redsea.example', 'password' => 'secret123']);
        $agent->forceFill(['role' => UserRole::Agent])->save();
        $this->post('/login', ['email' => 'omar@redsea.example', 'password' => 'secret123'])->assertRedirect(route('agent.dashboard'));
    }

    public function test_reports_sum_up_the_agents_bookings_like_the_admin_statement(): void
    {
        $agent = $this->agent();
        $other = $this->agent('other@agency.example');
        $paid = $this->book($agent);
        $part = $this->book($agent);
        $this->book($agent); // nothing paid
        $this->book($other);
        $admin = $this->admin();
        foreach ([[$paid, (float) $paid->grand_total], [$part, 100]] as [$booking, $amount]) {
            $this->actingAs($admin, 'admin')->post(route('admin.bookings.payments.store', $booking), [
                'type' => 'payment', 'method' => 'bank_transfer', 'amount' => $amount, 'received_at' => now()->toDateTimeString(),
            ])->assertRedirect();
        }
        $cancelled = $this->book($agent);
        $this->actingAs($admin, 'admin')->post(route('admin.bookings.cancel', $cancelled))->assertRedirect();

        $bookings = $agent->agentBookings()->get();
        $totals = AgentStatement::totals($bookings);
        $this->assertSame(['new' => 1, 'part_paid' => 1, 'confirmed' => 1, 'cancelled' => 1], AgentStatement::stages($bookings));
        $this->assertSame(3, $totals['count']);
        $this->assertSame(1, $totals['cancelled']);
        $this->assertEqualsWithDelta((float) $paid->grand_total + 100, $totals['paid'], 0.001);

        $response = $this->actingAs($agent, 'web')->get('/agent/reports')->assertOk();
        $response->assertSee('data-stat="all">4<', false)
            ->assertSee('data-stat="confirmed">1<', false)
            ->assertSee('data-stat="part_paid">1<', false)
            ->assertSee('data-stat="new">1<', false)
            ->assertSee('data-stat="cancelled">1<', false)
            ->assertSee('data-stat="net">'.Format::money($totals['net'], 2).'<', false)
            ->assertSee('data-stat="paid">'.Format::money($totals['paid'], 2).'<', false)
            ->assertSee('data-stat="due">'.Format::money($totals['due'], 2).'<', false);

        // The admin statement shows the same totals
        $this->actingAs($admin, 'admin')->get(route('admin.agents.show', $agent))->assertOk()
            ->assertSee(Format::money($totals['net'], 2))->assertSee(Format::money($totals['due'], 2));

        // A period with no bookings
        $this->actingAs($agent, 'web')->get('/agent/reports?from=2026-01-01&to=2026-01-31')->assertOk()
            ->assertSee('data-stat="all">0<', false)->assertSee(__('agent.reports.empty'));
        $this->actingAs($agent, 'web')->get('/agent/reports?from=2026-02-01&to=2026-01-01')->assertSessionHasErrors('to');
    }
}
