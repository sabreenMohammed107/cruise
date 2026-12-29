<?php

namespace App\Support;

use App\Enums\TravellerBand;
use App\Models\AgeBand;
use App\Models\Booking;
use App\Models\CabinCategory;
use App\Models\Cruise;
use App\Models\Destination;
use App\Models\Facility;
use App\Models\Highlight;
use App\Models\Offer;
use App\Models\Port;
use App\Models\Sailing;
use App\Models\SiteSetting;
use App\Models\Ship;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\AgentPricing;
use App\Services\CurrencyService;
use App\Services\OfferService;
use App\Services\PricingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Builds window.SC_DATA from the database in the exact shape of legacy-html/assets/js/data.js,
 * so the template's core.js and pages/*.js run unchanged (decision D1 in PROJECT_STEPS.md).
 *
 * IDs are the public keys the template uses: ship/cabin/cruise slugs and sailing codes.
 */
class ScDataPresenter
{
    /**
     * @param  array  $page  Page-specific values exposed as SC_DATA.page (e.g. the cruise on the details page).
     */
    public function make(?User $user = null, array $page = [], ?array $account = null): array
    {
        $currency = app(CurrencyService::class);

        return array_filter([
            // Prices below and every quote are in USD ("currency"); SC.money() shows them in the visitor's
            // currency: amount × exchangeRate, with displaySymbol (header switch, Admin → Currency)
            'currency' => config('cruise.currency'),
            'currencySymbol' => config('cruise.currency_symbol'),
            'displayCurrency' => $currency->active(),
            'displaySymbol' => $currency->symbol(),
            'exchangeRate' => $currency->rate(),
            // Port & departure taxes, USD per adult / child (Admin → Port taxes); left out when 0
            'portTax' => PricingService::portTaxPerGuest(),
            // Step 63: the deposit option of the booking review (App\Services\DepositPlan) and its cancellation
            // policy; onlinePayment = "Confirm" goes on to EasyKash
            'deposit' => app(\App\Services\DepositPlan::class)->toScript() + ['policy' => Terms::depositCancellation()],
            'onlinePayment' => app(\App\Services\OnlinePayments::class)->enabled(),
            'whatsappNumber' => SiteSetting::whatsapp(), // Admin → Footer & contact
            // Admin → Cruises → "Pause All Cruise Bookings": the cruise page shows the notice (booking.paused) in place
            // of its Continue buttons; the server refuses bookings anyway (BookingPause)
            'bookingPaused' => BookingPause::active(),
            'routes' => $this->routes(),
            'user' => $user ? ['name' => $user->name, 'isAdmin' => $user->isStaff(), 'isAgent' => $user->isAgent()] : null,
            'favorites' => $user ? $user->favorites()->pluck('slug')->all() : [],
            'images' => $this->scenes(),
            // Broken images fall back to core.js's placeholder drawing
            'imageFallbacks' => (object) [],
            'ageBands' => $this->ageBands(),
            // Guests per cabin, infants included (cabins[].maxGuests is each cabin's own limit, never above this)
            'maxCabinGuests' => (int) config('cruise.max_cabin_guests'),
            // Cabins in one booking (step 15)
            'maxCabinsPerBooking' => (int) config('cruise.max_cabins_per_booking'),
            // Promo codes are checked on the server (POST /booking/promo), never published here.
            'promos' => (object) [],
            // Step 48: the flash offer code this visitor claimed (session), while it still works for them: the cruise
            // and booking pages apply it on their own (booking.js, details.js)
            'flashPromo' => rescue(fn () => app(\App\Services\FlashOfferService::class)->claimed($user)?->toScript(), null, false),
            'ships' => $this->ships(),
            'cabins' => $this->cabins(),
            // Agents get their agent rates here, so every card, cruise page and quote shows them (AgentPricing).
            // Itinerary, summary and gallery only for the page's own cruise: details.js is the only reader
            'cruises' => self::slim($this->cruises(app(AgentPricing::class)->appliesTo($user) ? $user : null), $page['cruise'] ?? null),
            // Admin → Cruises → Highlights: the filter on the cruises list and the tags on cards / cruise pages
            'highlights' => $this->highlights(),
            'destinations' => $this->destinations(),
            'facilities' => $this->facilities(),
            'testimonials' => $this->testimonials(),
            'nationalities' => config('cruise.nationalities'),
            // Phone widget (SC.phoneWidget, step 25); the server accepts every code of config/dial_codes.php
            'phone' => $this->phoneWidget(),
            'terms' => $this->terms(),
            // Fixed website words in both languages (lang/{en,ar}/site.php), read by SC.t() / SC.tc()
            'i18n' => Bi::scriptStrings(),
            'lang' => app()->getLocale(),
            // Port and country names for display in the current language (routes keep the English names as keys)
            'portNames' => (object) $this->portNames(),
            // Admin → Route ports marked "Departure & arrival port" (English names): the homepage port search
            'homePorts' => Port::home()->ordered()->pluck('name_en')->all(),
            // Their "Order" (English name => number), for the cruises page's departure port filter; empty orders left out
            'portOrder' => (object) Port::home()->whereNotNull('sort_order')->pluck('sort_order', 'name_en')->all(),
            'page' => (object) $page,
            'account' => $account,
        ], fn ($value) => $value !== null);
    }

    /**
     * What core.js needs on pages that don't run a template page script (sign-in, confirmation):
     * routes, currency, the policy modal and the signed-in state.
     */
    public function minimal(?User $user = null): array
    {
        return [
            'currency' => config('cruise.currency'),
            'currencySymbol' => config('cruise.currency_symbol'),
            'whatsappNumber' => SiteSetting::whatsapp(), // Admin → Footer & contact
            // Admin → Cruises → "Pause All Cruise Bookings": the cruise page shows the notice (booking.paused) in place
            // of its Continue buttons; the server refuses bookings anyway (BookingPause)
            'bookingPaused' => BookingPause::active(),
            'routes' => $this->routes(),
            'user' => $user ? ['name' => $user->name, 'isAdmin' => $user->isStaff(), 'isAgent' => $user->isAgent()] : null,
            'favorites' => [],
            'imageFallbacks' => (object) [],
            'terms' => $this->terms(),
            'i18n' => Bi::scriptStrings(),
            // Phone widget on "Contact us" and "Become an agent" (assets/js/phone-fields.js)
            'phone' => $this->phoneWidget(),
        ];
    }

    /** SC_DATA.phone: settings of the phone widget (SC.phoneWidget) and the code a new phone field starts on. */
    private function phoneWidget(): array
    {
        return [
            'initialCountry' => config('cruise.phone_initial_country'),
            'defaultDial' => config('cruise.phone_default_dial'),
            'preferredCountries' => config('cruise.phone_preferred_countries'),
        ];
    }

    /**
     * SC_DATA.account for the dashboard: profile and bookings in the template's booking shape.
     */
    public function account(User $user): array
    {
        return [
            'profile' => [
                'first' => $user->first_name ?? '',
                'last' => $user->last_name ?? '',
                'email' => $user->email,
                'dial' => $user->phone_dial ?? config('cruise.phone_default_dial'),
                'phone' => $user->phone ?? '',
                'dob' => $user->date_of_birth?->toDateString() ?? '',
                'nationality' => $user->nationality ?? '',
            ],
            'bookings' => $user->bookings()
                ->with(['sailing.cruise.ship', 'cabinCategory', 'cabins.cabinCategory', 'travellers.cabin'])
                ->latest()
                ->get()
                ->map(fn (Booking $booking) => $this->booking($booking))
                ->all(),
        ];
    }

    /**
     * One booking in the shape booking.js stores and dashboard.js reads.
     */
    public function booking(Booking $booking): array
    {
        $sailing = $booking->sailing;
        $cruise = $sailing->cruise;

        return [
            'ref' => $booking->reference,
            'status' => $booking->status->value,
            'paymentStatus' => $booking->payment_status->value,
            // new / part_paid / confirmed / cancelled: "Confirmed" only once paid in full (dashboard.js)
            'stage' => $booking->stage(),
            'cruiseId' => $cruise->slug,
            'sailingId' => $sailing->code,
            'cruiseName' => $cruise->tr('name'),
            'ship' => $cruise->ship->tr('name'),
            'image' => ResponsiveImage::webUrl(MediaLibrary::url($cruise->image), 768),
            'departure' => $sailing->departure_date->toDateString(),
            'returnDate' => $sailing->return_date->toDateString(),
            'nights' => $cruise->nights,
            'departurePort' => $cruise->departure_port,
            'arrivalPort' => $cruise->arrival_port,
            'cabinId' => $booking->cabinCategory->slug,
            'guests' => $booking->guestCounts(),
            // Every cabin of the booking (step 15); travellers below carry the position of their cabin
            'cabins' => $booking->cabins->map(fn ($c) => [
                'position' => $c->position, 'cabinId' => $c->cabinCategory->slug, 'guests' => $c->guestCounts(), 'fare' => (float) $c->fare_total,
            ])->values()->all(),
            'amountDue' => (float) $booking->grand_total,
            'amountPaid' => (float) $booking->amount_paid,
            // Step 63: deposit plan, what is left and by when (the card and the details say so)
            'paymentPlan' => $booking->payment_plan?->value ?? 'full',
            'depositAmount' => (float) $booking->deposit_amount,
            'remaining' => $booking->status === \App\Enums\BookingStatus::Cancelled ? 0 : $booking->amountDue(),
            // What is still missing of the deposit (0 once it is in, and on the full plan): the card then shows the
            // deposit and the balance as two payments, otherwise the balance only
            'depositOutstanding' => $booking->status === \App\Enums\BookingStatus::Cancelled ? 0 : $booking->depositOutstanding(),
            'balanceDueDate' => $booking->balance_due_date?->toDateString(),
            // The hold while nothing is paid (Booking::holdForDisplay()): its length and its end in Cairo time
            'hold' => ($hold = $booking->holdForDisplay()) ? [
                'hours' => $hold['hours'],
                'date' => $hold['until']->toDateString(),
                'time' => $hold['until']->format('H:i'),
            ] : null,
            // A discount the team gave after booking (step 46): a line under the saved price, amountDue is after it
            'adminDiscount' => (float) $booking->admin_discount_amount,
            // USD amounts above, shown in the currency booked in at that day's rate (dashboard.js, like the voucher)
            'displaySymbol' => app(CurrencyService::class)->symbol($booking->display_currency ?: CurrencyService::BASE),
            'exchangeRate' => (float) $booking->exchange_rate ?: 1.0,
            'quote' => $booking->price_snapshot,
            'travellers' => $booking->travellers->mapWithKeys(fn ($t) => [
                "{$t->band->value}-{$t->slot}" => [
                    'first' => $t->first_name,
                    'last' => $t->last_name,
                    'dob' => $t->date_of_birth->toDateString(),
                    'gender' => ucfirst($t->gender->value),
                    'nationality' => $t->nationality,
                    'cabin' => $t->cabin?->position ?? 1,
                ],
            ])->all(),
            'voucherUrl' => route('booking.confirmation', $booking),
        ];
    }

    private function routes(): array
    {
        return [
            'home' => route('home'),
            'catalog' => route('cruises.index'),
            'ship' => route('ship'),
            'destinations' => route('destinations.index'),
            'details' => route('cruises.show', ['cruise' => '__cruise__']),
            'booking' => route('booking.show'),
            'bookingPromo' => route('booking.promo'),
            'flashClaim' => route('flash.claim'),
            'bookingConfirm' => route('booking.confirm'),
            'newsletter' => route('newsletter.store'),
            'login' => route('login'),
            'logout' => route('logout'),
            'account' => route('account'),
            'accountProfile' => route('account.profile'),
            'accountPassword' => route('account.password'),
            'favorite' => route('account.favorites.store', ['cruise' => '__cruise__']),
        ];
    }

    /** The ship photos the page scripts read from SC_DATA.images when the page has none (home.js, ship.js). */
    private function scenes(): array
    {
        $ship = Ship::first();

        return array_filter([
            'shipHero' => ResponsiveImage::webUrl(MediaLibrary::url($ship?->hero_image), 1600),
            'shipSea' => ResponsiveImage::webUrl(MediaLibrary::url($ship?->image), 1080),
        ]);
    }

    private function ageBands(): array
    {
        return AgeBand::orderBy('sort_order')->get()->mapWithKeys(function (AgeBand $band) {
            $base = ['label' => $band->tr('label'), 'labelAr' => $band->label_ar, 'hint' => $band->tr('hint')];
            $max = $band->max_months_exclusive;

            return [$band->key->value => match ($band->key) {
                TravellerBand::Adult => $base + ['minYears' => intdiv($band->min_months, 12)],
                TravellerBand::Child => $base + ['minYears' => intdiv($band->min_months, 12), 'maxYears' => intdiv($max, 12) - 1],
                TravellerBand::Infant => $base + ['minMonths' => $band->min_months, 'maxMonthsExclusive' => $max],
            }];
        })->all();
    }

    private function ships(): array
    {
        return Ship::with(['specs', 'zones', 'essentials', 'faqs'])->get()->map(fn (Ship $ship) => [
            'id' => $ship->slug,
            'name' => $ship->tr('name'),
            'image' => ResponsiveImage::webUrl(MediaLibrary::url($ship->image), 1080),
            'tagline' => $ship->tr('tagline'),
            'story' => $ship->tr('story') ?? [],
            'zones' => $ship->zones->map(fn ($z) => [
                'icon' => $z->icon, 'title' => $z->tr('title'), 'image' => ResponsiveImage::webUrl(MediaLibrary::url($z->image), 768), 'text' => $z->tr('text'),
            ])->all(),
            'essentials' => $ship->essentials->map(fn ($e) => [$e->icon, $e->tr('title'), $e->tr('text')])->all(),
            'faqs' => $ship->faqs->map(fn ($f) => [$f->tr('question'), $f->tr('answer')])->all(),
            'specs' => $ship->specs->map(fn ($s) => [
                'key' => $s->key, 'value' => $s->tr('value'), 'unit' => $s->tr('unit') ?? '', 'label' => $s->tr('label'),
            ])->all(),
        ])->all();
    }

    private function cabins(): array
    {
        return CabinCategory::orderBy('sort_order')->get()->map(fn (CabinCategory $cabin) => [
            'id' => $cabin->slug,
            'order' => $cabin->sort_order,
            'badge' => $cabin->tr('badge') ?? '',
            // In Arabic the Arabic name is the main one (nameEn is what the page scripts print large)
            'nameEn' => Bi::isArabic() ? ($cabin->name_ar ?: $cabin->name_en) : $cabin->name_en,
            'nameAr' => Bi::isArabic() ? $cabin->name_en : $cabin->name_ar,
            'short' => $cabin->tr('short_description'),
            'description' => $cabin->tr('description'),
            'maxGuests' => $cabin->capacity(),
            'size' => $cabin->tr('size'),
            'balcony' => $cabin->tr('balcony_size'),
            'beds' => $cabin->tr('beds'),
            'bedroom' => $cabin->tr('bedroom'),
            'features' => $cabin->tr('features') ?? [],
            'images' => ResponsiveImage::webUrls(MediaLibrary::urls($cabin->images), 1080),
        ])->all();
    }

    /**
     * Active cruises with their bookable (upcoming, open) sailings. Cruises with no upcoming
     * sailing are left out, since every template page expects at least one departure.
     *
     * For an agent, "prices" are the agent prices of their type; "publicPrices" and "agentPercent" (by cabin) let the
     * booking page show what the agent rate saves. SC.quote() reads them; BookingService charges the same.
     */
    private function cruises(?User $agent = null): array
    {
        // Agents' prices are their own; everyone else shares one list per language and day (SEO_AUDIT_REPORT.md P1:
        // building it was most of the 3–5 s the cruise pages took). forgetCache() drops it when cruises, sailings,
        // prices or offers change (AppServiceProvider); the 10 minutes are only a safety net.
        if ($agent) {
            return $this->buildCruises($agent);
        }

        return Cache::remember(self::cacheKey(), now()->addMinutes(10), fn () => $this->buildCruises());
    }

    /**
     * Key of the shared cruise list: language, today (offers change by the day), the booking cutoff (step 59: it moves
     * at 00:00 Cairo time, not at the app's midnight) and the version.
     */
    private static function cacheKey(): string
    {
        return 'sc_data.cruises.'.app()->getLocale().'.'.today()->toDateString().'.'.\App\Models\Sailing::bookingCutoffDate()
            .'.'.Cache::get(self::VERSION_KEY, '0');
    }

    /** Drop the shared cruise list (a new version key, so every language and day is rebuilt). */
    public static function forgetCache(): void
    {
        Cache::forever(self::VERSION_KEY, (string) hrtime(true));
    }

    private const VERSION_KEY = 'sc_data.cruises.version';

    /**
     * Itinerary, summary and gallery are kept for the page's own cruise only: details.js is the one script that
     * reads them (cards and the booking page use the name, photo, route and prices). Most of SC_DATA's size was
     * the day-by-day texts of every cruise.
     */
    private static function slim(array $cruises, ?string $keep): array
    {
        return array_map(function (array $c) use ($keep) {
            // WebP copies at the size the cards (768) and the gallery (1080) show them (ResponsiveImage::webUrl).
            // Done here, after the cache, so a photo whose copy isn't made yet (a few per request) gets it on the
            // next visit instead of staying the original in the cached list.
            $c['image'] = ResponsiveImage::webUrl($c['image'], 768);
            if ($c['id'] !== $keep) {
                return array_diff_key($c, array_flip(['itinerary', 'summary', 'gallery']));
            }
            $c['gallery'] = ResponsiveImage::webUrls($c['gallery'] ?? [], 1080);

            return $c;
        }, $cruises);
    }

    private function buildCruises(?User $agent = null): array
    {
        $agents = app(AgentPricing::class);
        // Live offers (Admin → Offers), each sailing gets the ones for it and for this visitor (agent or not)
        $offers = app(OfferService::class)->live();
        $tiers = fn ($p) => ['single' => (float) $p->price_single, 'double' => (float) $p->price_double, 'extra' => (float) $p->price_extra];
        $sailingPrices = function (Sailing $sailing) use ($agent, $agents, $tiers) {
            $prices = $sailing->cabinPrices->mapWithKeys(fn ($p) => [$p->cabinCategory->slug => $tiers($p)])->all();
            if (! $agent) {
                return ['prices' => $prices];
            }
            $percent = $sailing->cabinPrices->mapWithKeys(fn ($p) => [$p->cabinCategory->slug => $agents->percentFor($p->setRelation('sailing', $sailing), $agent)])->all();

            return [
                // single / double / extra only, like the public prices
                'prices' => collect($prices)->map(fn ($p, $slug) => array_intersect_key(AgentPricing::discounted($p, $percent[$slug]), $p))->all(),
                'publicPrices' => $prices,
                'agentPercent' => $percent,
            ];
        };

        return Cruise::active()
            ->with([
                'ship', 'itinerary', 'ports',
                'sailings' => fn ($q) => $q->upcoming()->with('cabinPrices.cabinCategory'),
            ])
            ->get()
            ->filter(fn (Cruise $cruise) => $cruise->sailings->isNotEmpty())
            // Same order as Admin → Cruises: closest next departure first, ties by name
            ->sortBy([
                fn (Cruise $a, Cruise $b) => $a->sailings->first()->departure_date <=> $b->sailings->first()->departure_date,
                fn (Cruise $a, Cruise $b) => strcmp($a->name, $b->name),
            ])
            ->values()
            ->map(fn (Cruise $cruise) => [
                'id' => $cruise->slug,
                'shipId' => $cruise->ship->slug,
                'name' => $cruise->tr('name'),
                'nameAr' => $cruise->name_ar,
                'nights' => $cruise->nights,
                'departurePort' => $cruise->departure_port,
                'arrivalPort' => $cruise->arrival_port,
                // English port names (the keys core.js filters on); SC.port() shows them in Arabic via portNames
                'route' => $cruise->routeNames(),
                'tags' => $cruise->tags ?? [],
                // Admin → Cruises: bookings paused for this cruise (cards, cruise page and booking page say so; the
                // server refuses anyway). Saving the cruise drops this cached list (AppServiceProvider)
                'bookingPaused' => (bool) $cruise->is_booking_paused,
                'rating' => (float) $cruise->rating,
                'reviews' => $cruise->reviews_count,
                'popularity' => $cruise->popularity,
                // the originals: slim() swaps in the WebP copies after the cache, see there
                'image' => MediaLibrary::url($cruise->image),
                'gallery' => MediaLibrary::urls($cruise->gallery),
                'summary' => $cruise->tr('summary'),
                // port: the English name (SC.port() translates port names); name: the admin's Arabic name, when set
                'itinerary' => $cruise->itinerary->map(fn ($day) => [
                    'port' => $day->port, 'name' => Bi::isArabic() && filled($day->port_ar) ? $day->port_ar : null,
                    'atSea' => $day->isAtSea(), 'time' => $day->tr('time_label'), 'text' => $day->tr('description'),
                ])->all(),
                'sailings' => $cruise->sailings->map(fn (Sailing $sailing) => [
                    'id' => $sailing->code,
                    'departure' => $sailing->departure_date->toDateString(),
                    'soldOut' => $sailing->cabinPrices->where('is_sold_out', true)->map(fn ($p) => $p->cabinCategory->slug)->values()->all(),
                    // Tiered cabin prices for the whole cruise (SC.prices / SC.quote in core.js), agent prices for agents
                    ...$sailingPrices($sailing),
                    // Time-limited offers (step 26): SC.quoteRooms prices them as PricingService::quoteBooking does.
                    // The cruise is already here: offers by cruise length (Offer::covers()) read its nights
                    'offers' => OfferService::filter($offers, $sailing->setRelation('cruise', $cruise), $agent !== null)->map(fn (Offer $o) => $o->toScript())->all(),
                ])->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Active highlights in order; cruises[].tags hold their keys. offers: the live offers a highlight already names, so
     * the cruise page adds no second badge for them (details.js).
     */
    private function highlights(): array
    {
        $offers = app(OfferService::class)->live();

        return Highlight::where('is_active', true)->ordered()->get()->map(fn (Highlight $h) => [
            'key' => $h->key,
            'label' => $h->label(),
            'onCards' => $h->show_on_cards,
            'onPage' => $h->show_on_cruise_page,
            'tone' => $h->tone,
            'offers' => $offers->filter(fn (Offer $o) => $h->announces($o))->pluck('id')->all(),
        ])->all();
    }

    private function destinations(): array
    {
        return Destination::active()->orderBy('sort_order')->get()->map(fn (Destination $d) => [
            'slug' => $d->slug,
            'name' => $d->name, // port name: also the key that links destinations and cruise routes (shown with SC.port)
            'nameAr' => $d->name_ar,
            'country' => $d->tr('country'),
            'image' => ResponsiveImage::webUrl(MediaLibrary::url($d->image), 768),
            'blurb' => $d->tr('blurb'),
            'description' => $d->tr('description'),
            'highlights' => $d->tr('highlights') ?? [],
            'visa' => $d->tr('visa_note'),
        ])->all();
    }

    /**
     * Terms intro and cancellation table in the page language (config/cruise_terms.php). The numbered sections are
     * loaded by the pop-up when it opens (route terms.data): too long to send on every page.
     */
    private function terms(): array
    {
        return Terms::summary();
    }

    /**
     * English port / country name → Arabic, from the destinations and the route ports (e.g. "Safaga" → "سفاجا",
     * "Egypt" → "مصر"). Route ports come last, so their Arabic name wins. Empty in English, so SC.port() leaves
     * names unchanged.
     *
     * @return array<string, string>
     */
    private function portNames(): array
    {
        if (! Bi::isArabic()) {
            return [];
        }
        $names = ['At sea' => __('site.at_sea')];
        foreach (Destination::all() as $d) {
            if ($d->name_ar) {
                $names[$d->name] = $d->name_ar;
            }
            if ($d->country_ar) {
                $names[$d->country] = $d->country_ar;
            }
        }
        foreach (Port::whereNotNull('name_ar')->where('name_ar', '!=', '')->get() as $port) {
            $names[$port->name_en] = $port->name_ar;
        }

        return $names;
    }

    private function facilities(): array
    {
        return Facility::orderBy('sort_order')->get()->map(fn (Facility $f) => [
            'icon' => $f->icon, 'value' => $f->tr('value'), 'label' => $f->tr('label'), 'text' => $f->tr('description'),
        ])->all();
    }

    private function testimonials(): array
    {
        return Testimonial::where('is_published', true)->with('cruise')->orderBy('sort_order')->get()
            ->map(fn (Testimonial $t) => [
                'name' => $t->tr('name'), 'from' => $t->tr('from_city'), 'cruise' => $t->cruise?->tr('name'), 'rating' => $t->rating, 'text' => $t->tr('text'),
            ])->all();
    }
}
