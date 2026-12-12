<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Options;
use App\Admin\Resource;
use App\Models\CruisePackage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Admin → Cruises → Packages (/admin/cruise-packages): packages offered with the cruises, e.g. "Ultimate Experience
 * Bundle" (App\Models\CruisePackage). Information only, never priced: shown to the guest after booking. On all
 * sailings (the default, sailings added later included) or on the sailings ticked, grouped by cruise.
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
        // Sailings already chosen stay in the list after they depart, so saving a package doesn't drop them
        $chosen = CruisePackage::whereNotNull('sailing_ids')->pluck('sailing_ids')->flatten()->map(fn ($id) => (int) $id)->unique()->values()->all();

        return [
            Field::text('name', 'Package name')->arabic()->rules(['required', 'string', 'max:120'])->index()
                ->help('E.g. "Ultimate Experience Bundle". The voucher shows "You can also enjoy the …" with this name.'),
            Field::textarea('description', 'Description')->arabic()->rules(['nullable', 'string', 'max:1000'])
                ->help('Optional, e.g. "Upgrade your cruise with exclusive benefits throughout your journey."'),
            Field::lines('items', 'What\'s included')->arabic()->rules(['required', 'string', 'max:3000'])
                ->help('One per line, e.g. "AROYA Essential Drinks Package", "AROYA Net (5GB)", "30% discount on shisha". Shown as a list.'),
            Field::text('note', 'Price / note')->arabic()->rules(['nullable', 'string', 'max:160'])
                ->help('Optional text under the list, e.g. "120$ per person · children and infants free". Shown only: it doesn\'t change the booking price.'),

            Field::heading('Sailings', 'Which bookings show this package.'),
            Field::select('applies_to', 'Show on', [
                'all' => 'All sailings',
                'sailings' => 'Only some sailings',
            ])->default('all')->virtual(fn (CruisePackage $p) => $p->onAllSailings() ? 'all' : 'sailings')
                ->rules(['required', 'in:all,sailings'])
                ->help('All sailings: every cruise and departure, new sailings included. Only some: tick them below, grouped by cruise.'),
            Field::checkboxGroups('sailing_ids', 'Sailings', Options::sailingGroups($chosen))
                ->showWhen('applies_to', 'sailings')
                ->help('The box next to a cruise ticks all its sailings listed here. Sailings added to the cruise later are not ticked by themselves.'),
            Field::text('sailings_label', 'Sailings')->indexOnly(),

            Field::number('sort_order', 'Order')->rules(['nullable', 'integer', 'min:0'])
                ->help('Packages of a sailing are shown smallest first. Empty = after the numbered ones.'),
            Field::checkbox('is_active', 'Active')->default(true)->index()
                ->help('Off: hidden from guests and the booking page, kept here.'),
        ];
    }

    /** "Only some sailings" needs at least one (list fields skip their own "required"). */
    public static function rules(?Model $record): array
    {
        $rules = parent::rules($record);
        $rules['sailing_ids'] = ['required_if:applies_to,sailings', ...$rules['sailing_ids']];

        return $rules;
    }

    public static function messages(): array
    {
        return parent::messages() + ['sailing_ids.required_if' => 'Tick the sailings of this package, or choose "All sailings".'];
    }

    /** All sailings: null. Some: their ids as numbers, once each. */
    public static function fill(Model $record, Request $request): void
    {
        parent::fill($record, $request);

        $record->sailing_ids = $request->input('applies_to') === 'sailings'
            ? collect($record->sailing_ids)->map(fn ($id) => (int) $id)->filter()->unique()->sort()->values()->all()
            : null;
    }
}
