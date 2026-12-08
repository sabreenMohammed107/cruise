<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Offer;
use App\Models\PromoCode;
use App\Models\Sailing;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\FlashOfferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Flash promo codes / happy hours (step 48): one-time or weekly windows in Cairo time, audience, currency, minimum,
 * limits per guest, stacking with offers, the pop-up and its "Claim", and the checks when the booking is saved.
 *
 * RSD-261213 (departs 13 Dec 2026), balcony, 2 adults + 1 child: fare 8960. Monday 12 Oct 2026 is the test's day.
 */
class FlashPromoCodesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2026-10-12 19:00'); // a Monday, inside 18:00–20:00
        $this->withoutMiddleware(ThrottleRequests::class);
        Mail::fake();
        // EGP at 50 per USD (no API call)
        SiteSetting::create(['key' => 'currency_mode', 'value' => 'manual']);
        SiteSetting::create(['key' => 'manual_exchange_rate', 'value' => '50']);
    }

    /** Travel to a Cairo wall-clock time. */
    private function at(string $cairo): void
    {
        $this->travelTo(Carbon::parse($cairo, PromoCode::TIMEZONE));
        app()->forgetScopedInstances();
    }

    private function mondayHappyHour(array $attributes = []): PromoCode
    {
        return PromoCode::create($attributes + [
            'code' => 'MONDAY150', 'type' => 'fixed', 'value' => 500, 'currency' => 'EGP', 'label' => 'EGP 500 off',
            'schedule_type' => 'recurring_weekly', 'recurring_days' => ['monday'], 'daily_start_time' => '18:00',
            'daily_end_time' => '20:00', 'show_popup' => true, 'popup_headline' => 'EGP 500 OFF', 'popup_headline_ar' => 'خصم 500 جنيه',
            'is_active' => true,
        ]);
    }

    private function payload(array $override = []): array
    {
        return array_replace_recursive([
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
    }

    private function agent(): User
    {
        $agent = User::factory()->create(['email' => 'agent@example.com']);
        $agent->forceFill(['role' => UserRole::Agent])->save();

        return $agent;
    }

    public function test_a_weekly_window_runs_on_its_days_and_hours_in_cairo_time(): void
    {
        $promo = $this->mondayHappyHour();

        $this->assertTrue($promo->isRedeemable());
        $this->assertSame('2026-10-12 20:00', $promo->endsAtNow()->format('Y-m-d H:i'));
        $this->assertSame(3600, FlashOfferService::secondsLeft($promo));

        foreach (['2026-10-12 17:59' => false, '2026-10-12 18:00' => true, '2026-10-12 19:59' => true, '2026-10-12 20:00' => false,
            '2026-10-13 19:00' => false, '2026-10-19 18:30' => true] as $cairo => $open) {
            $this->assertSame($open, $promo->isRedeemable(Carbon::parse($cairo, PromoCode::TIMEZONE)), $cairo);
        }

        // Past midnight: Friday 22:00 → Saturday 02:00 still counts on Saturday at 01:00
        $late = $this->mondayHappyHour(['code' => 'LATE', 'recurring_days' => ['friday'], 'daily_start_time' => '22:00', 'daily_end_time' => '02:00']);
        $this->assertTrue($late->isRedeemable(Carbon::parse('2026-10-17 01:00', PromoCode::TIMEZONE)));
        $this->assertFalse($late->isRedeemable(Carbon::parse('2026-10-17 02:00', PromoCode::TIMEZONE)));

        // valid_until ends the repeats
        $promo->update(['valid_until' => '2026-10-15']);
        $this->assertFalse($promo->isRedeemable(Carbon::parse('2026-10-19 18:30', PromoCode::TIMEZONE)));
        $this->assertSame('promo_expired', $promo->refusal(null, null, Carbon::parse('2026-10-19 18:30', PromoCode::TIMEZONE)));
    }

    public function test_the_admin_saves_one_time_times_in_cairo_time_and_can_leave_the_code_empty(): void
    {
        $this->actingAs(User::where('email', 'admin@safercruise.test')->sole(), 'admin');
        $form = [
            'code' => '', 'type' => 'percent', 'value' => 5, 'label' => '5% flash', 'target_audience' => 'all',
            'schedule_type' => 'one_time', 'starts_at' => '2026-10-12T18:00', 'ends_at' => '2026-10-12T20:00',
            'stackable' => 1, 'show_popup' => 1, 'is_active' => 1,
        ];
        $this->post(route('admin.promo-codes.store'), $form)->assertRedirect()->assertSessionHasNoErrors();

        $promo = PromoCode::where('label', '5% flash')->sole();
        $this->assertMatchesRegularExpression('/^FLASH[A-Z0-9]{6}$/', $promo->code);
        $this->assertSame('2026-10-12 20:00', $promo->ends_at->setTimezone(PromoCode::TIMEZONE)->format('Y-m-d H:i'));
        $this->assertTrue($promo->isRedeemable());
        $this->get(route('admin.promo-codes.edit', $promo))->assertOk()->assertSee('2026-10-12T18:00', false);

        // A weekly schedule needs its days and times
        $this->post(route('admin.promo-codes.store'), ['schedule_type' => 'recurring_weekly', 'code' => 'WEEKLY'] + $form)
            ->assertSessionHasErrors(['recurring_days', 'daily_start_time', 'daily_end_time']);
        $this->get(route('admin.promo-codes.index'))->assertOk()->assertSee('Live now');
    }

    public function test_the_popup_shows_only_while_the_window_runs_and_for_its_audience(): void
    {
        $this->mondayHappyHour(['target_audience' => 'b2c']);

        $this->get('/')->assertOk()->assertSee('id="flash-offer"', false)->assertSee('EGP 500 OFF')->assertSee('MONDAY150')
            ->assertSee('flash-offer.js', false);
        // Agents don't get a customers-only offer
        $this->actingAs($this->agent(), 'web')->get('/')->assertOk()->assertDontSee('id="flash-offer"', false);

        auth('web')->logout();
        $this->at('2026-10-12 20:01');
        $this->get('/')->assertOk()->assertDontSee('id="flash-offer"', false);
    }

    public function test_claim_keeps_the_code_for_the_booking_pages(): void
    {
        $this->mondayHappyHour();

        $this->postJson('/flash-offer/claim', ['code' => 'monday150'])->assertOk()
            ->assertJson(['code' => 'MONDAY150', 'type' => 'fixed', 'value' => 10, 'stackable' => true])
            ->assertJsonPath('endsAt', Carbon::parse('2026-10-12 20:00', PromoCode::TIMEZONE)->toIso8601String());
        $this->assertSame('MONDAY150', session(FlashOfferService::CLAIMED));
        $this->get('/booking')->assertOk()->assertSee('"flashPromo":{"code":"MONDAY150"', false);

        // Not the current flash offer
        $this->postJson('/flash-offer/claim', ['code' => 'SAFER10'])->assertUnprocessable();
    }

    public function test_a_booking_in_the_window_gets_the_egp_discount_in_usd(): void
    {
        $this->mondayHappyHour();

        $ref = $this->postJson('/booking/confirm', $this->payload(['promoCode' => 'monday150']))->assertCreated()->json('reference');
        $booking = Booking::where('reference', $ref)->sole();

        // EGP 500 at 50 = $10
        $this->assertSame('10.00', $booking->discount_total);
        $this->assertSame('MONDAY150', $booking->promoCode->code);
        $this->assertEquals(['code' => 'MONDAY150', 'type' => 'fixed', 'value' => 500, 'currency' => 'EGP', 'valueUsd' => 10], array_intersect_key($booking->price_snapshot['promo'], array_flip(['code', 'type', 'value', 'currency', 'valueUsd'])));
        $this->assertTrue($booking->price_snapshot['promo']['flash']);
        $this->assertSame(1, $booking->promoCode->fresh()->used_count);
    }

    public function test_a_flash_code_is_refused_once_its_window_ended(): void
    {
        $this->mondayHappyHour();
        $this->at('2026-10-12 20:00:01');
        $before = Booking::count();

        $this->postJson('/booking/promo', ['code' => 'MONDAY150'])->assertUnprocessable()->assertJsonPath('reason', 'promo_expired');
        $this->postJson('/booking/confirm', $this->payload(['promoCode' => 'MONDAY150']))->assertUnprocessable()
            ->assertJsonPath('errors.promoCode.0', __('site.booking.errors.promo_expired'));
        $this->assertSame($before, Booking::count());
    }

    public function test_audience_minimum_and_limit_per_guest(): void
    {
        $promo = $this->mondayHappyHour(['target_audience' => 'b2b']);
        $this->postJson('/booking/promo', ['code' => 'MONDAY150'])->assertUnprocessable();
        $this->actingAs($this->agent(), 'web')->postJson('/booking/promo', ['code' => 'MONDAY150'])->assertOk();
        auth('web')->logout();

        // Minimum EGP 500,000 = $10,000 > fare 8960
        $promo->update(['target_audience' => 'all', 'min_booking_amount' => 500000]);
        $this->postJson('/booking/promo', ['code' => 'MONDAY150'])->assertOk()->assertJsonPath('minAmount', 10000);
        $this->postJson('/booking/confirm', $this->payload(['promoCode' => 'MONDAY150']))->assertUnprocessable()->assertJsonValidationErrors('promoCode');

        // One booking per guest
        $promo->update(['min_booking_amount' => null, 'max_uses_per_user' => 1]);
        $this->postJson('/booking/confirm', $this->payload(['promoCode' => 'MONDAY150']))->assertCreated();
        app()->forgetScopedInstances();
        $this->postJson('/booking/confirm', $this->payload(['promoCode' => 'MONDAY150', 'contact' => ['email' => 'NOURA@example.com']]))->assertUnprocessable()
            ->assertJsonPath('errors.promoCode.0', __('site.booking.errors.promo_used_by_you'));
        // Someone else still can
        $this->postJson('/booking/confirm', $this->payload(['promoCode' => 'MONDAY150', 'contact' => ['email' => 'khalid@example.com']]))->assertCreated();
    }

    public function test_a_code_that_does_not_stack_is_refused_with_an_offer(): void
    {
        $this->mondayHappyHour(['stackable' => false]);
        Offer::create([
            'name' => 'Summer deal', 'cruise_id' => Sailing::where('code', 'RSD-261213')->value('cruise_id'),
            'target' => 'fare', 'type' => 'percent', 'value' => 10, 'ends_on' => '2026-10-31', 'combinable' => true,
        ]);

        $this->postJson('/booking/confirm', $this->payload(['promoCode' => 'MONDAY150']))->assertUnprocessable()
            ->assertJsonPath('errors.promoCode.0', __('site.booking.errors.promo_not_combinable'));

        PromoCode::where('code', 'MONDAY150')->update(['stackable' => true]);
        app()->forgetScopedInstances();
        $ref = $this->postJson('/booking/confirm', $this->payload(['promoCode' => 'MONDAY150']))->assertCreated()->json('reference');
        $booking = Booking::where('reference', $ref)->sole();
        $this->assertSame('896.00', $booking->offer_discount_total);
        $this->assertSame('10.00', $booking->discount_total);
    }

    public function test_existing_codes_keep_working(): void
    {
        $this->postJson('/booking/promo', ['code' => 'safer10'])->assertOk()->assertJson(['code' => 'SAFER10', 'type' => 'percent', 'value' => 10, 'minAmount' => 0]);
        $this->get('/')->assertOk()->assertDontSee('id="flash-offer"', false);
    }
}
