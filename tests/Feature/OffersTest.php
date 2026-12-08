<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AgentRate;
use App\Models\Booking;
use App\Models\Offer;
use App\Models\Sailing;
use App\Models\User;
use App\Support\ScDataPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Time-limited offers (Admin → Offers, step 26): by cruise or sailing, on the cabin price or by age, with a cap per
 * booking and a number of bookings, for customers / agents, with or without promo codes.
 *
 * RSD-261213 (departs 13 Dec 2026), balcony: double 7280 + 3rd guest 1680 = 8960 for 2 adults + 1 child (8 years old).
 */
class OffersTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-11');
        $this->withoutMiddleware(ThrottleRequests::class);
        Mail::fake();
    }

    private function sailing(): Sailing
    {
        return Sailing::where('code', 'RSD-261213')->sole();
    }

    private function offer(array $attributes = []): Offer
    {
        return Offer::create($attributes + [
            'name' => 'Summer deal', 'name_ar' => 'عرض الصيف', 'cruise_id' => $this->sailing()->cruise_id,
            'target' => 'fare', 'type' => 'percent', 'value' => 10, 'ends_on' => '2026-10-31',
        ]);
    }

    /** The RSD-261213 booking; a traveller set to null in $override is left out. */
    private function payload(array $override = []): array
    {
        $payload = array_replace_recursive([
            'sailing' => 'RSD-261213',
            'cabin' => 'balcony',
            'guests' => ['adult' => 2, 'child' => 1, 'infant' => 0],
            'travellers' => [
                'adult-1' => ['first' => 'Noura', 'last' => 'Alqahtani', 'dob' => '1991-03-02', 'gender' => 'Female', 'nationality' => 'Saudi Arabia'],
                'adult-2' => ['first' => 'Khalid', 'last' => 'Alqahtani', 'dob' => '1988-07-19', 'gender' => 'Male', 'nationality' => 'Saudi Arabia'],
                'child-1' => ['first' => 'Sara', 'last' => 'Alqahtani', 'dob' => '2018-05-01', 'gender' => 'Female', 'nationality' => 'Saudi Arabia'],
            ],
            'contact' => ['email' => 'noura@example.com', 'dial' => '+966', 'phone' => '055 123 4567'],
            'promoCode' => null,
            'agreed' => true,
        ], $override);
        $payload['travellers'] = array_filter($payload['travellers']);

        return $payload;
    }

    private function book(array $override = [], ?User $as = null): Booking
    {
        app()->forgetScopedInstances(); // each booking is a new request
        $request = $as ? $this->actingAs($as, 'web') : $this;
        $ref = $request->postJson('/booking/confirm', $this->payload($override))->assertCreated()->json('reference');

        return Booking::where('reference', $ref)->sole();
    }

    private function agent(): User
    {
        $agent = User::factory()->create(['email' => 'agent@example.com']);
        $agent->forceFill(['role' => UserRole::Agent])->save();

        return $agent;
    }

    /** @return list<array> the offers SC_DATA publishes on RSD-261213 for this visitor */
    private function publishedOffers(?User $user = null): array
    {
        // A new page load: offers are read once per request (OfferService is scoped)
        app()->forgetScopedInstances();
        $cruises = app(ScDataPresenter::class)->make($user)['cruises'];
        foreach ($cruises as $cruise) {
            foreach ($cruise['sailings'] as $sailing) {
                if ($sailing['id'] === 'RSD-261213') {
                    return $sailing['offers'];
                }
            }
        }
        $this->fail('RSD-261213 is not on the website.');
    }

    public function test_a_cruise_offer_comes_off_every_sailing_of_the_cruise_and_counts_the_booking(): void
    {
        $offer = $this->offer();

        $booking = $this->book();

        // 10% of 8960
        $this->assertSame(['8960.00', '896.00', '0.00', '8064.00'], [$booking->fare_total, $booking->offer_discount_total, $booking->discount_total, $booking->grand_total]);
        $this->assertSame([['id' => $offer->id, 'name' => 'Summer deal', 'nameAr' => 'عرض الصيف', 'target' => 'fare', 'discount' => 896]], $booking->price_snapshot['offers']);
        $this->assertSame(1, $offer->fresh()->used_count);

        // Published on every sailing of that cruise, and on no other cruise
        $cruises = collect(app(ScDataPresenter::class)->make()['cruises']);
        $own = $cruises->firstWhere('id', $this->sailing()->cruise->slug);
        $this->assertTrue(collect($own['sailings'])->every(fn ($s) => array_column($s['offers'], 'id') === [$offer->id]));
        $this->assertTrue($cruises->where('id', '!=', $own['id'])->flatMap(fn ($c) => $c['sailings'])->every(fn ($s) => $s['offers'] === []));

        // Shown to the team
        $this->actingAs(User::where('email', 'admin@safercruise.test')->sole(), 'admin')
            ->get(route('admin.bookings.show', $booking))->assertOk()->assertSee('Offer: Summer deal');
    }

    public function test_offers_of_the_same_kind_add_up_the_most_specific_first(): void
    {
        $cruise = $this->offer(['value' => 10]);
        $sailing = $this->offer(['name' => 'Last seats', 'sailing_id' => $this->sailing()->id, 'type' => 'fixed', 'value' => 500]);

        $booking = $this->book();

        // The sailing's 500 first (8960 → 8460), then the cruise's 10% of what is left (846): 1346 off
        $this->assertSame(['1346.00', '7614.00'], [$booking->offer_discount_total, $booking->grand_total]);
        $this->assertSame([['Last seats', 500], ['Summer deal', 846]], array_map(fn ($o) => [$o['name'], $o['discount']], $booking->price_snapshot['offers']));
        // Both counted
        $this->assertSame([1, 1], [$sailing->fresh()->used_count, $cruise->fresh()->used_count]);

        // Same level: the newest first. A 1% offer made after a fixed 50: 1% of 8960 = 89.60, then 50 off the rest
        Offer::query()->update(['is_active' => false]);
        $this->offer(['name' => 'Fifty off', 'cruise_id' => null, 'type' => 'fixed', 'value' => 50]);
        $this->offer(['name' => 'One percent', 'cruise_id' => null, 'value' => 1]);
        $both = $this->book(['contact' => ['email' => 'both@example.com']]);
        $this->assertSame([['One percent', 89.6], ['Fifty off', 50]], array_map(fn ($o) => [$o['name'], $o['discount']], $both->price_snapshot['offers']));
        $this->assertSame('8820.40', $both->grand_total);

        // Two age offers on one guest: the child's 1680, 50% → 840, then 10% of the 840 left → 84
        Offer::query()->update(['is_active' => false]);
        $this->offer(['name' => 'Kids half', 'target' => 'age', 'max_age' => 11, 'value' => 50]);
        $this->offer(['name' => 'Kids extra', 'target' => 'age', 'max_age' => 11, 'value' => 10]);
        $this->assertSame('924.00', $this->book(['contact' => ['email' => 'kids@example.com']])->offer_discount_total);
    }

    public function test_offers_outside_their_dates_switched_off_or_used_up_are_not_applied(): void
    {
        $this->offer(['starts_on' => '2026-10-12']);            // starts tomorrow
        $this->offer(['ends_on' => '2026-10-10']);              // ended yesterday
        $this->offer(['is_active' => false]);
        $used = $this->offer(['max_uses' => 1]);
        $used->forceFill(['used_count' => 1])->save();

        $this->assertSame([], $this->publishedOffers());
        $this->assertSame('8960.00', $this->book()->grand_total);
        $this->assertSame('Scheduled', Offer::whereDate('starts_on', '2026-10-12')->sole()->status_label);
        $this->assertSame('Used up', $used->fresh()->status_label);
    }

    public function test_the_sailing_window_limits_which_departures_get_the_offer(): void
    {
        $cruise = $this->sailing()->cruise_id;
        $other = Sailing::where('code', 'RSD-261115')->sole(); // same cruise, departs 15 Nov 2026

        // Booking window open today; sailing window: winter departures from 1 Dec 2026 (RSD-261213 in, RSD-261115 out)
        $winter = $this->offer(['cruise_id' => null, 'sailing_starts_on' => '2026-12-01', 'sailing_ends_on' => '2027-03-01']);
        $this->assertTrue($winter->covers($this->sailing()));
        $this->assertFalse($winter->covers($other));
        $this->assertSame([$winter->id], array_column($this->publishedOffers(), 'id'));
        $this->assertSame('8064.00', $this->book()->grand_total);

        // Both days included; each side alone
        $this->assertTrue($this->offer(['cruise_id' => $cruise, 'sailing_starts_on' => '2026-12-13', 'sailing_ends_on' => '2026-12-13'])->covers($this->sailing()));
        $this->assertFalse($this->offer(['sailing_ends_on' => '2026-12-12'])->covers($this->sailing()));
        $this->assertTrue($this->offer(['sailing_ends_on' => '2026-12-12'])->covers($other));
        $this->assertFalse($this->offer(['sailing_starts_on' => '2026-12-14'])->covers($this->sailing()));

        // Inside the sailing window but outside the booking window: not applied
        Offer::query()->delete();
        $this->offer(['ends_on' => '2026-10-10', 'sailing_starts_on' => '2026-12-01']);
        $this->assertSame([], $this->publishedOffers());
        $this->assertSame('8960.00', $this->book(['contact' => ['email' => 'second@example.com']])->grand_total);

        // Admin list shows the window
        $this->assertSame('All cruises · sailing 1 Dec 2026 – 1 Mar 2027', $winter->scope_label);
    }

    public function test_the_last_day_is_included_and_max_bookings_stops_the_offer(): void
    {
        $offer = $this->offer(['ends_on' => '2026-10-11', 'max_uses' => 1]);

        $this->assertSame('8064.00', $this->book()->grand_total);
        // Used up: the next booking pays the full price
        $this->assertSame('8960.00', $this->book(['contact' => ['email' => 'second@example.com']])->grand_total);
        $this->assertSame(1, $offer->fresh()->used_count);
    }

    public function test_an_age_offer_takes_its_share_and_stops_at_its_maximum(): void
    {
        // Children up to 11: half their own price, at most 1000 per booking; adults 60+: nobody qualifies
        $kids = $this->offer(['name' => 'Kids half price', 'target' => 'age', 'min_age' => 0, 'max_age' => 11, 'value' => 50, 'max_discount' => 800]);
        $this->offer(['name' => 'Seniors', 'target' => 'age', 'min_age' => 60, 'value' => 30]);

        // The child is the 3rd guest: their own price is the 3rd-guest price 1680, half = 840, capped at 800
        $booking = $this->book();
        $this->assertSame(['800.00', '8160.00'], [$booking->offer_discount_total, $booking->grand_total]);
        $this->assertSame([$kids->id], array_column($booking->price_snapshot['offers'], 'id'));

        // With a cruise offer too (10%): the child's price 1680 × 90% = 1512, half = 756 → 8960 − 896 − 756
        $this->offer();
        $this->assertSame(['1652.00', '7308.00'], [($b = $this->book(['contact' => ['email' => 'b@example.com']]))->offer_discount_total, $b->grand_total]);

        // A 12-year-old is outside the range
        $this->assertSame('8064.00', $this->book(['contact' => ['email' => 'c@example.com'], 'travellers' => ['child-1' => ['dob' => '2014-01-01']]])->grand_total);
    }

    public function test_an_age_offer_from_the_3rd_guest_skips_a_child_who_is_the_2nd_guest(): void
    {
        // Children up to 11 pay $100, only as the 3rd paying guest (adults first, then children)
        $offer = $this->offer(['name' => 'Kids pay $100', 'target' => 'age', 'min_age' => 0, 'max_age' => 11, 'min_guest_position' => 3,
            'type' => 'fixed_price', 'value' => 100]);
        $this->assertSame(3, collect($this->publishedOffers())->firstWhere('id', $offer->id)['minPosition']);

        // 2 adults + 1 child: the child is the 3rd guest, 3rd-guest price 1680 → 100 (1580 off): 8960 − 1580
        $this->assertSame(['1580.00', '7380.00'], [($b = $this->book())->offer_discount_total, $b->grand_total]);

        // 1 adult + 1 child: the child is the 2nd guest (half the double), no offer
        $pair = $this->book(['contact' => ['email' => 'pair@example.com'], 'guests' => ['adult' => 1, 'child' => 1], 'travellers' => ['adult-2' => null]]);
        $this->assertEquals([0, 7280], [(float) $pair->offer_discount_total, (float) $pair->grand_total]);

        // 1 adult + 2 children: only the second child (3rd guest) gets it
        $two = $this->book(['contact' => ['email' => 'two@example.com'], 'guests' => ['adult' => 1, 'child' => 2], 'travellers' => ['adult-2' => null,
            'child-2' => ['first' => 'Lama', 'last' => 'Alqahtani', 'dob' => '2019-02-01', 'gender' => 'Female', 'nationality' => 'Saudi Arabia']]]);
        $this->assertSame(['1580.00', '7380.00'], [$two->offer_discount_total, $two->grand_total]);

        // Without the position the same offer takes the 2nd-guest child too: 7280 ÷ 2 = 3640 → 100
        $offer->update(['min_guest_position' => null]);
        $this->assertSame('3540.00', $this->book(['contact' => ['email' => 'any@example.com'], 'guests' => ['adult' => 1, 'child' => 1], 'travellers' => ['adult-2' => null]])->offer_discount_total);
    }

    public function test_a_childrens_offer_never_applies_without_children(): void
    {
        // Step 45: "children under 12 free" as on the live site (2–11, 3rd guest and later), with a seniors offer
        $kids = $this->offer(['name' => 'Kids under 12 free', 'target' => 'age', 'min_age' => 2, 'max_age' => 11, 'min_guest_position' => 3,
            'type' => 'fixed_price', 'value' => 100]);
        $seniors = $this->offer(['name' => 'Seniors', 'target' => 'age', 'min_age' => 60, 'value' => 30]);
        $this->assertTrue($kids->isForChildren(18));
        $this->assertFalse($seniors->isForChildren(18));
        $this->assertFalse((new Offer(['target' => 'age', 'min_age' => 2, 'max_age' => 18]))->isForChildren(18));
        $this->assertFalse((new Offer(['target' => 'fare']))->isForChildren(18));
        $this->assertSame(18, \App\Services\PricingService::adultMinYears());

        // 3 adults, no child: nothing off, at the 3rd-guest place too (double 7280 + 3rd guest 1680)
        $adults = $this->book(['guests' => ['adult' => 3, 'child' => 0], 'travellers' => ['child-1' => null,
            'adult-3' => ['first' => 'Omar', 'last' => 'Alqahtani', 'dob' => '1995-09-09', 'gender' => 'Male', 'nationality' => 'Saudi Arabia']]]);
        $this->assertEquals([0, 8960], [(float) $adults->offer_discount_total, (float) $adults->grand_total]);
        $this->assertSame([], $adults->price_snapshot['offers']);
        $this->assertSame(0, $kids->fresh()->used_count);

        // An adult guest whose date of birth reaches the pricing as a child's still never gets it
        $pricing = app(\App\Services\PricingService::class);
        $travellers = ['adult-1' => ['dob' => '1991-03-02'], 'adult-2' => ['dob' => '1988-07-19'], 'adult-3' => ['dob' => '2018-05-01']];
        $quote = $pricing->quoteBooking([['price' => $this->cabinPrice('balcony'), 'guests' => ['adult' => 3], 'travellers' => $travellers]], null, Offer::all());
        $this->assertSame([], $quote['offers']);

        // Add a child (2 adults + 1 child): the child gets it at once (1680 → 100)
        $family = $this->book(['contact' => ['email' => 'family@example.com']]);
        $this->assertSame(['1580.00', '7380.00'], [$family->offer_discount_total, $family->grand_total]);
        $this->assertSame([$kids->id], array_column($family->price_snapshot['offers'], 'id'));
    }

    public function test_the_2nd_guest_offer_applies_even_when_the_single_costs_more_than_the_double(): void
    {
        // Single 7500 above the double 7280: the 2nd guest still gets $50 off their share (7280 ÷ 2)
        $this->cabinPrice('balcony')->update(['price_single' => 7500]);
        $this->offer(['name' => 'Your first $50 off', 'target' => 'second_guest', 'type' => 'fixed', 'value' => 50]);
        $pair = $this->book(['guests' => ['child' => 0], 'travellers' => ['child-1' => null]]);
        $this->assertSame(['50.00', '7230.00'], [$pair->offer_discount_total, $pair->grand_total]);

        // With a child offer from the 3rd guest: both apply (50 + 1680 − 100)
        $this->offer(['name' => 'Kids pay $100', 'target' => 'age', 'min_age' => 0, 'max_age' => 11, 'min_guest_position' => 3, 'type' => 'fixed_price', 'value' => 100]);
        $family = $this->book(['contact' => ['email' => 'family@example.com']]);
        $this->assertSame(['1630.00', '7330.00'], [$family->offer_discount_total, $family->grand_total]);
        $this->assertCount(2, $family->price_snapshot['offers']);
    }

    public function test_an_age_offer_uses_each_guests_own_price_from_the_grid(): void
    {
        // Seniors 60+, 30%: an adult (1st or 2nd guest) pays half the double, 7280 ÷ 2 = 3640 → 1092
        $this->offer(['name' => 'Seniors', 'target' => 'age', 'min_age' => 60, 'value' => 30]);
        $senior = $this->book(['travellers' => ['adult-1' => ['dob' => '1950-01-01']]]);
        $this->assertSame('1092.00', $senior->offer_discount_total);

        // Alone in the cabin: the single price 5460 → 1638
        $alone = $this->book(['contact' => ['email' => 'alone@example.com'], 'guests' => ['adult' => 1, 'child' => 0],
            'travellers' => ['adult-1' => ['dob' => '1950-01-01'], 'adult-2' => null, 'child-1' => null]]);
        $this->assertSame('1638.00', $alone->offer_discount_total);
    }

    public function test_offers_for_customers_and_for_agents(): void
    {
        AgentRate::create(['percent' => 10]); // agent fare 8064 (public 8960)
        $agent = $this->agent();
        $b2c = $this->offer(['name' => 'Web deal', 'audience' => 'b2c', 'value' => 20]);

        // Customers get the B2C offer, agents don't
        $this->assertSame('7168.00', $this->book()->grand_total);
        $this->assertSame([$b2c->id], array_column($this->publishedOffers(), 'id'));
        $this->assertSame([], $this->publishedOffers($agent));
        $this->assertSame('8064.00', $this->book(['contact' => ['email' => 'a1@example.com']], $agent)->grand_total);

        // B2B on top of the commission: 5% of the agent fare 8064 = 403.20
        $b2c->update(['is_active' => false]);
        $stack = $this->offer(['name' => 'Agents week', 'audience' => 'b2b', 'value' => 5]);
        $booking = $this->book(['contact' => ['email' => 'a2@example.com']], $agent);
        $this->assertSame(['8064.00', '896.00', '403.20', '7660.80'], [$booking->fare_total, $booking->agent_discount_total, $booking->offer_discount_total, $booking->grand_total]);
        $this->assertSame([], $this->publishedOffers());

        // B2B instead of the commission: public 8960 − 15% = 7616, no commission
        $stack->update(['is_active' => false]);
        $this->offer(['name' => 'Agents special', 'audience' => 'b2b', 'value' => 15, 'agent_mode' => 'replace']);
        $booking = $this->book(['contact' => ['email' => 'a3@example.com']], $agent);
        $this->assertSame(['8960.00', '0.00', '1344.00', '7616.00'], [$booking->fare_total, $booking->agent_discount_total, $booking->offer_discount_total, $booking->grand_total]);
        $this->assertNull($booking->price_snapshot['agent']);
        $this->assertTrue($this->publishedOffers($agent)[0]['replaceAgent']);
    }

    public function test_promo_codes_only_with_combinable_offers(): void
    {
        $offer = $this->offer();
        $before = Booking::count();

        $this->postJson('/booking/confirm', $this->payload(['promoCode' => 'safer10']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['promoCode' => __('site.booking.errors.promo_not_combinable')]);
        $this->assertSame($before, Booking::count());

        // Combinable: the code is on what the offer left, 10% of 8064 rounded to 5 = 805
        $offer->update(['combinable' => true]);
        $booking = $this->book(['promoCode' => 'safer10']);
        $this->assertSame(['896.00', '805.00', '7259.00'], [$booking->offer_discount_total, $booking->discount_total, $booking->grand_total]);

        // An age offer that isn't combinable only blocks codes when someone in the booking has that age
        $offer->update(['is_active' => false]);
        $this->offer(['name' => 'Seniors', 'target' => 'age', 'min_age' => 60, 'value' => 30]);
        $this->assertSame('8065.00', $this->book(['promoCode' => 'safer10', 'contact' => ['email' => 'x@example.com']])->grand_total);
    }

    public function test_the_published_offer_has_what_the_page_scripts_need(): void
    {
        $offer = $this->offer(['target' => 'age', 'min_age' => 0, 'max_age' => 11, 'type' => 'fixed', 'value' => 200, 'max_discount' => 400, 'combinable' => true]);

        $this->assertSame([[
            'id' => $offer->id, 'name' => 'Summer deal', 'level' => 1, 'target' => 'age', 'minAge' => 0, 'maxAge' => 11, 'minPosition' => null,
            'freeNights' => null, 'upgradeFrom' => null,
            'type' => 'fixed', 'value' => 200.0, 'maxDiscount' => 400.0, 'cabins' => null,
            'nationalities' => null, 'combinable' => true, 'replaceAgent' => false, 'endsOn' => '2026-10-31',
        ]], $this->publishedOffers());

        // Arabic name in Arabic
        app()->setLocale('ar');
        $this->assertSame('عرض الصيف', $this->publishedOffers()[0]['name']);
    }

    public function test_the_third_guest_and_single_traveller_offers(): void
    {
        // 3rd guest free (1680), after a cruise offer of 10%: 1680 × 0.9 = 1512 → 8960 − 896 − 1512
        $third = $this->offer(['name' => '3rd guest free', 'target' => 'third_guest', 'type' => 'free', 'value' => 100]);
        $this->offer();
        $booking = $this->book();
        $this->assertSame(['2408.00', '6552.00'], [$booking->offer_discount_total, $booking->grand_total]);
        $this->assertEqualsCanonicalizing(['3rd guest free', 'Summer deal'], array_column($booking->price_snapshot['offers'], 'name'));

        // Two guests: no 3rd guest, so only the cruise offer (7280 − 728)
        $two = $this->book(['guests' => ['adult' => 2, 'child' => 0], 'travellers' => ['child-1' => null], 'contact' => ['email' => 'two@example.com']]);
        $this->assertSame(['Summer deal'], array_column($two->price_snapshot['offers'], 'name'));
        $this->assertSame('6552.00', $two->grand_total);

        // Single traveller: the supplement (single − double ÷ 2) is free, so one guest pays half the double
        Offer::query()->update(['is_active' => false]);
        $this->offer(['name' => 'No single supplement', 'target' => 'single', 'type' => 'free', 'value' => 100]);
        $price = $this->sailing()->cabinPrices()->whereHas('cabinCategory', fn ($q) => $q->where('slug', 'balcony'))->sole();
        $solo = $this->book(['guests' => ['adult' => 1, 'child' => 0], 'travellers' => ['adult-2' => null, 'child-1' => null], 'contact' => ['email' => 'solo@example.com']]);
        $this->assertEquals((float) $price->price_double / 2, (float) $solo->grand_total);
        $this->assertEquals((float) $price->price_single - (float) $price->price_double / 2, (float) $solo->offer_discount_total);
        $this->assertSame(1, $third->fresh()->used_count);
    }

    /** RSD-261213's price row of a cabin type. */
    private function cabinPrice(string $slug): \App\Models\SailingCabinPrice
    {
        return $this->sailing()->cabinPrices()->whereHas('cabinCategory', fn ($q) => $q->where('slug', $slug))->sole();
    }

    public function test_second_guest_free_nights_upgrade_and_fixed_price(): void
    {
        $balcony = $this->cabinPrice('balcony');
        $nights = $this->sailing()->cruise->nights;
        $cents = fn (float $n) => floor($n * 100 + 0.5) / 100;
        $email = fn (string $e) => ['contact' => ['email' => "$e@example.com"]];
        $only = function (array $attributes) {
            Offer::query()->update(['is_active' => false]);

            return $this->offer($attributes);
        };

        // 2nd guest at half: half of their share of the double (double ÷ 2)
        $only(['name' => '2nd guest half', 'target' => 'second_guest', 'value' => 50]);
        $second = (float) $balcony->price_double / 2 / 2;
        $this->assertEquals($cents($second), (float) $this->book($email('second'))->offer_discount_total);

        // 1 free night: 8960 × 1 ÷ nights
        $only(['name' => 'Free night', 'target' => 'free_nights', 'free_nights' => 1, 'type' => 'free', 'value' => 100]);
        $this->assertEquals($cents(8960 / $nights), (float) $this->book($email('night'))->offer_discount_total);

        // Balcony at the interior price: the same guests pay the interior fare (double + 3rd guest)
        $interior = $this->cabinPrice('interior');
        $only(['name' => 'Upgrade', 'target' => 'upgrade', 'upgrade_from' => 'interior', 'type' => 'free', 'value' => 100, 'cabin_categories' => ['balcony']]);
        $upgraded = $this->book($email('upgrade'));
        $this->assertEquals((float) $interior->price_double + (float) $interior->price_extra, (float) $upgraded->grand_total);
        // Booking the interior cabin itself: nothing to upgrade
        $this->assertSame([], $this->book($email('same') + ['cabin' => 'interior', 'guests' => ['child' => 0], 'travellers' => ['child-1' => null]])->price_snapshot['offers']);

        // Fixed final price: the cabin at 5000, and with an age offer the child (3rd guest, 1680) pays 100
        $only(['name' => 'Cabin 5000', 'type' => 'fixed_price', 'value' => 5000]);
        $this->assertSame('5000.00', $this->book($email('fixed'))->grand_total);
        $only(['name' => 'Kids 100', 'target' => 'age', 'max_age' => 11, 'type' => 'fixed_price', 'value' => 100]);
        $this->assertEquals($cents(1680 - 100), (float) $this->book($email('kids'))->offer_discount_total);
    }

    public function test_an_offer_that_takes_nothing_off_never_blocks_a_promo_or_drops_the_commission(): void
    {
        // "At the price of the suite" on a balcony: the suite costs more, so there is nothing to take off
        AgentRate::create(['percent' => 10]);
        $agent = $this->agent();
        $this->offer(['name' => 'Suite price', 'target' => 'upgrade', 'upgrade_from' => 'suite', 'type' => 'free', 'value' => 100,
            'agent_mode' => 'replace', 'combinable' => false]);

        // The promo code still works (10% of 8960 → 895)
        $booking = $this->book(['promoCode' => 'safer10']);
        $this->assertSame(['0.00', '895.00', '8065.00'], [$booking->offer_discount_total, $booking->discount_total, $booking->grand_total]);
        $this->assertSame([], $booking->price_snapshot['offers']);

        // The agent keeps the commission (agent fare 8064)
        $agentBooking = $this->book(['contact' => ['email' => 'agent-booking@example.com']], $agent);
        $this->assertSame(['8064.00', '896.00', '8064.00'], [$agentBooking->fare_total, $agentBooking->agent_discount_total, $agentBooking->grand_total]);
        $this->assertSame(0, Offer::sole()->used_count);
    }

    public function test_the_cabin_types_condition_is_checked_cabin_by_cabin(): void
    {
        // Balcony is on the list: applies; suites only: not
        $this->offer(['cabin_categories' => ['balcony', 'suite']]);
        $this->assertSame('8064.00', $this->book()->grand_total);
        Offer::query()->update(['is_active' => false]);
        $this->offer(['name' => 'Suites', 'cabin_categories' => ['suite']]);
        $this->assertSame('8960.00', $this->book(['contact' => ['email' => 'c2@example.com']])->grand_total);
        // Published either way: the page decides with the cabin chosen
        $this->assertCount(1, $this->publishedOffers());

        // Two cabins in one booking: only the balcony gets the balcony offer (7280 × 10% = 728)
        Offer::query()->update(['is_active' => false]);
        $this->offer(['name' => 'Balcony deal', 'cabin_categories' => ['balcony']]);
        $cabin = fn (string $slug, string $first) => ['cabin' => $slug, 'guests' => ['adult' => 2, 'child' => 0, 'infant' => 0], 'travellers' => [
            'adult-1' => ['first' => $first, 'last' => 'Saleh', 'dob' => '1990-01-01', 'gender' => 'Male', 'nationality' => 'Saudi Arabia'],
            'adult-2' => ['first' => $first, 'last' => 'Omar', 'dob' => '1990-01-01', 'gender' => 'Female', 'nationality' => 'Saudi Arabia'],
        ]];
        $payload = array_diff_key($this->payload(), array_flip(['cabin', 'guests', 'travellers'])) + ['cabins' => [$cabin('balcony', 'Ali'), $cabin('interior', 'Sami')]];
        app()->forgetScopedInstances();
        $ref = $this->postJson('/booking/confirm', $payload)->assertCreated()->json('reference');
        $this->assertSame('728.00', Booking::where('reference', $ref)->sole()->offer_discount_total);
    }

    public function test_the_nationalities_condition(): void
    {
        // Nationalities: every traveller of the cabin for a cabin offer, the guest's own for an age offer
        $this->offer(['name' => 'Saudi residents', 'nationalities' => ['Saudi Arabia']]);
        $this->offer(['name' => 'Kids', 'target' => 'age', 'max_age' => 11, 'value' => 50, 'nationalities' => ['Saudi Arabia']]);
        $other = collect(config('cruise.nationalities'))->first(fn ($n) => $n !== 'Saudi Arabia');

        $all = $this->book(['contact' => ['email' => 'n1@example.com']]);
        $this->assertEqualsCanonicalizing(['Saudi residents', 'Kids'], array_column($all->price_snapshot['offers'], 'name'));
        // An adult of another nationality: not the cabin offer, the Saudi child still gets the age offer
        $mixed = $this->book(['travellers' => ['adult-2' => ['nationality' => $other]], 'contact' => ['email' => 'n2@example.com']]);
        $this->assertSame(['Kids'], array_column($mixed->price_snapshot['offers'], 'name'));
    }

    public function test_the_cruise_length_condition_gives_each_length_its_own_price(): void
    {
        // Children up to 12 on every cruise: $100 on 4-night cruises, $70 on 7-night cruises (RSD-261213 is 7 nights)
        $kids = ['cruise_id' => null, 'target' => 'age', 'min_age' => 2, 'max_age' => 12, 'type' => 'fixed_price'];
        $four = $this->offer(['name' => 'Kids 4 nights', 'value' => 100, 'cruise_nights' => [4]] + $kids);
        $seven = $this->offer(['name' => 'Kids 7 nights', 'value' => 70, 'cruise_nights' => [7]] + $kids);
        $this->assertSame(7, $this->sailing()->cruise->nights);

        $this->assertFalse($four->covers($this->sailing()));
        $this->assertTrue($seven->covers($this->sailing()));
        $this->assertTrue($this->offer(['cruise_nights' => [4, 7]])->covers($this->sailing()));
        Offer::where('name', 'Summer deal')->delete();

        // The child (3rd guest, 1680) pays 70: 8960 − 1610
        $booking = $this->book();
        $this->assertSame(['1610.00', '7350.00'], [$booking->offer_discount_total, $booking->grand_total]);
        $this->assertSame(['Kids 7 nights'], array_column($booking->price_snapshot['offers'], 'name'));

        // Each sailing publishes only the offer of its cruise's length; 3- and 5-night cruises get none
        $this->assertSame([$seven->id], array_column($this->publishedOffers(), 'id'));
        $cruises = collect(app(ScDataPresenter::class)->make()['cruises']);
        $this->assertTrue($cruises->contains('nights', 4));
        foreach ($cruises as $cruise) {
            $expected = match ($cruise['nights']) { 4 => [$four->id], 7 => [$seven->id], default => [] };
            foreach ($cruise['sailings'] as $sailing) {
                $this->assertSame($expected, array_column($sailing['offers'], 'id'), $cruise['id']);
            }
        }

        // Admin list shows the lengths
        $this->assertSame('All cruises · 4 nights', $four->scope_label);
        $this->assertSame('All cruises · 4 / 7 nights', Offer::make(['cruise_nights' => [7, 4]])->scope_label);
    }

    public function test_admin_sets_the_cruise_length_condition(): void
    {
        $this->actingAs(User::where('email', 'admin@safercruise.test')->sole(), 'admin');
        $form = ['name' => 'Kids 4 nights', 'cruise_id' => '', 'sailing_id' => '', 'target' => 'age', 'min_age' => 2, 'max_age' => 12, 'min_guest_position' => '',
            'type' => 'fixed_price', 'value' => 100, 'max_discount' => '', 'max_uses' => '', 'starts_on' => '', 'ends_on' => '2026-11-30',
            'audience' => 'all', 'agent_mode' => 'stack', 'is_active' => 1];

        // The switch and the lengths of the cruises
        $this->get(route('admin.offers.create'))->assertOk()->assertSee('Cruise length')
            ->assertSee('data-show-when="if_nights" data-show-values="1"', false)
            ->assertSee('name="cruise_nights[]" value="4"', false)->assertSee('name="cruise_nights[]" value="7"', false);

        // Ticked: needs a length, and only lengths of the cruises
        $this->post(route('admin.offers.store'), ['if_nights' => 1] + $form)->assertSessionHasErrors('if_nights');
        $this->post(route('admin.offers.store'), ['if_nights' => 1, 'cruise_nights' => ['6']] + $form)->assertSessionHasErrors('cruise_nights.0');
        $this->assertSame(0, Offer::count());

        // Saved as numbers, shortest first; unticked: cleared
        $this->post(route('admin.offers.store'), ['if_nights' => 1, 'cruise_nights' => ['7', '4']] + $form)->assertSessionHasNoErrors();
        $offer = Offer::sole();
        $this->assertSame([4, 7], $offer->cruise_nights);
        $this->get(route('admin.offers.edit', $offer))->assertOk()->assertSee('name="if_nights" value="1" class="check" checked', false);
        $this->get(route('admin.offers.index'))->assertOk()->assertSee('All cruises · 4 / 7 nights');

        $this->post(route('admin.offers.store'), ['name' => 'Any length', 'if_nights' => 0, 'cruise_nights' => ['4']] + $form)->assertSessionHasNoErrors();
        $this->assertNull(Offer::where('name', 'Any length')->sole()->cruise_nights);
    }

    public function test_the_departure_port_condition_limits_the_offer_to_cruises_from_those_ports(): void
    {
        // RSD-261213 departs from Jeddah; "Winter Escape from Yanbu" from Yanbu
        Offer::query()->delete();
        $this->assertSame('Jeddah', $this->sailing()->cruise->departure_port);
        $yanbu = $this->offer(['name' => 'Yanbu deal', 'cruise_id' => null, 'departure_ports' => ['Yanbu']]);
        $jeddah = $this->offer(['name' => 'Jeddah deal', 'cruise_id' => null, 'departure_ports' => ['Jeddah']]);

        $this->assertFalse($yanbu->covers($this->sailing()));
        $this->assertTrue($jeddah->covers($this->sailing()));
        $this->assertTrue($this->offer(['name' => 'Both', 'departure_ports' => ['Jeddah', 'Yanbu']])->covers($this->sailing()));
        $this->assertTrue($this->offer(['name' => 'Any port'])->covers($this->sailing()));
        $this->assertTrue((new Offer)->fitsPort(null)); // no condition: every port
        $this->assertFalse($yanbu->fitsPort(null));
        Offer::whereIn('name', ['Both', 'Any port'])->delete();

        // Together with the other conditions: a port that fits but a length that doesn't
        $this->assertFalse($this->offer(['name' => 'Jeddah 4 nights', 'cruise_id' => null, 'departure_ports' => ['Jeddah'], 'cruise_nights' => [4]])->covers($this->sailing()));
        Offer::where('name', 'Jeddah 4 nights')->delete();

        // The booking gets only the Jeddah offer: 10% of 8960
        $booking = $this->book();
        $this->assertSame(['896.00', '8064.00'], [$booking->offer_discount_total, $booking->grand_total]);
        $this->assertSame(['Jeddah deal'], array_column($booking->price_snapshot['offers'], 'name'));

        // Each sailing publishes only the offer of its cruise's departure port
        $cruises = collect(app(ScDataPresenter::class)->make()['cruises']);
        $this->assertTrue($cruises->contains('departurePort', 'Yanbu'));
        foreach ($cruises as $cruise) {
            $expected = match ($cruise['departurePort']) { 'Jeddah' => [$jeddah->id], 'Yanbu' => [$yanbu->id], default => [] };
            foreach ($cruise['sailings'] as $sailing) {
                $this->assertSame($expected, array_column($sailing['offers'], 'id'), $cruise['id']);
            }
        }

        // Admin list shows the ports
        $this->assertSame('All cruises · from Yanbu', $yanbu->scope_label);
        $this->assertSame('All cruises · 4 nights · from Jeddah / Yanbu', Offer::make(['cruise_nights' => [4], 'departure_ports' => ['Jeddah', 'Yanbu']])->scope_label);
    }

    public function test_admin_sets_the_departure_port_condition(): void
    {
        $this->actingAs(User::where('email', 'admin@safercruise.test')->sole(), 'admin');
        $form = ['name' => 'Yanbu deal', 'cruise_id' => '', 'sailing_id' => '', 'target' => 'fare', 'min_age' => '', 'max_age' => '', 'min_guest_position' => '',
            'type' => 'percent', 'value' => 10, 'max_discount' => '', 'max_uses' => '', 'starts_on' => '', 'ends_on' => '2026-11-30',
            'audience' => 'all', 'agent_mode' => 'stack', 'is_active' => 1];

        // The switch and the departure ports of the cruises, in both languages
        $this->get(route('admin.offers.create'))->assertOk()->assertSee('Only specific departure ports')
            ->assertSee('Only cruises departing from these ports (e.g., Alexandria or Istanbul).')
            ->assertSee('data-show-when="if_ports" data-show-values="1"', false)
            ->assertSee('name="departure_ports[]" value="Jeddah"', false)->assertSee('name="departure_ports[]" value="Yanbu"', false)
            ->assertSee('Jeddah · جدة')->assertSee('Yanbu · ينبع')
            ->assertDontSee('name="departure_ports[]" value="Sokhna"', false); // an arrival port only

        // Ticked: needs a port, and only ports cruises depart from
        $this->post(route('admin.offers.store'), ['if_ports' => 1] + $form)->assertSessionHasErrors('if_ports');
        $this->post(route('admin.offers.store'), ['if_ports' => 1, 'departure_ports' => ['Atlantis']] + $form)->assertSessionHasErrors('departure_ports.0');
        $this->assertSame(0, Offer::count());

        // Another field's error keeps the switch and the ports ticked
        $this->from(route('admin.offers.create'))->followingRedirects()
            ->post(route('admin.offers.store'), ['if_ports' => 1, 'departure_ports' => ['Yanbu'], 'name' => ''] + $form)
            ->assertSee('name="if_ports" value="1" class="check" checked', false)
            ->assertSee('name="departure_ports[]" value="Yanbu" class="check" checked', false)
            ->assertDontSee('name="departure_ports[]" value="Jeddah" class="check" checked', false);

        // Saved once each, A–Z; shown ticked when editing; unticked: cleared
        $this->post(route('admin.offers.store'), ['if_ports' => 1, 'departure_ports' => ['Yanbu', 'Jeddah', 'Yanbu']] + $form)->assertSessionHasNoErrors();
        $offer = Offer::sole();
        $this->assertSame(['Jeddah', 'Yanbu'], $offer->departure_ports);
        $this->get(route('admin.offers.edit', $offer))->assertOk()
            ->assertSee('name="if_ports" value="1" class="check" checked', false)
            ->assertSee('name="departure_ports[]" value="Yanbu" class="check" checked', false);
        $this->get(route('admin.offers.index'))->assertOk()->assertSee('All cruises · from Jeddah / Yanbu');

        $this->post(route('admin.offers.store'), ['name' => 'Any port', 'if_ports' => 0, 'departure_ports' => ['Yanbu']] + $form)->assertSessionHasNoErrors();
        $this->assertNull(Offer::where('name', 'Any port')->sole()->departure_ports);

        // Both languages have the words
        $this->assertSame('موانئ مغادرة محددة فقط', trans('admin_offers.departure_ports.switch', [], 'ar'));
        $this->assertSame(
            array_keys(\Illuminate\Support\Arr::dot(require lang_path('en/admin_offers.php'))),
            array_keys(\Illuminate\Support\Arr::dot(require lang_path('ar/admin_offers.php'))),
        );
    }

    public function test_renaming_a_port_renames_it_in_the_offers(): void
    {
        $offer = $this->offer(['departure_ports' => ['Jeddah', 'Yanbu']]);
        $other = $this->offer(['name' => 'Jeddah only', 'departure_ports' => ['Jeddah']]);

        \App\Models\Port::where('name_en', 'Yanbu')->sole()->update(['name_en' => 'Yanbu Port']);

        $this->assertSame(['Jeddah', 'Yanbu Port'], $offer->fresh()->departure_ports);
        $this->assertSame(['Jeddah'], $other->fresh()->departure_ports);
        $this->assertSame('Yanbu Port', \App\Models\Cruise::where('slug', 'yanbu-winter-escape')->value('departure_port'));
    }

    public function test_admin_manages_offers(): void
    {
        $this->actingAs(User::where('email', 'admin@safercruise.test')->sole(), 'admin');
        $sailing = $this->sailing();
        $otherCruise = \App\Models\Cruise::whereKeyNot($sailing->cruise_id)->value('id');
        $form = ['name' => 'Kids sail free', 'cruise_id' => '', 'sailing_id' => $sailing->id, 'target' => 'age', 'min_age' => '', 'max_age' => 11, 'min_guest_position' => 3,
            'type' => 'percent', 'value' => 100, 'max_discount' => '', 'max_uses' => 50, 'starts_on' => '', 'ends_on' => '2026-11-30',
            'audience' => 'b2c', 'agent_mode' => 'stack', 'is_active' => 1];

        $this->get(route('admin.offers.create'))->assertOk()->assertSee('RSD-261213');
        $this->post(route('admin.offers.store'), $form)->assertRedirect()->assertSessionHasNoErrors();

        // The sailing brings its cruise
        $offer = Offer::sole();
        $this->assertSame([$sailing->cruise_id, $sailing->id, 'age', null, 11, 3, false], [$offer->cruise_id, $offer->sailing_id, $offer->target->value, $offer->min_age, $offer->max_age, $offer->min_guest_position, $offer->combinable]);
        $this->post(route('admin.offers.store'), ['min_guest_position' => 4] + $form)->assertSessionHasErrors('min_guest_position');
        $this->get(route('admin.offers.index'))->assertOk()->assertSee('Kids sail free')->assertSee('Live');

        // A sailing of another cruise, an age offer without ages, over 100%, ends before it starts
        $this->post(route('admin.offers.store'), ['cruise_id' => $otherCruise] + $form)->assertSessionHasErrors('sailing_id');
        $this->post(route('admin.offers.store'), ['max_age' => ''] + $form)->assertSessionHasErrors('target');
        $this->post(route('admin.offers.store'), ['value' => 101] + $form)->assertSessionHasErrors('value');
        $this->post(route('admin.offers.store'), ['starts_on' => '2026-12-01'] + $form)->assertSessionHasErrors('ends_on');
        $this->assertSame(1, Offer::count());

        // The form shows each choice's fields only (data-show-when), with its conditions under their switches
        $this->get(route('admin.offers.create'))->assertOk()
            ->assertSee('data-show-when="target" data-show-values="age"', false)
            ->assertSee('data-show-when="if_cabins" data-show-values="1"', false)
            ->assertSee('Only some cabin types')->assertSee('Some nationalities')
            // Only these two conditions are left
            ->assertDontSee('Early booking')->assertDontSee('Departure season')->assertDontSee('Last minute')
            ->assertDontSee('Groups and families')->assertDontSee('Longer cruises')->assertDontSee('Returning customers only');

        // A ticked condition needs its values
        $fare = ['target' => 'fare', 'max_age' => '', 'sailing_id' => '', 'cruise_id' => $sailing->cruise_id] + $form;
        $this->post(route('admin.offers.store'), ['if_cabins' => 1] + $fare)->assertSessionHasErrors('if_cabins');
        $this->post(route('admin.offers.store'), ['if_nationality' => 1] + $fare)->assertSessionHasErrors('if_nationality');

        // Unticked conditions and a fare offer's ages are cleared; "Free" saves 100%
        $this->post(route('admin.offers.store'), ['name' => 'Suites', 'type' => 'free', 'value' => '', 'min_age' => 3,
            'if_cabins' => 1, 'cabin_categories' => ['suite'],
            'if_nationality' => 0, 'nationalities' => ['Egypt']] + $fare)->assertSessionHasNoErrors();
        $offer = Offer::where('name', 'Suites')->sole();
        $this->assertSame([['suite'], null, null, null, 'free', '100.00'], [$offer->cabin_categories, $offer->nationalities, $offer->min_age, $offer->min_guest_position, $offer->type->value, $offer->value]);

        // Free nights need their number and save as free; an upgrade needs its cabin
        $this->post(route('admin.offers.store'), ['target' => 'free_nights'] + $fare)->assertSessionHasErrors('free_nights');
        $this->post(route('admin.offers.store'), ['target' => 'upgrade'] + $fare)->assertSessionHasErrors('upgrade_from');
        $this->post(route('admin.offers.store'), ['name' => '7 for 6', 'target' => 'free_nights', 'free_nights' => 1, 'type' => '', 'value' => '', 'upgrade_from' => 'interior'] + $fare)->assertSessionHasNoErrors();
        $nightsOffer = Offer::where('name', '7 for 6')->sole();
        $this->assertSame([1, 'free', null], [$nightsOffer->free_nights, $nightsOffer->type->value, $nightsOffer->upgrade_from]);
        $this->assertSame('1 free night', $nightsOffer->discount_label);

        // Editing shows the ticked switches
        $this->get(route('admin.offers.edit', $offer))->assertOk()->assertSee('name="if_cabins" value="1" class="check" checked', false);

        // Sailing window: saved with "all sailings", must not end before it starts, cleared for a single sailing
        $this->get(route('admin.offers.create'))->assertOk()->assertSee('Sailing starts on')
            ->assertSee('data-show-when="sailing_id" data-show-values=""', false);
        $this->post(route('admin.offers.store'), ['sailing_starts_on' => '2027-03-01', 'sailing_ends_on' => '2026-11-01'] + $fare)->assertSessionHasErrors('sailing_ends_on');
        $this->post(route('admin.offers.store'), ['name' => 'Winter', 'cruise_id' => '', 'sailing_starts_on' => '2026-11-01', 'sailing_ends_on' => '2027-03-01'] + $fare)->assertSessionHasNoErrors();
        $winter = Offer::where('name', 'Winter')->sole();
        $this->assertSame(['2026-11-01', '2027-03-01'], [$winter->sailing_starts_on->toDateString(), $winter->sailing_ends_on->toDateString()]);
        $this->post(route('admin.offers.store'), ['name' => 'One date', 'sailing_starts_on' => '2026-11-01', 'sailing_ends_on' => '2027-03-01'] + $form)->assertSessionHasNoErrors();
        $this->assertSame([null, null], [Offer::where('name', 'One date')->sole()->sailing_starts_on, Offer::where('name', 'One date')->sole()->sailing_ends_on]);
    }
}
