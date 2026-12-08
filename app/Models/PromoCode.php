<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\OfferAudience;
use App\Enums\PromoSchedule;
use App\Enums\PromoType;
use App\Models\Concerns\HasArabicCopy;
use App\Services\CurrencyService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A discount code (Admin → Pricing & offers → Promo codes), typed at the booking or claimed from the flash offer pop-up
 * (step 48, App\Services\FlashOfferService).
 *
 *   discount   percent of the fare after the offers, or a fixed amount in USD or EGP (EGP turned into USD at today's
 *              rate when the booking is priced: bookings are in USD)
 *   minimum    min_booking_amount (same currency): the fare after offers must reach it; empty / 0 = no minimum
 *   limits     max_uses (bookings in all) and max_uses_per_user (per account or contact email, cancelled not counted)
 *   stackable  off: not usable on a booking that already gets an automatic offer (Offer); offers can also refuse
 *              codes themselves (Offer::combinable)
 *   audience   all · b2c (everyone but signed-in agents) · b2b (agents)
 *   schedule   one_time (starts_at → ends_at, either may be empty) or recurring_weekly (recurring_days, from
 *              daily_start_time to daily_end_time, optionally between valid_from and valid_until). All in
 *              Africa/Cairo (TIMEZONE); a daily window ending at or before its start runs past midnight.
 *   pop-up     show_popup and its copy (popup_title, popup_headline, popup_description, popup_terms, en / ar)
 */
class PromoCode extends Model
{
    use HasArabicCopy;

    /** Every schedule is read in Cairo time, whatever the app's timezone. */
    public const TIMEZONE = 'Africa/Cairo';

    public const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    /** Text columns with an Arabic twin ({column}_ar), see HasArabicCopy. */
    public const TRANSLATABLE = ['label', 'popup_title', 'popup_headline', 'popup_description', 'popup_terms'];

    protected $fillable = [
        'code', 'type', 'value', 'currency', 'min_booking_amount', 'label', 'starts_at', 'ends_at', 'max_uses',
        'max_uses_per_user', 'stackable', 'target_audience', 'schedule_type', 'recurring_days', 'daily_start_time',
        'daily_end_time', 'valid_from', 'valid_until', 'show_popup', 'popup_title', 'popup_headline',
        'popup_description', 'popup_terms', 'is_active',
    ];

    protected $attributes = [
        'currency' => 'USD',
        'stackable' => true,
        'target_audience' => 'all',
        'schedule_type' => 'one_time',
        'show_popup' => false,
    ];

    protected function casts(): array
    {
        return [
            'type' => PromoType::class,
            'value' => 'decimal:2',
            'min_booking_amount' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'max_uses' => 'integer',
            'max_uses_per_user' => 'integer',
            'used_count' => 'integer',
            'stackable' => 'boolean',
            'target_audience' => OfferAudience::class,
            'schedule_type' => PromoSchedule::class,
            'recurring_days' => 'array',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'show_popup' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Codes are stored and matched in upper case, as the template does.
     */
    protected function setCodeAttribute(?string $value): void
    {
        $this->attributes['code'] = strtoupper(trim((string) $value));
    }

    /** A new unused code, e.g. "FLASH7KQ2MX". */
    public static function generateCode(string $prefix = 'FLASH'): string
    {
        do {
            $code = $prefix.strtoupper(Str::random(6));
        } while (preg_match('/[^A-Z0-9]/', $code) || static::where('code', $code)->exists());

        return $code;
    }

    /** The code as typed (any case), whether usable or not. */
    public static function lookup(?string $code): ?self
    {
        $code = strtoupper(trim((string) $code));

        return $code === '' ? null : static::where('code', $code)->first();
    }

    public static function findRedeemable(?string $code, ?User $user = null): ?self
    {
        $promo = static::lookup($code);

        return $promo && $promo->refusal($user) === null ? $promo : null;
    }

    public function isRedeemable(?CarbonInterface $at = null): bool
    {
        return $this->is_active && $this->windowAt($at) !== null && ! $this->usedUp();
    }

    public function usedUp(): bool
    {
        return $this->max_uses !== null && $this->used_count >= $this->max_uses;
    }

    /**
     * Why this visitor can't use the code now, as a key of site.booking.errors (null: they can). $email: the
     * booking's contact email, for the limit per guest of a visitor who isn't signed in.
     */
    public function refusal(?User $user = null, ?string $email = null, ?CarbonInterface $at = null): ?string
    {
        if (! $this->is_active || ! $this->isFor((bool) $user?->isAgent())) {
            return 'promo_unknown';
        }
        if ($this->windowAt($at) === null) {
            // A flash offer that ended (or a weekly one outside its hours); a code not started yet is unknown
            return $this->schedule_type === PromoSchedule::RecurringWeekly || $this->hasEnded($at) ? 'promo_expired' : 'promo_unknown';
        }
        if ($this->usedUp()) {
            return 'promo_used_up';
        }
        if ($this->max_uses_per_user && $this->usesBy($user, $email) >= $this->max_uses_per_user) {
            return 'promo_used_by_you';
        }

        return null;
    }

    public function isFor(bool $agent): bool
    {
        return match ($this->target_audience) {
            OfferAudience::Customers => ! $agent,
            OfferAudience::Agents => $agent,
            default => true,
        };
    }

    /** Bookings (not cancelled) made with this code by this account or contact email. */
    public function usesBy(?User $user, ?string $email = null): int
    {
        $email = $email ? strtolower(trim($email)) : null;
        if (! $user && ! $email) {
            return 0;
        }

        return Booking::where('promo_code_id', $this->id)
            ->where('status', '!=', BookingStatus::Cancelled->value)
            ->where(function ($q) use ($user, $email) {
                if ($user) {
                    $q->where('user_id', $user->id);
                }
                if ($email) {
                    $q->orWhere('contact_email', $email);
                }
            })
            ->count();
    }

    /* ---------------------------------------------------------------- Schedule (Africa/Cairo) */

    public function now(?CarbonInterface $at = null): Carbon
    {
        return Carbon::instance($at ?? now())->setTimezone(self::TIMEZONE);
    }

    /**
     * The window the code is in at $at, as [start, end] in Cairo time (either null when open-ended), or null when
     * it doesn't work then. One time: starts_at ≤ at ≤ ends_at. Weekly: a chosen day (from valid_from to valid_until,
     * both included), daily_start_time ≤ at < daily_end_time; yesterday's window counts when it runs past midnight.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}|null
     */
    public function windowAt(?CarbonInterface $at = null): ?array
    {
        $at = $this->now($at);

        if ($this->schedule_type !== PromoSchedule::RecurringWeekly) {
            $start = $this->starts_at?->copy()->setTimezone(self::TIMEZONE);
            $end = $this->ends_at?->copy()->setTimezone(self::TIMEZONE);

            return (! $start || $start->lte($at)) && (! $end || $end->gte($at)) ? [$start, $end] : null;
        }

        foreach ([0, -1] as $offset) {
            $window = $this->dailyWindow($at->copy()->startOfDay()->addDays($offset));
            if ($window && $at->gte($window[0]) && $at->lt($window[1])) {
                return $window;
            }
        }

        return null;
    }

    /** End of the current window (null: not running, or no end), for the countdown. */
    public function endsAtNow(?CarbonInterface $at = null): ?Carbon
    {
        return $this->windowAt($at)[1] ?? null;
    }

    /** The next window's start after $at (null: none within two weeks / ended), for the admin list. */
    public function nextStart(?CarbonInterface $at = null): ?Carbon
    {
        $at = $this->now($at);
        if ($this->schedule_type !== PromoSchedule::RecurringWeekly) {
            $start = $this->starts_at?->copy()->setTimezone(self::TIMEZONE);

            return $start && $start->gt($at) ? $start : null;
        }
        for ($i = 0; $i <= 14; $i++) {
            $window = $this->dailyWindow($at->copy()->startOfDay()->addDays($i));
            if ($window && $window[0]->gt($at)) {
                return $window[0];
            }
        }

        return null;
    }

    /** No window will open again. */
    public function hasEnded(?CarbonInterface $at = null): bool
    {
        $at = $this->now($at);
        if ($this->schedule_type === PromoSchedule::RecurringWeekly) {
            return $this->valid_until !== null && $this->windowAt($at) === null && $this->nextStart($at) === null
                && $this->valid_until->toDateString() < $at->toDateString();
        }

        return $this->ends_at !== null && $this->ends_at->lt($at);
    }

    /** The weekly window starting on $day (Cairo midnight), or null when the code doesn't run that day. */
    private function dailyWindow(Carbon $day): ?array
    {
        $days = array_map('strtolower', (array) $this->recurring_days);
        if (! $days || ! $this->daily_start_time || ! $this->daily_end_time
            || ! in_array(strtolower($day->englishDayOfWeek), $days, true)
            || ($this->valid_from && $day->toDateString() < $this->valid_from->toDateString())
            || ($this->valid_until && $day->toDateString() > $this->valid_until->toDateString())) {
            return null;
        }

        $start = $day->copy()->setTimeFromTimeString($this->daily_start_time);
        $end = $day->copy()->setTimeFromTimeString($this->daily_end_time);
        if ($end->lte($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    /* ---------------------------------------------------------------- Amounts (bookings are in USD) */

    /** An amount of the code's currency in USD at today's rate (USD: as is). */
    public function toUsd(float $amount): float
    {
        if ($this->currency === CurrencyService::BASE || ! $this->currency) {
            return $amount;
        }
        $rate = app(CurrencyService::class)->rate($this->currency);

        return $rate > 0 ? round($amount / $rate, 2) : $amount;
    }

    /** The fixed discount in USD (percent codes: their percent). */
    public function valueUsd(): float
    {
        return $this->type === PromoType::Fixed ? $this->toUsd((float) $this->value) : (float) $this->value;
    }

    /** The minimum fare in USD (0: none). */
    public function minimumUsd(): float
    {
        return (float) $this->min_booking_amount > 0 ? $this->toUsd((float) $this->min_booking_amount) : 0.0;
    }

    public function meetsMinimum(float $fareUsd): bool
    {
        return $fareUsd + 0.005 >= $this->minimumUsd();
    }

    /**
     * What the page scripts need to price it (POST /booking/promo, the flash pop-up's claim, SC.quoteRooms):
     * value and minAmount in USD, and the end of the current window (ISO 8601, null: none).
     */
    public function toScript(?CarbonInterface $at = null): array
    {
        return [
            'code' => $this->code,
            'type' => $this->type->value,
            'value' => $this->valueUsd(),
            'label' => $this->tr('label'),
            'minAmount' => $this->minimumUsd(),
            'stackable' => $this->stackable,
            'flash' => $this->show_popup || $this->schedule_type === PromoSchedule::RecurringWeekly,
            'endsAt' => $this->endsAtNow($at)?->toIso8601String(),
        ];
    }

    /** Kept on the booking (price_snapshot.promo): what was given, in the code's own terms and in USD. */
    public function snapshot(): array
    {
        return [
            'code' => $this->code,
            'type' => $this->type->value,
            'value' => (float) $this->value,
            'currency' => $this->currency ?: CurrencyService::BASE,
            'valueUsd' => $this->valueUsd(),
            'label' => $this->label,
            'flash' => $this->show_popup || $this->schedule_type === PromoSchedule::RecurringWeekly,
        ];
    }

    /* ---------------------------------------------------------------- Admin list */

    /** "10%", "$50", "EGP 150". */
    public function getDiscountLabelAttribute(): string
    {
        $number = rtrim(rtrim(number_format((float) $this->value, 2), '0'), '.');

        return match (true) {
            $this->type === PromoType::Percent => $number.'%',
            $this->currency === 'EGP' => 'EGP '.$number,
            default => '$'.$number,
        };
    }

    /** "Mon, Thu 18:00–20:00", "12 Dec 18:00 → 14 Dec 23:59", "Always". */
    public function getScheduleLabelAttribute(): string
    {
        if ($this->schedule_type === PromoSchedule::RecurringWeekly) {
            $days = collect(self::DAYS)->filter(fn ($d) => in_array($d, (array) $this->recurring_days, true))
                ->map(fn ($d) => ucfirst(substr($d, 0, 3)))->implode(', ');

            return trim("Weekly $days {$this->daily_start_time}–{$this->daily_end_time}");
        }
        $f = fn (?Carbon $d) => $d?->copy()->setTimezone(self::TIMEZONE)->format('j M Y H:i');

        return match (true) {
            $this->starts_at && $this->ends_at => $f($this->starts_at).' → '.$f($this->ends_at),
            (bool) $this->starts_at => 'From '.$f($this->starts_at),
            (bool) $this->ends_at => 'Until '.$f($this->ends_at),
            default => 'Always',
        };
    }

    /** Live now / Next: Mon 8 Dec 18:00 / Scheduled / Ended / Used up / Off. */
    public function getStatusLabelAttribute(): string
    {
        if (! $this->is_active) {
            return 'Off';
        }
        if ($this->usedUp()) {
            return 'Used up';
        }
        if ($window = $this->windowAt()) {
            return 'Live now'.($window[1] ? ' (until '.$window[1]->format('D H:i').')' : '');
        }
        if ($this->hasEnded()) {
            return 'Ended';
        }
        $next = $this->nextStart();

        return $next ? 'Next: '.$next->format('D j M H:i') : 'Scheduled';
    }
}
