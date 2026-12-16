<?php

namespace App\Http\Requests;

use App\Enums\TravellerBand;
use App\Models\AgeBand;
use App\Models\CabinCategory;
use App\Models\PromoCode;
use App\Models\Sailing;
use App\Models\SailingCabinPrice;
use App\Services\AgeBandValidator;
use App\Services\OfferService;
use App\Services\PricingService;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * "Confirm booking" (booking.js). Re-checks on the server everything the template checks in the
 * browser (details.js guest limits, booking.js traveller and contact rules) plus availability.
 *
 * Payload (step 15): one or more cabins on the same sailing, each with its own guests and travellers:
 *
 *   { sailing, cabins: [ { cabin: "balcony", guests: {adult, child, infant}, travellers: {"adult-1": {...}} }, … ],
 *     contact: {email, dial, phone}, promoCode, agreed }
 *
 * The one-cabin payload of earlier versions ({ cabin, guests, travellers }) is still accepted and read as
 * a booking with one cabin, so a browser running a cached old booking.js can still book.
 */
class ConfirmBookingRequest extends FormRequest
{
    public const NAME_PATTERN = "/^[\p{L}][\p{L}\s'’\-]{0,48}$/u";

    // Traveller names go on the cruise manifest as in the passport: English letters only (same rule in booking.js NAME)
    public const TRAVELLER_NAME_PATTERN = "/^[A-Za-z][A-Za-z '’\-]{0,48}$/u";

    public ?Sailing $sailing = null;

    public ?PromoCode $promo = null;

    /** @var list<array{price: SailingCabinPrice, guests: array{adult: int, child: int, infant: int}, travellers: array}> */
    public array $cabins = [];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('cabins') && $this->has('cabin')) {
            $this->merge(['cabins' => [[
                'cabin' => $this->input('cabin'),
                'guests' => $this->input('guests'),
                'travellers' => $this->input('travellers'),
            ]]]);
        }
    }

    public function rules(): array
    {
        $max = (int) config('cruise.max_cabin_guests');

        return [
            'sailing' => ['required', 'string', 'max:20'],
            'cabins' => ['required', 'array', 'min:1', 'max:'.config('cruise.max_cabins_per_booking')],
            'cabins.*.cabin' => ['required', 'string', 'max:40'],
            'cabins.*.guests' => ['required', 'array'],
            // "at least one adult in every cabin" is checked after, with a clearer message
            'cabins.*.guests.adult' => ['required', 'integer', 'min:0', "max:$max"],
            'cabins.*.guests.child' => ['required', 'integer', 'min:0', "max:$max"],
            'cabins.*.guests.infant' => ['required', 'integer', 'min:0', "max:$max"],
            'cabins.*.travellers' => ['required', 'array'],
            'cabins.*.travellers.*.first' => ['required', 'string', 'regex:'.self::TRAVELLER_NAME_PATTERN],
            'cabins.*.travellers.*.last' => ['required', 'string', 'regex:'.self::TRAVELLER_NAME_PATTERN],
            'cabins.*.travellers.*.dob' => ['required', 'date_format:Y-m-d'],
            'cabins.*.travellers.*.gender' => ['required', Rule::in(['Male', 'Female', 'male', 'female'])],
            'cabins.*.travellers.*.nationality' => ['required', Rule::in(config('cruise.nationalities'))],
            'contact' => ['required', 'array'],
            'contact.email' => ['required', 'string', 'email:rfc,strict', 'max:255'],
            'contact.dial' => ['required', Rule::in(array_column(config('cruise.dial_codes'), 0))],
            'contact.phone' => ['required', 'string', 'max:20'],
            'promoCode' => ['nullable', 'string', 'max:40'],
            // Step 63: "deposit" (15% now) or "full"; the deposit only on sailings more than 90 days away (after())
            'paymentPlan' => ['nullable', Rule::in(['full', 'deposit'])],
            'agreed' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        // In the visitor's language (lang/{en,ar}/site.php → booking.errors)
        $e = fn (string $key, array $r = []) => __("site.booking.errors.$key", $r);

        return [
            'cabins.required' => $e('choose_cabin'),
            'cabins.max' => $e('too_many_cabins', ['max' => config('cruise.max_cabins_per_booking')]),
            'cabins.*.travellers.*.first.*' => $e('first_each'),
            'cabins.*.travellers.*.last.*' => $e('last_each'),
            'cabins.*.travellers.*.dob.*' => $e('dob_each'),
            'cabins.*.travellers.*.gender.*' => $e('gender_each'),
            'cabins.*.travellers.*.nationality.*' => $e('nationality_each'),
            'contact.email.*' => $e('email_invalid'),
            'contact.dial.*' => $e('dial'),
            'contact.phone.*' => $e('phone_required'),
            'agreed.accepted' => $e('agree'),
        ];
    }

    /** The guest chose to pay the deposit now (step 63). */
    public function wantsDeposit(): bool
    {
        return $this->input('paymentPlan') === 'deposit';
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkBooking($validator)];
    }

    private function checkBooking(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        // Closed, cancelled, inside the booking cutoff (step 59: from 00:00 Cairo time the day before it departs),
        // departed, unknown, or its cruise is hidden / deleted: refused before anything else, whatever link or saved
        // page the request came from
        $this->sailing = Sailing::with('cruise')->where('code', $this->input('sailing'))->first();
        if ($refusal = Sailing::bookingRefusal($this->sailing)) {
            $this->sailing = null;
            $validator->errors()->add('sailing', __('site.booking.errors.'.$refusal));

            return;
        }

        // Step 63: the deposit plan is offered on sailings departing more than 90 days from today (Cairo) only
        $plans = app(\App\Services\DepositPlan::class);
        if ($this->wantsDeposit() && ! $plans->isEligible($this->sailing->departure_date)) {
            $validator->errors()->add('paymentPlan', __('site.booking.errors.deposit_not_available', ['days' => $plans->minDays()]));

            return;
        }

        $several = count($this->input('cabins')) > 1;
        foreach (array_values($this->input('cabins')) as $i => $row) {
            $this->checkCabin($validator, $i, $row, $several);
        }

        if ($error = PhoneNumber::error($this->input('contact.dial'), $this->input('contact.phone'))) {
            $validator->errors()->add('contact.phone', $error);
        }

        if ($this->filled('promoCode')) {
            $this->checkPromo($validator);
        }
    }

    /**
     * The code exists, is running now (its one-time period or weekly hours, Cairo time: a flash offer may have
     * ended while the guest was filling in the form), is for this visitor (customers / agents), has uses left (in all
     * and for this guest), and fits this booking: its cruises / sailings / lengths / ports / cabin types (step 58),
     * every offer that takes something off allows a promo code, the code
     * stacks with offers if any does, and the fare reaches its minimum (PricingService::quoteBooking(), checked again
     * when the booking is saved).
     */
    private function checkPromo(Validator $validator): void
    {
        $promo = PromoCode::lookup($this->input('promoCode'));
        $refusal = $promo ? $promo->refusal($this->user('web'), $this->input('contact.email')) : 'promo_invalid';
        if ($refusal) {
            $validator->errors()->add('promoCode', __('site.booking.errors.'.($refusal === 'promo_unknown' ? 'promo_invalid' : $refusal)));

            return;
        }
        $this->promo = $promo;
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $offers = app(OfferService::class)->forSailing($this->sailing, $this->user('web'));
        $quote = app(PricingService::class)->quoteBooking($this->cabins, $promo, $offers, $this->sailing->departure_date);
        if ($quote['promoNotApplicable']) {
            // Step 58: the code is for other cruises / sailing dates / lengths / ports / cabin types
            $validator->errors()->add('promoCode', self::notApplicableMessage($promo, $quote['promoNotApplicable']));
        } elseif ($quote['promoBlocked']) {
            // An offer used by this booking (Admin → Offers, "Can be combined with promo codes" off), or a code that
            // doesn't stack with offers
            $validator->errors()->add('promoCode', __('site.booking.errors.promo_not_combinable'));
        } elseif ($quote['promoBelowMinimum']) {
            $validator->errors()->add('promoCode', self::minimumMessage($promo));
        }
    }

    /**
     * Step 58: "This promo code is not valid for the selected cruise or sailing date. It works on: 7 nights · from
     * Jeddah." ($reason: promo_not_for_sailing or promo_not_for_cabin, PromoCode::conditionsRefusal()).
     */
    public static function notApplicableMessage(PromoCode $promo, string $reason): string
    {
        $where = $promo->conditionsSummary();

        return __('site.booking.errors.'.$reason).($where ? ' '.__('site.booking.errors.promo_valid_on', ['where' => $where]) : '');
    }

    /** "This code needs a booking of at least EGP 5,000 (cruise fare after offers)." */
    public static function minimumMessage(PromoCode $promo): string
    {
        $currency = app(\App\Services\CurrencyService::class);

        return __('site.booking.errors.promo_minimum', ['amount' => $currency->format((float) $promo->min_booking_amount, $promo->currency ?: 'USD', 1.0)]);
    }

    /**
     * One cabin: on this ship and priced on this sailing, not sold out, at least one adult (also for any infant),
     * everyone (infants included) within the cabin's limit, and the travellers of exactly its guest slots.
     * With several cabins, messages start with "Cabin 2: …".
     */
    private function checkCabin(Validator $validator, int $i, array $row, bool $several): void
    {
        $key = "cabins.$i";
        $say = fn (string $message) => $several ? __('site.booking.errors.in_cabin', ['n' => $i + 1, 'error' => $message]) : $message;

        $cabin = CabinCategory::where('ship_id', $this->sailing->cruise->ship_id)->where('slug', $row['cabin'])->first();
        $price = $cabin ? $this->sailing->cabinPrices()->with('cabinCategory')->where('cabin_category_id', $cabin->id)->first() : null;
        if (! $price) {
            $validator->errors()->add("$key.cabin", $say(__('site.booking.errors.choose_cabin')));

            return;
        }
        $cabinName = app()->getLocale() === 'ar' ? ($cabin->name_ar ?: $cabin->name_en) : $cabin->name_en;
        if ($price->is_sold_out) {
            $validator->errors()->add("$key.cabin", $say(__('site.booking.errors.cabin_sold_out', ['cabin' => $cabinName])));

            return;
        }

        $guests = [
            'adult' => (int) ($row['guests']['adult'] ?? 0),
            'child' => (int) ($row['guests']['child'] ?? 0),
            'infant' => (int) ($row['guests']['infant'] ?? 0),
        ];
        // Same rules as SC.guestError() in core.js: an adult in every cabin (and so with every infant), and
        // adults + children + infants together within the cabin's limit
        if ($guests['adult'] < 1) {
            $validator->errors()->add("$key.guests", $say(__(match (true) {
                $guests['infant'] > 0 => 'site.booking.errors.infant_needs_adult',
                $several => 'site.booking.errors.adult_per_cabin',
                default => 'site.booking.errors.adult_required',
            })));
        }
        $total = array_sum($guests);
        if ($total > $cabin->capacity()) {
            $validator->errors()->add("$key.guests", $say(__('site.booking.errors.cabin_too_small', ['cabin' => $cabinName, 'max' => $cabin->capacity(), 'count' => $total])));
        }

        $travellers = (array) ($row['travellers'] ?? []);
        if ($this->checkTravellers($validator, $key, $guests, $travellers, $say)) {
            $this->cabins[] = ['price' => $price, 'guests' => $guests, 'travellers' => $travellers];
        }
    }

    /**
     * Travellers must be exactly the cabin's slots (adult-1, adult-2, child-1, …) and each
     * date of birth must fit its age band on the departure date.
     */
    private function checkTravellers(Validator $validator, string $key, array $guests, array $travellers, \Closure $say): bool
    {
        $expected = [];
        foreach (TravellerBand::cases() as $band) {
            for ($n = 1; $n <= $guests[$band->value]; $n++) {
                $expected[] = "{$band->value}-{$n}";
            }
        }

        $given = array_keys($travellers);
        sort($given);
        $sorted = $expected;
        sort($sorted);
        if ($given !== $sorted) {
            $validator->errors()->add("$key.travellers", $say(__('site.booking.errors.travellers')));

            return false;
        }

        $ages = app(AgeBandValidator::class);
        // "Adult 1", "رضيع 1": band labels from Admin → Age bands, in the visitor's language
        $labels = AgeBand::all()->mapWithKeys(fn (AgeBand $b) => [$b->key->value => $b->tr('label')]);
        $ok = true;
        foreach ($expected as $slot) {
            [$band, $n] = explode('-', $slot);
            $error = $ages->check(TravellerBand::from($band), $travellers[$slot]['dob'] ?? null, $this->sailing->departure_date);
            if ($error) {
                $ok = false;
                $validator->errors()->add("$key.travellers.$slot.dob", $say(__('site.booking.errors.traveller', ['traveller' => ($labels[$band] ?? ucfirst($band))." $n", 'error' => $error])));
            }
        }

        return $ok;
    }

    /** Phone number as the template normalises it (no spaces, dashes or leading zeros). */
    public function normalisedPhone(): string
    {
        return PhoneNumber::normalise($this->input('contact.phone'));
    }
}
