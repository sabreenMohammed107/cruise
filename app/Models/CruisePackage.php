<?php

namespace App\Models;

use App\Models\Concerns\HasArabicCopy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A package offered with a cruise (Admin → Cruises → Packages), e.g. "Ultimate Experience Bundle": a name, a short
 * description, what's included (items, one per line) and a free note such as "120$ per person · children free".
 *
 * On every sailing (cruise_ids and sailing_ids null, sailings added later included), or on every sailing of the
 * cruises in cruise_ids (sailings added later too) and on the single sailings in sailing_ids. Information only:
 * it never changes a booking's price. Every booking of one of its sailings shows it after booking: the guest voucher,
 * the guest's booking email and the admin booking page. Read live, so editing a package updates the bookings already
 * made.
 */
class CruisePackage extends Model
{
    use HasArabicCopy;

    /** Text columns with an Arabic twin ({column}_ar), see HasArabicCopy. */
    public const TRANSLATABLE = ['name', 'description', 'items', 'note'];

    protected $fillable = ['name', 'description', 'items', 'note', 'cruise_ids', 'sailing_ids', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'cruise_ids' => 'array',
            'sailing_ids' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderByRaw('sort_order IS NULL')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The active packages of a sailing, in order. Filtered here rather than with a JSON query (the tests run on
     * SQLite); there are only a few packages.
     *
     * @return Collection<int, self>
     */
    public static function forSailing(?Sailing $sailing): Collection
    {
        if (! $sailing) {
            return collect();
        }

        return static::query()->where('is_active', true)->ordered()->get()
            ->filter(fn (self $p) => $p->coversSailing($sailing))
            ->values();
    }

    /** On every sailing: no cruises and no sailings chosen. */
    public function onAllSailings(): bool
    {
        return $this->cruise_ids === null && $this->sailing_ids === null;
    }

    /** Every sailing, or one of its whole cruises, or one of its single sailings. */
    public function coversSailing(Sailing $sailing): bool
    {
        return $this->onAllSailings()
            || in_array((int) $sailing->cruise_id, array_map('intval', $this->cruise_ids ?? []), true)
            || in_array((int) $sailing->id, array_map('intval', $this->sailing_ids ?? []), true);
    }

    /** What's included in the page language (Arabic falls back to English). */
    public function itemsText(): array
    {
        return array_values(array_filter((array) $this->tr('items'), 'filled'));
    }

    /**
     * Admin list: "All sailings", or by cruise, e.g. "New Year at Sea (all sailings) · Winter Escape from Yanbu:
     * YWE-270121, YWE-270225".
     */
    public function getSailingsLabelAttribute(): string
    {
        if ($this->onAllSailings()) {
            return 'All sailings';
        }

        $whole = Cruise::withTrashed()->whereIn('id', array_map('intval', $this->cruise_ids ?? []))->pluck('name')
            ->mapWithKeys(fn (string $name) => [$name => $name.' (all sailings)']);
        $single = Sailing::with('cruise')->whereIn('id', array_map('intval', $this->sailing_ids ?? []))->orderBy('departure_date')->get()
            ->groupBy(fn (Sailing $s) => $s->cruise?->name ?? '?')
            ->map(fn ($sailings, $cruise) => $cruise.': '.$sailings->pluck('code')->join(', '));

        return $whole->union($single)->sortKeys()->join(' · ');
    }
}
