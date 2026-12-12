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
 * Admin → Cruises → Packages (/admin/cruise-packages): what a cruise comes with, e.g. "Ultimate Experience Bundle"
 * (App\Models\CruisePackage). Information only, never priced: shown to the guest after booking on every booking of
 * the cruises ticked here.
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
        return [
            Field::text('name', 'Package name')->arabic()->rules(['required', 'string', 'max:120'])->index()
                ->help('E.g. "Ultimate Experience Bundle".'),
            Field::textarea('description', 'Description')->arabic()->rules(['nullable', 'string', 'max:1000'])
                ->help('Optional, e.g. "Upgrade your cruise with exclusive benefits throughout your journey."'),
            Field::lines('items', 'What\'s included')->arabic()->rules(['required', 'string', 'max:3000'])
                ->help('One per line, e.g. "AROYA Essential Drinks Package", "AROYA Net (5GB)", "30% discount on shisha". Shown as a list.'),
            Field::text('note', 'Price / note')->arabic()->rules(['nullable', 'string', 'max:160'])
                ->help('Optional text under the list, e.g. "120$ per person · children and infants free". Shown only: it doesn\'t change the booking price.'),
            Field::checkboxes('cruise_ids', 'Cruises', Options::cruises())
                ->help('Every booking of these cruises shows this package, bookings already made included.'),
            Field::text('cruises_label', 'Cruises')->indexOnly(),
            Field::number('sort_order', 'Order')->rules(['nullable', 'integer', 'min:0'])
                ->help('Packages of a cruise are shown smallest first. Empty = after the numbered ones.'),
            Field::checkbox('is_active', 'Active')->default(true)->index()
                ->help('Off: hidden from guests and the booking page, kept here.'),
        ];
    }

    /** At least one cruise (list fields skip their own "required"). */
    public static function rules(?Model $record): array
    {
        $rules = parent::rules($record);
        array_unshift($rules['cruise_ids'], 'required');

        return $rules;
    }

    public static function messages(): array
    {
        return parent::messages() + ['cruise_ids.required' => 'Tick the cruises of this package.'];
    }

    /** Cruise ids as numbers, once each. */
    public static function fill(Model $record, Request $request): void
    {
        parent::fill($record, $request);

        $record->cruise_ids = collect($record->cruise_ids)->map(fn ($id) => (int) $id)->filter()->unique()->sort()->values()->all();
    }
}
