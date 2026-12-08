<?php

namespace Tests\Feature;

use App\Models\Cruise;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Search engine tags, sitemap and robots (SEO_AUDIT_REPORT.md, phase A). */
class SeoTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-11');
    }

    public function test_public_pages_have_a_canonical_without_the_query_string_and_preview_tags(): void
    {
        $html = $this->get('/cruises?port=Jeddah&lang=en')->assertOk()->getContent();

        $this->assertStringContainsString('<link rel="canonical" href="'.url('/cruises').'">', $html);
        $this->assertStringContainsString('<meta property="og:url" content="'.url('/cruises').'">', $html);
        $this->assertStringContainsString('<meta property="og:locale" content="en_US">', $html);
        $this->assertStringContainsString('<meta name="twitter:card"', $html);
        $this->assertStringNotContainsString('name="robots"', $html);

        $this->get('/?lang=ar')->assertSee('<link rel="canonical" href="'.url('/').'/">', false)
            ->assertSee('<meta property="og:locale" content="ar_EG">', false);
    }

    public function test_booking_sign_in_and_error_pages_are_noindex(): void
    {
        foreach (['/booking', '/login', '/register', '/forgot-password'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('<meta name="robots" content="noindex,follow">', false)
                ->assertDontSee('rel="canonical"', false);
        }

        $this->get('/cruises/no-such-cruise')->assertNotFound()
            ->assertSee('<meta name="robots" content="noindex,follow">', false)
            ->assertSee(__('site.errors.see_cruises'));
    }

    public function test_cruise_page_has_its_name_in_the_html_a_descriptive_title_and_trip_schema(): void
    {
        $cruise = Cruise::where('slug', 'red-sea-discovery')->firstOrFail();
        $html = $this->get('/cruises/red-sea-discovery?sailing=RSD-261213&lang=en')->assertOk()->getContent();

        // The H1 and summary no longer wait for details.js
        $this->assertMatchesRegularExpression('#<h1 id="d-name"[^>]*>'.preg_quote(e($cruise->name), '#').'</h1>#', $html);
        $this->assertStringContainsString(e($cruise->summary), $html);
        // Title from the cruise's facts: nights, ship, departure port and date
        $this->assertMatchesRegularExpression('#<title>'.$cruise->nights.'-Night AROYA Cruise from [^<|]+\| \d{1,2} [A-Z][a-z]+ 20\d\d</title>#', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('cruises.show', $cruise).'">', $html);

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $trip = collect($m[1])->map(fn ($json) => json_decode($json, true))->first(fn ($d) => ($d['@type'] ?? null) === ['TouristTrip', 'Product']);
        $this->assertNotNull($trip);
        $this->assertSame('USD', $trip['offers']['priceCurrency']);
        $this->assertGreaterThan(0, $trip['offers']['lowPrice']);
        $this->assertArrayNotHasKey('aggregateRating', $trip);
    }

    public function test_arabic_cruise_title_uses_arabic_words_and_western_digits(): void
    {
        $cruise = Cruise::where('slug', 'red-sea-discovery')->firstOrFail();
        $html = $this->get('/cruises/red-sea-discovery?lang=ar')->assertOk()->getContent();

        preg_match('#<title>(.*?)</title>#u', $html, $title);
        $this->assertStringStartsWith('كروز '.$cruise->nights.' ', $title[1]);
        $this->assertDoesNotMatchRegularExpression('/[٠-٩]/u', $title[1]);
    }

    public function test_homepage_has_travel_agency_schema(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $graph = collect($m[1])->map(fn ($json) => json_decode($json, true))->firstWhere('@graph')['@graph'] ?? [];
        $this->assertSame(['TravelAgency', 'WebSite'], array_column($graph, '@type'));
        $this->assertSame('Safer Cruise', $graph[0]['name']);
    }

    public function test_page_data_keeps_arabic_as_utf8(): void
    {
        $html = $this->get('/?lang=ar')->assertOk()->getContent();
        preg_match('#window\.SC_DATA = (.*?);</script>#s', $html, $m);

        $this->assertStringNotContainsString('\u06', $m[1]);
        $this->assertNotNull(json_decode($m[1], true));
    }

    public function test_sitemap_lists_public_pages_and_bookable_cruises_only(): void
    {
        Cruise::where('slug', 'red-sea-discovery')->update(['is_active' => false]);

        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = simplexml_load_string($response->getContent());
        $urls = [];
        foreach ($xml->url as $u) {
            $urls[] = (string) $u->loc;
        }

        $this->assertContains(url('/').'/', $urls);
        $this->assertContains(route('cruises.index'), $urls);
        $this->assertNotContains(url('/cruises/red-sea-discovery'), $urls);
        $this->assertNotContains(route('login'), $urls);
        $bookable = Cruise::active()->whereHas('sailings', fn ($q) => $q->upcoming())->get();
        $this->assertNotEmpty($bookable);
        foreach ($bookable as $cruise) {
            $this->assertContains(route('cruises.show', $cruise), $urls);
        }
    }

    public function test_slug_in_another_case_redirects_to_the_real_address(): void
    {
        $this->get('/cruises/RED-sea-Discovery?sailing=RSD-261213')
            ->assertStatus(301)->assertRedirect(url('/cruises/red-sea-discovery?sailing=RSD-261213'));
    }

    public function test_a_cruise_that_has_sailed_redirects_to_the_next_date_of_the_same_cruise(): void
    {
        $template = Cruise::where('slug', 'red-sea-discovery')->firstOrFail();
        $sailed = $this->datedCopy($template, '7Nights-Aegean-Treasures-1December2026', '7 Nights Aegean Treasures & Istanbul 1 December 2026', '2026-10-01');
        $next = $this->datedCopy($template, '7-nights-aegean-treasures-15-december-2026', '7 Nights Aegean Treasures and Istanbul 15 december 2026', '2026-12-15');

        $this->get('/cruises/'.$sailed->slug)->assertStatus(301)->assertRedirect(route('cruises.show', $next));

        // No later date of that cruise: the cruises list
        $next->sailings()->delete();
        $this->get('/cruises/'.$sailed->slug)->assertStatus(301)->assertRedirect(route('cruises.index'));
    }

    public function test_cruise_names_match_without_their_date(): void
    {
        $base = \App\Http\Controllers\CruiseController::baseName(...);

        $this->assertSame($base('7Nights Exploring Mediterranean Culture & History 15December2026'), $base('7 Nights Exploring Mediterranean Culture and History 5 January 2027'));
        $this->assertSame('7 nights of mediterranean culture charm', $base('7 Nights of Mediterranean Culture & Charm 12 december 2026'));
        $this->assertNotSame($base('7 Nights of Mediterranean Culture & Charm 2 January 2027'), $base('7 Nights Exploring Mediterranean Culture & History 2 January 2027'));
    }

    public function test_cruises_list_and_homepage_link_every_upcoming_sailing_in_the_html(): void
    {
        $html = $this->get('/cruises')->assertOk()->getContent();
        $results = substr($html, strpos($html, 'id="results"'), 20000);

        foreach (Cruise::active()->whereHas('sailings', fn ($q) => $q->upcoming())->get() as $cruise) {
            $this->assertStringContainsString('href="'.route('cruises.show', $cruise).'"', $results);
        }
        $this->assertDoesNotMatchRegularExpression('#id="r-count">0<#', $html);
        $this->assertStringContainsString('href="'.route('cruises.show', 'red-sea-discovery').'"', $this->get('/')->getContent());
    }

    public function test_page_data_carries_day_by_day_texts_only_for_the_page_cruise(): void
    {
        $cruises = collect($this->get('/cruises/red-sea-discovery')->viewData('scData')['cruises']);

        $this->assertArrayHasKey('itinerary', $cruises->firstWhere('id', 'red-sea-discovery'));
        $this->assertTrue($cruises->where('id', '!=', 'red-sea-discovery')->every(fn ($c) => ! isset($c['itinerary'], $c['summary'], $c['gallery'])));
        $this->assertTrue(collect($this->get('/cruises')->viewData('scData')['cruises'])->every(fn ($c) => ! isset($c['itinerary'])));
    }

    public function test_the_cached_cruise_list_follows_price_changes_at_once(): void
    {
        $sailings = fn () => collect($this->get('/cruises')->viewData('scData')['cruises'])
            ->firstWhere('id', 'red-sea-discovery')['sailings'];
        $price = fn () => collect($sailings())->firstWhere('id', 'RSD-261213')['prices']['balcony']['double'];
        $before = $price();

        \App\Models\SailingCabinPrice::whereHas('sailing', fn ($q) => $q->where('code', 'RSD-261213'))
            ->whereHas('cabinCategory', fn ($q) => $q->where('slug', 'balcony'))->firstOrFail()
            ->update(['price_double' => $before + 100]);

        $this->assertSame($before + 100, $price());
    }

    private function datedCopy(Cruise $template, string $slug, string $name, string $departure): Cruise
    {
        $copy = $template->replicate();
        $copy->fill(['slug' => $slug, 'name' => $name, 'name_ar' => null])->save();
        $sailing = $copy->sailings()->create([
            'code' => strtoupper(substr(md5($slug), 0, 8)), 'departure_date' => $departure,
            'return_date' => \Illuminate\Support\Carbon::parse($departure)->addDays($template->nights), 'status' => 'open',
        ]);
        foreach ($template->sailings()->first()->cabinPrices as $p) {
            $sailing->cabinPrices()->create($p->only(['cabin_category_id', 'price_single', 'price_double', 'price_extra', 'capacity', 'is_sold_out']));
        }

        return $copy;
    }

    public function test_big_library_photos_get_a_small_jpeg_for_link_previews(): void
    {
        $dir = public_path("uploads/media");
        @mkdir($dir, 0777, true);
        $image = imagecreatetruecolor(2400, 1600);
        for ($i = 0; $i < 4000; $i++) { // noise, so the JPEG is big
            imagesetpixel($image, random_int(0, 2399), random_int(0, 1599), random_int(0, 0xFFFFFF));
        }
        imagejpeg($image, $dir."/seo-test-photo.jpg", 100);
        try {
            $this->assertGreaterThan(300000, filesize($dir."/seo-test-photo.jpg"));
            $this->assertSame(asset("uploads/media/seo-test-photo-og.jpg"), \App\Support\Seo::shareImage(asset("uploads/media/seo-test-photo.jpg")));
            $this->assertSame(1200, getimagesize($dir."/seo-test-photo-og.jpg")[0]);
            $this->assertNotContains("uploads/media/seo-test-photo-og.jpg", array_column(\App\Support\MediaLibrary::items("seo-test"), "value"));
        } finally {
            foreach (glob($dir."/seo-test-photo*") as $file) {
                @unlink($file);
            }
        }
    }

    public function test_arabic_port_names_drop_the_country_in_titles(): void
    {
        \App\Models\Port::where("name_en", "Jeddah")->update(["name_ar" => "جدة - السعودية"]);
        $html = $this->get("/cruises/red-sea-discovery?lang=ar")->assertOk()->getContent();

        preg_match("#<title>(.*?)</title>#u", $html, $title);
        $this->assertStringContainsString("من جدة", $title[1]);
        $this->assertStringNotContainsString("السعودية", $title[1]);
    }

    public function test_robots_txt_points_to_the_sitemap_and_keeps_admin_out(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        $this->assertStringContainsString('Sitemap: https://cruises.safer.travel/sitemap.xml', $robots);
        $this->assertMatchesRegularExpression('#^Disallow: /admin$#m', $robots);
        $this->assertDoesNotMatchRegularExpression('#^Disallow: /booking#m', $robots);
    }

    public function test_public_pages_use_the_built_tailwind_css_not_the_cdn(): void
    {
        $this->assertFileExists(public_path('assets/css/site.css'));

        $this->get('/')->assertOk()
            // inside the page, not a <link> that holds up the first paint
            ->assertSee('<style>*,:after,:before{', false)
            ->assertDontSee('<link rel="stylesheet" href="'.asset('assets/css/'), false)
            ->assertDontSee('cdn.tailwindcss.com', false)
            // fonts are a <link> that does not hold up the first paint
            ->assertSee('media="print" onload="this.media=\'all\'"', false);
    }

    public function test_photos_on_this_server_are_shown_as_smaller_webp_copies(): void
    {
        $dir = public_path('uploads/media');
        @mkdir($dir, 0777, true);
        imagepng(imagecreatetruecolor(2000, 1000), $dir.'/webp-test-photo.png');
        try {
            $url = asset('uploads/media/webp-test-photo.png');
            $this->assertSame(asset('uploads/media/webp-test-photo-768.webp'), \App\Support\ResponsiveImage::webUrl($url, 768));
            $this->assertSame([768, 384], array_slice(getimagesize($dir.'/webp-test-photo-768.webp'), 0, 2));
            // no copy wider than the photo: the full-size WebP
            $this->assertSame(asset('uploads/media/webp-test-photo-2000.webp'), \App\Support\ResponsiveImage::webUrl('uploads/media/webp-test-photo.png', 2400));
            // photos on other sites are left alone
            $this->assertSame('https://images.pexels.com/a.jpeg?w=1600', \App\Support\ResponsiveImage::webUrl('https://images.pexels.com/a.jpeg?w=1600', 768));
            // the copies are not offered in the admin media library
            $this->assertSame(['uploads/media/webp-test-photo.png'], array_column(\App\Support\MediaLibrary::items('webp-test'), 'value'));
        } finally {
            foreach (glob($dir.'/webp-test-photo*') as $file) {
                @unlink($file);
            }
        }
    }
}
