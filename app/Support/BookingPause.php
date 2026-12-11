<?php

namespace App\Support;

use App\Models\Cruise;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Global booking pause (Admin → Cruises → "Pause All Cruise Bookings"): while on, nobody can book. Guests, customers,
 * agents (B2B) and the chat assistant can still browse cruises and see prices, but every booking is refused:
 *
 *   - server: Middleware\BlockBookingsWhenPaused on the booking routes (web/AJAX), and BookingService::confirm()
 *     itself (BookingsPausedException), so no path to a new booking gets past it;
 *   - pages: the cruise page's "Continue" buttons and the booking page show the notice instead (SC_DATA.bookingPaused),
 *     and the chat's prepare_booking tool refuses.
 *
 * One cruise can be paused on its own too (cruises.is_booking_paused, Admin → Cruises; Cruise::isBookingAvailable()):
 * the same refusals, with the cruise's own notice (SCOPE_CRUISE). refusal() says which one applies.
 *
 * Saved in site_settings "cruises_booking_paused" ("1" on, "0" or no row off: like every setting there, no row until an
 * admin saves, so there is no migration). SiteSetting forgets its loaded rows on every save, and nothing caches the
 * value between requests, so a change applies to the very next request: no cache to clear.
 */
final class BookingPause
{
    public const KEY = 'cruises_booking_paused';

    /** Who turned it on last (name), next to the flag; the time is that row's updated_at. */
    public const BY = 'cruises_booking_paused_by';

    /** Bookings paused for the whole site / for one cruise (BookingsPausedException, the notices). */
    public const SCOPE_ALL = 'all';

    public const SCOPE_CRUISE = 'cruise';

    /** Paused now (the request's loaded settings). */
    public static function active(): bool
    {
        return SiteSetting::value(self::KEY) === '1';
    }

    /** Paused now, read again from the database: for the booking transaction, which must not miss a change. */
    public static function activeFresh(): bool
    {
        return SiteSetting::query()->where('key', self::KEY)->value('value') === '1';
    }

    public static function set(bool $paused, ?User $by = null): void
    {
        SiteSetting::updateOrCreate(['key' => self::KEY], ['value' => $paused ? '1' : '0']);
        if ($paused) {
            SiteSetting::updateOrCreate(['key' => self::BY], ['value' => (string) $by?->name]);
        }
    }

    /** When it was turned on and by whom, for the admin banner; null when off. */
    public static function since(): ?array
    {
        if (! self::active()) {
            return null;
        }
        $row = SiteSetting::query()->where('key', self::KEY)->first();

        return [
            'at' => $row?->updated_at ? Carbon::parse($row->updated_at) : null,
            'by' => SiteSetting::value(self::BY) ?: null,
        ];
    }

    /** Why this cruise can't be booked now because of a pause: SCOPE_ALL (whole site, wins), SCOPE_CRUISE, or null. */
    public static function refusal(?Cruise $cruise): ?string
    {
        return match (true) {
            self::active() => self::SCOPE_ALL,
            (bool) $cruise?->is_booking_paused => self::SCOPE_CRUISE,
            default => null,
        };
    }

    /**
     * The notice for visitors, in the page language (lang/{en,ar}/site.php → booking.paused, or booking.cruise_paused
     * for one cruise).
     */
    public static function message(?string $locale = null, string $scope = self::SCOPE_ALL): string
    {
        return __($scope === self::SCOPE_CRUISE ? 'site.booking.cruise_paused' : 'site.booking.paused', [], $locale);
    }

    /** @return array{en: string, ar: string} */
    public static function messages(string $scope = self::SCOPE_ALL): array
    {
        return ['en' => self::message('en', $scope), 'ar' => self::message('ar', $scope)];
    }
}
