<?php

namespace App\Models;

use App\Enums\AdminDiscountType;
use App\Enums\BookingStatus;
use App\Enums\PaymentPlan;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Services\CurrencyService;
use App\Services\DepositPlan;
use App\Support\TestAccounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

class Booking extends Model
{
    protected $fillable = [
        'reference', 'user_id', 'agent_id', 'agent_tier_id', 'sailing_id', 'cabin_category_id', 'promo_code_id', 'status', 'payment_status',
        'adults', 'children', 'infants', 'contact_email', 'contact_dial', 'contact_phone',
        'fare_total', 'fees_total', 'discount_total', 'offer_discount_total', 'agent_discount_total', 'grand_total', 'amount_paid', 'currency', 'display_currency', 'exchange_rate', 'locale',
        'price_snapshot', 'confirmed_at', 'paid_at', 'cancelled_at', 'hold_until', 'restored_at', 'admin_notes', 'seller_id',
        // Agent portal: why it was cancelled, and the agent's request to reconfirm it (App\Services\AgentReconfirm)
        'cancel_reason', 'reconfirm_requested_at', 'reconfirm_request_note', 'reconfirm_declined_at', 'reconfirm_decline_reason',
        // Step 63: the payment plan chosen at checkout (App\Services\DepositPlan::columns())
        'payment_plan', 'deposit_percentage', 'deposit_amount', 'remaining_amount', 'balance_due_date',
    ];

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'payment_status' => PaymentStatus::class,
            'fare_total' => 'decimal:2',
            'fees_total' => 'decimal:2',
            'discount_total' => 'decimal:2',
            // What the time-limited offers took off (price_snapshot.offers lists them); discount_total is the promo code
            'offer_discount_total' => 'decimal:2',
            // What the agent rate took off the public fare (fare_total is already the agent fare)
            'agent_discount_total' => 'decimal:2',
            // The net total: after the admin discount below (step 46), like the offers and promo code
            'grand_total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            // Step 63: full or deposit; the deposit (USD), what is left to pay (grand_total − amount_paid, kept by
            // syncPaymentTotals()) and when the balance of a deposit booking is due (60 days before departure)
            'payment_plan' => PaymentPlan::class,
            'deposit_percentage' => 'decimal:2',
            'deposit_amount' => 'decimal:2',
            'remaining_amount' => 'decimal:2',
            'balance_due_date' => 'date',
            // The balance reminders already sent: "7", "3", "overdue" (bookings:balance-reminders)
            'balance_reminders' => 'array',
            // A manual discount given in the panel after booking (App\Services\BookingPayments, step 46). Set with
            // forceFill only: never from a request's mass assignment
            'admin_discount_type' => AdminDiscountType::class,
            'admin_discount_value' => 'decimal:2',
            'admin_discount_amount' => 'decimal:2',
            'admin_discounted_at' => 'datetime',
            'exchange_rate' => 'decimal:4',
            'price_snapshot' => 'array',
            'confirmed_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'hold_until' => 'datetime',
            'restored_at' => 'datetime',
            'reconfirm_requested_at' => 'datetime',
            'reconfirm_declined_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /**
     * Same shape as the template's reference: SC{yymm of departure}-{5 chars}, e.g. SC2611-K4P2Q.
     */
    public static function generateReference(CarbonInterface $departure): string
    {
        do {
            $ref = 'SC'.$departure->format('ym').'-'.Str::upper(Str::random(5));
        } while (static::where('reference', $ref)->exists());

        return $ref;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The seller following up this booking (Admin → Bookings → Assigned seller). */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /** The agent who booked (at agent rates); null for a B2C booking (customer or guest checkout). */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** The agent's type when they booked (Standard, Gold, …). */
    public function agentTier(): BelongsTo
    {
        return $this->belongsTo(AgentTier::class);
    }

    public function isAgentBooking(): bool
    {
        return $this->agent_id !== null;
    }

    /** Admin → Bookings, channel filter: "b2c" (customers and guest checkout) or "agent". */
    public function scopeChannel(Builder $query, string $channel): void
    {
        $channel === 'agent' ? $query->whereNotNull('agent_id') : $query->whereNull('agent_id');
    }

    /** Admin panel: without the super admin's test accounts' bookings, unless the viewer is the super admin. */
    public function scopeVisibleTo(Builder $query, ?User $viewer): void
    {
        $hidden = TestAccounts::hiddenFrom($viewer);
        if ($hidden) {
            $query->where(fn (Builder $q) => $q->whereNull('user_id')->orWhereNotIn('user_id', $hidden))
                ->where(fn (Builder $q) => $q->whereNull('agent_id')->orWhereNotIn('agent_id', $hidden));
        }
    }

    public function sailing(): BelongsTo
    {
        return $this->belongsTo(Sailing::class);
    }

    /** The first cabin's category (kept on the booking for lists and exports; see cabins() for all of them). */
    public function cabinCategory(): BelongsTo
    {
        return $this->belongsTo(CabinCategory::class);
    }

    /** The cabins of this booking, in the order the guest added them (step 15). */
    public function cabins(): HasMany
    {
        return $this->hasMany(BookingCabin::class)->orderBy('position');
    }

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    public function travellers(): HasMany
    {
        // grouped by cabin (step 15), then adults, children, infants
        return $this->hasMany(BookingTraveller::class)->orderBy('booking_cabin_id')->orderByRaw("CASE band WHEN 'adult' THEN 1 WHEN 'child' THEN 2 ELSE 3 END")->orderBy('slot');
    }

    /** The staff member who gave the admin discount (step 46). */
    public function adminDiscountedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_discounted_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('received_at');
    }

    /** Each time the guest was sent to EasyKash to pay (step 63), newest first. */
    public function onlinePayments(): HasMany
    {
        return $this->hasMany(OnlinePayment::class)->latest('id');
    }

    /** Dashboard "Upcoming" tab: confirmed, departing today or later. */
    public function scopeUpcoming(Builder $query): void
    {
        $query->where('status', BookingStatus::Confirmed)
            ->whereHas('sailing', fn (Builder $q) => $q->whereDate('departure_date', '>=', today()));
    }

    /** Dashboard "Past" tab: confirmed, already departed. */
    public function scopePast(Builder $query): void
    {
        $query->where('status', BookingStatus::Confirmed)
            ->whereHas('sailing', fn (Builder $q) => $q->whereDate('departure_date', '<', today()));
    }

    /** Dashboard "Cancelled" tab. */
    public function scopeCancelled(Builder $query): void
    {
        $query->where('status', BookingStatus::Cancelled);
    }

    /**
     * Where the booking stands in the admin (Bookings tabs, status badge) and on the voucher:
     *   new        not cancelled and nothing paid yet: held for config cruise.hold_hours, then cancelled automatically
     *   part_paid  not cancelled, something paid but less than the net total: pending, waiting for the rest
     *              (no hold: it is never cancelled for being unpaid; deposit bookings follow their balance due date)
     *   confirmed  not cancelled and paid in full (nothing left to pay)
     *   cancelled  cancelled
     * status stays "confirmed" for new and part-paid bookings too: they are sold (their cabins are taken) and count in
     * the reports. Only this stage, which is worked out from the amounts, says whether the guest sees "Confirmed".
     */
    public const STAGES = ['new', 'part_paid', 'confirmed', 'cancelled'];

    /** bookings.cancel_reason: cancelled automatically for non-payment (UnpaidBookings), or by staff in the panel. */
    public const CANCELLED_UNPAID = 'unpaid';

    public const CANCELLED_BY_STAFF = 'staff';

    public function stage(): string
    {
        return match (true) {
            $this->status === BookingStatus::Cancelled => 'cancelled',
            (float) $this->amount_paid <= 0 => 'new',
            $this->amountDue() > 0 => 'part_paid',
            default => 'confirmed',
        };
    }

    /** The bookings at a stage (self::STAGES), as stage(). */
    public function scopeAtStage(Builder $query, string $stage): void
    {
        match ($stage) {
            'cancelled' => $query->where('status', BookingStatus::Cancelled),
            'part_paid' => $query->where('status', BookingStatus::Confirmed)->where('amount_paid', '>', 0)
                ->whereColumn('amount_paid', '<', 'grand_total'),
            'confirmed' => $query->where('status', BookingStatus::Confirmed)->where('amount_paid', '>', 0)
                ->whereColumn('amount_paid', '>=', 'grand_total'),
            default => $query->where('status', BookingStatus::Confirmed)->where('amount_paid', '<=', 0),
        };
    }

    /**
     * Admin → Bookings → Reconfirm requests: cancelled bookings whose agent asked for them to be reconfirmed
     * (App\Services\AgentReconfirm) and the team has not answered yet. Restoring the booking or declining the request
     * (Admin\BookingController::restore(), declineReconfirm()) clears reconfirm_requested_at, so it leaves the list.
     */
    public function scopeReconfirmPending(Builder $query): void
    {
        $query->where('status', BookingStatus::Cancelled)->whereNotNull('reconfirm_requested_at');
    }

    public function hasPendingReconfirm(): bool
    {
        return $this->status === BookingStatus::Cancelled && $this->reconfirm_requested_at !== null;
    }

    /** Admin follow-up list: confirmed bookings the team still has to collect payment for. */
    public function scopeAwaitingPayment(Builder $query): void
    {
        $query->where('status', BookingStatus::Confirmed)
            ->whereIn('payment_status', PaymentStatus::awaiting());
    }

    /**
     * The cabins in English for the panel and team emails: "Balcony Cabin", or "2 × Balcony Cabin, Interior Cabin".
     * Falls back to the booking's cabin for rows saved before step 15.
     */
    public function cabinSummary(): string
    {
        $names = $this->cabins->isNotEmpty()
            ? $this->cabins->map(fn (BookingCabin $c) => $c->cabinCategory->name_en)
            : collect([$this->cabinCategory?->name_en]);

        return $names->filter()->countBy()->map(fn ($n, $name) => $n > 1 ? "$n × $name" : $name)->join(', ');
    }

    public function guestCounts(): array
    {
        return ['adult' => $this->adults, 'child' => $this->children, 'infant' => $this->infants];
    }

    /** "en" or "ar": the website language the guest booked in (step 20). */
    public function emailLocale(): string
    {
        return in_array($this->locale, ['en', 'ar'], true) ? $this->locale : 'en';
    }

    /** The primary guest (cabin 1, first adult), who also gave the contact details. */
    public function primaryTraveller(): ?BookingTraveller
    {
        return $this->travellers->firstWhere('is_primary', true) ?? $this->travellers->first();
    }

    /**
     * Name of the downloaded / printed voucher PDF, without ".pdf" (step 47):
     * "SC2701-WYK6E - Mona Salama - 19-01-2027" (reference, primary guest, departure day). Characters that file
     * systems refuse (\ / : * ? " < > |, control characters) are dropped; Arabic names are kept as they are.
     */
    public function voucherFileName(): string
    {
        $guest = $this->primaryTraveller();
        $parts = [
            $this->reference,
            $guest ? trim($guest->first_name.' '.$guest->last_name) : '',
            $this->sailing?->departure_date?->format('d-m-Y') ?? '',
        ];
        $clean = fn (string $s) => trim(preg_replace('/\s+/u', ' ', preg_replace('/[\\\\\/:*?"<>|\x00-\x1F\x7F]+/u', ' ', $s)), " .\t");

        return implode(' - ', array_filter(array_map($clean, $parts), 'strlen'));
    }

    /** Booked while the website showed another currency than USD (EGP): guest screens show that currency. */
    public function inDisplayCurrency(): bool
    {
        return ($this->display_currency ?: CurrencyService::BASE) !== CurrencyService::BASE;
    }

    /**
     * A USD amount of this booking as the guest saw it: "EGP 129,563" at the rate frozen when booking, or "$2,310".
     * Guest voucher, guest email, "My bookings". The panel and the team email use Format::money (USD).
     */
    public function money(float|int|string|null $usd): string
    {
        return app(CurrencyService::class)->format($usd, $this->display_currency ?: CurrencyService::BASE, (float) $this->exchange_rate ?: 1.0);
    }

    /**
     * Until when the booking is held, while nothing is paid on it: then it is cancelled automatically
     * (App\Services\UnpaidBookings). Null once something is paid, once cancelled, or without a hold (bookings from
     * before the hold, config cruise.hold_hours 0).
     */
    public function heldUntil(): ?CarbonInterface
    {
        return $this->hold_until && $this->status === BookingStatus::Confirmed && (float) $this->amount_paid <= 0
            ? $this->hold_until
            : null;
    }

    /**
     * The hold, for showing: its length in hours and its end in Cairo time (config cruise.hold_timezone), or null
     * without one (heldUntil()). Voucher, guest booking email, admin booking page.
     *
     * @return array{hours: int, until: CarbonInterface}|null
     */
    public function holdForDisplay(): ?array
    {
        $until = $this->heldUntil();

        return $until ? [
            'hours' => $this->holdHours(),
            'until' => $until->copy()->setTimezone(config('cruise.hold_timezone', config('app.timezone'))),
            // Held again after staff restored it (step 57): the guest and the team are told so
            'restored' => $this->holdIsFromRestore(),
        ] : null;
    }

    /**
     * When the current hold began: when staff restored the booking (step 57: a restore with nothing paid holds it
     * again from that moment), otherwise when it was booked.
     */
    public function holdStartedAt(): ?CarbonInterface
    {
        return $this->holdIsFromRestore() ? $this->restored_at : $this->confirmed_at;
    }

    /** The hold was set by a restore, not by the booking itself. */
    public function holdIsFromRestore(): bool
    {
        return $this->restored_at !== null && $this->hold_until !== null && $this->hold_until->gt($this->restored_at);
    }

    /** The hold's length in whole hours (24 by default), from holdStartedAt() to hold_until. */
    public function holdHours(): int
    {
        $start = $this->holdStartedAt();

        return $start && $this->hold_until
            ? (int) round($start->diffInMinutes($this->hold_until) / 60)
            : (int) config('cruise.hold_hours');
    }

    /** Held, nothing paid, and the hold is over: to cancel (App\Services\UnpaidBookings). */
    public function scopeHoldExpired(Builder $query): void
    {
        $query->where('status', BookingStatus::Confirmed)
            ->whereNotNull('hold_until')->where('hold_until', '<=', now())
            ->where('amount_paid', '<=', 0);
    }

    /** What is left to pay: the net total (after the admin discount) less what was received, net of refunds. */
    public function amountDue(): float
    {
        return max(0, round((float) $this->grand_total - (float) $this->amount_paid, 2));
    }

    /** The total before the admin discount (step 46): the price at booking, after offers and promo code. */
    public function totalBeforeAdminDiscount(): float
    {
        return round((float) $this->grand_total + (float) $this->admin_discount_amount, 2);
    }

    public function hasAdminDiscount(): bool
    {
        return (float) $this->admin_discount_amount > 0;
    }

    /** Nothing left to pay and something was due: no more payments can be recorded (BookingPayments::record()). */
    public function isPaidInFull(): bool
    {
        return $this->amountDue() <= 0 && (float) $this->grand_total > 0;
    }

    /* ---------- Payment plan (step 63) ---------- */

    public function isDepositPlan(): bool
    {
        return $this->payment_plan === PaymentPlan::Deposit;
    }

    /** Deposit plan: what is still missing of the deposit (0 once it is in, and on the full plan). */
    public function depositOutstanding(): float
    {
        return $this->isDepositPlan() ? max(0, round((float) $this->deposit_amount - (float) $this->amount_paid, 2)) : 0.0;
    }

    /** The deposit (or more) was received, the balance not yet. */
    public function depositIsPaid(): bool
    {
        return $this->isDepositPlan() && (float) $this->amount_paid > 0 && $this->depositOutstanding() <= 0;
    }

    /**
     * What the guest is asked to pay next, in USD: the rest of the deposit while it is not in, otherwise everything
     * still due. 0 on a cancelled or fully paid booking.
     */
    public function amountPayableNow(): float
    {
        if ($this->status === BookingStatus::Cancelled) {
            return 0.0;
        }
        $outstanding = $this->depositOutstanding();

        return $outstanding > 0 ? min($outstanding, $this->amountDue()) : $this->amountDue();
    }

    /** What amountPayableNow() is for: "deposit", "balance" (after the deposit) or "full". */
    public function paymentPurposeNow(): string
    {
        return match (true) {
            $this->depositOutstanding() > 0 => 'deposit',
            $this->isDepositPlan() || (float) $this->amount_paid > 0 => 'balance',
            default => 'full',
        };
    }

    /** Deposit plan: the balance due date is before today in Cairo (the guest had until the end of that day). */
    public function balanceDatePassed(): bool
    {
        return $this->isDepositPlan() && $this->balance_due_date !== null
            && $this->balance_due_date->toDateString() < DepositPlan::today()->toDateString();
    }

    /** Whole days from today (Cairo) to the balance due date; null without one. Negative once it has passed. */
    public function daysUntilBalanceDue(): ?int
    {
        return $this->balance_due_date ? app(DepositPlan::class)->daysUntil($this->balance_due_date) : null;
    }

    /**
     * A deposit booking with something left to pay, not cancelled: Admin → Bookings "Balance due" filter and the
     * balance reminders.
     */
    public function scopeBalanceDue(Builder $query): void
    {
        $query->where('payment_plan', PaymentPlan::Deposit)
            ->where('status', BookingStatus::Confirmed)
            ->where('remaining_amount', '>', 0);
    }

    /**
     * Deposit plan with nothing received yet: the deposit follows the net total (an admin discount given before the
     * guest paid lowers it too). Once something is paid the deposit stays what it was.
     */
    public function refreshDeposit(): void
    {
        if ($this->isDepositPlan() && (float) $this->amount_paid <= 0) {
            $this->deposit_amount = app(DepositPlan::class)->depositFor($this->grand_total);
        }
    }

    /**
     * A USD amount the guest is charged, in the currency they booked in, as EasyKash is asked for it and as the
     * page shows it next to the Pay button: EGP rounded to the pound (as money() shows it), USD to the cent.
     *
     * @return array{amount: float, currency: string}
     */
    public function chargeFor(float $usd): array
    {
        $currency = $this->display_currency ?: CurrencyService::BASE;

        return $currency === CurrencyService::BASE
            ? ['amount' => round($usd, 2), 'currency' => CurrencyService::BASE]
            : ['amount' => round($usd * ((float) $this->exchange_rate ?: 1.0)), 'currency' => $currency];
    }

    /** chargeFor() written out: "$346.50", "EGP 17,325", "17,325 جنيه مصري". */
    public function chargeLabel(float $usd): string
    {
        return $this->chargeText($this->chargeFor($usd));
    }

    /**
     * What is left to pay in the currency the guest booked in, as the total shown less the paid amount shown, each
     * rounded as the guest sees it. Rounding the USD balance on its own could be one pound off what the guest can
     * work out from the page (54,790 − 24,791 shown as 29,998 instead of 29,999).
     *
     * @return array{amount: float, currency: string}
     */
    public function dueCharge(): array
    {
        $total = $this->chargeFor((float) $this->grand_total);
        $paid = $this->chargeFor((float) $this->amount_paid);
        $amount = $this->amountDue() > 0 ? max(0, round($total['amount'] - $paid['amount'], 2)) : 0.0;

        return ['amount' => $amount, 'currency' => $total['currency']];
    }

    /** dueCharge() written out: "EGP 29,999", "$1,250.50". */
    public function dueLabel(): string
    {
        return $this->chargeText($this->dueCharge());
    }

    /**
     * What "Pay now" asks for in the booked currency (amountPayableNow()): the whole balance is dueCharge(), so the
     * button and EasyKash say the same amount as "Remaining balance"; a deposit (or the rest of one) is chargeFor().
     *
     * @return array{amount: float, currency: string}
     */
    public function payableCharge(): array
    {
        $usd = $this->amountPayableNow();
        $due = $this->dueCharge();

        return $usd > 0 && $usd >= $this->amountDue() && $due['amount'] > 0 ? $due : $this->chargeFor($usd);
    }

    /** payableCharge() written out. */
    public function payableLabel(): string
    {
        return $this->chargeText($this->payableCharge());
    }

    /** A charge (chargeFor()) written out: whole amounts as money() shows them, USD cents when there are some. */
    private function chargeText(array $charge): string
    {
        $currency = app(CurrencyService::class);
        if ($charge['currency'] !== CurrencyService::BASE || floor($charge['amount']) == $charge['amount']) {
            // Already in the booked currency: rate 1
            return $currency->format($charge['amount'], $charge['currency'], 1.0);
        }

        return $currency->symbol(CurrencyService::BASE).number_format($charge['amount'], 2);
    }

    /**
     * Recompute amount_paid, payment_status and paid_at from the recorded payments and refunds.
     * Call after adding or removing a payment.
     */
    public function syncPaymentTotals(): void
    {
        $payments = $this->payments()->get();
        $paid = (float) $payments->where('type', PaymentType::Payment)->sum('amount');
        $refunded = (float) $payments->where('type', PaymentType::Refund)->sum('amount');
        // To the cent, so 1970 received + a 30 discount on 2000 is "paid" (no float leftovers)
        $net = round($paid - $refunded, 2);

        $total = round((float) $this->grand_total, 2);
        $deposit = $this->isDepositPlan() ? round((float) $this->deposit_amount, 2) : null;

        $status = match (true) {
            // Fully refunded, or a cancelled booking refunded minus the cancellation penalty.
            $refunded > 0 && ($net <= 0 || $this->status === BookingStatus::Cancelled) => PaymentStatus::Refunded,
            $net >= $total => PaymentStatus::Paid,
            // Step 63, deposit plan: the balance was due before today (Cairo) and is still not paid
            $deposit !== null && $this->balanceDatePassed() && $this->status === BookingStatus::Confirmed => PaymentStatus::Overdue,
            // ... the deposit (or more) is in: the price is fixed, the balance is due by balance_due_date
            $deposit !== null && $net > 0 && $net >= $deposit => PaymentStatus::DepositPaid,
            $net > 0 => PaymentStatus::Partial,
            default => PaymentStatus::Unpaid,
        };

        $this->forceFill([
            'amount_paid' => $net,
            'remaining_amount' => max(0, round($total - $net, 2)),
            'payment_status' => $status,
            'paid_at' => $status === PaymentStatus::Paid
                ? $payments->where('type', PaymentType::Payment)->max('received_at')
                : null,
        ])->save();
    }
}
