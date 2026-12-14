<?php

namespace Tests\Feature;

use App\Models\Cruise;
use App\Models\PromoCode;
use App\Models\Sailing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Step 58: promo codes / flash offers limited like the offers: some cruises / sailings, a sailing window, cruise
 * lengths, departure ports, cabin types (App\Models\PromoCode::conditionsRefusal()). Empty = every cruise.
 *
 * Seed: Red Sea Discovery (7 nights, Jeddah: RSD-261213 departs 13 Dec 2026), Winter Escape from Yanbu (4 nights,
 * Yanbu: YWE-261210), Saudi Coast Weekend (3 nights, Jeddah).
 */
class PromoCodeScopeTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-12 12:00', PromoCode::TIMEZONE));
        $this->withoutMiddleware(ThrottleRequests::class);
        Mail::fake();
    }

    private function cruise(string $slug): Cruise
    {
        return Cruise::where('slug', $slug)->sole();
    }

    private function sailing(string $code): Sailing
    {
        return Sailing::with('cruise')->where('code', $code)->sole();
    }

    private function code(array $attributes = []): PromoCode
    {
        return PromoCode::create($attributes + [
            'code' => 'SEVEN10', 'type' => 'percent', 'value' => 10, 'label' => '10% off 7-night cruises', 'is_active' => true,
        ]);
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
            'promoCode' => null,
            'agreed' => true,
        ], $override);
    }

    public function test_each_condition_limits_the_sailings_and_cabins(): void
    {
        $rsd = $this->sailing('RSD-261213');
        $ywe = $this->sailing('YWE-261210');

        // No conditions: everywhere, as before
        $all = $this->code(['code' => 'ALL']);
        $this->assertFalse($all->hasConditions());
        $this->assertNull($all->conditionsRefusal($ywe, ['suite']));
        $this->assertNull($all->toScript()['scope']);

        $nights = $this->code(['cruise_nights' => [7]]);
        $this->assertNull($nights->conditionsRefusal($rsd, ['balcony']));
        $this->assertSame('promo_not_for_sailing', $nights->conditionsRefusal($ywe));

        $port = $this->code(['code' => 'YANBU', 'departure_ports' => ['Yanbu']]);
        $this->assertTrue($port->coversSailing($ywe));
        $this->assertFalse($port->coversSailing($rsd));

        // A whole cruise covers all its sailings; a single sailing only itself
        $cruise = $this->code(['code' => 'RSD', 'cruise_ids' => [$rsd->cruise_id]]);
        $this->assertTrue($cruise->coversSailing($this->sailing('RSD-270117')));
        $this->assertFalse($cruise->coversSailing($ywe));
        $one = $this->code(['code' => 'ONE', 'sailing_ids' => [$ywe->id]]);
        $this->assertTrue($one->coversSailing($ywe));
        $this->assertFalse($one->coversSailing($this->sailing('YWE-270121')));

        // Sailing window, both days included
        $winter = $this->code(['code' => 'WINTER', 'sailing_starts_on' => '2026-12-13', 'sailing_ends_on' => '2027-01-31']);
        $this->assertTrue($winter->coversSailing($rsd));
        $this->assertFalse($winter->coversSailing($ywe));

        // Cabin types: every cabin of the booking
        $suites = $this->code(['code' => 'SUITES', 'cabin_categories' => ['suite']]);
        $this->assertNull($suites->conditionsRefusal($rsd, ['suite', 'suite']));
        $this->assertSame('promo_not_for_cabin', $suites->conditionsRefusal($rsd, ['suite', 'balcony']));

        // The page scripts get the public keys
        $this->assertSame(['cruises' => ['red-sea-discovery'], 'sailings' => []], array_intersect_key($cruise->toScript()['scope'], array_flip(['cruises', 'sailings'])));
        $this->assertSame(['YWE-261210'], $one->toScript()['scope']['sailings']);
        $this->assertSame([7], $nights->toScript()['scope']['nights']);
    }

    public function test_the_promo_check_refuses_a_code_for_other_cruises_and_says_where_it_works(): void
    {
        $this->code(['cruise_nights' => [7], 'departure_ports' => ['Jeddah']]);

        $this->postJson('/booking/promo', ['code' => 'seven10', 'sailing' => 'YWE-261210', 'cabins' => ['balcony']])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'promo_not_for_sailing')
            ->assertJsonPath('message', 'This promo code is not valid for the selected cruise or sailing date. It works on: 7 nights · from Jeddah.');

        $this->postJson('/booking/promo', ['code' => 'seven10', 'sailing' => 'RSD-261213', 'cabins' => ['balcony']])
            ->assertOk()->assertJsonPath('scope.nights', [7])->assertJsonPath('scope.ports', ['Jeddah']);

        // Without the sailing (older pages): the code itself is fine, the booking is checked when confirmed
        $this->postJson('/booking/promo', ['code' => 'seven10'])->assertOk();
    }

    public function test_a_booking_gets_the_code_only_on_its_cruises_and_cabins(): void
    {
        $this->code(['cruise_ids' => [$this->cruise('red-sea-discovery')->id], 'cabin_categories' => ['balcony']]);

        // Other cruise: refused
        $this->postJson('/booking/confirm', $this->payload(['sailing' => 'YWE-261210', 'promoCode' => 'SEVEN10']))
            ->assertUnprocessable()->assertJsonValidationErrors(['promoCode' => 'not valid for the selected cruise or sailing date']);

        // Other cabin type: refused
        $this->postJson('/booking/confirm', $this->payload(['cabin' => 'suite', 'promoCode' => 'SEVEN10']))
            ->assertUnprocessable()->assertJsonValidationErrors(['promoCode' => 'not valid for the selected cabin type']);

        // Its cruise and cabin: 10% off
        $ref = $this->postJson('/booking/confirm', $this->payload(['promoCode' => 'SEVEN10']))->assertCreated()->json('reference');
        $booking = \App\Models\Booking::where('reference', $ref)->sole();
        $this->assertGreaterThan(0, (float) $booking->discount_total);
        $this->assertSame(1, PromoCode::where('code', 'SEVEN10')->value('used_count'));
    }

    public function test_the_messages_and_where_it_works_are_in_arabic(): void
    {
        $promo = $this->code(['cruise_nights' => [7], 'departure_ports' => ['Jeddah'], 'cabin_categories' => ['suite']]);
        app()->setLocale('ar');

        $this->assertSame('هذا الكود غير متاح للرحلة أو موعد الإبحار المختار.', __('site.booking.errors.promo_not_for_sailing'));
        $where = $promo->conditionsSummary();
        $this->assertStringContainsString('7 ليالٍ', $where);
        $this->assertStringNotContainsString('Jeddah', $where);

        $this->withCredentials()->withUnencryptedCookie('sc_lang', 'ar')
            ->postJson('/booking/promo', ['code' => 'SEVEN10', 'sailing' => 'RSD-261213', 'cabins' => ['balcony']])
            ->assertUnprocessable()->assertJsonPath('reason', 'promo_not_for_cabin')
            ->assertJsonPath('message', fn (string $m) => str_starts_with($m, 'هذا الكود غير متاح لنوع الكابينة المختار.'));
    }

    public function test_the_popup_says_where_a_limited_code_works(): void
    {
        $this->code(['cruise_nights' => [7], 'show_popup' => true, 'popup_headline' => '10% OFF']);
        $this->get('/')->assertOk()->assertSee('id="flash-offer"', false)->assertSee('Only on 7 nights, no minimum spend');

        // The admin's own description, and where it works on its own line
        PromoCode::where('code', 'SEVEN10')->update(['popup_description' => 'Our summer deal']);
        app()->forgetScopedInstances();
        $this->get('/')->assertOk()->assertSee('Our summer deal')->assertSee('Valid on: 7 nights');
    }

    public function test_the_admin_limits_a_code_and_unticked_conditions_are_cleared(): void
    {
        $this->actingAs(User::where('email', 'admin@safercruise.test')->sole(), 'admin');
        $rsd = $this->cruise('red-sea-discovery');
        $form = [
            'code' => 'WINTER7', 'type' => 'percent', 'value' => 10, 'label' => 'Winter', 'target_audience' => 'all',
            'schedule_type' => 'one_time', 'stackable' => 1, 'is_active' => 1,
            // As the form sends them: strings
            'applies_to' => 'some', 'cruise_ids' => [(string) $rsd->id],
            // A sailing of the whole cruise is dropped (the cruise covers it), another cruise's sailing kept
            'sailing_ids' => [(string) $this->sailing('RSD-261213')->id, (string) $this->sailing('YWE-261210')->id],
            'if_dates' => 1, 'sailing_starts_on' => '2026-11-01', 'sailing_ends_on' => '2027-03-01',
            'if_nights' => 1, 'cruise_nights' => ['7', '4'],
            'if_ports' => 0, 'departure_ports' => ['Jeddah'],
            'if_cabins' => 1, 'cabin_categories' => ['suite'],
        ];
        $this->post(route('admin.promo-codes.store'), $form)->assertRedirect()->assertSessionHasNoErrors();

        $promo = PromoCode::where('code', 'WINTER7')->sole();
        $this->assertSame([$rsd->id], $promo->cruise_ids);
        $this->assertSame([$this->sailing('YWE-261210')->id], $promo->sailing_ids);
        $this->assertSame([4, 7], $promo->cruise_nights);
        $this->assertNull($promo->departure_ports);
        $this->assertSame(['suite'], $promo->cabin_categories);
        $this->assertSame('2027-03-01', $promo->sailing_ends_on->toDateString());

        // The edit form shows them again
        $this->get(route('admin.promo-codes.edit', $promo))->assertOk()->assertSee('Where &amp; which cruises', false);

        // Back to all cruises, switches off: everything cleared
        $this->put(route('admin.promo-codes.update', $promo), ['applies_to' => 'all', 'if_dates' => 0, 'if_nights' => 0, 'if_cabins' => 0] + $form)
            ->assertRedirect()->assertSessionHasNoErrors();
        $promo->refresh();
        $this->assertFalse($promo->hasConditions());
        $this->assertSame('All cruises', $promo->scope_label);

        // A ticked condition needs its values; "Specific" needs a cruise or a sailing
        $this->post(route('admin.promo-codes.store'), ['code' => 'EMPTY', 'applies_to' => 'some', 'cruise_ids' => [], 'sailing_ids' => [], 'if_nights' => 1] + array_diff_key($form, array_flip(['code', 'cruise_ids', 'sailing_ids', 'cruise_nights'])))
            ->assertSessionHasErrors(['applies_to', 'if_nights']);
    }
}
