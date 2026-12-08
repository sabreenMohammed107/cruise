<?php

namespace App\Http\Controllers;

use App\Models\Cruise;
use Illuminate\Http\Response;

/**
 * /sitemap.xml for search engines (SEO_AUDIT_REPORT.md, C1): the public pages and every cruise that can be booked
 * (active, with an upcoming departure — the others answer 404, CruiseController). Booking, sign-in and account
 * pages are left out (they are noindex).
 */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $pages = collect([
            // Same address as the homepage canonical (App\Support\Seo::canonical)
            ['url' => url('/').'/', 'priority' => '1.0', 'changefreq' => 'daily'],
            ['url' => route('cruises.index'), 'priority' => '0.9', 'changefreq' => 'daily'],
            ['url' => route('destinations.index'), 'priority' => '0.7', 'changefreq' => 'weekly'],
            ['url' => route('ship'), 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['url' => route('guide'), 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['url' => route('contact'), 'priority' => '0.4', 'changefreq' => 'yearly'],
            ['url' => route('agents'), 'priority' => '0.4', 'changefreq' => 'monthly'],
            ['url' => route('terms.index'), 'priority' => '0.2', 'changefreq' => 'yearly'],
        ]);

        $cruises = Cruise::active()
            ->whereHas('sailings', fn ($q) => $q->upcoming())
            ->withMax('sailings', 'updated_at')
            ->orderBy('id')
            ->get(['id', 'slug', 'updated_at'])
            ->map(fn (Cruise $cruise) => [
                'url' => route('cruises.show', $cruise),
                // A price or date change on a departure counts as a change of the page
                'lastmod' => collect([$cruise->updated_at, $cruise->sailings_max_updated_at])
                    ->filter()->map(fn ($d) => \Illuminate\Support\Carbon::parse($d))->max()?->toAtomString(),
                'priority' => '0.8',
                'changefreq' => 'weekly',
            ]);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($pages->concat($cruises) as $entry) {
            $xml .= '  <url><loc>'.e($entry['url']).'</loc>'
                .(! empty($entry['lastmod']) ? '<lastmod>'.$entry['lastmod'].'</lastmod>' : '')
                .'<changefreq>'.$entry['changefreq'].'</changefreq><priority>'.$entry['priority'].'</priority></url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
