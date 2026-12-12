<?php

namespace Tests\Feature;

use App\Mail\BookingConfirmed;
use App\Models\Booking;
use App\Models\Cruise;
use App\Models\CruisePackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Admin → Cruises → Packages: what a cruise comes with (e.g. "Ultimate Experience Bundle"), shown after booking on
 * the voucher, in the guest's email and on the admin booking page. Information only: never in the price.
 */
class CruisePackagesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-11');
        Mail::fake();
    }

    private function admin(): static
    {
        return $this->actingAs(User::where('email', 'admin@safercruise.test')->firstOrFail(), 'admin');
    }

    private function redSea(): Cruise
    {
        return Cruise::whereHas('sailings', fn ($q) => $q->where('code', 'RSD-261213'))->firstOrFail();
    }

    private function bundle(array $attributes = []): CruisePackage
    {
        return CruisePackage::create($attributes + [
            'name' => 'Ultimate Experience Bundle',
            'name_ar' => 'باقة التجربة المميزة',
            'description' => 'Upgrade your cruise with exclusive benefits.',
            'items' => ['AROYA Essential Drinks Package', 'AROYA Net (5GB) package', '30% discount on shisha'],
            'items_ar' => ['باقة المشروبات الأساسية', 'إنترنت 5 جيجا', 'خصم 30% على الشيشة'],
            'note' => '120$ per person · children and infants free',
            'cruise_ids' => [$this->redSea()->id],
            'is_active' => true,
        ]);
    }

    /** RSD-261213, one balcony cabin for 2 adults. */
    private function book(?string $lang = null): Booking
    {
        $payload = [
            'sailing' => 'RSD-261213',
            'cabins' => [
                ['cabin' => 'balcony', 'guests' => ['adult' => 2, 'child' => 0, 'infant' => 0], 'travellers' => [
                    'adult-1' => ['first' => 'Noura', 'last' => 'Alqahtani', 'dob' => '1991-03-02', 'gender' => 'Female', 'nationality' => 'Saudi Arabia'],
                    'adult-2' => ['first' => 'Khalid', 'last' => 'Alqahtani', 'dob' => '1988-07-19', 'gender' => 'Male', 'nationality' => 'Saudi Arabia'],
                ]],
            ],
            'contact' => ['email' => 'noura@example.com', 'dial' => '+966', 'phone' => '055 123 4567'],
            'agreed' => true,
        ];
        $request = $lang ? $this->withUnencryptedCookie('sc_lang', $lang)->withCredentials() : $this;
        $ref = $request->postJson('/booking/confirm', $payload)->assertCreated()->json('reference');

        return Booking::where('reference', $ref)->firstOrFail();
    }

    public function test_admin_adds_a_package_to_cruises(): void
    {
        $cruise = $this->redSea();
        $this->admin()->get('/admin/cruise-packages')->assertOk();
        $this->get('/admin/cruise-packages/create')->assertOk()->assertSee('What&#039;s included', false)->assertSee($cruise->name);

        // A name, at least one item and at least one cruise
        $this->post('/admin/cruise-packages', ['name' => 'Bundle'])->assertSessionHasErrors(['items', 'cruise_ids']);

        $this->post('/admin/cruise-packages', [
            'name' => 'Ultimate Experience Bundle',
            'items' => "AROYA Essential Drinks Package\r\n\r\n  AROYA Net (5GB) package \n30% discount on shisha",
            'items_ar' => "باقة المشروبات\nخصم 30% على الشيشة",
            'note' => '120$ per person',
            'cruise_ids' => [(string) $cruise->id, (string) $cruise->id],
            'is_active' => '1',
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/cruise-packages');

        $package = CruisePackage::firstOrFail();
        $this->assertSame(['AROYA Essential Drinks Package', 'AROYA Net (5GB) package', '30% discount on shisha'], $package->items);
        $this->assertSame(['باقة المشروبات', 'خصم 30% على الشيشة'], $package->items_ar);
        $this->assertSame([$cruise->id], $package->cruise_ids);
        $this->get('/admin/cruise-packages')->assertOk()->assertSee('Ultimate Experience Bundle')->assertSee($cruise->name);
        $this->get("/admin/cruise-packages/{$package->id}/edit")->assertOk()->assertSee('value="'.$cruise->id.'" class="check" checked', false);
    }

    public function test_voucher_email_and_admin_page_show_the_cruise_packages_without_changing_the_price(): void
    {
        $this->book(); // before the package: its price is the reference
        $before = Booking::latest('id')->value('grand_total');

        $this->bundle();
        $this->bundle(['name' => 'Hidden bundle', 'is_active' => false]);
        $this->bundle(['name' => 'Other cruise bundle', 'cruise_ids' => [Cruise::where('id', '!=', $this->redSea()->id)->value('id')]]);

        Mail::fake();
        $booking = $this->book();
        $this->assertSame($before, $booking->grand_total);

        $this->get(route('booking.confirmation', $booking))->assertOk()
            ->assertSee('Packages included with your cruise')
            ->assertSee('Ultimate Experience Bundle')
            ->assertSee('30% discount on shisha')
            ->assertSee('120$ per person · children and infants free')
            ->assertDontSee('Hidden bundle')
            ->assertDontSee('Other cruise bundle');

        $html = Mail::sent(BookingConfirmed::class)->first()->render();
        $this->assertStringContainsString('Packages included with your cruise', $html);
        $this->assertStringContainsString('AROYA Net (5GB) package', $html);
        $this->assertStringNotContainsString('Hidden bundle', $html);

        $this->admin()->get(route('admin.bookings.show', $booking))->assertOk()
            ->assertSee('Packages included')->assertSee('Ultimate Experience Bundle')->assertDontSee('Other cruise bundle');
    }

    public function test_arabic_voucher_shows_the_arabic_package(): void
    {
        $this->bundle();
        $booking = $this->book('ar');

        $this->withUnencryptedCookie('sc_lang', 'ar')->get(route('booking.confirmation', $booking))->assertOk()
            ->assertSee('الباقات المشمولة مع رحلتك')
            ->assertSee('باقة التجربة المميزة')
            ->assertSee('خصم 30% على الشيشة')
            // no Arabic note: the English one
            ->assertSee('120$ per person');
    }

    public function test_no_packages_section_without_packages_or_once_cancelled(): void
    {
        $booking = $this->book();
        $this->get(route('booking.confirmation', $booking))->assertOk()->assertDontSee('id="voucher-packages"', false);

        $this->bundle();
        $this->get(route('booking.confirmation', $booking))->assertOk()->assertSee('id="voucher-packages"', false);

        $booking->forceFill(['status' => \App\Enums\BookingStatus::Cancelled])->save();
        $this->get(route('booking.confirmation', $booking))->assertOk()->assertDontSee('id="voucher-packages"', false);
    }
}
