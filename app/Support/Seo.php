<?php

namespace App\Support;

use App\Models\Cruise;
use App\Models\HomeSection;
use App\Models\Port;
use App\Models\Sailing;
use App\Models\SiteSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Search engine and link-preview tags (SEO_AUDIT_REPORT.md, phase A): the canonical address, Open Graph image,
 * the cruise page's title, description and TouristTrip schema, and the TravelAgency schema of the homepage.
 */
class Seo
{
    /** Width of the WebP copy (App\Support\ResponsiveImage) used for link previews: big enough, a few hundred KB. */
    private const SHARE_WIDTH = 1080;

    /**
     * The page address without its query string (?sailing=, ?lang=, ?port=, …) or a trailing slash, and without
     * /index.php when the visitor typed it, so every variant points search engines at one address.
     */
    public static function canonical(?string $url = null): string
    {
        if ($url !== null) {
            return $url;
        }
        $request = request();
        $root = rtrim(preg_replace('#/index\.php$#', '', $request->root()), '/');
        $path = trim($request->path(), '/');

        return $root.'/'.($path === '' ? '' : $path);
    }

    /**
     * An image URL for og:image: the 1080px WebP copy of an upload when there is one (originals can be 2 MB PNGs,
     * too big for WhatsApp previews), otherwise the URL as it is.
     */
    public static function shareImage(?string $url): ?string
    {
        if (! $url) {
            return null;
        }
        $path = ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        if (! str_starts_with($path, 'uploads/') || str_contains($path, '..')) {
            return $url;
        }
        $info = pathinfo($path);
        $stem = ($info['dirname'] === '.' ? '' : $info['dirname'].'/').$info['filename'];
        if (is_file(public_path($stem.'-'.self::SHARE_WIDTH.'.webp'))) {
            return asset($stem.'-'.self::SHARE_WIDTH.'.webp');
        }

        // Library photos have no WebP copies: a 1200px JPEG made once, next to the original (WhatsApp skips big images)
        return static::jpegCopy($path, $stem.'-og.jpg') ? asset($stem.'-og.jpg') : $url;
    }

    /** Writes $copy (1200px wide, JPEG) from the upload at $path unless it exists; false when it can't. */
    private static function jpegCopy(string $path, string $copy): bool
    {
        if (is_file(public_path($copy))) {
            return true;
        }
        $file = public_path($path);
        $size = is_file($file) ? @getimagesize($file) : false;
        // Small photos are fine as they are; very big ones would need too much memory for GD
        if (! $size || filesize($file) <= 300_000 || $size[0] * $size[1] > 40_000_000 || ! function_exists('imagejpeg')) {
            return false;
        }

        try {
            @ini_set('memory_limit', '512M');
            $source = match ($size[2]) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
                IMAGETYPE_PNG => @imagecreatefrompng($file),
                IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file) : false,
                default => false,
            };
            if (! $source) {
                return false;
            }
            $width = min(1200, $size[0]);
            $image = imagescale($source, $width, (int) round($size[1] * $width / $size[0]), IMG_BICUBIC);
            $ok = $image && imagejpeg($image, public_path($copy), 82);

            return $ok;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** The homepage hero photo: the preview image of pages that have none of their own. */
    public static function defaultImage(): ?string
    {
        $hero = HomeSection::where('page', 'home')->where('key', 'hero')->first();

        return static::shareImage($hero?->imageUrl());
    }

    /** "ar_EG" / "en_US" for og:locale. */
    public static function ogLocale(?string $lang = null): string
    {
        return ($lang ?? app()->getLocale()) === 'ar' ? 'ar_EG' : 'en_US';
    }

    /** A JSON-LD <script> (safe inside HTML: tags are escaped). */
    public static function jsonLd(array $data): HtmlString
    {
        return new HtmlString('<script type="application/ld+json">'
            .json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)
            .'</script>');
    }

    /** schema.org TravelAgency + WebSite for the homepage, from Admin → Footer & contact. */
    public static function organization(): array
    {
        $lang = app()->getLocale();
        $root = url('/').'/';
        $setting = fn (string $key) => trim(SiteSetting::value($key, $lang)) ?: trim(SiteSetting::value($key));
        $phones = array_values(array_filter([$setting('phone_1'), $setting('phone_2')]));
        $social = collect(['facebook', 'instagram', 'youtube', 'x', 'tiktok', 'snapchat', 'linkedin'])
            ->map(fn ($key) => trim(SiteSetting::value($key)))->filter()->values()->all();

        $agency = array_filter([
            '@type' => 'TravelAgency',
            '@id' => $root.'#org',
            'name' => 'Safer Cruise',
            'alternateName' => 'سافر كروز',
            'url' => $root,
            'logo' => asset('apple-touch-icon.png'),
            'image' => static::defaultImage(),
            'description' => $setting('about') ?: null,
            'telephone' => $phones[0] ?? null,
            'email' => $setting('email') ?: null,
            'address' => $setting('address') ? ['@type' => 'PostalAddress', 'streetAddress' => $setting('address')] : null,
            'contactPoint' => $phones ? collect($phones)->map(fn ($phone) => [
                '@type' => 'ContactPoint', 'telephone' => $phone, 'contactType' => 'customer service', 'availableLanguage' => ['Arabic', 'English'],
            ])->all() : null,
            'sameAs' => $social ?: null,
        ]);

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                $agency,
                [
                    '@type' => 'WebSite',
                    '@id' => $root.'#website',
                    'url' => $root,
                    'name' => 'Safer Cruise',
                    'inLanguage' => ['ar', 'en'],
                    'publisher' => ['@id' => $root.'#org'],
                ],
            ],
        ];
    }

    /**
     * Title, description, preview image and schema of a cruise page, built from the cruise's own facts (nights,
     * departure port, ports of call, first departure, "from" price) so each of the cruise pages reads differently.
     * Expects the cruise's upcoming sailings with their cabin prices, and its ports (CruiseController loads them).
     *
     * @return array{title: string, description: string, image: ?string, schema: array}
     */
    public static function cruise(Cruise $cruise): array
    {
        $sailings = $cruise->sailings;
        $first = $sailings->first();
        $stops = static::stops($cruise);
        $names = static::portNames(array_merge([$cruise->departure_port], $stops->all()));
        $from = $names[$cruise->departure_port] ?? $cruise->departure_port;
        $shownStops = $stops->take(2)->map(fn ($p) => $names[$p] ?? $p)->values();
        $date = $first ? static::date($first->departure_date) : null;
        $price = $sailings->map(fn (Sailing $s) => $s->fromPrice())->filter(fn ($p) => $p > 0)->min();
        $priceLabel = $price ? config('cruise.currency_symbol').number_format($price) : null;
        $and = __('pages.cruise.and');

        $replace = [
            'nights' => $cruise->nights,
            'nights_label' => trans_choice('pages.cruise.nights_label', $cruise->nights, ['count' => $cruise->nights]),
            'ship' => $cruise->ship?->tr('name') ?? '',
            'from' => $from,
            'stops' => $shownStops->join(__('pages.cruise.list_separator'), $and),
            'all_stops' => $stops->map(fn ($p) => $names[$p] ?? $p)->unique()->join(__('pages.cruise.list_separator'), $and),
            'date' => $date,
            'price' => $priceLabel,
            'cruise' => $cruise->tr('name'),
        ];
        // The page only exists while a departure is upcoming (CruiseController), so there is always a date
        $title = __($shownStops->isNotEmpty() ? 'pages.cruise.seo_title' : 'pages.cruise.seo_title_no_stops', $replace);
        $description = __($stops->isNotEmpty() ? 'pages.cruise.seo_description' : 'pages.cruise.seo_description_no_stops', $replace)
            .($priceLabel ? ' '.__('pages.cruise.seo_price', $replace) : '')
            .' '.__('pages.cruise.seo_cta');

        $image = MediaLibrary::url($cruise->image) ?? MediaLibrary::urls($cruise->gallery)[0] ?? null;

        return [
            'title' => $title,
            'description' => $description,
            'image' => static::shareImage($image) ?? static::defaultImage(),
            'schema' => static::tripSchema($cruise, $sailings, $names, $image),
        ];
    }

    /** schema.org TouristTrip + Product with the price range of the upcoming departures (no ratings: see S1). */
    private static function tripSchema(Cruise $cruise, Collection $sailings, array $names, ?string $image): array
    {
        $url = route('cruises.show', $cruise);
        $route = $cruise->routeNames() ?: array_filter([$cruise->departure_port, $cruise->arrival_port]);
        // Per guest in a shared cabin (double ÷ 2), as the "From" price on the cards; sold-out cabins left out
        $open = $sailings->flatMap(fn (Sailing $s) => $s->cabinPrices->where('is_sold_out', false));
        $perGuest = $open->map(fn ($p) => (float) $p->price_double / 2)->filter(fn ($p) => $p > 0);
        $images = array_values(array_unique(array_filter(array_merge([$image], MediaLibrary::urls($cruise->gallery)))));
        $last = $sailings->last();

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => ['TouristTrip', 'Product'],
            '@id' => $url.'#trip',
            'name' => $cruise->tr('name'),
            'description' => $cruise->tr('summary') ?: null,
            'url' => $url,
            'image' => array_slice($images, 0, 6) ?: null,
            'brand' => $cruise->ship ? ['@type' => 'Brand', 'name' => $cruise->ship->tr('name')] : null,
            'itinerary' => $route ? [
                '@type' => 'ItemList',
                'numberOfItems' => count($route),
                'itemListElement' => collect($route)->values()->map(fn ($port, $i) => [
                    '@type' => 'ListItem', 'position' => $i + 1, 'item' => ['@type' => 'Place', 'name' => $names[$port] ?? $port],
                ])->all(),
            ] : null,
            'offers' => $perGuest->isNotEmpty() ? [
                '@type' => 'AggregateOffer',
                'priceCurrency' => config('cruise.currency', 'USD'),
                'lowPrice' => round($perGuest->min(), 2),
                'highPrice' => round($perGuest->max(), 2),
                'offerCount' => $perGuest->count(),
                'availability' => 'https://schema.org/InStock',
                'validThrough' => $last?->departure_date?->toDateString(),
                'url' => $url,
                'seller' => ['@id' => url('/').'/#org'],
            ] : ($sailings->isNotEmpty() ? [
                '@type' => 'Offer', 'url' => $url, 'availability' => 'https://schema.org/SoldOut',
            ] : null),
            'provider' => ['@id' => url('/').'/#org'],
        ]);
    }

    /**
     * Plain links to the upcoming sailings, from SC_DATA.cruises, for the HTML of the cruises list and the homepage
     * (SEO_AUDIT_REPORT.md C3): search engines find every cruise page even before the page scripts draw the cards,
     * which then replace this list. Soonest departure first.
     *
     * @return list<array{url: string, name: string, date: string, nights: string, from: ?string}>
     */
    public static function sailingLinks(array $cruises, ?int $limit = null): array
    {
        $links = collect($cruises)->flatMap(fn (array $c) => collect($c['sailings'] ?? [])->map(function (array $s) use ($c) {
            $open = array_diff_key($s['prices'] ?? [], array_flip($s['soldOut'] ?? []));
            $doubles = array_filter(array_map(fn ($p) => (float) ($p['double'] ?? 0) / 2, $open), fn ($p) => $p > 0);

            return [
                'url' => route('cruises.show', ['cruise' => $c['id']]),
                'name' => (string) $c['name'],
                'departure' => $s['departure'],
                'date' => static::date(\Illuminate\Support\Carbon::parse($s['departure'])),
                'nights' => trans_choice('pages.cruise.nights_label', $c['nights'], ['count' => $c['nights']]),
                'from' => $doubles ? config('cruise.currency_symbol').number_format(min($doubles)) : null,
            ];
        }))->sortBy('departure')->values();

        return ($limit ? $links->take($limit) : $links)->all();
    }

    /** Ports of call in order: the route without the departure port and without repeats. */
    private static function stops(Cruise $cruise): Collection
    {
        return collect($cruise->routeNames())
            ->map(fn ($p) => trim(explode(',', $p)[0]))
            ->reject(fn ($p) => $p === '' || $p === $cruise->departure_port || $p === 'At sea')
            ->unique()
            ->values();
    }

    /** English port names → names in the page language (Admin → Route ports, then destinations). */
    private static function portNames(array $ports): array
    {
        if (app()->getLocale() !== 'ar') {
            return [];
        }
        $arabic = Port::whereIn('name_en', $ports)->whereNotNull('name_ar')->where('name_ar', '!=', '')->pluck('name_ar', 'name_en');

        // Admin names may carry the country ("الإسكندرية - مصر"): the city alone keeps titles short
        return collect($ports)->mapWithKeys(fn ($p) => [$p => trim(preg_split('/\s+[-–]\s+/u', $arabic[$p] ?? Bi::port($p))[0])])->all();
    }

    /** "12 December 2026" / "12 ديسمبر 2026" (Western digits, as the prices). */
    private static function date(\DateTimeInterface $date): string
    {
        $date = \Illuminate\Support\Carbon::instance($date)->locale(app()->getLocale());

        return strtr($date->translatedFormat('j F Y'), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    }
}
