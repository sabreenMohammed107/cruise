<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Step 44: Admin → Reports → Agents (App\Reports\AgentsReport): every current agent with their bookings, net sales
 * and commission in the period (all time by default), activity and search filters, pages, and the Excel file with
 * every matching agent and a totals row. Admins only.
 */
class AgentsReportTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const JANUARY = '?preset=custom&from=2030-01-01&to=2030-01-31';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2030-03-01');
    }

    private function admin(): User
    {
        return User::where('email', 'admin@safercruise.test')->firstOrFail();
    }

    private function agent(string $name, string $company, string $email, ?string $phone = null): User
    {
        return User::factory()->create(['name' => $name, 'company_name' => $company, 'email' => $email, 'phone_dial' => '+966', 'phone' => $phone,
            'role' => UserRole::Agent, 'created_at' => '2029-06-01 09:00:00']);
    }

    /** A booking made by $agent at $at, copied from a demo booking with simple figures. */
    private function sale(User $agent, string $at, float $total, float $commission, BookingStatus $status = BookingStatus::Confirmed): Booking
    {
        $booking = Booking::where('reference', 'SC2611-K4P2Q')->firstOrFail()->replicate();
        $booking->forceFill([
            'reference' => 'TS'.Str::upper(Str::random(8)), 'confirmed_at' => $at, 'status' => $status,
            'cancelled_at' => $status === BookingStatus::Cancelled ? $at : null, 'payment_status' => PaymentStatus::Unpaid,
            'grand_total' => $total, 'agent_discount_total' => $commission, 'amount_paid' => 0, 'agent_id' => $agent->id,
        ])->save();

        return $booking;
    }

    /** Red Sea Travel: 2 bookings in January (one cancelled); Nile Tours: one in February; Delta Trips: none. */
    private function agents(): array
    {
        $red = $this->agent('Adel Salem', 'Red Sea Travel', 'adel@redsea.test', '501 112 233');
        $nile = $this->agent('Mona Fahmy', 'Nile Tours', 'mona@nile.test');
        $delta = $this->agent('Omar Zaki', 'Delta Trips', 'omar@delta.test');
        $this->sale($red, '2030-01-10 10:00:00', 1000, 80);
        $this->sale($red, '2030-01-20 10:00:00', 500, 40, BookingStatus::Cancelled);
        $this->sale($nile, '2030-02-05 10:00:00', 2000, 160);

        return [$red, $nile, $delta];
    }

    public function test_cards_table_and_totals_for_a_period(): void
    {
        [$red, $nile, $delta] = $this->agents();
        $agents = User::agents()->count();

        $response = $this->actingAs($this->admin(), 'admin')->get('/admin/reports/agents'.self::JANUARY)->assertOk();
        $data = $response->viewData('kpis');
        $this->assertSame($agents, $data['agents']);
        $this->assertSame(1, $data['with']); // Red Sea only: Nile Tours booked in February
        $this->assertSame($agents - 1, $data['without']);
        $this->assertSame(2, $data['bookings']);
        $this->assertSame(1, $data['cancelled']);
        // Net sales and commission leave the cancelled booking out
        $this->assertEquals(1000, $data['revenue']);
        $this->assertEquals(80, $data['commission']);

        $rows = collect($response->viewData('agents')->items())->keyBy('id');
        $this->assertSame($red->id, $response->viewData('agents')->items()[0]['id']); // most sales first
        $this->assertSame([2, 1, 1], [$rows[$red->id]['bookings'], $rows[$red->id]['confirmed'], $rows[$red->id]['cancelled']]);
        $this->assertSame('2030-01-20', $rows[$red->id]['last_booking']->toDateString());
        $this->assertSame(0, $rows[$nile->id]['bookings']);
        $this->assertNull($rows[$delta->id]['last_booking']);

        $response->assertSee('Red Sea Travel')->assertSee('adel@redsea.test')->assertSee('+966 501 112 233')
            ->assertSee(route('admin.agents.show', $red), false)
            ->assertSee('Agents without bookings')->assertSee('data-agents-total', false)
            // Its own filters; no comparison for this report
            ->assertSee('name="activity"', false)->assertSee('name="q"', false)->assertDontSee('name="compare"', false);
    }

    public function test_all_time_is_the_default_period(): void
    {
        [$red, $nile] = $this->agents();

        $response = $this->actingAs($this->admin(), 'admin')->get('/admin/reports/agents')->assertOk()->assertSee('All time');
        $rows = collect($response->viewData('agents')->items())->keyBy('id');
        $this->assertSame(1, $rows[$nile->id]['bookings']);
        $this->assertEquals(2000, $rows[$nile->id]['revenue']);
        $this->assertSame($nile->id, $response->viewData('agents')->items()[0]['id']);
    }

    public function test_activity_and_search_filter_the_table_not_the_cards(): void
    {
        [$red, $nile, $delta] = $this->agents();
        $this->actingAs($this->admin(), 'admin');
        $ids = fn (string $query) => collect($this->get('/admin/reports/agents'.self::JANUARY.$query)->assertOk()->viewData('agents')->items())->pluck('id')->all();

        $this->assertSame([$red->id], $ids('&activity=with'));
        $this->assertNotContains($red->id, $ids('&activity=without'));
        $this->assertContains($delta->id, $ids('&activity=without'));
        $this->assertSame([$nile->id], $ids('&q=nile'));
        $this->assertSame([$delta->id], $ids('&q=omar@delta'));
        $this->assertSame([$red->id], $ids('&q=501-112')); // phone, other separators
        $this->assertSame([], $ids('&q=nile&activity=with'));

        $response = $this->get('/admin/reports/agents'.self::JANUARY.'&q=nile')->assertOk();
        $this->assertSame(User::agents()->count(), $response->viewData('kpis')['agents']);
        $this->assertSame(1, $response->viewData('totals')['rows']);
        // Period links and export keep the report's own filters
        $response->assertSee('activity', false)->assertSee(e(route('admin.reports.export', ['agents', 'preset' => 'custom', 'from' => '2030-01-01', 'to' => '2030-01-31', 'q' => 'nile'])), false);

        $this->get('/admin/reports/agents?activity=nope')->assertSessionHasErrors('activity');
    }

    public function test_pages_keep_the_filters(): void
    {
        foreach (range(1, 30) as $i) {
            $this->agent("Agent $i", "Agency $i", "agent$i@pages.test");
        }
        $response = $this->actingAs($this->admin(), 'admin')->get('/admin/reports/agents?activity=without')->assertOk();
        $page = $response->viewData('agents');
        $this->assertCount(25, $page->items());
        $this->assertGreaterThan(25, $page->total());
        $this->assertStringContainsString('activity=without', $page->url(2));
        $this->assertStringContainsString('preset=all', $page->url(2));
        $this->assertCount($page->total() - 25, $this->get($page->url(2))->assertOk()->viewData('agents')->items());
    }

    public function test_excel_has_every_matching_agent_and_a_totals_row(): void
    {
        foreach (range(1, 30) as $i) {
            $this->agent("Agent $i", "Agency $i", "agent$i@pages.test");
        }
        [$red] = $this->agents();

        $response = $this->actingAs($this->admin(), 'admin')->get('/admin/reports/agents/export?q=red+sea')->assertOk();
        $this->assertStringContainsString('agents-all-time_2030-03-01.xlsx', $response->headers->get('content-disposition'));
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path));
        $this->assertStringContainsString('<sheet name="Summary"', $zip->getFromName('xl/workbook.xml'));
        $this->assertStringContainsString('<sheet name="Agents"', $zip->getFromName('xl/workbook.xml'));
        $sheet = $zip->getFromName('xl/worksheets/sheet2.xml');
        $this->assertNotFalse(simplexml_load_string($sheet));
        $this->assertStringContainsString('Red Sea Travel', $sheet);
        $this->assertStringNotContainsString('Agency 1', $sheet); // the search applies
        $this->assertStringContainsString('Total: 1 agent', $sheet);
        $this->assertStringContainsString('Search: &quot;red sea&quot;', $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        @unlink($path);

        // Without filters: every agent, not only the first page
        $response = $this->get('/admin/reports/agents/export')->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $zip->open($path);
        $sheet = $zip->getFromName('xl/worksheets/sheet2.xml');
        $this->assertStringContainsString('Agency 30', $sheet);
        $this->assertStringContainsString('Total: '.User::agents()->count().' agents', $sheet);
        $zip->close();
        @unlink($path);
    }

    public function test_admins_only_and_in_the_sidebar(): void
    {
        $this->agents();
        $supervisor = User::where('role', UserRole::Supervisor)->firstOrFail();
        $this->actingAs($supervisor, 'admin')->get('/admin/reports/agents')->assertForbidden();
        $this->get('/admin/reports/agents/export')->assertForbidden();
        $this->get('/admin/reports')->assertOk()->assertDontSee(route('admin.reports.show', 'agents'), false);

        $this->actingAs($this->admin(), 'admin')->get('/admin/reports')->assertOk()
            ->assertSee(route('admin.reports.show', 'agents'), false)
            ->assertSee('All reports');
    }

    public function test_language_files_have_the_same_keys(): void
    {
        $keys = fn (string $locale) => array_keys(\Illuminate\Support\Arr::dot(trans('admin_reports', [], $locale)));
        $this->assertSame($keys('en'), $keys('ar'));
        $this->assertSame('الوكلاء', trans('admin_reports.agents.title', [], 'ar'));
    }
}
