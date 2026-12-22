<?php

namespace App\Http\Controllers;

use App\Exceptions\OnlinePaymentException;
use App\Http\Requests\ConfirmBookingRequest;
use App\Models\Booking;
use App\Models\OnlinePayment;
use App\Models\HomeSection;
use App\Models\PromoCode;
use App\Models\Sailing;
use App\Services\BookingService;
use App\Services\DepositPlan;
use App\Services\OnlinePayments;
use App\Services\FlashOfferService;
use App\Support\BookingPause;
use App\Support\ScDataPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * booking.html (#guests → #review → Confirm) and confirmation.html.
 * The in-progress booking stays in the browser (sessionStorage, as in the template) until the
 * guest confirms; the server then re-validates everything and saves it.
 */
class BookingController extends Controller
{
    /** Bookings this browser may open without signing in (also the chat's bookings, AssistantController::book()) */
    public const VIEWABLE = 'bookings.viewable';

    public function show(Request $request, ScDataPresenter $presenter): View
    {
        return view('booking.show', [
            'scData' => $presenter->make($request->user('web')),
            // "Important before you confirm" box: Admin → Cruise pages → Pre-boarding guide
            'notice' => HomeSection::forPage('guide')['booking_notice'],
            // Admin → Cruises → "Pause All Cruise Bookings": the notice instead of the form (the guest's choices stay
            // in their browser for when bookings open again)
            'paused' => BookingPause::active(),
            // Step 63: whether "Confirm" goes on to EasyKash (the button and the plan cards say so)
            'onlinePayment' => app(OnlinePayments::class)->enabled(),
        ]);
    }

    /**
     * Checks a discount code. Codes are not published in SC_DATA, so booking.js asks here. Step 48: also its window
     * (Cairo time), audience and uses; the answer has what SC.quoteRooms needs (value and minAmount in USD, stackable,
     * endsAt of a flash window). "reason" says why a code is refused (e.g. promo_expired).
     *
     * Step 58: with the booking's sailing (code) and cabins (slugs), also the code's conditions: a code for other
     * cruises / sailing dates / lengths / ports / cabin types is refused (promo_not_for_sailing, promo_not_for_cabin),
     * saying where it works. The answer's "scope" lets the page check the same when the guest changes cabins.
     */
    public function promo(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'sailing' => ['nullable', 'string', 'max:20'],
            'cabins' => ['nullable', 'array', 'max:'.config('cruise.max_cabins_per_booking')],
            'cabins.*' => ['string', 'max:40'],
        ]);
        $promo = PromoCode::lookup($request->input('code'));
        $refusal = $promo ? $promo->refusal($request->user('web')) : 'promo_unknown';

        if ($refusal) {
            return response()->json(['message' => __('site.booking.errors.'.$refusal), 'reason' => $refusal], 422);
        }

        if ($promo->hasConditions() && $request->filled('sailing')) {
            $sailing = Sailing::with('cruise')->where('code', $request->input('sailing'))->first();
            $reason = $sailing ? $promo->conditionsRefusal($sailing, array_values(array_filter((array) $request->input('cabins', [])))) : null;
            if ($reason) {
                return response()->json(['message' => ConfirmBookingRequest::notApplicableMessage($promo, $reason), 'reason' => $reason], 422);
            }
        }

        return response()->json($promo->toScript());
    }

    /**
     * "Claim" in the flash offer pop-up (step 48): the code is kept in the session for the booking pages, and its
     * pricing data returned for the browser (localStorage) and the summary card.
     */
    public function claimFlash(Request $request, FlashOfferService $flash): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:40']]);
        $promo = $flash->claim($request->user('web'), $request->input('code'));

        if (! $promo) {
            return response()->json(['message' => __('site.flash.ended'), 'reason' => 'promo_expired'], 422);
        }

        return response()->json($promo->toScript() + ['message' => __('site.flash.claimed')]);
    }

    /**
     * Step 63: the booking is saved, then, when online payment is on, the guest goes straight to EasyKash to pay what
     * is due now (the deposit or the full total). If EasyKash can't be reached the booking stands: the voucher page
     * says so and offers "Pay now" again.
     */
    public function confirm(ConfirmBookingRequest $request, BookingService $bookings, OnlinePayments $online): JsonResponse
    {
        $booking = $bookings->confirm(
            cabins: $request->cabins,
            contact: [
                'email' => $request->input('contact.email'),
                'dial' => $request->input('contact.dial'),
                'phone' => $request->normalisedPhone(),
            ],
            promo: $request->promo,
            user: $request->user('web'),
            deposit: $request->wantsDeposit(),
        );

        // Lets this browser open the confirmation page without signing in.
        $request->session()->push(self::VIEWABLE, $booking->reference);

        $redirect = route('booking.confirmation', $booking);
        if ($online->enabled()) {
            try {
                $redirect = $online->start($booking)->redirect_url;
            } catch (OnlinePaymentException $e) {
                $request->session()->flash('payment', 'unavailable');
            }
        }

        return response()->json([
            'reference' => $booking->reference,
            'redirect' => $redirect,
        ], 201);
    }

    /**
     * "Pay now" on the voucher page (step 63): the deposit while it is not in, otherwise the balance (or the full
     * total), on EasyKash. Anyone who may open the voucher may pay it.
     */
    public function pay(Request $request, Booking $booking, OnlinePayments $online): RedirectResponse
    {
        abort_unless($this->canView($request, $booking), 404);

        try {
            return redirect()->away($online->start($booking)->redirect_url);
        } catch (OnlinePaymentException $e) {
            return redirect()->route('booking.confirmation', $booking)->with('payment', $e->reason);
        }
    }

    /**
     * Back from EasyKash (step 63). Its ?status= is for display only, so EasyKash is asked where the payment stands
     * (OnlinePayments::refresh(): a payment it confirms is recorded here, or by its callback, whichever comes first);
     * then the voucher page says paid, pending (e.g. a Fawry voucher not paid yet) or not completed.
     */
    public function paymentReturn(Request $request, Booking $booking, OnlinePayments $online): RedirectResponse
    {
        $attempt = $booking->onlinePayments()
            ->when($request->query('customerReference'), fn ($q, $ref) => $q->where('customer_reference', (string) $ref))
            ->first();
        if ($attempt) {
            $attempt = $online->refresh($attempt);
        }
        $result = match (true) {
            ! $attempt => 'unknown',
            $attempt->isPaid() => 'paid',
            $attempt->status === OnlinePayment::FAILED,
            in_array(strtolower((string) $request->query('status')), ['failed', 'canceled', 'cancelled'], true) => 'failed',
            default => 'pending',
        };

        // Another browser than the one that booked (and not signed in): the guest is told, the voucher stays private
        if (! $this->canView($request, $booking)) {
            return redirect()->route('home')->with('status', __('site.payment.result_'.$result.'_short'));
        }

        return redirect()->route('booking.confirmation', $booking)->with('payment', $result);
    }

    public function confirmation(Request $request, Booking $booking): View
    {
        abort_unless($this->canView($request, $booking), 404);
        // Opened from the email's signed link: this browser may pay it ("Pay now" posts without the signature)
        if ($request->hasValidSignature() && ! in_array($booking->reference, $request->session()->get(self::VIEWABLE, []), true)) {
            $request->session()->push(self::VIEWABLE, $booking->reference);
        }

        return view('booking.confirmation', [
            // seller: the staff member the booking is assigned to (Admin → Bookings), named on the voucher with their
            // number; only the columns the voucher shows
            'booking' => $booking->load(['sailing.cruise.ship', 'sailing.cruise.itinerary', 'cabinCategory', 'cabins.cabinCategory', 'cabins.travellers', 'travellers',
                'seller:id,name,first_name,last_name,role,phone_dial,phone']),
            // "Included in your fare" / "Not included": the same lists as the cruise page (Admin → Cruise pages → Cruise details)
            'fare' => HomeSection::forPage('cruise')->only(['included', 'not_included'])
                ->filter(fn (HomeSection $s) => $s->is_visible !== false && $s->items->isNotEmpty()),
            // The packages of this sailing (Admin → Cruises → Packages): information only, not in the price
            'packages' => $booking->sailing?->packages() ?? collect(),
            // Step 63: "Pay now" (EasyKash) and the result of a payment just made (paid / pending / failed / …)
            'onlinePayment' => app(OnlinePayments::class)->enabled(),
            'paymentResult' => $request->session()->get('payment'),
            'depositPolicy' => \App\Support\Terms::depositCancellation(app()->getLocale() === 'ar'),
        ]);
    }

    /**
     * Link for emails: works in any browser for 60 days.
     */
    public static function signedConfirmationUrl(Booking $booking): string
    {
        return URL::temporarySignedRoute('booking.confirmation', now()->addDays(60), $booking);
    }

    private function canView(Request $request, Booking $booking): bool
    {
        $user = $request->user('web');

        return in_array($booking->reference, $request->session()->get(self::VIEWABLE, []), true)
            || $request->hasValidSignature()
            || ($user && ($user->id === $booking->user_id || $user->isAdmin()))
            // The agent who made it (agent portal → Voucher)
            || ($user && $booking->agent_id !== null && $user->id === $booking->agent_id)
            // Staff signed in to the panel (guard "admin") opening the guest voucher from a booking
            || (bool) Auth::guard('admin')->user()?->can('view-booking', $booking);
    }
}
