<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use App\Enums\OfferAudience;
use App\Enums\PromoSchedule;
use App\Enums\PromoType;
use App\Models\PromoCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Promo codes, with the flash offers / happy hours of step 48 (App\Models\PromoCode): the discount and its limits,
 * who may use it, when (one time, or every week at set hours, Cairo time) and the pop-up that shows it on the website
 * with a countdown (App\Services\FlashOfferService). Each choice shows only its own fields (Field::showWhen).
 */
class PromoCodeResource extends Resource
{
    public static string $model = PromoCode::class;

    public static string $slug = 'promo-codes';

    public static string $label = 'Promo codes & flash offers';

    public static string $singular = 'Promo code';

    public static string $title = 'code';

    public static array $search = ['code', 'label', 'label_ar'];

    public static function fields(): array
    {
        $tz = PromoCode::TIMEZONE;

        return [
            // ---- The code and its discount ----
            Field::heading('Code & discount'),
            Field::text('code', 'Code')->rules(fn (?Model $r) => ['nullable', 'alpha_num', 'max:40', Rule::unique('promo_codes', 'code')->ignore($r?->id)])
                ->help('Letters and numbers, e.g. MONDAY150. Guests can type it in any case. Leave empty to generate one automatically.')->index(),
            Field::text('discount_label', 'Discount')->indexOnly(),
            Field::select('type', 'Discount type', ['percent' => 'Percent of cruise fare', 'fixed' => 'Fixed amount'])
                ->rules(['required', Rule::enum(PromoType::class)]),
            Field::number('value', 'Value', '0.01')->rules(['required', 'numeric', 'min:0.01', fn ($attr, $value, $fail) => request('type') === 'percent' && $value > 100 ? $fail('A percent discount can be at most 100.') : null])
                ->help('e.g. 5 (= 5%) or 150 (= 150 in the currency below).'),
            Field::select('currency', 'Currency of the amount', ['USD' => 'US dollars (USD)', 'EGP' => 'Egyptian pounds (EGP)'])
                ->showWhen('type', PromoType::Fixed->value)->default('USD')->rules(['nullable', 'in:USD,EGP'])
                ->help('Bookings are priced in USD: an EGP amount is turned into USD at today\'s rate (Pricing & offers → Currency) when the booking is priced.'),
            Field::number('min_booking_amount', 'Minimum booking amount', '0.01')->rules(['nullable', 'numeric', 'min:0'])
                ->help('Cruise fare after the offers, before port taxes, in the currency above (USD for percent codes). Empty or 0 = no minimum.'),
            Field::text('label', 'Label shown to guests')->arabic()->rules(['required', 'string', 'max:255'])->help('In the price summary, e.g. "10% off cruise fare".')->wide(),
            Field::number('max_uses', 'Maximum uses (all guests)')->rules(['nullable', 'integer', 'min:1'])->help('Empty = unlimited.'),
            Field::number('max_uses_per_user', 'Maximum uses per guest')->rules(['nullable', 'integer', 'min:1'])
                ->help('Per account, or per contact email for guests who are not signed in. Empty = unlimited.'),
            Field::number('used_count', 'Used')->indexOnly(),
            Field::checkbox('stackable', 'Can be used with the automatic offers')->default(true)
                ->help('Off: the code only works on bookings that get no automatic offer (Pricing & offers → Offers).'),

            // ---- Who ----
            Field::heading('Who can use it'),
            Field::select('target_audience', 'For', [
                OfferAudience::All->value => 'Everyone (customers and agents)',
                OfferAudience::Customers->value => 'Customers and guests only (B2C)',
                OfferAudience::Agents->value => 'Travel agents only (B2B)',
            ])->default(OfferAudience::All->value)->rules(['required', Rule::enum(OfferAudience::class)])->index(),

            // ---- When ----
            Field::heading('When', 'All times are Cairo time (Africa/Cairo).'),
            Field::select('schedule_type', 'Schedule', [
                PromoSchedule::OneTime->value => 'One period (start → end)',
                PromoSchedule::RecurringWeekly->value => 'Every week, at set hours (happy hour)',
            ])->default(PromoSchedule::OneTime->value)->rules(['required', Rule::enum(PromoSchedule::class)]),
            Field::text('schedule_label', 'When')->indexOnly(),
            Field::datetime('starts_at', 'Starts at', $tz)->showWhen('schedule_type', PromoSchedule::OneTime->value)
                ->rules(['nullable', 'date'])->help('Empty = from now.'),
            Field::datetime('ends_at', 'Ends at', $tz)->showWhen('schedule_type', PromoSchedule::OneTime->value)
                ->rules(['nullable', 'date', 'after:starts_at'])->help('Empty = no end (no countdown in the pop-up).'),
            Field::checkboxes('recurring_days', 'Days', collect(PromoCode::DAYS)->mapWithKeys(fn ($d) => [$d => ucfirst($d)])->all())
                ->showWhen('schedule_type', PromoSchedule::RecurringWeekly->value),
            Field::time('daily_start_time', 'From (each day)')->showWhen('schedule_type', PromoSchedule::RecurringWeekly->value)
                ->rules(['nullable', 'required_if:schedule_type,recurring_weekly', 'date_format:H:i']),
            Field::time('daily_end_time', 'Until (each day)')->showWhen('schedule_type', PromoSchedule::RecurringWeekly->value)
                ->rules(['nullable', 'required_if:schedule_type,recurring_weekly', 'date_format:H:i', 'different:daily_start_time'])
                ->help('e.g. 18:00 to 20:00. An end before the start runs past midnight (22:00 to 02:00).'),
            Field::date('valid_from', 'Repeat from (optional)')->showWhen('schedule_type', PromoSchedule::RecurringWeekly->value)
                ->rules(['nullable', 'date'])->help('Empty = from this week.'),
            Field::date('valid_until', 'Repeat until (optional, included)')->showWhen('schedule_type', PromoSchedule::RecurringWeekly->value)
                ->rules(['nullable', 'date', 'after_or_equal:valid_from'])->help('Empty = every week, no end.'),

            // ---- Pop-up ----
            Field::heading('Pop-up on the website', 'A pop-up with a live countdown and a "Claim" button, shown while the code is running, to the guests it is for.'),
            Field::checkbox('show_popup', 'Show the flash offer pop-up')->default(false),
            Field::text('popup_title', 'Top line')->arabic()->showWhen('show_popup', '1')->rules(['nullable', 'string', 'max:255'])
                ->help('e.g. "Wait! Here is an amazing offer". Empty = a standard line.'),
            Field::text('popup_headline', 'Discount headline')->arabic()->showWhen('show_popup', '1')->rules(['nullable', 'string', 'max:255'])
                ->help('e.g. "EGP 150 OFF". Empty = made from the discount ("EGP 150 OFF", "10% OFF").'),
            Field::text('popup_description', 'Short description')->arabic()->showWhen('show_popup', '1')->rules(['nullable', 'string', 'max:255'])
                ->help('e.g. "For sitewide cruises, no min. spend". Empty = the minimum booking amount, or "No minimum spend".'),
            Field::text('popup_terms', 'Terms note (under the card)')->arabic()->showWhen('show_popup', '1')->rules(['nullable', 'string', 'max:500'])->wide(),

            Field::checkbox('is_active', 'Active')->default(true)->index(),
            Field::text('status_label', 'Status')->indexOnly(),
        ];
    }

    /** A weekly schedule needs its days. */
    public static function rules(?Model $record): array
    {
        $rules = parent::rules($record);
        $rules['recurring_days'][] = 'required_if:schedule_type,recurring_weekly';
        $rules['recurring_days.*'] = ['string', Rule::in(PromoCode::DAYS)];

        return $rules;
    }

    /** Only the chosen schedule's fields are kept; an empty code gets one; percent codes are in USD. */
    public static function fill(Model $record, Request $request): void
    {
        parent::fill($record, $request);

        if (blank($record->code)) {
            $record->code = PromoCode::generateCode();
        }
        if ($record->type === PromoType::Percent || ! $record->currency) {
            $record->currency = 'USD';
        }
        if ((float) $record->min_booking_amount <= 0) {
            $record->min_booking_amount = null;
        }
        if ($record->schedule_type === PromoSchedule::RecurringWeekly) {
            $record->starts_at = null;
            $record->ends_at = null;
            $record->recurring_days = array_values(array_intersect(PromoCode::DAYS, (array) $record->recurring_days));
        } else {
            $record->recurring_days = null;
            $record->daily_start_time = null;
            $record->daily_end_time = null;
            $record->valid_from = null;
            $record->valid_until = null;
        }
    }
}
