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
 * On every sailing (sailing_ids null, sailings added later included) or on the sailings it lists. Information only:
 * it never changes a booking's price. Every booking of one of its sailings shows it after booking: the guest voucher,
 * the guest's booking email and the admin booking page. Read live, so editing a package updates the bookings already
 * made.
 */
class CruisePackage extends Model
{
    use HasArabicCopy;

    /** Text columns with an Arabic twin ({column}_ar), see HasArabicCopy. */
    public const TRANSLATABLE = ['name', 'description', 'items', 'note'];

    protected $fillable = ['name', 'description', 'items', 'note', 'sailing_ids', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'items' => 'array',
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
            ->filter(fn (self $p) => $p->coversSailing($sailing->id))
            ->values();
    }

    /** On every sailing (null), or on its own list. */
    public function onAllSailings(): bool
    {
        return $this->sailing_ids === null;
    }

    public function coversSailing(int $sailingId): bool
    {
        return $this->onAllSailings() || in_array($sailingId, array_map('intval', $this->sailing_ids), true);
    }

    /** What's included in the page language (Arabic falls back to English). */
    public function itemsText(): array
    {
        return array_values(array_filter((array) $this->tr('items'), 'filled'));
    }

    /**
     * Admin list: "All sailings", or the sailings by cruise, e.g. "New Year at Sea: NYS-261230 · Winter Escape from
     * Yanbu: WEY-261220, WEY-270103".
     */
    public function getSailingsLabelAttribute(): string
    {
        if ($this->onAllSailings()) {
            return 'All sailings';
        }

        return Sailing::with('cruise')->whereIn('id', array_map('intval', $this->sailing_ids))->orderBy('departure_date')->get()
            ->groupBy(fn (Sailing $s) => $s->cruise?->name ?? '?')
            ->sortKeys()
            ->map(fn ($sailings, $cruise) => $cruise.': '.$sailings->pluck('code')->join(', '))
            ->join(' · ');
    }
}
