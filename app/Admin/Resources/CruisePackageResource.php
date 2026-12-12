<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Options;
use App\Admin\Resource;
use App\Models\CruisePackage;
use App\Models\Sailing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Admin → Cruises → Packages (/admin/cruise-packages): packages offered with the cruises, e.g. "Ultimate Experience
 * Bundle" (App\Models\CruisePackage). Information only, never priced: shown to the guest after booking.
 *
 * Where: all sailings (the default, new ones included), or some cruises and sailings: each cruise in its own folding
 * box, either whole (cruise_ids: all its sailings, new ones too) or some of its sailings (sailing_ids).
 */
class CruisePackageResource extends Resource
{
    public static string $model = CruisePackage::class;

    public static string $slug = 'cruise-packages';

    public static string $label = 'Packages';

    public static string $singular = 'Package';

    public static string $title = 'name';

    public static array $search = ['name', 'name_ar'];

    public static function query(): Builder
    {
        return CruisePackage::query()->ordered();
    }

    public static function fields(): array
    {
        // What packages already point at stays in the lists after it ends, so saving a package doesn't drop it
        $chosen = fn (string $column) => CruisePackage::whereNotNull($column)->pluck($column)->flatten()->map(fn ($id) => (int) $id)->unique()->values()->all();

        return [
            Field::text('name', 'Package name')->arabic()->rules(['required', 'string', 'max:120'])->index()
                ->help('E.g. "Ultimate Experience Bundle". The voucher shows "You can also enjoy the …" with this name.'),
            Field::textarea('description', 'Description')->arabic()->rules(['nullable', 'string', 'max:1000'])
                ->help('Optional, e.g. "Upgrade your cruise with exclusive benefits throughout your journey."'),
            Field::lines('items', 'What\'s included')->arabic()->rules(['required', 'string', 'max:3000'])
                ->help('One per line, e.g. "AROYA Essential Drinks Package", "AROYA Net (5GB)", "30% discount on shisha". Shown as a list.'),
            Field::text('note', 'Price / note')->arabic()->rules(['nullable', 'string', 'max:160'])
                ->help('Optional text under the list, e.g. "120$ per person · children and infants free". Shown only: it doesn\'t change the booking price.'),

            Field::heading('Cruises and sailings', 'Which bookings show this package.'),
            Field::select('applies_to', 'Show on', [
                'all' => 'All sailings',
                'some' => 'Only some cruises / sailings',
            ])->default('all')->virtual(fn (CruisePackage $p) => $p->onAllSailings() ? 'all' : 'some')
                ->rules(['required', 'in:all,some'])
                ->help('All sailings: every cruise and departure, new ones included. Only some: choose below.'),
            Field::checkboxGroups('sailing_ids', 'Cruises and sailings', Options::cruiseSailingGroups($chosen('cruise_ids'), $chosen('sailing_ids')), 'cruise_ids')
                ->showWhen('applies_to', 'some')
                ->help('Open a cruise and tick "All sailings of this cruise" for all its departures, new ones too; or tick only some of its sailings.'),
            Field::text('sailings_label', 'Shown on')->indexOnly(),

            Field::number('sort_order', 'Order')->rules(['nullable', 'integer', 'min:0'])
                ->help('Packages of a sailing are shown smallest first. Empty = after the numbered ones.'),
            Field::checkbox('is_active', 'Active')->default(true)->index()
                ->help('Off: hidden from guests and the booking page, kept here.'),
        ];
    }

    /** "Only some" needs a cruise or a sailing. */
    public static function rules(?Model $record): array
    {
        $rules = parent::rules($record);
        $rules['applies_to'][] = function ($attribute, $value, $fail) {
            if ($value === 'some' && ! request()->input('cruise_ids') && ! request()->input('sailing_ids')) {
                $fail('Tick a cruise or some sailings for this package, or choose "All sailings".');
            }
        };

        return $rules;
    }

    /**
     * All sailings: both lists null. Some: the whole cruises and the single sailings as numbers, once each; a sailing
     * of a whole cruise is dropped (the cruise covers it).
     */
    public static function fill(Model $record, Request $request): void
    {
        parent::fill($record, $request);

        if ($request->input('applies_to') !== 'some') {
            $record->cruise_ids = null;
            $record->sailing_ids = null;

            return;
        }

        $ids = fn ($list) => collect($list)->map(fn ($id) => (int) $id)->filter()->unique()->sort()->values();
        $cruises = $ids($request->input('cruise_ids', []));
        $sailings = $ids($record->sailing_ids);
        if ($cruises->isNotEmpty() && $sailings->isNotEmpty()) {
            $covered = Sailing::whereIn('id', $sailings)->whereIn('cruise_id', $cruises)->pluck('id');
            $sailings = $sailings->diff($covered)->values();
        }

        $record->cruise_ids = $cruises->all();
        $record->sailing_ids = $sailings->all();
    }
}
