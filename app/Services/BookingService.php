<?php

namespace App\Services;

use App\Support\TestAccounts;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\SailingStatus;
use App\Exceptions\BookingsPausedException;
use App\Mail\BookingConfirmed;
use App\Mail\NewBookingForTeam;
use App\Models\Booking;
use App\Models\BookingCabin;
use App\Models\Offer;
use App\Models\PromoCode;
use App\Models\Sailing;
use App\Models\SailingCabinPrice;
use App\Models\User;
use App\Support\BookingPause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Creates bookings. A booking is confirmed as soon as the guest submits it; the guest then pays online through
 * EasyKash when it is set up (step 63, App\Services\OnlinePayments), or the team arranges payment offline.
 * Step 63: on sailings more than 90 days away the guest may choose to pay a 15% deposit first (App\Services\DepositPlan).
 */
class BookingService
{
    public function __construct(
        private PricingService $pricing,
        private CurrencyService $currency,
        private AgentPricing $agents,
        private GuestAccounts $guestAccounts,
        private OfferService $offers,
        private StaffNotifier $staffNotifier,
        private DepositPlan $depositPlan,
    ) {}

    /**
     * A booking of one or more cabins on the same sailing (step 15).
     *
     * @param  list<array{price: SailingCabinPrice, guests: array{adult: int, child: int, infant: int}, travellers: array<string, array>}>  $cabins
     *         travellers of each cabin keyed "adult-1", "child-2", … within that cabin
     * @param  array{email: string, dial: string, phone: string}  $contact
     * @param  bool  $deposit  the guest chose the deposit plan (step 63): refused when the sailing is 90 days away or
     *                         less (counted again here, Cairo time)
     *
     * @throws BookingsPausedException while bookings are paused (Admin → Cruises, App\Support\BookingPause), for the
     *         whole site or for this sailing's cruise: every caller (booking page, chat, anything added later) is
     *         refused here, whatever its route
     */
    public function confirm(array $cabins, array $contact, ?PromoCode $promo = null, ?User $user = null, bool $deposit = false): Booking
    {
        $booking = DB::transaction(function () use ($cabins, $contact, $promo, $user, $deposit) {
            // Read again from the database (not the request's loaded settings): a pause saved since the request
            // started still stops this booking
            if (BookingPause::activeFresh()) {
                throw new BookingsPausedException;
            }

            // The sailing again, locked: closed, cancelled or archived since the request was validated → refused.
            // Locked first (before the cabin rows), so an admin closing it waits for this booking or wins outright.
            $sailing = $this->ensureBookable(array_map(fn ($c) => $c['price']->sailing_id, $cabins));
            // This cruise paused on its own (Admin → Cruises; Cruise::isBookingAvailable()), read with the sailing above
            if ($sailing->cruise->is_booking_paused) {
                throw new BookingsPausedException(BookingPause::SCOPE_CRUISE);
            }

            // Offers read again and locked (one may have ended or been used up since the page was shown)
            $offers = $this->offers->forSailing($sailing, $user, lock: true);

            // Lock the sailing × cabin rows so two guests can't take the last cabin at the same time.
            $ids = array_values(array_unique(array_map(fn ($c) => $c['price']->id, $cabins)));
            $locked = SailingCabinPrice::with(['sailing.cruise', 'cabinCategory'])->lockForUpdate()->findMany($ids)->keyBy('id');
            $cabins = array_map(fn ($c) => ['price' => $locked[$c['price']->id]] + $c, array_values($cabins));

            // The same cabin type may be booked more than once in one go
            foreach (array_count_values(array_map(fn ($c) => $c['price']->id, $cabins)) as $priceId => $wanted) {
                $this->ensureAvailable($locked[$priceId], $wanted);
            }

            // A signed-in agent pays their type's agent rate of each cabin (the same prices ScDataPresenter showed them)
            $agent = $this->agents->appliesTo($user) ? $user : null;
            if ($agent) {
                $cabins = array_map(fn ($c) => $c + ['agentPercent' => $this->agents->percentFor($c['price'], $user)], $cabins);
            }

            // The promo code again, locked: its flash window may have ended, or its last use been taken, since the
            // request was checked (step 48). The guest is told and sees the price without it.
            if ($promo) {
                $promo = PromoCode::lockForUpdate()->find($promo->id);
                $refusal = $promo ? $promo->refusal($user, $contact['email']) : 'promo_invalid';
                if ($refusal) {
                    throw ValidationException::withMessages(['promoCode' => __('site.booking.errors.'.($refusal === 'promo_unknown' ? 'promo_invalid' : $refusal))]);
                }
            }

            $quote = $this->pricing->quoteBooking($cabins, $promo, $offers, $sailing->departure_date, $agent);
            // Step 58: a code for other cruises / sailings / cabin types (its conditions may have changed since)
            if ($quote['promoNotApplicable']) {
                throw ValidationException::withMessages(['promoCode' => \App\Http\Requests\ConfirmBookingRequest::notApplicableMessage($promo, $quote['promoNotApplicable'])]);
            }
            // An offer that can't be combined with a promo code started after the request was checked
            if ($quote['promoBlocked']) {
                throw ValidationException::withMessages(['promoCode' => __('site.booking.errors.promo_not_combinable')]);
            }
            // At the agent rate the fare may fall below the code's minimum
            if ($quote['promoBelowMinimum']) {
                throw ValidationException::withMessages(['promoCode' => \App\Http\Requests\ConfirmBookingRequest::minimumMessage($promo)]);
            }
            // Step 63: the deposit only on a sailing more than 90 days away (it may have become 90 at midnight, Cairo)
            if ($deposit && ! $this->depositPlan->isEligible($sailing->departure_date)) {
                throw ValidationException::withMessages(['paymentPlan' => __('site.booking.errors.deposit_not_available', ['days' => $this->depositPlan->minDays()])]);
            }
            $first = $cabins[0]['price'];
            $sum = fn (string $band) => array_sum(array_map(fn ($c) => $c['guests'][$band], $cabins));

            $booking = Booking::create([
                'reference' => Booking::generateReference($first->sailing->departure_date),
                'user_id' => $user?->id,
                // Agent booking (Admin → Bookings, channel "Agents"): who, and their type at booking time
                'agent_id' => $agent?->id,
                'agent_tier_id' => $agent?->agent_tier_id,
                'sailing_id' => $first->sailing_id,
                // first cabin and guest totals, for lists and exports
                'cabin_category_id' => $first->cabin_category_id,
                'promo_code_id' => $promo?->id,
                'status' => BookingStatus::Confirmed,
                'payment_status' => PaymentStatus::Unpaid,
                'adults' => $sum('adult'),
                'children' => $sum('child'),
                'infants' => $sum('infant'),
                'contact_email' => strtolower($contact['email']),
                'contact_dial' => $contact['dial'],
                'contact_phone' => $contact['phone'],
                'fare_total' => $quote['fare'],
                'fees_total' => $quote['fees'],
                'discount_total' => $quote['discount'],
                'offer_discount_total' => $quote['offerDiscount'],
                'agent_discount_total' => $quote['agent']['saving'] ?? 0,
                'grand_total' => $quote['total'],
                'currency' => config('cruise.currency'),
                // What the guest saw (header USD / EGP switch), at today's rate: the voucher and guest email keep it
                'display_currency' => $this->currency->active(),
                'exchange_rate' => $this->currency->rate(),
                // Website language at booking time (sc_lang cookie): the booking emails are written in it
                'locale' => app()->getLocale(),
                'price_snapshot' => $quote,
                'confirmed_at' => now(),
                // Held this long: cancelled automatically if nothing is paid by then (App\Services\UnpaidBookings)
                'hold_until' => ($hours = (int) config('cruise.hold_hours')) > 0 ? now()->addHours($hours) : null,
            ] + $this->depositPlan->columns($deposit, (float) $quote['total'], $sailing->departure_date));

            // Traveller slots run on across cabins (adult-1, adult-2 in cabin 1, adult-3 in cabin 2, …)
            $next = ['adult' => 0, 'child' => 0, 'infant' => 0];
            foreach ($cabins as $i => $cabin) {
                $part = $quote['cabins'][$i];
                $row = $booking->cabins()->create([
                    'position' => $i + 1,
                    'cabin_category_id' => $cabin['price']->cabin_category_id,
                    'adults' => $cabin['guests']['adult'],
                    'children' => $cabin['guests']['child'],
                    'infants' => $cabin['guests']['infant'],
                    'fare_total' => $part['fare'],
                    'fees_total' => $part['fees'],
                    'price_snapshot' => $part,
                ]);

                foreach ($this->inSlotOrder($cabin['travellers']) as $key => $t) {
                    [$band] = explode('-', $key);
                    $booking->travellers()->create([
                        'booking_cabin_id' => $row->id,
                        'band' => $band,
                        'slot' => ++$next[$band],
                        'is_primary' => $i === 0 && $key === 'adult-1',
                        'first_name' => trim($t['first']),
                        'last_name' => trim($t['last']),
                        'date_of_birth' => $t['dob'],
                        'gender' => strtolower($t['gender']),
                        'nationality' => $t['nationality'],
                    ]);
                }
            }

            $promo?->increment('used_count');
            // Each offer used counts one booking towards its "maximum bookings"
            if ($used = array_column($quote['offers'], 'id')) {
                Offer::whereKey($used)->increment('used_count');
                // An offer may now be used up: the cached cruise list in SC_DATA must not show it any more
                \App\Support\ScDataPresenter::forgetCache();
            }

            return $booking;
        });

        // Booked without signing in: an account for a new email, its sign-in details in the booking email
        $password = $user ? null : $this->makeGuestAccount($booking);

        $this->sendEmails($booking, $password);
        // The bell in the admin panel, for the staff who assign bookings (never stops the booking: StaffNotifier)
        $this->staffNotifier->newBooking($booking);

        return $booking;
    }

    /**
     * The temporary password of the account made for this guest booking, or null (switched off, the email already has
     * an account, or it failed). Never stops the booking: it is already saved, and a failure is only reported.
     */
    private function makeGuestAccount(Booking $booking): ?string
    {
        if (! config('cruise.guest_accounts')) {
            return null;
        }

        try {
            return $this->guestAccounts->createFor($booking)[1] ?? null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** adult-1, adult-2, child-1, infant-1 … whatever order the browser sent them in. */
    private function inSlotOrder(array $travellers): array
    {
        $order = ['adult' => 1, 'child' => 2, 'infant' => 3];
        uksort($travellers, function ($a, $b) use ($order) {
            [$ba, $na] = explode('-', $a);
            [$bb, $nb] = explode('-', $b);

            return [$order[$ba] ?? 9, (int) $na] <=> [$order[$bb] ?? 9, (int) $nb];
        });

        return $travellers;
    }

    /**
     * Every cabin is on one sailing, and that sailing can still be booked (Sailing::isBookable).
     *
     * @param  list<int>  $sailingIds
     */
    private function ensureBookable(array $sailingIds): Sailing
    {
        $sailingIds = array_values(array_unique($sailingIds));
        $sailing = count($sailingIds) === 1 ? Sailing::with('cruise')->lockForUpdate()->find($sailingIds[0]) : null;

        // Step 59: "closed 24 hours before departure" when only the booking cutoff stands in the way (it may have
        // passed midnight in Cairo since the request was checked)
        if ($refusal = Sailing::bookingRefusal($sailing)) {
            throw ValidationException::withMessages([
                'sailing' => __('site.booking.errors.'.$refusal),
            ]);
        }

        return $sailing;
    }

    /**
     * Sold-out flag and, when the admin set one, the number of cabins left for this sailing:
     * cabins of this type already booked (confirmed) + the ones wanted now must fit.
     */
    private function ensureAvailable(SailingCabinPrice $price, int $wanted = 1): void
    {
        $taken = $price->capacity === null ? 0 : BookingCabin::where('cabin_category_id', $price->cabin_category_id)
            ->whereHas('booking', fn ($q) => $q->where('sailing_id', $price->sailing_id)->where('status', BookingStatus::Confirmed))
            ->count();

        if ($price->is_sold_out || ($price->capacity !== null && $taken + $wanted > $price->capacity)) {
            throw ValidationException::withMessages([
                'cabins' => __('site.booking.errors.cabin_just_sold_out'),
            ]);
        }
    }

    /**
     * What stands in the way of restoring a cancelled booking to confirmed (Admin\BookingController::restore()).
     *
     *   blocking      the sailing has departed or was cancelled: the booking can't be restored at all
     *   availability  bookings are closed on the sailing, a cabin type is marked sold out or no longer offered, or
     *                 there are not enough cabins left (capacity): restored only when staff choose to override
     *
     * Its cabins are counted against the other confirmed bookings, as when booking (ensureAvailable()). Cancelling
     * doesn't give back promo code or offer uses, so restoring doesn't take them again. With $lock, the sailing and
     * its cabin rows are locked (inside a transaction), so a guest can't take the last cabin at the same moment.
     *
     * @return array{blocking: list<string>, availability: list<string>}
     */
    public function restoreProblems(Booking $booking, bool $lock = false): array
    {
        $problems = ['blocking' => [], 'availability' => []];
        $sailing = Sailing::query()->when($lock, fn ($q) => $q->lockForUpdate())->find($booking->sailing_id);

        if (! $sailing || $sailing->status === SailingStatus::Cancelled) {
            $problems['blocking'][] = 'The sailing was cancelled.';
        } elseif ($sailing->hasDeparted()) {
            $problems['blocking'][] = 'The sailing has already departed'.($sailing->departure_date ? ' ('.$sailing->departure_date->format('j M Y').')' : '').'.';
        }
        if ($problems['blocking']) {
            return $problems;
        }

        if ($sailing->status === SailingStatus::Closed) {
            $problems['availability'][] = "Bookings are closed on sailing {$sailing->code}.";
        }

        // The cabins this booking would take back, by cabin type (older bookings: the one cabin type on the booking)
        $cabins = $booking->cabins()->with('cabinCategory')->get();
        $wanted = $cabins->isNotEmpty()
            ? $cabins->countBy('cabin_category_id')
            : collect([$booking->cabin_category_id => 1]);
        $names = $cabins->pluck('cabinCategory.name_en', 'cabin_category_id')
            ->union([$booking->cabin_category_id => $booking->cabinCategory?->name_en]);

        $prices = SailingCabinPrice::where('sailing_id', $sailing->id)->whereIn('cabin_category_id', $wanted->keys())
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('cabin_category_id');

        foreach ($wanted as $categoryId => $count) {
            $name = $names[$categoryId] ?? 'Cabin';
            $price = $prices[$categoryId] ?? null;
            if (! $price) {
                $problems['availability'][] = "{$name} is no longer offered on this sailing.";

                continue;
            }
            if ($price->is_sold_out) {
                $problems['availability'][] = "{$name} is marked sold out on this sailing.";

                continue;
            }
            if ($price->capacity !== null) {
                $taken = BookingCabin::where('cabin_category_id', $categoryId)
                    ->whereHas('booking', fn ($q) => $q->where('sailing_id', $sailing->id)
                        ->where('status', BookingStatus::Confirmed)->whereKeyNot($booking->id))
                    ->count();
                if ($taken + $count > $price->capacity) {
                    $left = max(0, $price->capacity - $taken);
                    $problems['availability'][] = "{$name}: {$left} of {$price->capacity} cabins left, this booking needs {$count}.";
                }
            }
        }

        return $problems;
    }

    /**
     * What a cancelled booking costs today, checked before restoring it (Admin\BookingController::restore()): the same
     * sailing, cabin types, guests and travellers at the cabin prices and port taxes set now, with the deal the booking
     * had kept: its agent rate, its offers (even one that has ended or been used up since: its own use counts in that)
     * and its promo code (while the code still applies to the booking). Compared with the total it was booked at,
     * before any admin discount (Booking::totalBeforeAdminDiscount()); "changed" for any difference, up or down.
     *
     *   old / new / diff  the price before the admin discount: then, today, today − then
     *   adminDiscount     the admin discount at the new price (a percentage is worked out again, a fixed amount kept)
     *   grandTotal        the new net total (new − adminDiscount); oldGrandTotal the current one
     *   paid / due        received so far, and what would be left to pay at the new price
     *   overpaid          received above the new net total (to refund)
     *   quote             PricingService::quoteBooking() at today's prices, saved by applyRestorePrice()
     *
     * Null when it can't be priced today (a cabin type is no longer offered on the sailing): the booking keeps its
     * price. With $lock (inside the restore's transaction) the cabin price rows are locked.
     *
     * @return array{old: float, new: float, diff: float, changed: bool, adminDiscount: float, grandTotal: float, oldGrandTotal: float, paid: float, due: float, overpaid: float, quote: array}|null
     */
    public function restorePrice(Booking $booking, bool $lock = false): ?array
    {
        $booking->loadMissing(['cabins.travellers', 'sailing.cruise', 'agent']);
        $snapshot = (array) $booking->price_snapshot;
        // Older bookings without cabin rows: the one cabin type and the guests on the booking
        $rows = $booking->cabins->isNotEmpty() ? $booking->cabins->values() : collect([null]);
        $categoryOf = fn (?BookingCabin $row) => $row?->cabin_category_id ?? $booking->cabin_category_id;

        $prices = SailingCabinPrice::with(['sailing.cruise', 'cabinCategory'])
            ->where('sailing_id', $booking->sailing_id)->whereIn('cabin_category_id', $rows->map($categoryOf)->unique()->values())
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('cabin_category_id');

        $cabins = [];
        foreach ($rows as $i => $row) {
            $price = $prices[$categoryOf($row)] ?? null;
            if (! $price) {
                return null;
            }
            $cabins[] = [
                'price' => $price,
                'guests' => $row ? ['adult' => (int) $row->adults, 'child' => (int) $row->children, 'infant' => (int) $row->infants] : $booking->guestCounts(),
                // The agent rate the booking had, cabin by cabin (0 for B2C, or when an offer replaced the commission)
                'agentPercent' => (float) ($snapshot['cabins'][$i]['agent']['percent'] ?? $snapshot['agent']['percent'] ?? 0),
                'travellers' => $row ? $this->offerTravellers($row) : [],
            ];
        }

        // The offers the booking had (by id, whatever their dates and uses now) and its promo code
        $offerIds = array_values(array_filter(array_column((array) ($snapshot['offers'] ?? []), 'id')));
        $offers = $offerIds ? Offer::whereKey($offerIds)->orderBy('id')->get() : collect();
        $promo = $booking->promo_code_id ? PromoCode::find($booking->promo_code_id) : null;
        $agent = $booking->isAgentBooking() ? $booking->agent : null;

        $quote = $this->pricing->quoteBooking($cabins, $promo, $offers, $booking->sailing->departure_date, $agent);

        $old = round($booking->totalBeforeAdminDiscount(), 2);
        $new = round((float) $quote['total'], 2);
        $adminDiscount = 0.0;
        if ($booking->hasAdminDiscount()) {
            $adminDiscount = $booking->admin_discount_type
                ? BookingPayments::discountAmount($new, $booking->admin_discount_type, (float) $booking->admin_discount_value)
                : round((float) $booking->admin_discount_amount, 2);
            $adminDiscount = min($adminDiscount, $new);
        }
        $grandTotal = round($new - $adminDiscount, 2);
        $paid = round((float) $booking->amount_paid, 2);
        $diff = round($new - $old, 2);

        return [
            'old' => $old,
            'new' => $new,
            'diff' => $diff,
            'changed' => $diff != 0.0,
            'adminDiscount' => $adminDiscount,
            'grandTotal' => $grandTotal,
            'oldGrandTotal' => round((float) $booking->grand_total, 2),
            'paid' => $paid,
            'due' => max(0, round($grandTotal - $paid, 2)),
            'overpaid' => max(0, round($paid - $grandTotal, 2)),
            'quote' => $quote,
        ];
    }

    /**
     * Restoring at today's price, once staff approved it (restorePrice()): the booking's totals, its cabins' prices and
     * its price snapshot become today's; an admin discount stays (restorePrice() worked it out on the new price). With
     * nothing paid on a deposit booking the deposit follows the new total. The caller syncs the payment totals
     * (Booking::syncPaymentTotals(): what is left to pay and the payment status) and writes the team note.
     */
    public function applyRestorePrice(Booking $booking, array $price): void
    {
        $quote = $price['quote'];
        $booking->forceFill([
            'fare_total' => $quote['fare'],
            'fees_total' => $quote['fees'],
            'discount_total' => $quote['discount'],
            'offer_discount_total' => $quote['offerDiscount'],
            'agent_discount_total' => $quote['agent']['saving'] ?? 0,
            'grand_total' => $price['grandTotal'],
            'price_snapshot' => $quote,
        ] + ($booking->hasAdminDiscount() ? ['admin_discount_amount' => $price['adminDiscount']] : []));
        $booking->refreshDeposit();
        $booking->save();

        // The cabin rows, in the order restorePrice() priced them
        foreach ($booking->cabins->values() as $i => $cabin) {
            if ($part = $quote['cabins'][$i] ?? null) {
                $cabin->forceFill(['fare_total' => $part['fare'], 'fees_total' => $part['fees'], 'price_snapshot' => $part])->save();
            }
        }
    }

    /**
     * A booked cabin's travellers as the offers read them (PricingService::selectOffers()): "adult-1", "child-1", …
     * counted within the cabin, with their date of birth and nationality.
     *
     * @return array<string, array{dob: ?string, nationality: ?string}>
     */
    private function offerTravellers(BookingCabin $cabin): array
    {
        $travellers = [];
        $count = [];
        // Already in band order (adults, children, infants), then slot
        foreach ($cabin->travellers as $t) {
            $band = $t->band->value;
            $count[$band] = ($count[$band] ?? 0) + 1;
            $travellers["{$band}-{$count[$band]}"] = ['dob' => $t->date_of_birth?->toDateString(), 'nationality' => $t->nationality];
        }

        return $travellers;
    }

    /**
     * The booking is saved either way; a mail failure is reported, not shown to the guest.
     */
    private function sendEmails(Booking $booking, ?string $newAccountPassword = null): void
    {
        try {
            // Sent now (send, not queue), so the temporary password is never stored in a queued job
            Mail::to($booking->contact_email)->send(new BookingConfirmed($booking, $newAccountPassword));
            // The super admin's test accounts' bookings: to the test address only (App\Support\TestAccounts)
            if ($team = TestAccounts::teamEmail($booking)) {
                Mail::to($team)->send(new NewBookingForTeam($booking, accountCreated: $newAccountPassword !== null));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
