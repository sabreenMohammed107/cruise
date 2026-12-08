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

    public function test_robots_txt_points_to_the_sitemap_and_keeps_admin_out(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        $this->assertStringContainsString('Sitemap: https://cruises.safer.travel/sitemap.xml', $robots);
        $this->assertMatchesRegularExpression('#^Disallow: /admin$#m', $robots);
        $this->assertDoesNotMatchRegularExpression('#^Disallow: /booking#m', $robots);
    }
}
