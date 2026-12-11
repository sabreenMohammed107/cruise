<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Exceptions\BookingsPausedException;
use App\Models\AssistantConversation;
use App\Models\Booking;
use App\Models\Sailing;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Assistant\Assistant;
use App\Services\BookingService;
use App\Support\BookingPause;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Admin → Cruises → "Pause All Cruise Bookings (B2C & B2B Price Update Mode)" (App\Support\BookingPause): while on,
 * every booking path is refused (booking page, agents, chat, BookingService itself); browsing still works.
 */
class BookingPauseTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const EN = 'All cruise bookings are temporarily paused while we update schedules and pricing. Please check back shortly.';

    private const AR = 'تم إيقاف جميع حجوزات الكروز مؤقتاً لتحديث الأسعار والمواعيد، يرجى المحاولة لاحقاً.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-11');
        Mail::fake();
    }

    private function admin(): User
    {
        return User::where('email', 'admin@safercruise.test')->firstOrFail();
    }

    private function user(UserRole $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    /** RSD-261213, balcony, 2 adults (BookingFlowTest's payload shape). */
    private function payload(): array
    {
        return [
            'sailing' => 'RSD-261213',
            'cabin' => 'balcony',
            'guests' => ['adult' => 2, 'child' => 0, 'infant' => 0],
            'travellers' => [
                'adult-1' => ['first' => 'Noura', 'last' => 'Alqahtani', 'dob' => '1991-03-02', 'gender' => 'Female', 'nationality' => 'Saudi Arabia'],
                'adult-2' => ['first' => 'Khalid', 'last' => 'Alqahtani', 'dob' => '1988-07-19', 'gender' => 'Male', 'nationality' => 'Saudi Arabia'],
            ],
            'contact' => ['email' => 'noura@example.com', 'dial' => '+966', 'phone' => '055 123 4567'],
            'promoCode' => null,
            'agreed' => true,
        ];
    }

    private function pause(): void
    {
        $this->actingAs($this->admin(), 'admin')->put('/admin/booking-pause', ['paused' => '1'])->assertRedirect();
        auth('admin')->logout();
    }

    public function test_off_by_default_and_bookings_work(): void
    {
        $this->assertFalse(BookingPause::active());
        $this->assertFalse(SiteSetting::where('key', BookingPause::KEY)->exists(), 'no row until an admin saves (off)');

        $this->postJson('/booking/confirm', $this->payload())->assertCreated();
        $this->actingAs($this->admin(), 'admin')->get('/admin/cruises')->assertOk()
            ->assertSee('Pause All Cruise Bookings (B2C &amp; B2B Price Update Mode)', false)
            ->assertDontSee('booking-pause-banner');
    }

    public function test_admin_pauses_and_resumes_from_the_cruises_list_with_a_banner_meanwhile(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->from('/admin/cruises')->put('/admin/booking-pause', ['paused' => '1'])
            ->assertRedirect('/admin/cruises')->assertSessionHas('status');
        $this->assertTrue(BookingPause::active());

        // The banner on the cruises section and every other admin page, with who and when
        foreach (['/admin/cruises', '/admin', '/admin/bookings'] as $page) {
            $this->get($page)->assertOk()->assertSee('booking-pause-banner')
                ->assertSee('All cruise bookings are paused')->assertSee('Resume bookings')->assertSee($admin->name);
        }

        // Resuming (the banner's button sends paused=0)
        $this->put('/admin/booking-pause', ['paused' => '0'])->assertRedirect();
        $this->assertFalse(BookingPause::active());
        $this->get('/admin/cruises')->assertDontSee('booking-pause-banner');
        auth('admin')->logout();
        $this->postJson('/booking/confirm', $this->payload())->assertCreated();
    }

    public function test_sellers_see_the_banner_but_cannot_switch_it(): void
    {
        $seller = $this->user(UserRole::Seller);
        $this->actingAs($seller, 'admin')->put('/admin/booking-pause', ['paused' => '1'])->assertForbidden();
        $this->assertFalse(BookingPause::active());

        BookingPause::set(true, $this->admin());
        $this->actingAs($seller, 'admin')->get('/admin')->assertOk()->assertSee('booking-pause-banner')->assertDontSee('Resume bookings');
    }

    public function test_paused_booking_requests_are_refused_for_guests_customers_and_agents(): void
    {
        $this->pause();
        $before = Booking::count();

        // Guest (AJAX, as booking.js sends it): 423 with the notice
        $this->postJson('/booking/confirm', $this->payload())->assertStatus(423)
            ->assertJsonPath('message', self::EN)->assertJsonPath('reason', 'booking_paused')
            ->assertJsonPath('messages.en', self::EN)->assertJsonPath('messages.ar', self::AR);

        // Signed-in customer and travel agent (B2B)
        foreach ([UserRole::Customer, UserRole::Agent] as $role) {
            $this->actingAs($this->user($role), 'web')->postJson('/booking/confirm', $this->payload())->assertStatus(423);
            auth('web')->logout();
        }

        // A plain form post: back with the notice
        $this->from('/cruises')->post('/booking/confirm', $this->payload())->assertRedirect('/cruises')->assertSessionHas('status', self::EN);

        // Arabic visitors get the Arabic notice (withCredentials: JSON test requests send cookies only then, browsers always)
        $this->withCredentials()->withUnencryptedCookie('sc_lang', 'ar')->postJson('/booking/confirm', $this->payload())
            ->assertStatus(423)->assertJsonPath('message', self::AR);

        $this->assertSame($before, Booking::count());
    }

    public function test_booking_service_refuses_whatever_the_caller(): void
    {
        BookingPause::set(true);

        $this->expectException(BookingsPausedException::class);
        app(BookingService::class)->confirm([], ['email' => 'x@example.com', 'dial' => '+20', 'phone' => '1001234567']);
    }

    public function test_browsing_still_works_and_pages_show_the_notice(): void
    {
        $this->pause();
        $cruise = Sailing::where('code', 'RSD-261213')->firstOrFail()->cruise;

        $this->get('/')->assertOk();
        $this->get('/cruises')->assertOk();
        // The cruise page: cabins and prices as usual; details.js swaps Continue for the notice
        $this->get('/cruises/'.$cruise->slug)->assertOk()->assertSee('"bookingPaused":true', false);

        // The booking page: the notice, no form
        $this->get('/booking')->assertOk()->assertSee(self::EN)->assertSee('booking-paused')
            ->assertDontSee('guests-form')->assertDontSee('assets/js/pages/booking.js');
        $this->withUnencryptedCookie('sc_lang', 'ar')->get('/booking')->assertOk()->assertSee(self::AR);
    }

    public function test_the_chat_cannot_prepare_or_confirm_a_booking_while_paused(): void
    {
        config(['assistant.enabled' => true, 'assistant.audience' => 'testers', 'assistant.api_key' => 'test-key', 'assistant.base_url' => 'https://claude.test']);
        $agent = $this->user(UserRole::Agent);
        SiteSetting::updateOrCreate(['key' => Assistant::TESTERS], ['value' => (string) $agent->id]);
        $usage = ['input_tokens' => 10, 'output_tokens' => 5];
        $prepare = ['content' => [['type' => 'tool_use', 'id' => 'toolu_b', 'name' => 'prepare_booking', 'input' => [
            'sailing_code' => 'RSD-261213',
            'cabins' => [['cabin' => 'Balcony', 'travellers' => [
                ['type' => 'adult', 'first_name' => 'Ahmed', 'last_name' => 'Ali', 'date_of_birth' => '1985-04-02', 'gender' => 'male', 'nationality' => 'Egypt'],
            ]]],
            'contact_email' => 'ahmed@example.com', 'contact_dial_code' => '+20', 'contact_phone' => '1001234567',
        ]]], 'stop_reason' => 'tool_use', 'usage' => $usage];
        $done = ['content' => [['type' => 'text', 'text' => 'Bookings are paused right now.']], 'stop_reason' => 'end_turn', 'usage' => $usage];

        // Prepared before the pause: the summary's button is refused after it
        // 1st message: the summary (the turn ends there); 2nd: prepare_booking again, refused, then Claude's answer
        Http::fake(['claude.test/*' => Http::sequence()->push($prepare)->push($prepare)->push($done)]);
        $card = collect($this->actingAs($agent, 'web')->postJson('/assistant/message', ['message' => 'Book it'])->assertOk()->json('ui'))
            ->firstWhere('type', 'booking');
        $this->assertNotNull($card);

        BookingPause::set(true);
        $before = Booking::count();
        $this->actingAs($agent, 'web')->postJson('/assistant/booking', ['id' => $card['id']])
            ->assertStatus(423)->assertJsonPath('reply', self::EN)->assertJsonPath('error', true);
        $this->assertSame($before, Booking::count());

        // While paused, prepare_booking refuses: no summary card, and Claude is told why
        $res = $this->actingAs($agent, 'web')->postJson('/assistant/message', ['message' => 'Book it again'])->assertOk();
        $this->assertNull(collect($res->json('ui'))->firstWhere('type', 'booking'));
        $this->assertCount(3, Http::recorded());
        $this->assertStringContainsString('Nothing can be booked or prepared', json_encode(AssistantConversation::sole()->messages));
        $this->assertSame('Bookings are paused right now.', $res->json('reply'));
    }
}
