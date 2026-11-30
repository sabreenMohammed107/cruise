<?php

namespace Tests\Feature;

use App\Models\HomeSection;
use App\Models\ShipFaq;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** /pre-boarding-guide, its sections in Admin → Cruise pages, the booking page notice and the pre-boarding FAQs. */
class PreBoardingGuideTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function asAdmin(): static
    {
        return $this->actingAs(User::where('email', 'admin@safercruise.test')->firstOrFail(), 'admin');
    }

    private function section(string $key): HomeSection
    {
        return HomeSection::where('page', 'guide')->where('key', $key)->firstOrFail();
    }

    public function test_guide_page_shows_every_part_of_the_guide_in_both_languages(): void
    {
        $this->get('/pre-boarding-guide')->assertOk()
            ->assertSeeInOrder(['Pre-embarkation guide', 'Physical passport with 6 months validity', 'Türkiye visa', 'Egypt visa', 'Greece visa (Schengen)',
                'Pre-boarding steps', 'Check-in times', 'Alexandria', 'Check-in opens', '1:00 PM', 'Check-in closes', '7:00 PM',
                'Istanbul', 'Check-in opens', 'Payment on board', 'Alexandria Cruise Terminal', 'Galataport Istanbul terminal',
                'Prohibited items on board', 'Hair dryers', 'Travelling with kids &amp; teens', 'Guardian Consent Form', 'Frequently asked questions'], false)
            ->assertSee('href="https://online.flippingbook.com/view/1033697715/"', false)
            ->assertSee('href="https://www.mfa.gov.tr/visa-information-for-foreigners.en.mfa"', false)
            ->assertSee('Do I need a visa for Egypt?')
            ->assertSee('data-faq-search="#guide-faq"', false)
            ->assertDontSee('Important before you confirm'); // the booking page box is not on this page

        $this->withUnencryptedCookie('sc_lang', 'ar')->get('/pre-boarding-guide')->assertOk()
            ->assertSee('دليل ما قبل الصعود إلى السفينة')->assertSee('تأشيرة مصر')->assertSee('مجففات الشعر')
            ->assertSee('هل أحتاج إلى تأشيرة لدخول مصر؟')->assertSee('حمّل النموذج')
            ->assertSee('الإسكندرية')->assertSee('إسطنبول')->assertSee('محطة الإسكندرية للرحلات البحرية')->assertSee('محطة جالاتابورت إسطنبول')
            ->assertSee('>المحطات</a>', false)
            ->assertDontSee('Egypt visa');
    }

    public function test_each_port_has_its_own_check_in_times_and_terminal(): void
    {
        $this->asAdmin()->get('/admin/pages')->assertOk()
            ->assertSee('Check-in times: Alexandria')->assertSee('Check-in times: Istanbul')
            ->assertSee('Embarkation terminal: Alexandria')->assertSee('Embarkation terminal: Istanbul');

        // A site set up before the Istanbul sections existed: they show from their defaults, and open in the admin
        HomeSection::where('page', 'guide')->whereIn('key', ['checkin_istanbul', 'terminal_istanbul'])->delete();
        $this->get('/pre-boarding-guide')->assertOk()->assertSee('Galataport Istanbul terminal');
        $this->get('/admin/pages/guide/checkin_istanbul/edit')->assertOk()->assertSee('Port (shown next to the heading)');

        $istanbul = $this->section('checkin_istanbul');
        $this->put('/admin/pages/guide/checkin_istanbul', [
            'eyebrow' => 'Istanbul', 'eyebrow_ar' => 'إسطنبول', 'title' => 'Check-in times', 'title_ar' => 'مواعيد تسجيل الوصول', 'is_visible' => 1,
            'items' => $istanbul->items->mapWithKeys(fn ($item, $i) => [$item->id => [
                'title' => $item->title, 'title_ar' => $item->title_ar, 'text' => $i ? '6:30 PM' : '11:30 AM', 'text_ar' => $i ? '6:30 مساءً' : '11:30 صباحًا',
                'icon' => 'clock', 'tone' => $item->tone, 'delete' => 0,
            ]])->all(),
        ])->assertSessionHasNoErrors();
        $this->get('/pre-boarding-guide')->assertSeeInOrder(['Alexandria', '1:00 PM', 'Istanbul', '11:30 AM', '6:30 PM']);

        // Hiding one terminal keeps the other, and the nav says "Terminal" again
        $this->put('/admin/pages/guide/terminal_istanbul', ['title' => 'Galataport', 'is_visible' => 0])->assertSessionHasNoErrors();
        $this->get('/pre-boarding-guide')->assertSee('Alexandria Cruise Terminal')->assertDontSee('Car parking is available at the port')
            ->assertSee('>Terminal</a>', false);
    }

    public function test_seeder_writes_the_guide_and_faqs(): void
    {
        $this->assertSame(array_keys(config('pages.guide.sections')), HomeSection::where('page', 'guide')->orderBy('id')->pluck('key')->all());
        $this->assertCount(18, $this->section('prohibited')->items);
        $this->assertCount(5, $this->section('steps')->items);
        $this->assertSame('https://online.flippingbook.com/view/613291161/', $this->section('kids')->items->last()->url);

        $this->assertSame(10, ShipFaq::where('question_ar', 'like', '%')->whereIn('question', [
            'Do I need a visa for Türkiye?', 'Do I need a visa for Egypt?', 'Do I need a Schengen visa for Greece?',
            'Can Safer Cruise or AROYA arrange my visa?', 'How long must my passport be valid?', 'What time is check-in at the port?',
            'What do I need to do before boarding?', 'How do I pay on board?', 'Which items are not allowed on board?',
            'My child is travelling without a parent. What do I need?',
        ])->count());

        // Re-running neither duplicates nor reorders them
        $before = ShipFaq::orderBy('sort_order')->pluck('question')->all();
        $this->seed(\Database\Seeders\PreBoardingFaqSeeder::class);
        $this->assertSame($before, ShipFaq::orderBy('sort_order')->pluck('question')->all());
    }

    public function test_admin_edits_cards_and_their_links(): void
    {
        $this->asAdmin()->get('/admin/pages')->assertOk()->assertSee('Pre-boarding guide')->assertSee('Booking page: before you confirm');
        foreach (config('pages.guide.sections') as $key => $config) {
            $edit = $this->get("/admin/pages/guide/$key/edit")->assertOk();
            ($config['item_links'] ?? false) ? $edit->assertSee('[url]', false) : $edit->assertDontSee('[url]', false);
        }

        $kids = $this->section('kids');
        $form = fn (array $item) => [
            'title' => $kids->title, 'title_ar' => $kids->title_ar, 'is_visible' => 1,
            'items' => [$kids->items->first()->id => $item + ['title' => 'Guardian form', 'title_ar' => 'نموذج الوصي', 'icon' => 'users', 'tone' => 'sun', 'delete' => 0]],
        ];

        // Links are checked like button links
        $this->put('/admin/pages/guide/kids', $form(['url' => 'javascript:alert(1)']))->assertSessionHasErrors('items.'.$kids->items->first()->id.'.url');

        $this->put('/admin/pages/guide/kids', $form(['url' => 'https://example.com/guardian.pdf']) + [
            'new_items' => [['title' => 'Teen club rules', 'title_ar' => 'قواعد نادي المراهقين', 'icon' => 'info', 'tone' => 'ocean', 'url' => '/contact']],
        ])->assertSessionHasNoErrors();

        $this->get('/pre-boarding-guide')->assertSee('Guardian form')->assertSee('href="https://example.com/guardian.pdf"', false)
            ->assertSee('Teen club rules')->assertSee('href="'.url('/contact').'"', false);

        // Hidden sections leave the page and its section nav
        $this->put('/admin/pages/guide/prohibited', ['title' => 'Prohibited', 'is_visible' => 0])->assertSessionHasNoErrors();
        $this->get('/pre-boarding-guide')->assertDontSee('id="prohibited"', false)->assertDontSee('href="#prohibited"', false);
    }

    public function test_package_cards_link_to_aroya_in_a_new_tab_without_showing_the_address(): void
    {
        $links = [
            'https://cruisearoya.com/explore-aroya/packages/internet-packages/',
            'https://cruisearoya.com/explore-aroya/packages/drinks-packages/',
            'https://cruisearoya.com/explore-aroya/packages/dining-packages/',
        ];

        foreach (['en' => 'Explore packages', 'ar' => 'استكشف الباقات'] as $lang => $cta) {
            $html = $this->withUnencryptedCookie('sc_lang', $lang)->get('/pre-boarding-guide')->assertOk()->assertSee($cta)->getContent();
            foreach ($links as $link) {
                $this->assertMatchesRegularExpression('~<a\s+href="'.preg_quote($link, '~').'"\s+target="_blank"\s+rel="noopener noreferrer"~', $html);
                $this->assertSame(1, substr_count($html, $link), "$link is only in the href, never shown as text ($lang)");
            }
        }
    }

    public function test_migration_moves_package_addresses_typed_in_the_text_to_the_link_field(): void
    {
        $packages = $this->section('packages');
        $internet = 'https://cruisearoya.com/explore-aroya/packages/internet-packages/';
        // As staff entered them on the live site
        $packages->items()->update(['url' => null]);
        $net = $packages->items()->where('title', 'AROYA Net packages')->first();
        $net->update(['text' => $internet, 'text_ar' => "يمكنك معرفة جميع الباقات من خلال نسخ الرابط:\r\n ".$internet]);
        $drinks = $packages->items()->where('title', 'Beverage packages')->first();
        $drinks->update(['text' => 'Soft drinks and coffee', 'text_ar' => 'https://cruisearoya.com/explore-aroya/packages/drinks-packages/']);
        $fun = $packages->items()->where('title', 'Entertainment packages')->first();
        $fun->update(['text' => 'Ask at guest services']);
        $dining = $packages->items()->where('title', 'Restaurant packages')->first(); // still as seeded, no text
        $other = $this->section('kids')->items->first();
        $otherUrl = $other->url;

        (require database_path('migrations/2026_11_30_000001_move_guide_package_links_to_url.php'))->up();

        $this->assertSame([$internet, null, null], [$net->fresh()->url, $net->fresh()->text, $net->fresh()->text_ar]);
        $this->assertSame(['https://cruisearoya.com/explore-aroya/packages/drinks-packages/', 'Soft drinks and coffee', null],
            [$drinks->fresh()->url, $drinks->fresh()->text, $drinks->fresh()->text_ar]);
        $this->assertSame([null, 'Ask at guest services'], [$fun->fresh()->url, $fun->fresh()->text]);
        $this->assertSame('https://cruisearoya.com/explore-aroya/packages/dining-packages/', $dining->fresh()->url);
        $this->assertSame($otherUrl, $other->fresh()->url);

        // A link staff already set is never replaced
        $net->refresh()->update(['url' => 'https://example.com/wifi', 'text' => $internet]);
        (require database_path('migrations/2026_11_30_000001_move_guide_package_links_to_url.php'))->up();
        $this->assertSame(['https://example.com/wifi', $internet], [$net->fresh()->url, $net->fresh()->text]);

        // Staff edit the link from now on, checked like every other link
        $this->asAdmin()->get('/admin/pages/guide/packages/edit')->assertOk()->assertSee('name="items['.$net->id.'][url]"', false);
        $this->put('/admin/pages/guide/packages', [
            'title' => $packages->title, 'is_visible' => 1,
            'items' => [$net->id => ['title' => 'AROYA Net packages', 'icon' => 'globe', 'tone' => 'ocean', 'url' => 'javascript:alert(1)', 'delete' => 0]],
        ])->assertSessionHasErrors("items.{$net->id}.url");
    }

    public function test_booking_page_shows_the_important_information_box(): void
    {
        $this->get('/booking')->assertOk()->assertSee('id="booking-notice"', false)
            ->assertSee('Important before you confirm')->assertSee('No irons, hair dryers, kettles or heating appliances')
            ->assertSee('href="'.url('/pre-boarding-guide').'"', false);
        $this->withUnencryptedCookie('sc_lang', 'ar')->get('/booking')->assertSee('معلومات مهمة قبل التأكيد');

        $this->asAdmin()->put('/admin/pages/guide/booking_notice', [
            'title' => 'Before you confirm', 'is_visible' => 0, 'primary_label' => 'Guide', 'primary_url' => '/pre-boarding-guide',
        ])->assertSessionHasNoErrors();
        $this->get('/booking')->assertOk()->assertDontSee('id="booking-notice"', false);
    }

    public function test_guide_renders_without_rows_and_is_linked_from_the_site(): void
    {
        HomeSection::where('page', 'guide')->delete();

        $this->get('/pre-boarding-guide')->assertOk()->assertSee('Pre-embarkation guide')->assertSee('Guardian Consent Form');
        $this->get('/booking')->assertOk()->assertSee('Important before you confirm');
        $this->get('/')->assertSee('href="'.route('guide').'"', false);
        $this->get('/ship')->assertSee('data-faq-search="#ship-faq"', false);
    }
}
