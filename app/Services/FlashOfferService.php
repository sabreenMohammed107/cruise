<?php

namespace App\Services;

use App\Enums\PromoType;
use App\Models\PromoCode;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Flash promo codes / happy hours (step 48): the promo code whose pop-up the website shows right now.
 *
 *   current()  an active code with "Show the pop-up" on, running now (its one-time period or weekly hours, Cairo
 *              time: PromoCode::windowAt()), for this visitor (everyone / customers and guests / agents) and with uses
 *              left. Several: the one ending first (open-ended last), then the newest.
 *   popup()    what resources/views/partials/flash-offer.blade.php shows: the copy in the visitor's language (standard
 *              lines when the admin left one empty), the window's end for the countdown, the server's clock. A code
 *              limited to some cruises (step 58) says where it works: in the standard description, or on its own
 *              line ("scope") under the admin's description.
 *   claim()    "Claim" (POST /flash-offer/claim): the code is kept in the session (CLAIMED), the booking page applies it.
 */
class FlashOfferService
{
    public const CLAIMED = 'flash_promo';

    /** Per request: the layout and ScDataPresenter both ask. */
    private array $current = [];

    public function __construct(private CurrencyService $currency) {}

    public function current(?User $user): ?PromoCode
    {
        $key = $user?->id ?? 0;
        if (array_key_exists($key, $this->current)) {
            return $this->current[$key];
        }
        $agent = (bool) $user?->isAgent();
        $now = now();

        return $this->current[$key] = PromoCode::where('is_active', true)->where('show_popup', true)->latest('id')->get()
            ->filter(fn (PromoCode $p) => $p->isFor($agent) && $p->isRedeemable($now))
            ->sortBy(fn (PromoCode $p) => $p->endsAtNow($now)?->getTimestamp() ?? PHP_INT_MAX)
            ->first();
    }

    /** The pop-up's content, or null when no flash offer runs for this visitor. */
    public function popup(?User $user): ?array
    {
        $promo = $this->current($user);
        if (! $promo) {
            return null;
        }
        $ends = $promo->endsAtNow();
        // Step 58: where a limited code works ("Red Sea Discovery · 7 nights · from Jeddah"): in the standard
        // description, or its own line under the admin's description
        $where = $promo->conditionsSummary();
        $description = $promo->tr('popup_description');

        return [
            'id' => $promo->id,
            'code' => $promo->code,
            'title' => $promo->tr('popup_title') ?: __('site.flash.default_title'),
            'headline' => $promo->tr('popup_headline') ?: $this->headline($promo),
            'description' => $description ?: $this->minimumLine($promo, $where),
            'scope' => $description && $where ? __('site.flash.valid_on', ['where' => $where]) : null,
            'terms' => $promo->tr('popup_terms'),
            // The countdown runs to the end of this window; the page corrects its own clock with serverNow
            'endsAt' => $ends?->toIso8601String(),
            'endsAtMs' => $ends ? $ends->getTimestamp() * 1000 : null,
            'serverNowMs' => (int) round(microtime(true) * 1000),
            'claimed' => session(self::CLAIMED) === $promo->code,
        ];
    }

    /** Keeps the code in the session; null when it isn't (or no longer) a flash offer for this visitor. */
    public function claim(?User $user, string $code): ?PromoCode
    {
        $promo = $this->current($user);
        if (! $promo || $promo->code !== strtoupper(trim($code))) {
            return null;
        }
        session([self::CLAIMED => $promo->code]);

        return $promo;
    }

    /** The claimed code, while it still works for this visitor (SC_DATA.flashPromo on the booking pages). */
    public function claimed(?User $user): ?PromoCode
    {
        $code = session(self::CLAIMED);
        $promo = $code ? PromoCode::findRedeemable($code, $user) : null;
        if ($code && ! $promo) {
            session()->forget(self::CLAIMED);
        }

        return $promo;
    }

    /** "EGP 150 OFF" / "خصم 150 جنيه مصري" / "10% OFF". */
    private function headline(PromoCode $promo): string
    {
        if ($promo->type === PromoType::Percent) {
            return __('site.flash.percent_off', ['value' => rtrim(rtrim(number_format((float) $promo->value, 2), '0'), '.')]);
        }

        return __('site.flash.amount_off', ['amount' => $this->currency->format((float) $promo->value, $promo->currency ?: 'USD', 1.0)]);
    }

    /** "On all cruises, no minimum spend"; a limited code (step 58): "Only on 7 nights · from Jeddah, no minimum spend". */
    private function minimumLine(PromoCode $promo, ?string $where = null): string
    {
        $scoped = $where ? 'scoped_' : '';

        return (float) $promo->min_booking_amount > 0
            ? __("site.flash.{$scoped}min_spend", ['where' => $where, 'amount' => $this->currency->format((float) $promo->min_booking_amount, $promo->currency ?: 'USD', 1.0)])
            : __("site.flash.{$scoped}no_min_spend", ['where' => $where]);
    }

    /** Seconds left in the current window (null: no end), for tests and logs. */
    public static function secondsLeft(PromoCode $promo, ?Carbon $at = null): ?int
    {
        $ends = $promo->endsAtNow($at);

        return $ends ? max(0, $ends->getTimestamp() - ($at ?? now())->getTimestamp()) : null;
    }
}
