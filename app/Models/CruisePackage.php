<?php

namespace App\Models;

use App\Models\Concerns\HasArabicCopy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A package a cruise comes with (Admin → Cruises → Packages), e.g. "Ultimate Experience Bundle": a name, a short
 * description, what's included (items, one per line) and a free note such as "120$ per person · children free".
 *
 * Information only: it never changes a booking's price. Every booking of one of its cruises (cruise_ids) shows it
 * after booking: the guest voucher, the guest's booking email and the admin booking page. Read live, so editing a
 * package updates the bookings already made.
 */
class CruisePackage extends Model
{
    use HasArabicCopy;

    /** Text columns with an Arabic twin ({column}_ar), see HasArabicCopy. */
    public const TRANSLATABLE = ['name', 'description', 'items', 'note'];

    protected $fillable = ['name', 'description', 'items', 'note', 'cruise_ids', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'cruise_ids' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderByRaw('sort_order IS NULL')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The active packages of a cruise, in order. Filtered here rather than with a JSON query (the tests run on
     * SQLite); there are only a few packages.
     *
     * @return Collection<int, self>
     */
    public static function forCruise(?Cruise $cruise): Collection
    {
        if (! $cruise) {
            return collect();
        }

        return static::query()->where('is_active', true)->ordered()->get()
            ->filter(fn (self $p) => $p->belongsToCruise($cruise->id))
            ->values();
    }

    public function belongsToCruise(int $cruiseId): bool
    {
        return in_array($cruiseId, array_map('intval', $this->cruise_ids ?? []), true);
    }

    /** What's included in the page language (Arabic falls back to English). */
    public function itemsText(): array
    {
        return array_values(array_filter((array) $this->tr('items'), 'filled'));
    }

    /** Admin list: the cruises' names, e.g. "Red Sea Discovery, Saudi Coast Weekend". */
    public function getCruisesLabelAttribute(): string
    {
        $ids = array_map('intval', $this->cruise_ids ?? []);

        return $ids ? Cruise::withTrashed()->whereIn('id', $ids)->orderBy('name')->pluck('name')->join(', ') : '';
    }
}
