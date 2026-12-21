<?php

namespace App\Http\Controllers;

use App\Models\Cruise;
use App\Models\HomeSection;
use App\Models\Sailing;
use App\Support\ScDataPresenter;
use App\Support\Seo;
use App\Support\VoucherImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CruiseController extends Controller
{
    /**
     * Cruise details (details.html). details.js reads the cruise from SC_DATA.page.cruise
     * and the departure from ?sailing=CODE.
     *
     * One address per cruise (SEO_AUDIT_REPORT.md C6, O9): the slug in another case (/cruises/7-nights-… for
     * /cruises/7-Nights-…) is redirected to the real one; a cruise that has sailed (active, but no departure left)
     * is redirected to the next departure of the same cruise, or to the cruises list, instead of a 404 that would
     * drop the page and its links from search results. A cruise the team hid stays a 404.
     */
    public function show(Request $request, Cruise $cruise, ScDataPresenter $presenter): View|RedirectResponse
    {
        abort_unless($cruise->is_active, 404);

        if ($closed = $this->closedSailingRedirect($request, $cruise)) {
            return $closed;
        }

        if (! $cruise->sailings()->upcoming()->exists()) {
            $next = $this->nextOfSameCruise($cruise);

            return redirect()->to($next ? route('cruises.show', $next) : route('cruises.index'), 301);
        }

        if ($request->route()->originalParameter('cruise') !== $cruise->slug) {
            $query = $request->getQueryString();

            return redirect()->to(route('cruises.show', $cruise).($query ? '?'.$query : ''), 301);
        }

        // Upcoming departures with prices, and the route: the page title, description and schema (App\Support\Seo)
        $cruise->load(['ship', 'ports', 'sailings' => fn ($q) => $q->upcoming()->with('cabinPrices')]);

        return view('pages.cruise-show', [
            'cruise' => $cruise,
            'seo' => Seo::cruise($cruise),
            'sections' => HomeSection::forPage('cruise'), // headings and texts (Admin → Cruise pages)
            'scData' => $presenter->make($request->user('web'), ['cruise' => $cruise->slug]),
        ]);
    }

    /**
     * Step 59: a link to one of this cruise's sailings whose bookings closed (?sailing=CODE, within 24 hours of its
     * departure day: Sailing::bookingCutoffDate()) goes to the cruise's next bookable date, or the same cruise on a
     * later date, or the cruises list, with a notice in the page language ("Bookings for the 15 December 2026 sailing
     * closed 24 hours before departure …"). Null: no such link.
     */
    private function closedSailingRedirect(Request $request, Cruise $cruise): ?RedirectResponse
    {
        $code = $request->query('sailing');
        $linked = is_string($code) && $code !== '' ? $cruise->sailings()->where('code', $code)->first() : null;
        if (! $linked || Sailing::bookingRefusal($linked->setRelation('cruise', $cruise)) !== 'sailing_closed') {
            return null;
        }

        $date = $linked->departure_date->copy()->locale(app()->getLocale())->translatedFormat('j F Y');
        $next = $cruise->sailings()->upcoming()->reorder('departure_date')->first();
        if ($next) {
            return redirect()->to(route('cruises.show', $cruise).'?sailing='.rawurlencode($next->code))
                ->with('status', __('site.booking.sailing_closed_next', ['date' => $date]));
        }
        $other = $this->nextOfSameCruise($cruise);

        return redirect()->to($other ? route('cruises.show', $other) : route('cruises.index'))
            ->with('status', __($other ? 'site.booking.sailing_closed_next' : 'site.booking.sailing_closed_none', ['date' => $date]));
    }

    /**
     * The same cruise on a later date: each departure is its own cruise, named with its date ("7 Nights of
     * Mediterranean Culture & Charm 12 December 2026"), so the name without the date, the length and the departure
     * port must match. The soonest one that can be booked.
     */
    private function nextOfSameCruise(Cruise $cruise): ?Cruise
    {
        $base = self::baseName($cruise->name);
        if ($base === '') {
            return null;
        }

        return Cruise::active()
            ->whereKeyNot($cruise->getKey())
            ->where('nights', $cruise->nights)
            ->where('departure_port', $cruise->departure_port)
            ->whereHas('sailings', fn ($q) => $q->upcoming())
            ->withMin(['sailings' => fn ($q) => $q->upcoming()], 'departure_date')
            ->get(['id', 'slug', 'name', 'nights', 'departure_port'])
            ->filter(fn (Cruise $c) => self::baseName($c->name) === $base)
            ->sortBy('sailings_min_departure_date')
            ->first();
    }

    /** "7 Nights of Mediterranean Culture & Charm 12 december 2026" → "7 nights of mediterranean culture charm". */
    public static function baseName(?string $name): string
    {
        $months = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';
        $name = preg_replace('/(?<=\d)(?=[a-z])|(?<=[a-z])(?=\d)/iu', ' ', (string) $name); // "7Nights" → "7 Nights"
        $name = preg_replace('/\b\d{1,2}(?:st|nd|rd|th)?[\s\-]*(?:'.$months.')[\s\-,]*\d{4}\b/iu', ' ', $name);
        $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($name)), -1, PREG_SPLIT_NO_EMPTY);

        // "Culture & History" and "Culture and History" are the same cruise
        return implode(' ', array_diff($words, ['and', 'the']));
    }

    /**
     * The cruise photo for the booking voucher (booking/confirmation.blade.php, App\Support\VoucherImage): a JPEG from
     * this site, so the voucher PDF made in the browser can always read it. 404 when there is none.
     */
    public function voucherPhoto(Cruise $cruise): Response
    {
        $jpeg = VoucherImage::jpeg($cruise->image);
        abort_if($jpeg === null, 404);

        return response($jpeg, 200, [
            'Content-Type' => 'image/jpeg',
            // ?v= changes with the photo (VoucherImage::url()), so it can be kept a long time
            'Cache-Control' => 'public, max-age=2592000, immutable',
        ]);
    }
}
