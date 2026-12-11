<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Exceptions\BookingsPausedException;
use App\Models\Booking;
use App\Models\Cruise;
use App\Models\Sailing;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Assistant\Assistant;
use App\Support\BookingPause;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Bookings paused for one cruise (cruises.is_booking_paused, Admin → Cruises; Cruise::isBookingAvailable()): its
 * sailings refuse every booking (booking page, agents, chat, BookingService), other cruises still book, and the cruise
 * stays on the website for browsing.
 */
class CruiseBookingPauseTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const EN = 'Bookings for this cruise are temporarily paused while we update pricing and availability.';

    private const AR = 'تم إيقاف الحجز على هذه الرحلة مؤقتاً لتحديث الأسعار والإتاحة.';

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

    private function cruiseOf(string $sailing): Cruise
    {
        return Sailing::where('code', $sailing)->firstOrFail()->cruise;
    }

    /** 2 adults on $sailing, booking.js's payload shape. */
    private function payload(string $sailing = 'RSD-261213', string $cabin = 'balcony'): array
    {
        return [
            'sailing' => $sailing,
            'cabin' => $cabin,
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

    public function test_is_booking_available_checks_the_site_the_cruise_and_its_state(): void
    {
        $cruise = $this->cruiseOf('RSD-261213');
        $this->assertFalse($cruise->is_booking_paused, 'off by default');
        $this->assertTrue($cruise->isBookingAvailable());

        $cruise->is_booking_paused = true;
        $this->assertFalse($cruise->isBookingAvailable());
        $this->assertSame(BookingPause::SCOPE_CRUISE, BookingPause::refusal($cruise));

        $cruise->is_booking_paused = false;
        $cruise->is_active = false;
        $this->assertFalse($cruise->isBookingAvailable(), 'hidden cruise');

        $cruise->is_active = true;
        BookingPause::set(true);
        $this->assertFalse($cruise->isBookingAvailable(), 'whole site paused');
        $this->assertSame(BookingPause::SCOPE_ALL, BookingPause::refusal($cruise));
    }

    public function test_admin_pauses_a_cruise_from_the_list_in_one_click(): void
    {
        $cruise = $this->cruiseOf('RSD-261213');
        $this->actingAs($this->admin(), 'admin')->get('/admin/cruises')->assertOk()
            ->assertSee('data-cruise-booking="open"', false)->assertDontSee('data-cruise-booking="paused"', false);

        $this->from('/admin/cruises')->patch("/admin/cruises/{$cruise->slug}/booking-pause", ['paused' => '1'])
            ->assertRedirect('/admin/cruises')->assertSessionHas('status');
        $this->assertTrue($cruise->fresh()->is_booking_paused);
        $this->get('/admin/cruises')->assertSee('data-cruise-booking="paused"', false)->assertSee('Bookings Paused')->assertSee('Resume');
        // The cruise's sailings page has the same switch, and its form the checkbox
        $this->get("/admin/cruises/{$cruise->slug}/sailings")->assertOk()->assertSee('Bookings Paused');
        $this->get("/admin/cruises/{$cruise->id}/edit")->assertOk()->assertSee('Pause Bookings for this Cruise')
            ->assertSee('name="is_booking_paused"', false);

        $this->patch("/admin/cruises/{$cruise->slug}/booking-pause", ['paused' => '0'])->assertRedirect();
        $this->assertFalse($cruise->fresh()->is_booking_paused);

        // Sellers can't
        $this->actingAs($this->user(UserRole::Seller), 'admin')->patch("/admin/cruises/{$cruise->slug}/booking-pause", ['paused' => '1'])->assertForbidden();
        $this->assertFalse($cruise->fresh()->is_booking_paused);
    }

    public function test_a_paused_cruise_refuses_bookings_for_everyone_while_other_cruises_book(): void
    {
        $paused = $this->cruiseOf('RSD-261213');
        $this->assertNotSame($paused->id, $this->cruiseOf('SCW-261105')->id);
        $paused->update(['is_booking_paused' => true]);
        $before = Booking::count();

        $this->postJson('/booking/confirm', $this->payload())->assertStatus(423)
            ->assertJsonPath('message', self::EN)->assertJsonPath('reason', 'cruise_booking_paused')
            ->assertJsonPath('messages.ar', self::AR);
        foreach ([UserRole::Customer, UserRole::Agent] as $role) {
            $this->actingAs($this->user($role), 'web')->postJson('/booking/confirm', $this->payload())->assertStatus(423);
            auth('web')->logout();
        }
        $this->from('/cruises')->post('/booking/confirm', $this->payload())->assertRedirect('/cruises')->assertSessionHas('status', self::EN);
        $this->assertSame($before, Booking::count());

        // Another cruise is not affected
        $this->postJson('/booking/confirm', $this->payload('SCW-261105', 'interior'))->assertCreated();
        $this->assertSame($before + 1, Booking::count());

        // The whole-site pause wins, with its own notice
        BookingPause::set(true);
        $this->postJson('/booking/confirm', $this->payload())->assertStatus(423)->assertJsonPath('reason', 'booking_paused');

        // Arabic visitors get the Arabic notice
        BookingPause::set(false);
        $this->withCredentials()->withUnencryptedCookie('sc_lang', 'ar')->postJson('/booking/confirm', $this->payload())
            ->assertStatus(423)->assertJsonPath('message', self::AR);
    }

    public function test_the_paused_cruise_stays_on_the_website_with_the_notice(): void
    {
        $cruise = $this->cruiseOf('RSD-261213');
        $cruise->update(['is_booking_paused' => true]);

        $this->get('/cruises')->assertOk();
        // SC_DATA: this cruise is marked (cards, cruise page and booking page show the notice), the site is not paused
        $page = $this->get('/cruises/'.$cruise->slug)->assertOk()->assertSee('"bookingPaused":false', false);
        $data = json_decode(str($page->getContent())->after('window.SC_DATA = ')->before(";</script>")->toString(), true);
        $this->assertTrue(collect($data['cruises'])->firstWhere('id', $cruise->slug)['bookingPaused']);
        $this->assertSame(self::EN, $data['i18n']['en']['booking']['cruise_paused']);
        $this->assertSame('الحجز متوقف', $data['i18n']['ar']['ui']['card']['bookings_paused']);

        // The booking page keeps its form for other cruises; booking.js swaps in #cruise-paused for this one
        $this->get('/booking')->assertOk()->assertSee('cruise-paused')->assertSee('guests-form');
    }

    public function test_the_chat_cannot_book_a_paused_cruise(): void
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
        $done = ['content' => [['type' => 'text', 'text' => 'That cruise is paused.']], 'stop_reason' => 'end_turn', 'usage' => $usage];
        Http::fake(['claude.test/*' => Http::sequence()->push($prepare)->push($prepare)->push($done)]);

        // A summary made before the pause: its button reaches BookingService (the route can't see the draft's sailing)
        $card = collect($this->actingAs($agent, 'web')->postJson('/assistant/message', ['message' => 'Book it'])->assertOk()->json('ui'))
            ->firstWhere('type', 'booking');
        $this->assertNotNull($card);
        $this->cruiseOf('RSD-261213')->update(['is_booking_paused' => true]);
        $before = Booking::count();

        $this->actingAs($agent, 'web')->postJson('/assistant/booking', ['id' => $card['id']])
            ->assertStatus(BookingsPausedException::STATUS)->assertJsonPath('reply', self::EN)->assertJsonPath('reason', 'cruise_booking_paused');
        $this->assertSame($before, Booking::count());

        // prepare_booking refuses this cruise
        $res = $this->actingAs($agent, 'web')->postJson('/assistant/message', ['message' => 'Try again'])->assertOk();
        $this->assertNull(collect($res->json('ui'))->firstWhere('type', 'booking'));
        $this->assertSame('That cruise is paused.', $res->json('reply'));
    }
}
