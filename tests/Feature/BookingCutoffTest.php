<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Cruise;
use App\Models\Sailing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Step 59, booking cutoff: a sailing closes for booking at 00:00 Cairo time on the day before it departs
 * (Sailing::bookingCutoffDate()), on the website and when booking; the admin and past bookings are not affected.
 *
 * The app runs in Asia/Riyadh (UTC+3); Cairo is UTC+2 in December, so Cairo's midnight is 01:00 in Riyadh.
 * Seed: Red Sea Discovery has RSD-261213 (13 Dec 2026), then RSD-270117; AROYA – Repositioning has only ARP-270404.
 */
class BookingCutoffTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function atCairo(string $time): void
    {
        $this->travelTo(Carbon::parse($time, Sailing::BOOKING_TIMEZONE));
    }

    private function payload(array $override = []): array
    {
        return array_replace_recursive([
            'sailing' => 'RSD-261213',
            'cabin' => 'balcony',
            'guests' => ['adult' => 2, 'child' => 0, 'infant' => 0],
            'travellers' => [
                'adult-1' => ['first' => 'Noura', 'last' => 'Alqahtani', 'dob' => '1991-03-02', 'gender' => 'Female', 'nationality' => 'Saudi Arabia'],
                'adult-2' => ['first' => 'Khalid', 'last' => 'Alqahtani', 'dob' => '1988-07-19', 'gender' => 'Male', 'nationality' => 'Saudi Arabia'],
            ],
            'contact' => ['email' => 'noura@example.com', 'dial' => '+966', 'phone' => '055 123 4567'],
            'agreed' => true,
        ], $override);
    }

    public function test_a_sailing_departing_on_the_15th_closes_at_midnight_cairo_starting_the_14th(): void
    {
        $cruise = Cruise::where('slug', 'red-sea-discovery')->sole();
        $d15 = $cruise->sailings()->create(['code' => 'TST-261215', 'departure_date' => '2026-12-15', 'return_date' => '2026-12-22', 'status' => 'open']);
        $d16 = $cruise->sailings()->create(['code' => 'TST-261216', 'departure_date' => '2026-12-16', 'return_date' => '2026-12-23', 'status' => 'open']);
        $open = fn () => Sailing::upcoming()->whereIn('code', ['TST-261215', 'TST-261216'])->pluck('code')->all();

        // 13 Dec, one second before midnight in Cairo: both still bookable
        $this->atCairo('2026-12-13 23:59:59');
        $this->assertSame('2026-12-14', Sailing::bookingCutoffDate());
        $this->assertSame(['TST-261215', 'TST-261216'], $open());
        $this->assertTrue($d15->fresh()->isBookable());

        // Already 14 Dec in Riyadh (00:30), still 13 Dec in Cairo (23:30): Cairo decides
        $this->travelTo(Carbon::parse('2026-12-14 00:30', 'Asia/Riyadh'));
        $this->assertSame(['TST-261215', 'TST-261216'], $open());

        // 00:00 on 14 Dec in Cairo: the 15 Dec sailing is closed, the 16th is still open
        $this->atCairo('2026-12-14 00:00:00');
        $this->assertSame('2026-12-15', Sailing::bookingCutoffDate());
        $this->assertSame(['TST-261216'], $open());
        $this->assertFalse($d15->fresh()->isBookable());
        $this->assertTrue($d16->fresh()->isBookable());
        $this->assertSame('sailing_closed', Sailing::bookingRefusal($d15->fresh()));
    }

    public function test_booking_is_refused_from_midnight_cairo_the_day_before_in_both_languages(): void
    {
        // RSD-261213 closes at 00:00 Cairo on 12 Dec
        $this->atCairo('2026-12-12 00:00:01');
        $this->postJson('/booking/confirm', $this->payload())->assertUnprocessable()
            ->assertJsonValidationErrors(['sailing' => 'Bookings for this sailing closed 24 hours before departure (at 00:00 Cairo time the day before). Please choose another date.']);
        $this->withCredentials()->withUnencryptedCookie('sc_lang', 'ar')->postJson('/booking/confirm', $this->payload())->assertUnprocessable()
            ->assertJsonValidationErrors(['sailing' => 'أُغلق الحجز على موعد الإبحار هذا قبل المغادرة بـ 24 ساعة (الساعة 00:00 بتوقيت القاهرة في اليوم السابق). يرجى اختيار موعد آخر.']);
        $this->assertSame(0, Booking::where('contact_email', 'noura@example.com')->count());

        // One minute before: booked
        $this->atCairo('2026-12-11 23:59');
        $this->postJson('/booking/confirm', $this->payload())->assertCreated();
    }

    public function test_the_cruise_page_lists_only_open_dates_and_a_closed_link_goes_to_the_next_one(): void
    {
        $this->atCairo('2026-12-11 23:00');
        $this->get('/cruises/red-sea-discovery')->assertOk()->assertSee('"id":"RSD-261213"', false);

        $this->atCairo('2026-12-12 00:10');
        $this->get('/cruises/red-sea-discovery')->assertOk()
            ->assertDontSee('"id":"RSD-261213"', false)->assertSee('"id":"RSD-270117"', false);
        $this->get('/cruises')->assertOk()->assertDontSee('"id":"RSD-261213"', false);

        // A saved / shared link to the closed date: the next open date, with a notice in the page language
        $this->get('/cruises/red-sea-discovery?sailing=RSD-261213')
            ->assertRedirect(route('cruises.show', 'red-sea-discovery').'?sailing=RSD-270117')
            ->assertSessionHas('status', 'Bookings for the 13 December 2026 sailing closed 24 hours before departure. Here are the next available dates.');
        $this->withCredentials()->withUnencryptedCookie('sc_lang', 'ar')->get('/cruises/red-sea-discovery?sailing=RSD-261213')
            ->assertSessionHas('status', fn (string $s) => str_starts_with($s, 'أُغلق الحجز على رحلة 13 ديسمبر 2026'));
        $this->followingRedirects()->get('/cruises/red-sea-discovery?sailing=RSD-261213')
            ->assertOk()->assertSee('Here are the next available dates.');

        // An open date is shown as it is
        $this->get('/cruises/red-sea-discovery?sailing=RSD-270117')->assertOk();
    }

    public function test_a_cruise_with_no_open_date_left_leaves_the_website_but_not_the_admin(): void
    {
        // AROYA – Repositioning departs 4 Apr 2027 only: closed from 00:00 Cairo on 3 Apr
        $this->atCairo('2027-04-03 00:05');
        $this->get('/cruises')->assertOk()->assertDontSee('"id":"aroya-repositioning"', false);
        $this->get('/cruises/aroya-repositioning')->assertRedirect();
        $this->get('/cruises/aroya-repositioning?sailing=ARP-270404')->assertRedirect()
            ->assertSessionHas('status', fn (string $s) => str_contains($s, '4 April 2027'));

        // The admin still lists it (it departs tomorrow) with its sailing
        $this->actingAs(User::where('email', 'admin@safercruise.test')->sole(), 'admin');
        $this->get(route('admin.cruises.index'))->assertOk()->assertSee('AROYA – Repositioning');
        $this->assertTrue(Sailing::query()->current()->where('code', 'ARP-270404')->exists());
    }

    public function test_the_shared_cruise_list_is_rebuilt_at_midnight_cairo(): void
    {
        // Built at 00:58 Riyadh on 12 Dec (still 11 Dec in Cairo), cached for 10 minutes
        $this->atCairo('2026-12-11 23:58');
        $this->get('/cruises')->assertOk()->assertSee('"id":"RSD-261213"', false);

        // 5 minutes later, same Riyadh date and inside the 10 minutes, but Cairo has passed midnight: not served from
        // the old list
        $this->atCairo('2026-12-12 00:03');
        $this->get('/cruises')->assertOk()->assertDontSee('"id":"RSD-261213"', false);
    }
}
