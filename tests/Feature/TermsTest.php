<?php

namespace Tests\Feature;

use App\Services\Assistant\Tools\GetPolicies;
use App\Support\Terms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Terms & conditions and cancellation policy (config/cruise_terms.php, App\Support\Terms): the /terms page, the
 * sections the pop-up loads (/terms/data), the links to them (footer, booking review) and the assistant, in English
 * and Arabic, all from the same text.
 */
class TermsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_english_and_arabic_terms_have_the_same_shape(): void
    {
        $en = Terms::full(false);
        $ar = Terms::full(true);

        $this->assertGreaterThanOrEqual(10, count($en['sections']));
        $this->assertSame(count($en['text']), count($ar['text']));
        $this->assertSame(count($en['notes']), count($ar['notes']));
        $this->assertSame(count($en['cancellation']), count($ar['cancellation']));
        $this->assertSame(count($en['sections']), count($ar['sections']));

        // Same number of items in every section, and the nested lists in the same places
        $shape = fn (array $terms) => array_map(fn ($s) => array_map(fn ($i) => is_array($i) ? count($i['items']) : 0, $s['items']), $terms['sections']);
        $this->assertSame($shape($en), $shape($ar));

        // Every placeholder filled in, and no English left in the Arabic sections' titles
        foreach ([$en, $ar] as $terms) {
            $this->assertStringNotContainsString(':contact_hours', json_encode($terms, JSON_UNESCAPED_UNICODE));
            $this->assertStringNotContainsString(':hold_hours', json_encode($terms, JSON_UNESCAPED_UNICODE));
        }
        foreach ($ar['sections'] as $section) {
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z]/', $section['title']);
        }
    }

    public function test_the_key_rules_are_stated(): void
    {
        $en = json_encode(Terms::full(false));
        foreach (['valid for at least six months', 'at least 6 months old on the first day of the cruise', '24th week of pregnancy',
            'within 24 hours to arrange payment', 'held for 24 hours', 'SAR 570 + VAT', 'SAR 1,000', 'Downgrading to a lower cabin category: not permitted'] as $rule) {
            $this->assertStringContainsString($rule, $en);
        }

        $ar = json_encode(Terms::full(true), JSON_UNESCAPED_UNICODE);
        foreach (['ستة أشهر على الأقل', 'عن 6 أشهر في اليوم الأول من الرحلة', 'الأسبوع الرابع والعشرين', 'خلال 24 ساعة', 'لمدة 24 ساعة', '570 ريالًا سعوديًا'] as $rule) {
            $this->assertStringContainsString($rule, $ar);
        }
    }

    public function test_the_terms_page_in_english(): void
    {
        $terms = Terms::full(false);

        $this->withUnencryptedCookie('sc_lang', 'en')->get('/terms')->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee('<title>Terms &amp; conditions | Safer Cruise</title>', false)
            ->assertSee('aria-current="page">Terms &amp; conditions</span>', false)
            ->assertSee('Last updated 1 December 2026')
            ->assertSee('By completing this reservation you agree')
            ->assertSeeInOrder(array_merge(array_column($terms['sections'], 'title'), ['Cancellation policy', '121 days or more before departure', 'No penalty']))
            ->assertSee('id="cancellation"', false)
            ->assertSee('href="#section-1"', false)
            ->assertSee('Change of guest (name change)')
            ->assertDontSee(':hold_hours');
    }

    public function test_the_terms_page_in_arabic(): void
    {
        $terms = Terms::full(true);

        $this->withUnencryptedCookie('sc_lang', 'ar')->get('/terms')->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee('aria-current="page">الشروط والأحكام</span>', false)
            ->assertSee('آخر تحديث 1 ديسمبر 2026')
            ->assertSee('بإتمام هذا الحجز')
            ->assertSeeInOrder(array_merge(array_column($terms['sections'], 'title'), ['سياسة الإلغاء', 'بدون غرامة']))
            // (the page scripts' words come in both languages, so only the terms text itself is checked)
            ->assertDontSee('Passports, visas &amp; travel documents', false)
            ->assertDontSee('121 days or more before departure');
    }

    /** Step 43: the booking email links to /terms?lang=…#cancellation, so the page opens in the email's language. */
    public function test_a_link_with_lang_opens_the_page_in_that_language_and_keeps_it(): void
    {
        $this->withUnencryptedCookie('sc_lang', 'ar')->get('/terms?lang=en')->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee('121 days or more before departure')
            ->assertPlainCookie('sc_lang', 'en');

        $this->withUnencryptedCookie('sc_lang', 'en')->get('/terms?lang=ar')->assertOk()->assertSee('<html lang="ar" dir="rtl">', false)->assertPlainCookie('sc_lang', 'ar');
        // Already that language, or an unknown value: no cookie written
        $this->withUnencryptedCookie('sc_lang', 'en')->get('/terms?lang=en')->assertOk()->assertCookieMissing('sc_lang');
        $this->withUnencryptedCookie('sc_lang', 'en')->get('/terms?lang=fr')->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)->assertCookieMissing('sc_lang');
    }

    public function test_the_pop_up_gets_a_summary_and_loads_the_sections(): void
    {
        $data = $this->withUnencryptedCookie('sc_lang', 'en')->get('/cruises')->assertOk()->viewData('scData')['terms'];
        $this->assertSame(route('terms.index'), $data['url']);
        $this->assertSame(route('terms.data'), $data['dataUrl']);
        $this->assertArrayNotHasKey('sections', $data); // too long for every page
        $this->assertSame('No penalty', $data['cancellation'][0][1]);
        $this->assertNotEmpty($data['notes']);

        // JSON requests carry the language cookie only withCredentials() (the pop-up's fetch sends it: same-origin)
        $en = $this->withCredentials()->withUnencryptedCookie('sc_lang', 'en')->getJson('/terms/data')->assertOk()
            ->assertJsonPath('sections.0.title', 'Definitions')
            ->assertJsonPath('cancellation.0.1', 'No penalty')
            ->assertJsonPath('updated', '2026-12-01')
            ->json();
        // A nested list arrives as {text, items}
        $this->assertSame(5, count(collect($en['sections'])->firstWhere('title', 'Cabins & changes to your booking')['items'][2]['items']));

        $this->withCredentials()->withUnencryptedCookie('sc_lang', 'ar')->getJson('/terms/data')->assertOk()
            ->assertJsonPath('sections.0.title', 'التعريفات')
            ->assertJsonPath('cancellation.0.1', 'بدون غرامة');
    }

    public function test_footer_and_booking_review_link_to_the_terms(): void
    {
        $terms = route('terms.index');

        foreach (['en', 'ar'] as $lang) {
            $this->withUnencryptedCookie('sc_lang', $lang)->get('/')->assertOk()
                ->assertSee('href="'.$terms.'" data-terms="terms"', false)
                ->assertSee('href="'.$terms.'#cancellation" data-terms="cancellation"', false)
                ->assertDontSee('href="#terms"', false);
        }

        $this->withUnencryptedCookie('sc_lang', 'en')->get('/booking')->assertOk()
            ->assertSee('<a href="'.$terms.'" class="font-bold text-ocean-600 underline" data-terms="terms">terms &amp; conditions</a>', false)
            ->assertSee('<a href="'.$terms.'#cancellation" class="font-bold text-ocean-600 underline" data-terms="cancellation">', false);
    }

    public function test_the_assistant_reads_the_same_terms(): void
    {
        $policies = app(GetPolicies::class)->handle([], null);
        $this->assertSame(Terms::full(false)['sections'], $policies['terms']['sections']);
        $this->assertSame(route('terms.index'), $policies['terms']['page_url']);
        $this->assertNotEmpty($policies['cancellation_notes']);

        app()->setLocale('ar');
        $this->assertSame('التعريفات', app(GetPolicies::class)->handle([], null)['terms']['sections'][0]['title']);
    }
}
