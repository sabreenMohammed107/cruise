<?php

namespace App\Models;

use App\Models\Concerns\HasArabicCopy;
use App\Support\BookingPause;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class Cruise extends Model
{
    use HasArabicCopy, SoftDeletes;

    /** Text columns with an Arabic twin ({column}_ar), see HasArabicCopy. */
    public const TRANSLATABLE = ['name', 'summary'];

    protected $fillable = [
        'ship_id', 'slug', 'name', 'name_ar', 'nights', 'departure_port', 'arrival_port', 'route', 'tags',
        'rating', 'reviews_count', 'popularity', 'image', 'gallery', 'summary', 'is_active', 'is_booking_paused',
    ];

    protected function casts(): array
    {
        return [
            'route' => 'array',
            'tags' => 'array',
            'gallery' => 'array',
            'is_active' => 'boolean',
            'is_booking_paused' => 'boolean',
            'rating' => 'decimal:1',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * The slug as typed, else the same slug in another case (/cruises/7-nights-… for 7-Nights-…), as MySQL's
     * collation already did; CruiseController then redirects to the real address. Same on SQLite (tests).
     */
    public function resolveRouteBinding($value, $field = null)
    {
        $field ??= $this->getRouteKeyName();

        return $this->where($field, $value)->first()
            ?? ($field === 'slug' ? $this->whereRaw('LOWER(slug) = ?', [mb_strtolower((string) $value)])->first() : null);
    }

    public function ship(): BelongsTo
    {
        return $this->belongsTo(Ship::class);
    }

    public function itinerary(): HasMany
    {
        return $this->hasMany(ItineraryDay::class)->orderBy('day_number');
    }

    public function sailings(): HasMany
    {
        return $this->hasMany(Sailing::class)->orderBy('departure_date');
    }

    /** The route: ports in sailing order (Admin → Route ports). A port may appear twice, e.g. Jeddah … Jeddah. */
    public function ports(): BelongsToMany
    {
        return $this->belongsToMany(Port::class, 'cruise_port')->withPivot('position')->orderByPivot('position');
    }

    public function testimonials(): HasMany
    {
        return $this->hasMany(Testimonial::class);
    }

    /**
     * The active packages this cruise comes with (Admin → Cruises → Packages), e.g. "Ultimate Experience Bundle":
     * shown after booking, never priced (App\Models\CruisePackage).
     *
     * @return Collection<int, CruisePackage>
     */
    public function packages(): Collection
    {
        return CruisePackage::forCruise($this);
    }

    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorites')->withTimestamps();
    }

    /**
     * Can this cruise be booked right now? No when bookings are paused for the whole site (App\Support\BookingPause),
     * paused for this cruise (Admin → Cruises: is_booking_paused), or the cruise is hidden or deleted. Each sailing
     * also has its own status and dates (Sailing::isBookable()). A paused cruise stays on the website for browsing.
     */
    public function isBookingAvailable(): bool
    {
        return ! BookingPause::active() && ! $this->is_booking_paused && $this->is_active && ! $this->trashed();
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Cruises still running: a sailing departing after today, or no sailing at all (new, not
     * scheduled yet). A cruise whose sailings are all archived (Sailing::finished()) leaves the admin's cruises
     * list by itself; its sailings are in the archive.
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereHas('sailings', fn (Builder $s) => $s->current())
            ->orWhereDoesntHave('sailings'));
    }

    /** Cruises whose every sailing is archived (and that have at least one). */
    public function scopeFinished(Builder $query): void
    {
        $query->has('sailings')->whereDoesntHave('sailings', fn (Builder $s) => $s->current());
    }

    /**
     * Saves the route as ordered stops (port ids, repeats allowed) and refreshes the `route` column.
     *
     * @param  array<int|string>  $portIds
     */
    public function syncRoute(array $portIds): void
    {
        $this->ports()->detach();
        foreach (array_values($portIds) as $i => $id) {
            $this->ports()->attach((int) $id, ['position' => $i + 1]);
        }
        $this->refreshRoute();
    }

    /**
     * `route` keeps the English names of the stops (the keys core.js and destinations match on);
     * cruise_port is the source.
     */
    public function refreshRoute(): void
    {
        $this->unsetRelation('ports');
        $this->forceFill(['route' => $this->ports()->pluck('ports.name_en')->all()])->save();
    }

    /** English stop names in order: from the ports, or the stored `route` for a cruise without port rows. */
    public function routeNames(): array
    {
        return $this->ports->isNotEmpty() ? $this->ports->pluck('name_en')->all() : ($this->route ?? []);
    }

    /**
     * Whether the route stops at a port. Route entries may carry a country ("Yanbu, Saudi Arabia"),
     * so this matches the start of the entry, as destinations.js does.
     */
    public function callsAt(string $port): bool
    {
        return collect($this->route)->contains(fn (string $stop) => str_starts_with($stop, $port));
    }
}
