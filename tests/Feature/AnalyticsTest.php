<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Admin → Analytics (App\Reports\AnalyticsReport). January 2030, today being 15 Feb 2030:
 *   D sold 10 Dec 2029, $700, nothing paid (customer d@)                       → the comparison period
 *   A sold Sat 5 Jan 10:15, $1,000, website, seller, $400 bank transfer 6 Jan   (customer a@, new)
 *   B sold Thu 10 Jan 14:30, $500, agent, paid in full in cash 10 Jan           (customer b@, new)
 *   C sold 12 Jan, $800, paid $100 by card 12 Jan, cancelled 20 Jan, the $100 refunded 21 Jan (customer a@)
 *   E sold Sun 20 Jan 18:00, $300, nothing paid                                 (customer d@, returning)
 */
class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const JANUARY = '/admin/analytics?preset=custom&from=2030-01-01&to=2030-01-31';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2030-02-15 12:00:00');
        // The demo bookings out of the way: no open balances (unpaid aging takes every one), no EGP rates
        Booking::query()->update(['display_currency' => 'USD', 'exchange_rate' => 1, 'status' => BookingStatus::Cancelled, 'cancelled_at' => '2029-01-01 00:00:00']);
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function sale(string $at, float $total, array $attributes = []): Booking
    {
        $booking = Booking::where('reference', 'SC2611-K4P2Q')->firstOrFail()->replicate();
        $booking->sailing->forceFill(['departure_date' => '2030-03-15'])->save();
        $booking->forceFill($attributes + [
            'reference' => 'TS'.Str::upper(Str::random(8)),
            'confirmed_at' => $at,
            'status' => BookingStatus::Confirmed,
            'cancelled_at' => null,
            'payment_status' => PaymentStatus::Unpaid,
            'payment_plan' => 'full',
            'fare_total' => $total, 'fees_total' => 0, 'discount_total' => 0, 'offer_discount_total' => 0,
            'agent_discount_total' => 0, 'admin_discount_amount' => 0, 'grand_total' => $total, 'amount_paid' => 0,
            'user_id' => null, 'contact_email' => 'guest@example.com',
            'agent_id' => null, 'seller_id' => null, 'display_currency' => 'USD', 'exchange_rate' => 1,
        ])->save();

        return $booking;
    }

    private function pay(Booking $booking, float $amount, string $at, string $method, string $type = 'payment'): void
    {
        Payment::create(['booking_id' => $booking->id, 'type' => $type, 'method' => $method, 'amount' => $amount, 'currency' => 'USD',
            'received_at' => $at, 'recorded_by' => $this->user('admin@safercruise.test')->id]);
        $booking->syncPaymentTotals();
    }

    /** @return array<string, Booking> */
    private function scenario(): array
    {
        $agent = User::factory()->create(['role' => UserRole::Agent, 'company_name' => 'Blue Waves Travel']);
        $seller = $this->user('seller@safercruise.test');

        $d = $this->sale('2029-12-10 11:00:00', 700, ['contact_email' => 'd@example.com']);
        $a = $this->sale('2030-01-05 10:15:00', 1000, ['contact_email' => 'a@example.com', 'seller_id' => $seller->id]);
        $this->pay($a, 400, '2030-01-06 09:00:00', 'bank_transfer');
        $b = $this->sale('2030-01-10 14:30:00', 500, ['contact_email' => 'b@example.com', 'agent_id' => $agent->id]);
        $this->pay($b, 500, '2030-01-10 15:00:00', 'cash');
        $c = $this->sale('2030-01-12 09:00:00', 800, ['contact_email' => 'a@example.com']);
        $this->pay($c, 100, '2030-01-12 09:30:00', 'card');
        $c->forceFill(['status' => BookingStatus::Cancelled, 'cancelled_at' => '2030-01-20 10:00:00'])->save();
        $this->pay($c, 100, '2030-01-21 10:00:00', 'card', 'refund');
        $e = $this->sale('2030-01-20 18:00:00', 300, ['contact_email' => 'd@example.com']);

        return compact('a', 'b', 'c', 'd', 'e', 'agent', 'seller');
    }

    public function test_figures_and_charts_for_the_period_and_the_comparison(): void
    {
        $s = $this->scenario();

        $response = $this->actingAs($this->user('admin@safercruise.test'), 'admin')->get(self::JANUARY)->assertOk();

        $c = $response->viewData('current');
        $this->assertEqualsWithDelta(1800, $c['sales'], 0.001);
        $this->assertSame(3, $c['bookings']);
        $this->assertEqualsWithDelta(1000, $c['collected'], 0.001);
        $this->assertSame(3, $c['payments']);
        $this->assertEqualsWithDelta(900, $c['outstanding'], 0.001);
        $this->assertSame(1, $c['cancelled']);
        $this->assertEqualsWithDelta(800, $c['cancelled_value'], 0.001);
        $this->assertEqualsWithDelta(100, $c['refunded'], 0.001);
        $this->assertSame([3, 2, 1], [$c['customers'], $c['new'], $c['returning']]);

        // December 2029
        $this->assertSame('2029-12-01', $response->viewData('comparison')[0]->toDateString());
        $this->assertEqualsWithDelta(700, $response->viewData('previous')['sales'], 0.001);

        // Paid / still to pay / cancelled by day, with the comparison's sales lined up
        $trend = $response->viewData('trend');
        $this->assertSame('day', $trend['default']);
        $this->assertSame(['day', 'week'], array_keys($trend['series']));
        $day = $trend['series']['day'];
        $this->assertCount(31, $day['labels']);
        $this->assertEqualsWithDelta(400, $day['paid'][4], 0.001);
        $this->assertEqualsWithDelta(600, $day['unpaid'][4], 0.001);
        $this->assertEqualsWithDelta(800, $day['cancelled'][11], 0.001);
        $this->assertEqualsWithDelta(700, $day['previous']['sales'][9], 0.001);

        // Paid in full, partly paid, unpaid, overdue
        $this->assertEquals([500, 1000, 300, 0], $response->viewData('statuses')['current']['value']);
        $this->assertSame([1, 1, 1, 0], $response->viewData('statuses')['current']['count']);

        // Open balances on 31 Jan by age: A (26 days) and E (11 days), D (52 days); B paid, C cancelled
        $aging = $response->viewData('aging');
        $this->assertEquals([900, 700, 0, 0], $aging['value']);
        $this->assertSame([2, 1, 0, 0], $aging['count']);

        $this->assertSame([['name' => 'Blue Waves Travel', 'total' => 500.0, 'count' => 1, 'average' => 500.0]], $response->viewData('agents'));
        $staff = $response->viewData('staff');
        $this->assertSame([$s['seller']->name, 'Unassigned'], array_column($staff, 'name'));
        $this->assertSame([1, 2], array_column($staff, 'count'));

        // Bank transfer, cash, card, payment link, online: money received (the refund not counted)
        $this->assertEquals([400, 500, 100, 0, 0], $response->viewData('methods')['current']);

        // Sat 10:00, Thu 14:00, Sun 18:00 (rows Sat … Fri)
        $heat = $response->viewData('heatmap');
        $this->assertSame(1, $heat['count'][0][10]);
        $this->assertSame(1, $heat['count'][5][14]);
        $this->assertSame(1, $heat['count'][1][18]);
        $this->assertSame(3, array_sum(array_map('array_sum', $heat['count'])));

        // Channel → cruise → payment
        $flows = collect($response->viewData('flow')['flows'])->mapWithKeys(fn ($f) => [$f['from'].' > '.$f['to'] => $f['flow']]);
        $this->assertEqualsWithDelta(2100, $flows->first(fn ($v, $k) => str_starts_with($k, 'ch:Website (B2C) > ')), 0.001);
        $this->assertEqualsWithDelta(500, $flows->first(fn ($v, $k) => str_starts_with($k, 'ch:Agents (B2B) > ')), 0.001);
        $this->assertEqualsWithDelta(800, $flows->first(fn ($v, $k) => str_ends_with($k, ' > st:Cancelled')), 0.001);
        $this->assertEqualsWithDelta(1000, $flows->first(fn ($v, $k) => str_ends_with($k, ' > st:Part paid')), 0.001);

        $response->assertSee('Analytics')->assertSee('$1,800')->assertSee('▲ 157.1%', false)
            ->assertSee('an-trend')->assertSee('chartjs-chart-sankey')->assertSee('report-print');
    }

    public function test_amounts_in_egp_at_the_rate_of_their_day(): void
    {
        $x = $this->sale('2030-01-05 10:00:00', 100, ['display_currency' => 'EGP', 'exchange_rate' => 50]);
        $this->sale('2030-01-05 12:00:00', 200);                // the day's rate: 50
        $this->sale('2030-01-08 12:00:00', 100);                // no EGP booking that day: the 5th's 50
        $this->sale('2030-01-10 12:00:00', 100, ['display_currency' => 'EGP', 'exchange_rate' => 52]);
        $this->pay($x, 10, '2030-01-03 12:00:00', 'cash');      // before any rate: the first one after, 50
        $this->pay($x, 10, '2030-01-11 12:00:00', 'cash');      // the 10th's 52

        $this->actingAs($this->user('admin@safercruise.test'), 'admin');
        $c = $this->get(self::JANUARY.'&currency=egp')->assertOk()->assertSee('EGP 25,200')->viewData('current');
        $this->assertEqualsWithDelta(25200, $c['sales'], 0.001);
        $this->assertEqualsWithDelta(1020, $c['collected'], 0.001);

        $this->assertEqualsWithDelta(500, $this->get(self::JANUARY)->viewData('current')['sales'], 0.001);
        $this->get(self::JANUARY.'&currency=gbp')->assertSessionHasErrors('currency');
    }

    public function test_a_seller_sees_the_bookings_assigned_to_them(): void
    {
        $this->scenario();

        $response = $this->actingAs($this->user('seller@safercruise.test'), 'admin')->get(self::JANUARY.'&seller=')->assertOk();
        $this->assertEqualsWithDelta(1000, $response->viewData('current')['sales'], 0.001);
        $this->assertSame(1, $response->viewData('current')['bookings']);
        $response->assertSee('These figures cover the bookings assigned to you.');
    }

    public function test_menu_link_default_period_cache_and_export(): void
    {
        $this->scenario();
        $this->actingAs($this->user('admin@safercruise.test'), 'admin');

        // After the dashboard in the menu
        $this->get('/admin')->assertOk()->assertSeeInOrder(['>Dashboard<', '>Analytics<', '>Bookings<'], false);

        // Default: the last 30 days, against the 30 days before
        $response = $this->get('/admin/analytics')->assertOk();
        $this->assertSame('last_30', $response->viewData('filters')->preset);
        $this->assertSame('2030-01-17', $response->viewData('filters')->from->toDateString());
        $this->assertSame(['2029-12-18', '2030-01-16'], array_map(fn ($d) => $d->toDateString(), $response->viewData('comparison')));
        $this->assertSame('2030-02-09', $this->get('/admin/analytics?preset=last_7')->viewData('filters')->from->toDateString());

        // Cached for a few minutes; "Refresh" works them out again
        $this->assertEqualsWithDelta(1800, $this->get(self::JANUARY)->viewData('current')['sales'], 0.001);
        $this->sale('2030-01-15 10:00:00', 200);
        $this->assertEqualsWithDelta(1800, $this->get(self::JANUARY)->viewData('current')['sales'], 0.001);
        $this->assertEqualsWithDelta(2000, $this->get(self::JANUARY.'&fresh=1')->viewData('current')['sales'], 0.001);

        $this->get('/admin/analytics/export?preset=custom&from=2030-01-01&to=2030-01-31')->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertDownload('analytics-2030-01-01_2030-01-31.xlsx');
    }
}
