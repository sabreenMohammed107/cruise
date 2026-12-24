<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Controllers\BookingController;
use App\Models\Booking;
use App\Models\ItineraryDay;
use App\Models\User;
use App\Support\VoucherImage;
use App\Support\VoucherText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The voucher and its PDF (booking/confirmation.blade.php): the site's fonts served from this server for the PDF,
 * the cruise's photo inside the page (App\Support\VoucherImage), Arabic itinerary text evened out
 * (App\Support\VoucherText), trip details in reading order.
 */
class VoucherPdfTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    /** Photos written for these tests (under public/uploads), removed afterwards */
    private array $photos = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-11');
        Mail::fake();
    }

    protected function tearDown(): void
    {
        File::delete($this->photos);
        parent::tearDown();
    }

    private function book(): Booking
    {
        $ref = $this->postJson('/booking/confirm', [
            'sailing' => 'RSD-261213',
            'cabins' => [['cabin' => 'balcony', 'guests' => ['adult' => 1, 'child' => 0, 'infant' => 0], 'travellers' => [
                'adult-1' => ['first' => 'Mohamed', 'last' => 'Elansary', 'dob' => '1990-01-02', 'gender' => 'Male', 'nationality' => 'Egypt'],
            ]]],
            'contact' => ['email' => 'mohamed@example.com', 'dial' => '+20', 'phone' => '1001234567'],
            'agreed' => true,
        ])->assertCreated()->json('reference');

        return Booking::where('reference', $ref)->firstOrFail();
    }

    /** A JPEG of $w × $h pixels in public/uploads (removed after the test); returns its path under public/. */
    private function photo(int $w = 2400, int $h = 900): string
    {
        $path = 'uploads/voucher-test-'.bin2hex(random_bytes(6)).'.jpg';
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, imagecolorallocate($image, 20, 90, 160));
        imagejpeg($image, $this->photos[] = public_path($path));
        imagedestroy($image);

        return $path;
    }

    public function test_times_digits_and_ranges_are_evened_out(): void
    {
        $this->assertSame('10:00 – 16:00', VoucherText::clean('١٠:٠٠ - ١٦:٠٠'));
        $this->assertSame('06:00', VoucherText::clean('٠٦:٠٠٠'), 'a 0 too many');
        $this->assertSame('06:00 – 17:00', VoucherText::clean('6:00-17:00'));
        $this->assertSame('7 ليالٍ 22 ديسمبر 2026', VoucherText::clean('٧ ليالٍ ٢٢ ديسمبر ٢٠٢٦'));
        $this->assertSame('1.5 km', VoucherText::clean('1.5 km'), 'not a time');
    }

    public function test_an_english_only_time_label_is_said_in_arabic_on_arabic_pages(): void
    {
        $day = fn (string $en, ?string $ar = null) => new ItineraryDay(['time_label' => $en, 'time_label_ar' => $ar]);

        app()->setLocale('ar');
        $this->assertSame('يوم كامل', VoucherText::timeLabel($day('Full Day')));
        $this->assertSame('الوصول 07:00', VoucherText::timeLabel($day('Arrives 7:00')));
        $this->assertSame('المغادرة 20:00', VoucherText::timeLabel($day('Departs 20:00')));
        $this->assertSame('10:00 – 16:00', VoucherText::timeLabel($day('Full Day', '١٠:٠٠ - ١٦:٠٠')), 'the Arabic label when there is one');

        app()->setLocale('en');
        $this->assertSame('Full Day', VoucherText::timeLabel($day('Full Day')));
    }

    public function test_a_photo_on_this_server_is_served_from_this_site_as_a_jpeg_at_most_1200_wide(): void
    {
        $booking = $this->book();
        $cruise = $booking->sailing->cruise;
        $cruise->update(['image' => $this->photo()]);

        $url = VoucherImage::url($cruise->fresh());
        $this->assertStringStartsWith(route('voucher.photo', $cruise).'?v=', $url);
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $size = getimagesizefromstring($response->getContent());
        $this->assertSame([1200, 450], [$size[0], $size[1]]);
    }

    public function test_a_photo_on_another_site_is_fetched_once_and_a_missing_photo_gives_none(): void
    {
        $image = imagecreatetruecolor(800, 300);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        Http::fake(['photos.example/ship.png' => Http::response($png, 200, ['Content-Type' => 'image/png']), '*' => Http::response('', 404)]);

        $this->assertSame([800, 300], array_slice(getimagesizefromstring(VoucherImage::jpeg('https://photos.example/ship.png')), 0, 2));
        $this->assertNotNull(VoucherImage::jpeg('https://photos.example/ship.png'));
        Http::assertSentCount(1);

        $this->assertNull(VoucherImage::jpeg('https://photos.example/gone.jpg'));
        $this->assertNull(VoucherImage::jpeg('uploads/missing.jpg'));
        $this->assertNull(VoucherImage::jpeg(null));

        // No photo, or its file is gone: no URL, and the photo's address is a 404
        $cruise = $this->book()->sailing->cruise;
        $cruise->update(['image' => 'uploads/missing.jpg']);
        $this->assertNull(VoucherImage::url($cruise));
        $this->get(route('voucher.photo', $cruise))->assertNotFound();
    }

    public function test_the_voucher_shows_the_cruise_photo_the_trip_in_reading_order_and_clean_itinerary_times(): void
    {
        $booking = $this->book();
        $cruise = $booking->sailing->cruise;
        $cruise->update(['image' => $this->photo()]);
        $cruise->itinerary()->orderBy('day_number')->first()->update(['time_label' => 'Full Day', 'time_label_ar' => null]);
        $cruise->itinerary()->orderBy('day_number')->skip(1)->first()->update(['time_label_ar' => '١٠:٠٠ - ١٦:٠٠']);

        $this->withUnencryptedCookie('sc_lang', 'ar')->get(BookingController::signedConfirmationUrl($booking))->assertOk()
            ->assertSee('<img src="'.e(VoucherImage::url($cruise->fresh())).'"', false)->assertSee('data-cruise-image', false)
            ->assertSeeInOrder(['id="voucher-trip"', 'المغادرة', 'العودة', 'السفينة', 'المدة', 'الكابينة', 'الضيوف'], false)
            ->assertSee('يوم كامل')->assertDontSee('Full Day')
            ->assertSee('<bdi dir="rtl">10:00 – 16:00</bdi>', false)->assertDontSee('١٠:٠٠')
            // The PDF's fonts come from this server
            ->assertSee(json_encode(asset('assets/fonts/voucher').'/'), false);
    }

    public function test_the_assigned_staff_member_is_named_with_a_tel_link_and_nothing_shows_while_unassigned(): void
    {
        $booking = $this->book();
        $url = BookingController::signedConfirmationUrl($booking);

        // Unassigned: the general message only, no empty staff block
        $this->get($url)->assertOk()->assertSee('Our team will contact you')->assertDontSee('data-staff', false);

        $seller = User::factory()->create(['role' => UserRole::Seller, 'first_name' => 'Sara', 'last_name' => 'Fathy', 'phone_dial' => '+20', 'phone' => '01001234567']);
        $booking->update(['seller_id' => $seller->id]);

        $this->get($url)->assertOk()
            ->assertSeeInOrder(['Our team will contact you', 'data-staff', 'Booking handled by', 'Sara Fathy', 'Contact number', '+20 01001234567'], false)
            ->assertSee('href="tel:+201001234567"', false);
        $this->withUnencryptedCookie('sc_lang', 'ar')->get($url)->assertOk()
            ->assertSee('الموظف المسؤول عن الحجز')->assertSee('رقم التواصل')->assertSee('<table class="voucher-staff-table text-sm" dir="rtl">', false);

        // No number on their profile: the name only, no empty "Contact number" row
        $seller->update(['phone' => null]);
        $this->get($url)->assertOk()->assertSee('Sara Fathy')->assertDontSee('data-staff-phone', false)->assertDontSee('tel:+201001234567', false);

        // No longer staff: not shown to the guest
        $seller->forceFill(['role' => UserRole::Customer])->save();
        $this->get($url)->assertOk()->assertDontSee('data-staff', false)->assertDontSee('Sara Fathy');
    }

    public function test_the_acknowledgment_is_the_last_section_above_the_footer_banner_in_both_languages(): void
    {
        $booking = $this->book();
        $url = BookingController::signedConfirmationUrl($booking);

        // English, LTR: after the itinerary, right before the footer banner (the voucher's last section)
        $this->get($url)->assertOk()
            ->assertSee('<section class="voucher-ack" dir="ltr" data-acknowledgment>', false)
            ->assertSeeInOrder([__('site.confirmation.itinerary'), 'data-acknowledgment', 'Acknowledgment &amp; Approval',
                'Payment of any amount related to this booking constitutes an explicit acknowledgment', 'within the limits of the agreed terms and applicable laws.',
                '</td></tr></tbody>', 'voucher-banner-bottom'], false);

        // Arabic, RTL: the exact wording
        $this->withUnencryptedCookie('sc_lang', 'ar')->get($url)->assertOk()
            ->assertSee('<section class="voucher-ack" dir="rtl" data-acknowledgment>', false)
            ->assertSeeInOrder(['الإقرار والموافقة',
                'يُعد سداد أي مبلغ متعلق بالحجز إقرارًا صريحًا من العميل بأنه قد قرأ وفهم ووافق على جميع الشروط والأحكام وسياسة الإلغاء والتعديل الموضحة في الحجز، ويلتزم بها التزامًا كاملًا. ولا تتحمل الشركة أي مسؤولية إضافية عن الإلغاء أو التعديل أو الرسوم المترتبة عليهما، وذلك في حدود الشروط المتفق عليها والقوانين المعمول بها.',
                'voucher-banner-bottom']);
    }

    public function test_no_photo_no_image_and_the_font_files_are_there(): void
    {
        $booking = $this->book();
        $booking->sailing->cruise->update(['image' => null]);

        $this->get(BookingController::signedConfirmationUrl($booking))->assertOk()->assertDontSee('class="voucher-cruise-image"', false);

        $fonts = base_path('public/assets/fonts/voucher');
        preg_match_all('/url\(([^)]+)\)/', file_get_contents($fonts.'/fonts.css'), $m);
        $this->assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $file) {
            $this->assertFileExists($fonts.'/'.$file);
        }
    }
}
