<?php

namespace App\Mail;

use App\Models\Booking;
use App\Models\BookingCabin;
use App\Models\BookingTraveller;
use App\Support\Bi;
use Illuminate\Support\Facades\Lang;

/**
 * The booking as both booking emails show it (resources/views/mail/partials/booking-details.blade.php),
 * in the current language: the Mailable has already switched to the guest's language (bookings.locale).
 */
final class BookingEmailData
{
    public const RELATIONS = ['sailing.cruise.ship', 'sailing.cruise.ports', 'cabinCategory', 'cabins.cabinCategory', 'cabins.travellers', 'travellers', 'promoCode'];

    public static function money(float|string|null $amount): string
    {
        return ((float) $amount < 0 ? '−' : '').config('cruise.currency_symbol').number_format(abs((float) $amount));
    }

    /**
     * A sailing code as guests read it. Codes made of the date and a number ("03112026-4" = 3 Nov 2026, sailing 4)
     * show as the date in the current language ("3 November 2026"); other codes ("RSD-270214") as they are.
     */
    public static function sailingLabel(string $code): string
    {
        if (preg_match('/^(\d{2})(\d{2})(\d{4})(?:-\d+)?$/', $code, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return \Illuminate\Support\Carbon::create((int) $m[3], (int) $m[2], (int) $m[1])->translatedFormat('j F Y');
        }

        return $code;
    }

    /** "3 adults + 1 child" in the current language. */
    public static function guests(array $counts): string
    {
        return collect($counts)->filter()
            ->map(fn ($n, $band) => trans_choice("site.guests.$band", $n, ['count' => $n]))
            ->join(__('site.guests.join'));
    }

    /**
     * @param  bool  $team  the team email: amounts in USD (what payments are recorded in); the guest email shows the
     *                      currency the guest booked in (bookings.display_currency, at the rate of the booking day)
     */
    public static function make(Booking $booking, bool $team = false): array
    {
        $money = $team ? static::money(...) : $booking->money(...);
        $sailing = $booking->sailing;
        $cruise = $sailing->cruise;
        $date = fn ($d) => $d->translatedFormat('l j F Y');
        $comma = Bi::isArabic() ? '، ' : ', ';
        $route = $cruise->ports->isNotEmpty()
            ? $cruise->ports->map->label()
            : collect($cruise->route ?? [])->map(fn ($p) => Bi::port($p));

        return [
            'reference' => $booking->reference,
            'cruise' => $cruise->tr('name'),
            'trip' => [
                __('emails.ship') => $cruise->ship->tr('name'),
                __('emails.sailing_code') => static::sailingLabel($sailing->code),
                __('emails.departs') => $date($sailing->departure_date).$comma.Bi::port($cruise->departure_port),
                __('emails.returns') => $date($sailing->return_date).$comma.Bi::port($cruise->arrival_port),
                __('emails.duration') => trans_choice('site.nights', $cruise->nights, ['count' => $cruise->nights]),
                __('emails.route') => $route->join(Bi::isArabic() ? ' ← ' : ' → '),
            ],
            'cabins' => static::cabins($booking, $money),
            'prices' => array_filter([
                __('emails.fare') => $money($booking->fare_total),
                // Port & departure taxes (Admin → Port taxes); none on bookings made while they were 0
                __('emails.fees') => (float) $booking->fees_total > 0 ? $money($booking->fees_total) : null,
                // Agent bookings: the fare is already the agent fare, so this is shown, not taken off again
                __('emails.agent_discount') => (float) $booking->agent_discount_total > 0
                    ? __('emails.agent_saved', ['amount' => $money($booking->agent_discount_total)])
                    : null,
                // Time-limited offers (step 26), in the booking's language
                ...collect($booking->price_snapshot['offers'] ?? [])->mapWithKeys(fn (array $o) => [
                    __('emails.offer', ['name' => (Bi::isArabic() && filled($o['nameAr'] ?? null)) ? $o['nameAr'] : $o['name']]) => $money(-$o['discount']),
                ])->all(),
                ($booking->promoCode ? __('emails.discount_code', ['code' => $booking->promoCode->code]) : __('emails.discount'))
                    => (float) $booking->discount_total > 0 ? $money(-$booking->discount_total) : null,
                // Given by the team after booking (step 46); total below is after it
                __('emails.admin_discount') => $booking->hasAdminDiscount() ? $money(-$booking->admin_discount_amount) : null,
            ]),
            'total' => $money($booking->grand_total),
            'tax_included' => (float) $booking->fees_total <= 0,
            'paid' => $money($booking->amount_paid),
            // Guest: total shown − paid shown, so it adds up in EGP (Booking::dueLabel())
            'due' => $team ? $money($booking->amountDue()) : $booking->dueLabel(),
            // Step 63: the deposit plan (deposit, remaining, balance due date), null on the full plan
            'deposit' => static::deposit($booking, $money, $team),
            // Guest email of an EGP booking: the booked currency only, never the rate or a USD amount (step 62), so
            // nothing differs from the guest's bank rate; the rate is shown in the admin panel only (Admin → Bookings)
            'prices_note' => $team || ! $booking->inDisplayCurrency()
                ? __('emails.prices_note')
                : __('emails.prices_note_display', ['currency' => Lang::has($name = "emails.currency_names.{$booking->display_currency}")
                    ? __($name) : $booking->display_currency]),
            // Team email, booked in EGP: the guest's amount at the top, next to the USD to collect; no rate (step 62)
            'guest_currency' => $team && $booking->inDisplayCurrency()
                ? __('emails.guest_currency', ['currency' => $booking->display_currency, 'total' => $booking->money($booking->grand_total)])
                : null,
            'guests' => static::guests($booking->guestCounts()),
            'contact' => ['email' => $booking->contact_email, 'phone' => trim($booking->contact_dial.' '.$booking->contact_phone)],
        ];
    }

    /**
     * Step 63: what the deposit plan asks for, in the email's money (guest: the booked currency, exactly as charged;
     * team: USD), or null on the full plan.
     *
     * @return array{percent: string, deposit: string, remaining: string, due: ?string, days: int}|null
     */
    private static function deposit(Booking $booking, callable $money, bool $team): ?array
    {
        if (! $booking->isDepositPlan()) {
            return null;
        }
        $days = (int) config('cruise.deposit.balance_days');

        return [
            'percent' => rtrim(rtrim(number_format((float) $booking->deposit_percentage, 2), '0'), '.'),
            'deposit' => $team ? $money($booking->deposit_amount) : $booking->chargeLabel((float) $booking->deposit_amount),
            'remaining' => $team ? $money($booking->amountDue()) : $booking->dueLabel(),
            'due' => $booking->balance_due_date
                ? __('emails.due_value', ['date' => $booking->balance_due_date->translatedFormat('j F Y'), 'days' => $days])
                : null,
            'days' => $days,
        ];
    }

    /**
     * Each cabin with its guests, its own fare and its travellers. Bookings saved before step 15 (no cabin rows)
     * show as one cabin holding every traveller.
     *
     * @return list<array{title: string, guests: string, fare: ?string, travellers: list<array>}>
     */
    private static function cabins(Booking $booking, callable $money): array
    {
        $traveller = fn (BookingTraveller $t) => [
            'name' => trim("{$t->first_name} {$t->last_name}"),
            'band' => __("site.bands.{$t->band->value}.label"),
            'nationality' => Bi::value('nationalities', $t->nationality),
            'dob' => $t->date_of_birth?->translatedFormat('j M Y'),
            'gender' => Bi::value('genders', ucfirst($t->gender->value)),
            'primary' => (bool) $t->is_primary,
        ];

        if ($booking->cabins->isEmpty()) {
            $cabin = $booking->cabinCategory;

            return [[
                'title' => Bi::isArabic() ? ($cabin->name_ar ?: $cabin->name_en) : $cabin->name_en,
                'guests' => static::guests($booking->guestCounts()),
                'fare' => null,
                'travellers' => $booking->travellers->map($traveller)->all(),
            ]];
        }

        $several = $booking->cabins->count() > 1;

        return $booking->cabins->map(fn (BookingCabin $c) => [
            'title' => ($several ? __('emails.cabin_n', ['n' => $c->position]).' · ' : '').$c->name(),
            'guests' => static::guests($c->guestCounts()),
            'fare' => $money((float) $c->fare_total + (float) $c->fees_total),
            'travellers' => $c->travellers->map($traveller)->all(),
        ])->all();
    }
}
