<?php

namespace Tests\Feature;

use App\Http\Controllers\BookingController;
use App\Mail\BookingConfirmed;
use App\Mail\NewBookingForTeam;
use App\Models\Booking;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\ScDataPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A booking made with the website in EGP keeps that currency and the rate of the booking day
 * (bookings.display_currency / exchange_rate): voucher, guest email and "My bookings" show EGP at that rate. The
 * amounts, payments, admin panel and team email stay USD.
 */
class BookingCurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-11');
        Mail::fake();
        // Manual rate, so no API call: $11,180 × 50 = EGP 559,000
        SiteSetting::create(['key' => 'currency_mode', 'value' => 'manual']);
        SiteSetting::create(['key' => 'manual_exchange_rate', 'value' => '50']);
    }

    /** RSD-261213, two cabins with SAFER10: $11,180 after a $1,245 discount (same booking as BookingEmailsTest). */
    private function book(?string $currency = null): Booking
    {
        $payload = [
            'sailing' => 'RSD-261213',
            'cabins' => [
                ['cabin' => 'balcony', 'guests' => ['adult' => 2, 'child' => 1, 'infant' => 0], 'travellers' => [
                    'adult-1' => ['first' => 'Noura', 'last' => 'Alqahtani', 'dob' => '1991-03-02', 'gender' => 'Female', 'nationality' => 'Saudi Arabia'],
                    'adult-2' => ['first' => 'Khalid', 'last' => 'Alqahtani', 'dob' => '1988-07-19', 'gender' => 'Male', 'nationality' => 'Saudi Arabia'],
                    'child-1' => ['first' => 'Sara', 'last' => 'Alqahtani', 'dob' => '2018-05-01', 'gender' => 'Female', 'nationality' => 'Saudi Arabia'],
                ]],
                ['cabin' => 'interior', 'guests' => ['adult' => 1, 'child' => 0, 'infant' => 1], 'travellers' => [
                    'adult-1' => ['first' => 'Huda', 'last' => 'Saleh', 'dob' => '1960-01-15', 'gender' => 'Female', 'nationality' => 'Egypt'],
                    'infant-1' => ['first' => 'Omar', 'last' => 'Saleh', 'dob' => '2025-12-01', 'gender' => 'Male', 'nationality' => 'Egypt'],
                ]],
            ],
            'contact' => ['email' => 'noura@example.com', 'dial' => '+966', 'phone' => '055 123 4567'],
            'promoCode' => 'safer10',
            'agreed' => true,
        ];
        $request = $currency ? $this->withSession(['currency' => $currency]) : $this;
        $ref = $request->postJson('/booking/confirm', $payload)->assertCreated()->json('reference');

        return Booking::where('reference', $ref)->firstOrFail();
    }

    private function sent(string $mailable): string
    {
        $html = null;
        Mail::assertSent($mailable, function ($m) use (&$html) {
            $html = $m->render();

            return true;
        });

        return $html;
    }

    public function test_an_egp_booking_stores_the_currency_and_rate_but_keeps_usd_amounts(): void
    {
        $booking = $this->book('EGP');

        $this->assertSame(['USD', 'EGP', '50.0000', '11180.00'], [$booking->currency, $booking->display_currency, $booking->exchange_rate, $booking->grand_total]);
        $this->assertSame('EGP 559,000', $booking->money($booking->grand_total));
    }

    public function test_an_egp_booking_keeps_the_rate_with_the_markup(): void
    {
        // Automatic mode with a live rate of 50 and a 1.50 markup
        Http::fake(['*' => Http::response(['result' => 'success', 'rates' => ['EGP' => 50]])]);
        SiteSetting::where('key', 'currency_mode')->update(['value' => 'api']);
        SiteSetting::create(['key' => 'exchange_rate_markup', 'value' => '1.5']);
        $booking = $this->book('EGP');

        // 50 + 1.50: what the guest saw; $11,180 × 51.5 = EGP 575,770
        $this->assertSame('51.5000', $booking->exchange_rate);
        $this->assertSame('EGP 575,770', $booking->money($booking->grand_total));
    }

    public function test_the_voucher_shows_egp_at_the_booking_day_rate(): void
    {
        $booking = $this->book('EGP');
        // A later rate change does not move the amounts of an existing booking
        SiteSetting::where('key', 'manual_exchange_rate')->update(['value' => '60']);

        $this->withSession(['currency' => 'USD'])->get(BookingController::signedConfirmationUrl($booking))->assertOk()
            ->assertSee('EGP 559,000')
            // Step 36: only the EGP total, no USD equivalent or rate
            ->assertDontSee('$11,180')->assertDontSee('1 USD =')->assertDontSee('Charged in US dollars');
    }

    public function test_the_voucher_has_the_banners_travellers_and_day_by_day_itinerary(): void
    {
        $booking = $this->book('EGP');
        $sailing = $booking->sailing;
        $days = $sailing->cruise->itinerary;
        $this->assertNotEmpty($days, 'The seeded cruise has an itinerary.');
        $last = $days->last();

        $response = $this->get(BookingController::signedConfirmationUrl($booking))->assertOk()
            // The Menatours · Safer banner on top, the one with the contact details at the bottom
            ->assertSeeInOrder(['images/voucher/voucher-footer.jpg', 'images/voucher/voucher-header.jpg'])
            // The cruise page's "Included in your fare" / "Not included" lists
            ->assertSeeInOrder(['Included in your fare', 'Breakfast, lunch and dinner in main restaurants', 'Not included', 'Spa treatments and onboard shopping'])
            ->assertSee('Day-by-day itinerary')
            ->assertSee('Day '.$last->day_number)
            // Day N is departure + N − 1 days
            ->assertSee($sailing->departure_date->copy()->addDays($last->day_number - 1)->format('j M Y'))
            ->assertSee($last->port);
        foreach ($booking->travellers as $t) {
            $response->assertSee('<bdi dir="auto">'.e(trim($t->first_name.' '.$t->last_name)).'</bdi>', false);
        }

        // In Arabic
        $this->withUnencryptedCookie(\App\Http\Middleware\SetLocale::COOKIE, 'ar')
            ->get(BookingController::signedConfirmationUrl($booking))->assertOk()
            ->assertSee('برنامج الرحلة يوماً بيوم')->assertSee('اليوم '.$last->day_number);
    }

    public function test_the_voucher_pdf_is_named_after_the_reference_guest_and_departure_day(): void
    {
        $booking = $this->book();
        $guest = $booking->primaryTraveller();
        $expected = $booking->reference.' - '.trim($guest->first_name.' '.$guest->last_name).' - '.$booking->sailing->departure_date->format('d-m-Y');
        $this->assertSame($expected, $booking->voucherFileName());

        // The page hands that name to the download and to printing (step 47)
        $this->get(BookingController::signedConfirmationUrl($booking))->assertOk()
            ->assertSee('const fileName = '.json_encode($expected), false)
            ->assertSee('id="voucher-download"', false);

        // Characters file systems refuse are dropped; Arabic names stay
        $guest->update(['first_name' => 'منى / "Mona"', 'last_name' => 'سلامة: <*?|>']);
        $this->assertSame($booking->reference.' - منى Mona سلامة - '.$booking->sailing->departure_date->format('d-m-Y'),
            $booking->fresh()->voucherFileName());
    }

    public function test_the_voucher_is_pending_until_a_payment_is_recorded(): void
    {
        $booking = $this->book();
        $url = BookingController::signedConfirmationUrl($booking);
        // The status badge (the words alone are also in the page's script translations)
        $pending = '</i> Pending payment</span>';
        $confirmed = '</i> Confirmed</span>';
        $partPaid = '</i> Partly paid · Awaiting the balance</span>';
        $this->get($url)->assertOk()->assertSee($pending, false)->assertDontSee($confirmed, false)
            ->assertSee('data-payment-state>Awaiting payment<', false);

        $pay = fn (float $amount) => \App\Models\Payment::create(['booking_id' => $booking->id, 'type' => 'payment', 'method' => 'bank_transfer',
            'amount' => $amount, 'currency' => 'USD', 'received_at' => now()]);
        // A part payment does not confirm it: pending, waiting for the rest (Booking::stage() "part_paid")
        $pay(1000);
        $booking->syncPaymentTotals();
        $this->get($url)->assertOk()->assertSee($partPaid, false)->assertDontSee($confirmed, false)->assertDontSee($pending, false)
            ->assertSee('data-payment-state>Partly paid — awaiting the rest of the amount<', false)->assertDontSee('</i>Paid in full. Thank you!</p>', false);

        $pay((float) $booking->grand_total - 1000);
        $booking->syncPaymentTotals();
        $this->get($url)->assertOk()->assertSee($confirmed, false)->assertDontSee($pending, false);
    }

    public function test_the_remaining_balance_in_egp_is_the_total_shown_less_the_paid_amount_shown(): void
    {
        $booking = $this->book('EGP');
        \App\Models\Payment::create(['booking_id' => $booking->id, 'type' => 'payment', 'method' => 'bank_transfer',
            'amount' => 1000.01, 'currency' => 'USD', 'received_at' => now()]);
        $booking->syncPaymentTotals();
        $booking->refresh();

        // EGP 559,000 − EGP 50,001 = EGP 508,999; the USD balance converted on its own ($10,179.99 × 50) shows 509,000
        $this->assertSame('EGP 50,001', $booking->chargeLabel((float) $booking->amount_paid));
        $this->assertSame('EGP 509,000', $booking->chargeLabel($booking->amountDue()), 'the old way, one pound off');
        $this->assertSame('EGP 508,999', $booking->dueLabel());
        // "Pay now" and EasyKash ask for the same amount as "Remaining balance"
        $this->assertSame(['amount' => 508999.0, 'currency' => 'EGP'], $booking->payableCharge());
        $this->get(BookingController::signedConfirmationUrl($booking))->assertOk()
            ->assertSeeInOrder(['EGP 559,000', 'EGP 50,001', 'EGP 508,999'])->assertDontSee('EGP 509,000');
    }

    public function test_the_voucher_shows_every_detail_entered_for_each_traveller_and_the_contact_details(): void
    {
        $booking = $this->book();

        $this->get(BookingController::signedConfirmationUrl($booking))->assertOk()
            ->assertSeeInOrder(['Name', 'Guest', 'Date of birth', 'Gender', 'Nationality'])
            ->assertSeeInOrder(['Noura Alqahtani', '2 Mar 1991', 'Female', 'Saudi Arabia'])
            ->assertSeeInOrder(['Khalid Alqahtani', '19 Jul 1988', 'Male', 'Saudi Arabia'])
            ->assertSeeInOrder(['Omar Saleh', '1 Dec 2025', 'Male', 'Egypt'])
            ->assertSeeInOrder(['id="voucher-contact"', 'noura@example.com', 'Mobile number', '+966'], false);
    }

    public function test_a_usd_booking_is_unchanged(): void
    {
        $booking = $this->book();

        $this->assertSame(['USD', '1.0000'], [$booking->display_currency, $booking->exchange_rate]);
        $this->get(BookingController::signedConfirmationUrl($booking))->assertOk()
            ->assertSee('$11,180')->assertDontSee('EGP 559,000')->assertDontSee('Charged in US dollars: $11,180');
        $this->assertStringContainsString('Prices in US dollars, for the whole cruise.', $this->sent(BookingConfirmed::class));
    }

    public function test_the_guest_email_is_in_egp_and_the_team_email_in_usd(): void
    {
        $this->book('EGP');

        $guest = $this->sent(BookingConfirmed::class);
        foreach (['EGP 559,000', '−EGP 62,250', 'Prices in Egyptian pounds, for the whole cruise.'] as $text) {
            $this->assertStringContainsString(e($text), $guest, $text);
        }
        // The booked currency only (step 62): no exchange rate and no USD amount for the guest
        foreach (['$11,180', '1 USD', '50.00', 'US dollars'] as $text) {
            $this->assertStringNotContainsString(e($text), $guest, $text);
        }

        $team = $this->sent(NewBookingForTeam::class);
        foreach (['$11,180', '−$1,245', 'The guest booked in EGP: their voucher and email show EGP 559,000.'] as $text) {
            $this->assertStringContainsString(e($text), $team, $text);
        }
        $this->assertStringNotContainsString('−EGP', $team);
        // The exchange rate is in the admin panel only (step 62), not in the team email either
        $this->assertStringNotContainsString('1 USD', $team);
    }

    public function test_the_arabic_guest_email_has_no_exchange_rate_either(): void
    {
        // withCredentials: JSON test requests only send cookies when asked to
        $this->withUnencryptedCookie(\App\Http\Middleware\SetLocale::COOKIE, 'ar')->withCredentials();
        $booking = $this->book('EGP');
        $this->assertSame('ar', $booking->locale);

        $guest = $this->sent(BookingConfirmed::class);
        $this->assertStringContainsString('الأسعار بعملة الجنيه المصري للرحلة كاملة.', $guest);
        foreach (['$11,180', '1 USD', '50.00', 'بالدولار', 'سعر الصرف'] as $text) {
            $this->assertStringNotContainsString(e($text), $guest, $text);
        }
    }

    public function test_admin_sees_usd_and_what_the_guest_saw(): void
    {
        $booking = $this->book('EGP');

        $admin = $this->actingAs(User::where('email', 'admin@safercruise.test')->firstOrFail(), 'admin');
        $admin->get("/admin/bookings/{$booking->reference}")->assertOk()
            ->assertSee('Booked in EGP')->assertSee('The guest booked in Egyptian pounds (EGP)')
            ->assertSee('without an exchange rate or a USD amount')->assertSee('Booked at 1 USD = 50.00 EGP on the booking day (staff only)')
            ->assertSee('$11,180')->assertSee('Guest saw EGP 559,000 (1 USD = 50.00 EGP)');
        // Bookings list: the tag and the guest's amount under the USD total
        $admin->get('/admin/bookings')->assertOk()->assertSee('Booked in EGP')->assertSee('EGP 559,000');
    }

    public function test_usd_bookings_get_no_currency_tag(): void
    {
        $booking = $this->book();

        $this->actingAs(User::where('email', 'admin@safercruise.test')->firstOrFail(), 'admin')
            ->get("/admin/bookings/{$booking->reference}")->assertOk()
            ->assertDontSee('Booked in EGP')->assertDontSee('The guest booked in');
        $this->assertStringNotContainsString('The guest booked seeing', $this->sent(NewBookingForTeam::class));
    }

    public function test_my_bookings_get_the_rate_of_each_booking(): void
    {
        $data = app(ScDataPresenter::class)->booking($this->book('EGP')->load('sailing.cruise.ship', 'cabinCategory', 'cabins.cabinCategory', 'travellers.cabin'));

        $this->assertSame(['EGP ', 50.0, 11180.0], [$data['displaySymbol'], $data['exchangeRate'], $data['amountDue']]);
    }
}
