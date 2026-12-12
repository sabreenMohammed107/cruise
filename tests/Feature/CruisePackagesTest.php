<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Mail\BookingConfirmed;
use App\Models\Booking;
use App\Models\CruisePackage;
use App\Models\Sailing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Admin → Cruises → Packages: packages offered with the cruises (e.g. "Ultimate Experience Bundle"), on all sailings,
 * whole cruises (new sailings too) or single sailings, shown after booking on the voucher ("You can also enjoy the …"), in the guest's email
 * and on the admin booking page. Information only: never in the price.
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

    private function sailing(string $code = 'RSD-261213'): Sailing
    {
        return Sailing::where('code', $code)->firstOrFail();
    }

    /** Another sailing of the same cruise as RSD-261213, still to depart (the form lists those). */
    private function otherSailingOfTheCruise(): Sailing
    {
        $booked = $this->sailing();

        return Sailing::where('cruise_id', $booked->cruise_id)->whereKeyNot($booked->id)->current()->orderBy('departure_date')->firstOrFail();
    }

    /** On all sailings unless cruise_ids / sailing_ids are given. */
    private function bundle(array $attributes = []): CruisePackage
    {
        return CruisePackage::create($attributes + [
            'name' => 'Ultimate Experience Bundle',
            'name_ar' => 'باقة التجربة المميزة',
            'description' => 'Upgrade your cruise with exclusive benefits.',
            'items' => ['AROYA Essential Drinks Package', 'AROYA Net (5GB) package', '30% discount on shisha'],
            'items_ar' => ['باقة المشروبات الأساسية', 'إنترنت 5 جيجا', 'خصم 30% على الشيشة'],
            'note' => '120$ per person · children and infants free',
            'cruise_ids' => null,
            'sailing_ids' => null,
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

    private function form(array $fields = []): array
    {
        return $fields + [
            'name' => 'Ultimate Experience Bundle',
            'items' => "AROYA Essential Drinks Package\r\n\r\n  AROYA Net (5GB) package \n30% discount on shisha",
            'items_ar' => "باقة المشروبات\nخصم 30% على الشيشة",
            'note' => '120$ per person',
            'applies_to' => 'all',
            'is_active' => '1',
        ];
    }

    public function test_a_new_package_is_on_all_sailings(): void
    {
        $cruise = $this->sailing()->cruise;
        $this->admin()->get('/admin/cruise-packages/create')->assertOk()
            ->assertSee('What&#039;s included', false)
            ->assertSee('<option value="all" selected>All sailings</option>', false)
            // Each cruise in its own box: the whole cruise, or some of its sailings
            ->assertSee('Red Sea Discovery · 7 nights')
            ->assertSee('name="cruise_ids[]" value="'.$cruise->id.'" class="check" data-group-all', false)
            ->assertSee('All sailings of this cruise (new ones too)')
            ->assertSee('name="sailing_ids[]" value="'.$this->sailing()->id.'" class="check" data-group-item', false)
            ->assertSee('RSD-261213 · Sun 13 Dec 2026')
            ->assertSee('data-group-search', false);

        $this->post('/admin/cruise-packages', ['name' => 'Bundle'])->assertSessionHasErrors('items');

        // Ticks are ignored while "All sailings" is chosen (the form doesn't send them)
        $this->post('/admin/cruise-packages', $this->form(['cruise_ids' => [(string) $cruise->id], 'sailing_ids' => [(string) $this->sailing()->id]]))
            ->assertSessionHasNoErrors()->assertRedirect('/admin/cruise-packages');

        $package = CruisePackage::firstOrFail();
        $this->assertSame(['AROYA Essential Drinks Package', 'AROYA Net (5GB) package', '30% discount on shisha'], $package->items);
        $this->assertSame(['باقة المشروبات', 'خصم 30% على الشيشة'], $package->items_ar);
        $this->assertNull($package->cruise_ids);
        $this->assertNull($package->sailing_ids);
        $this->assertTrue($package->coversSailing($this->sailing('SCW-261105')));
        $this->get('/admin/cruise-packages')->assertOk()->assertSee('Ultimate Experience Bundle')->assertSee('All sailings');
    }

    public function test_a_package_on_a_whole_cruise_covers_its_new_sailings_too(): void
    {
        $cruise = $this->sailing()->cruise;

        // "Only some" needs a cruise or a sailing, and real ones
        $this->admin()->post('/admin/cruise-packages', $this->form(['applies_to' => 'some']))->assertSessionHasErrors('applies_to');
        $this->post('/admin/cruise-packages', $this->form(['applies_to' => 'some', 'cruise_ids' => ['999999']]))->assertSessionHasErrors('cruise_ids.0');

        // The whole cruise; its own sailings sent with it (the form locks them ticked) are dropped
        $this->post('/admin/cruise-packages', $this->form([
            'applies_to' => 'some', 'cruise_ids' => [(string) $cruise->id], 'sailing_ids' => [(string) $this->sailing()->id],
        ]))->assertSessionHasNoErrors();

        $package = CruisePackage::firstOrFail();
        $this->assertSame([$cruise->id], $package->cruise_ids);
        $this->assertSame([], $package->sailing_ids);
        $this->assertTrue($package->coversSailing($this->otherSailingOfTheCruise()));
        $this->assertFalse($package->coversSailing($this->sailing('SCW-261105')));

        // A sailing added to the cruise later gets it too
        $later = Sailing::create(['cruise_id' => $cruise->id, 'code' => 'RSD-270601', 'departure_date' => '2027-06-01', 'return_date' => '2027-06-08', 'status' => 'open']);
        $this->assertTrue($package->coversSailing($later));
        $this->assertSame([$package->id], $later->packages()->pluck('id')->all());

        $this->get('/admin/cruise-packages')->assertOk()->assertSee('Red Sea Discovery (all sailings)');
        $this->get("/admin/cruise-packages/{$package->id}/edit")->assertOk()
            ->assertSee('<option value="some" selected>Only some cruises / sailings</option>', false)
            ->assertSee('name="cruise_ids[]" value="'.$cruise->id.'" class="check" data-group-all checked', false);
    }

    public function test_a_package_on_some_sailings(): void
    {
        $a = $this->sailing();
        $b = $this->otherSailingOfTheCruise();

        $this->admin()->post('/admin/cruise-packages', $this->form(['applies_to' => 'some', 'sailing_ids' => ['999999']]))->assertSessionHasErrors('sailing_ids.0');
        $this->post('/admin/cruise-packages', $this->form(['applies_to' => 'some', 'sailing_ids' => [(string) $b->id, (string) $a->id, (string) $a->id]]))
            ->assertSessionHasNoErrors();

        $package = CruisePackage::firstOrFail();
        $this->assertSame([], $package->cruise_ids);
        $this->assertSame(collect([$a->id, $b->id])->sort()->values()->all(), $package->sailing_ids);
        $this->assertTrue($package->coversSailing($a));
        $this->assertFalse($package->coversSailing($this->sailing('SCW-261105')));

        $this->get('/admin/cruise-packages')->assertOk()->assertSee('Red Sea Discovery: ');
        $this->get("/admin/cruise-packages/{$package->id}/edit")->assertOk()
            ->assertSee('name="sailing_ids[]" value="'.$a->id.'" class="check" data-group-item checked', false)
            ->assertDontSee('data-group-all checked', false);

        // Back to all sailings
        $this->put("/admin/cruise-packages/{$package->id}", $this->form(['applies_to' => 'all']))->assertSessionHasNoErrors();
        $package->refresh();
        $this->assertNull($package->cruise_ids);
        $this->assertNull($package->sailing_ids);
    }

    public function test_voucher_email_and_admin_page_show_the_sailing_packages_without_changing_the_price(): void
    {
        $this->book(); // before the packages: its price is the reference
        $before = Booking::latest('id')->value('grand_total');

        $this->bundle();
        $this->bundle(['name' => 'Hidden bundle', 'is_active' => false]);
        $this->bundle(['name' => 'Spa bundle', 'name_ar' => null, 'sailing_ids' => [$this->sailing()->id]]);
        $this->bundle(['name' => 'Other sailing bundle', 'sailing_ids' => [$this->otherSailingOfTheCruise()->id]]);
        $this->bundle(['name' => 'Whole cruise bundle', 'cruise_ids' => [$this->sailing()->cruise_id], 'sailing_ids' => []]);
        $this->bundle(['name' => 'Other cruise bundle', 'cruise_ids' => [$this->sailing('SCW-261105')->cruise_id], 'sailing_ids' => []]);

        Mail::fake();
        $booking = $this->book();
        $this->assertSame($before, $booking->grand_total);

        $this->get(route('booking.confirmation', $booking))->assertOk()
            ->assertSee('You can also enjoy the Ultimate Experience Bundle')
            ->assertSee('You can also enjoy the Spa bundle')
            ->assertSee('You can also enjoy the Whole cruise bundle')
            ->assertDontSee('Other cruise bundle')
            ->assertSee('30% discount on shisha')
            ->assertSee('120$ per person · children and infants free')
            ->assertDontSee('Hidden bundle')
            ->assertDontSee('Other sailing bundle');

        $html = Mail::sent(BookingConfirmed::class)->first()->render();
        $this->assertStringContainsString('You can also enjoy the Ultimate Experience Bundle', $html);
        $this->assertStringContainsString('AROYA Net (5GB) package', $html);
        $this->assertStringNotContainsString('Other sailing bundle', $html);

        $this->admin()->get(route('admin.bookings.show', $booking))->assertOk()
            ->assertSee('Packages')->assertSee('Ultimate Experience Bundle')->assertSee('Spa bundle')->assertDontSee('Other sailing bundle');
    }

    public function test_arabic_voucher_shows_the_arabic_package(): void
    {
        $this->bundle();
        $booking = $this->book('ar');

        $this->withUnencryptedCookie('sc_lang', 'ar')->get(route('booking.confirmation', $booking))->assertOk()
            ->assertSee('كما يمكنك الإستفادة من باقة التجربة المميزة')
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

        $booking->forceFill(['status' => BookingStatus::Cancelled])->save();
        $this->get(route('booking.confirmation', $booking))->assertOk()->assertDontSee('id="voucher-packages"', false);
    }
}
