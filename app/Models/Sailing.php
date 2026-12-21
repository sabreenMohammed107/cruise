<?php

namespace App\Models;

use App\Enums\SailingStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Sailing extends Model
{
    protected $fillable = ['cruise_id', 'code', 'departure_date', 'return_date', 'status'];

    protected function casts(): array
    {
        return [
            'departure_date' => 'date',
            'return_date' => 'date',
            'status' => SailingStatus::class,
        ];
    }

    /** Includes soft-deleted cruises so existing bookings keep their cruise; bookable paths check trashed(). */
    public function cruise(): BelongsTo
    {
        return $this->belongsTo(Cruise::class)->withTrashed();
    }

    public function cabinPrices(): HasMany
    {
        return $this->hasMany(SailingCabinPrice::class);
    }

    /**
     * The active packages of this sailing (Admin → Cruises → Packages), e.g. "Ultimate Experience Bundle": shown
     * after booking, never priced (App\Models\CruisePackage).
     *
     * @return \Illuminate\Support\Collection<int, CruisePackage>
     */
    public function packages(): \Illuminate\Support\Collection
    {
        return CruisePackage::forSailing($this);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** Step 59: the booking cutoff is read in Cairo time, whatever the app's timezone (Asia/Riyadh). */
    public const BOOKING_TIMEZONE = 'Africa/Cairo';

    /**
     * Step 59, booking cutoff: bookings on a sailing close at 00:00 Cairo time on the day before it departs (24 hours
     * before its departure day starts). E.g. a sailing departing 15 Dec closes at 00:00 on 14 Dec: on 14 Dec only
     * sailings departing 16 Dec or later can be booked. This is the last departure date that is closed (tomorrow in
     * Cairo), as Y-m-d: departure_date has no time.
     *
     * The website (upcoming(), isBookable()) uses it; the admin keeps archiveCutoff() (today), so tomorrow's sailings
     * stay in Admin → Cruises, and past bookings (My bookings) are never filtered by it.
     */
    public static function bookingCutoffDate(?\DateTimeInterface $at = null): string
    {
        return Carbon::instance($at ?? now())->setTimezone(self::BOOKING_TIMEZONE)->startOfDay()->addDay()->toDateString();
    }

    /**
     * Bookable departures (the website's lists, the cruise page's dates, the search, the chat): open and departing
     * after the booking cutoff (bookingCutoffDate()).
     */
    public function scopeUpcoming(Builder $query): void
    {
        $query->where('status', SailingStatus::Open)
            ->whereDate('departure_date', '>', self::bookingCutoffDate());
    }

    /**
     * Can be booked right now: status open (not closed / cancelled), departs after the booking cutoff (as
     * upcoming()), and its cruise is active and not deleted. The one rule ConfirmBookingRequest and
     * BookingService both apply, so a direct link or an old page can't book anything else.
     */
    public function isBookable(): bool
    {
        return $this->status === SailingStatus::Open
            && ! $this->isPastBookingCutoff()
            && $this->cruise !== null
            && $this->cruise->is_active
            && ! $this->cruise->trashed();
    }

    /**
     * Why it can't be booked, as a key of site.booking.errors (null: it can): sailing_closed when only the booking
     * cutoff stands in the way (open, departing today or tomorrow in Cairo), sailing_gone otherwise (closed,
     * cancelled, departed, cruise hidden or deleted, unknown).
     */
    public static function bookingRefusal(?self $sailing): ?string
    {
        if ($sailing?->isBookable()) {
            return null;
        }
        $todayCairo = now(self::BOOKING_TIMEZONE)->toDateString();

        return $sailing && $sailing->status === SailingStatus::Open && $sailing->departure_date
            && $sailing->departure_date->toDateString() >= $todayCairo
            && $sailing->cruise?->is_active && ! $sailing->cruise->trashed()
            ? 'sailing_closed' : 'sailing_gone';
    }

    /** Step 59: departs on or before the booking cutoff (tomorrow in Cairo, or earlier): no new bookings. */
    public function isPastBookingCutoff(): bool
    {
        return $this->departure_date === null || $this->departure_date->toDateString() <= self::bookingCutoffDate();
    }

    /**
     * Last departure date that is archived: a sailing goes to the archive at the start (00:00) of the day it
     * departs, when bookings close (the same day upcoming() drops it from the website). departure_date has no
     * time, so everything departing today or earlier is archived. sailings:close sets their status to closed.
     */
    public static function archiveCutoff(): Carbon
    {
        return today();
    }

    /**
     * Departing today or earlier (archiveCutoff()), or with no date: a cancelled booking can't be restored
     * (BookingService::restoreProblems()) and nothing more is recorded on its bookings, except a late payment an
     * admin accepted (BookingPayments::record()).
     */
    public function hasDeparted(): bool
    {
        return $this->departure_date === null || $this->departure_date->lessThanOrEqualTo(self::archiveCutoff());
    }

    /** Departing today, at sea or back: shown in Admin → Cruises → Archive, not in the cruises list. */
    public function scopeFinished(Builder $query): void
    {
        $query->whereDate('departure_date', '<=', self::archiveCutoff());
    }

    /** Departing after today: what keeps a cruise in the admin's cruises list. */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereDate('departure_date', '>', self::archiveCutoff());
    }

    /**
     * Departing in one of these years, or in one month of them. Date ranges, not YEAR()/MONTH(), so the
     * departure_date index is used (and it works the same on MySQL and SQLite).
     *
     * @param  list<int>  $years
     */
    public function scopeDepartingIn(Builder $query, array $years, ?int $month = null): void
    {
        $query->where(function (Builder $q) use ($years, $month) {
            foreach ($years as $year) {
                $start = $month ? Carbon::create($year, $month) : Carbon::create($year);
                $end = $month ? $start->copy()->endOfMonth() : $start->copy()->endOfYear();
                $q->orWhereBetween('departure_date', [$start->toDateString(), $end->toDateString()]);
            }
        });
    }

    /** Sailings of cruises from this departure port and / or with this many nights (deleted cruises included). */
    public function scopeOfCruises(Builder $query, ?string $port, ?int $nights): void
    {
        if ($port === null && $nights === null) {
            return;
        }
        $query->whereIn('cruise_id', Cruise::withTrashed()->select('id')
            ->when($port, fn ($q) => $q->where('departure_port', $port))
            ->when($nights, fn ($q) => $q->where('nights', $nights)));
    }

    /**
     * "From, per person" on cards: the lowest Double price ÷ 2 among cabins that aren't sold out (never the Single
     * price); when every cabin is sold out, among all of them (the card shows it marked sold out). Cabins without a
     * Double price (0) are skipped unless no cabin has one. Same as SC.fromPrice / SC.sailingView in core.js.
     */
    public function fromPrice(): ?float
    {
        $prices = $this->isFullySoldOut() ? $this->cabinPrices : $this->cabinPrices->where('is_sold_out', false);
        $doubles = $prices->pluck('price_double')->map(fn ($p) => (float) $p);
        if ($doubles->isEmpty()) {
            return null;
        }
        $priced = $doubles->filter(fn ($p) => $p > 0);

        return ($priced->isNotEmpty() ? $priced : $doubles)->min() / 2;
    }

    /** Has cabin prices, and every one of those cabins is sold out. */
    public function isFullySoldOut(): bool
    {
        return $this->cabinPrices->isNotEmpty() && $this->cabinPrices->every(fn ($p) => $p->is_sold_out);
    }
}
