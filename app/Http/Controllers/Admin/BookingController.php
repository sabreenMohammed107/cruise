<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminDiscountType;
use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Mail\BookingRestored;
use App\Mail\ReconfirmDeclined;
use App\Models\AgentTier;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentReceipt;
use App\Models\User;
use App\Services\AgentReconfirm;
use App\Services\BookingPayments;
use App\Services\BookingService;
use App\Services\StaffNotifier;
use App\Support\Format;
use App\Support\MediaLibrary;
use App\Support\TestAccounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Bookings come from the website only. The team follows up on payment (offline), records
 * payments and refunds here, and cancels bookings when needed.
 *
 * Admins and supervisors see every booking and assign them to sellers. A seller sees only the bookings
 * assigned to them, and can add notes and record payments on those (Gate "view-booking").
 */
class BookingController extends Controller
{
    public function index(Request $request, AgentReconfirm $reconfirm): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            // Tabs: new (the page opens on it), confirmed, cancelled, all (Booking::stage()), and reconfirm: the
            // cancelled bookings whose agent asked to reconfirm them, not answered yet (Booking::scopeReconfirmPending())
            'stage' => ['nullable', Rule::in([...Booking::STAGES, 'reconfirm', 'all'])],
            // From before the tabs, still accepted so old links work (with no tab chosen, they show every stage)
            'status' => ['nullable', Rule::enum(BookingStatus::class)],
            'payment' => ['nullable', Rule::enum(PaymentStatus::class)],
            // Step 63: deposit bookings ("deposit"), or those with a balance still due, soonest due date first ("balance")
            'plan' => ['nullable', Rule::in(['deposit', 'full', 'balance'])],
            // "Assigned to": a staff member's id (admin, supervisor or seller), or "none" for unassigned bookings
            // (admins and supervisors; the parameter keeps its old name so existing links keep working)
            'seller' => ['nullable', Rule::in(['none', ...User::staff()->pluck('id')->map(fn ($id) => (string) $id)])],
            // B2C (customers and guest checkout) or agent bookings; for agents, a type ("none": no type) or one agent
            'channel' => ['nullable', Rule::in(['b2c', 'agent'])],
            'agent_tier' => ['nullable', Rule::in(['none', ...AgentTier::pluck('id')->map(fn ($id) => (string) $id)])],
            'agent' => ['nullable', 'integer', Rule::exists('bookings', 'agent_id')],
        ]);
        $user = $request->user();

        // Everything but the tab and the channel, so both can count within the other filters
        $filtered = fn () => Booking::query()
            ->visibleTo($user)
            ->when($user->isSeller(), fn (Builder $query) => $query->where('seller_id', $user->id))
            ->when($user->can('assign-bookings') ? ($filters['seller'] ?? null) : null, fn (Builder $query, string $seller) => $seller === 'none'
                ? $query->whereNull('seller_id')
                : $query->where('seller_id', $seller))
            ->when($filters['q'] ?? null, function (Builder $query, string $q) {
                $query->where(fn (Builder $w) => $w
                    ->where('reference', 'like', "%{$q}%")
                    ->orWhere('contact_email', 'like', "%{$q}%")
                    ->orWhere('contact_phone', 'like', "%{$q}%")
                    ->orWhereHas('travellers', fn (Builder $t) => $t->where('last_name', 'like', "%{$q}%")->orWhere('first_name', 'like', "%{$q}%")));
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['payment'] ?? null, fn (Builder $query, string $payment) => $query->where('payment_status', $payment))
            ->when($filters['plan'] ?? null, fn (Builder $query, string $plan) => match ($plan) {
                'balance' => $query->balanceDue(),
                default => $query->where('payment_plan', $plan),
            })
            ->when($filters['agent_tier'] ?? null, fn (Builder $query, string $tier) => $tier === 'none'
                ? $query->whereNotNull('agent_id')->whereNull('agent_tier_id')
                : $query->where('agent_tier_id', $tier))
            ->when($filters['agent'] ?? null, fn (Builder $query, int|string $agent) => $query->where('agent_id', $agent));

        // The tab: "new" unless one is chosen (an old ?status= link with no tab shows every stage)
        $stage = $filters['stage'] ?? (isset($filters['status']) ? 'all' : 'new');
        $inStage = fn (Builder $query, string $stage) => match ($stage) {
            'all' => $query,
            'reconfirm' => $query->reconfirmPending(),
            default => $query->atStage($stage),
        };
        $inChannel = fn (Builder $query) => ($filters['channel'] ?? null) ? $query->channel($filters['channel']) : $query;

        $bookings = $inChannel($inStage($filtered(), $stage))
            ->with(['sailing.cruise', 'cabinCategory', 'seller', 'agent', 'agentTier'])
            // "Balance due": the soonest due date first, to chase in order
            ->when(($filters['plan'] ?? null) === 'balance', fn (Builder $query) => $query->orderBy('balance_due_date'))
            // Reconfirm requests: the one waiting longest first
            ->when($stage === 'reconfirm', fn (Builder $query) => $query->orderBy('reconfirm_requested_at'))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        // Each tab counts within the chosen channel, each channel within the chosen tab
        $counts = [
            'stages' => collect([...Booking::STAGES, 'reconfirm', 'all'])
                ->mapWithKeys(fn (string $s) => [$s => $inChannel($inStage($filtered(), $s))->count()])->all(),
            'all' => $inStage($filtered(), $stage)->count(),
            'b2c' => $inStage($filtered(), $stage)->channel('b2c')->count(),
            'agent' => $inStage($filtered(), $stage)->channel('agent')->count(),
        ];

        return view('admin.bookings.index', [
            'bookings' => $bookings,
            'filters' => $filters,
            'stage' => $stage,
            'counts' => $counts,
            // Reconfirm requests tab: each booking's price today against the booked one, and whether it can still be
            // restored (AgentReconfirm::check(), the same check the agent saw), by booking id
            'reconfirmChecks' => $stage === 'reconfirm'
                ? $bookings->getCollection()->mapWithKeys(fn (Booking $b) => [$b->id => $reconfirm->check($b)])->all()
                : null,
            'agentTiers' => AgentTier::options(),
            // Agents who have booked, for the "Agent" filter
            'agents' => User::visibleTo($user)->whereIn('id', Booking::query()->whereNotNull('agent_id')->select('agent_id'))
                ->orderBy('company_name')->orderBy('name')->get(['id', 'name', 'company_name']),
        ]);
    }

    public function show(Booking $booking, BookingService $bookings): View
    {
        $this->visible($booking);
        Gate::authorize('view-booking', $booking);
        $booking->load(['sailing.cruise.ship', 'cabinCategory', 'cabins.cabinCategory', 'cabins.travellers', 'travellers', 'payments.recordedBy', 'payments.receipts', 'adminDiscountedBy', 'promoCode', 'user', 'seller', 'agent', 'agentTier', 'onlinePayments']);

        // Cancelled: whether it can be restored, for the people who may (restore()), and at what price today: a
        // change, up or down, is shown and has to be approved first (BookingService::restorePrice())
        $restore = $booking->status === BookingStatus::Cancelled && Gate::allows('cancel-bookings')
            ? $bookings->restoreProblems($booking)
            : null;
        if ($restore && ! $restore['blocking']) {
            $restore['price'] = $bookings->restorePrice($booking);
        }

        return view('admin.bookings.show', [
            'booking' => $booking,
            'policy' => $this->cancellationRule($booking),
            // The packages of the sailing (Admin → Cruises → Packages), so the team knows what the guest gets
            'packages' => $booking->sailing?->packages() ?? collect(),
            'restore' => $restore,
        ]);
    }

    public function update(Request $request, Booking $booking): RedirectResponse
    {
        $this->visible($booking);
        Gate::authorize('view-booking', $booking);
        $booking->update($request->validate(['admin_notes' => ['nullable', 'string', 'max:5000']]));

        return back()->with('status', 'Notes saved.');
    }

    /** Admins only (gate cancel-bookings, also on the route): supervisors and sellers get 403. */
    public function cancel(Booking $booking): RedirectResponse
    {
        $this->visible($booking);
        Gate::authorize('cancel-bookings');
        abort_if($booking->status === BookingStatus::Cancelled, 409);

        $booking->forceFill(['status' => BookingStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => Booking::CANCELLED_BY_STAFF])->save();
        $booking->syncPaymentTotals();

        return back()->with('status', "Booking {$booking->reference} cancelled. Record any refund below.");
    }

    /**
     * Restore a cancelled booking to confirmed, e.g. one cancelled automatically for non-payment whose guest has
     * since paid. Same people as cancelling (gate cancel-bookings, also on the route). Never on a sailing that has
     * departed or was cancelled; when its cabins are no longer available (closed, sold out, capacity) only with
     * override_availability ticked (BookingService::restoreProblems()).
     *
     * Step 57: with nothing paid, the booking is held again for config cruise.hold_hours (24) hours from now
     * (hold_until; restored_at marks where that hold began), so bookings:cancel-unpaid cancels it again only if that
     * new hold passes with nothing paid. Anything paid (part payments too) keeps it, as for every booking: no hold.
     * The guest is emailed (App\Mail\BookingRestored, in the booking's language), and the agent too on an agent
     * booking; the team notes record the restore, the new hold and who was emailed.
     *
     * The price is checked again under the lock (BookingService::restorePrice(): today's cabin prices, the booking's
     * own deal). Unchanged: restored as it is. Changed, up or down: restored only with confirm_price_change and
     * expected_total, the new price the admin approved in the dialog on the booking page; without them, or when the
     * price moved again since the page was shown, nothing changes and the page opens the dialog with today's price.
     * Approved: the totals and what is left to pay follow the new price, and the team notes record old → new.
     */
    public function restore(Request $request, Booking $booking, BookingService $bookings, StaffNotifier $notifier): RedirectResponse
    {
        $this->visible($booking);
        Gate::authorize('cancel-bookings');
        $override = $request->boolean('override_availability');
        $confirmPrice = $request->boolean('confirm_price_change');
        $expected = $request->input('expected_total');
        $staff = $request->user();
        $money = fn (float $usd) => Format::money($usd, 2);
        $signed = fn (float $usd) => ($usd > 0 ? '+' : '').Format::money($usd, 2);
        // Set inside the transaction: the price needs approving (the page opens its dialog), or what was approved
        $review = false;
        $repriced = null;
        // The agent had asked to reconfirm it: the restore approves that request
        $approved = false;

        $error = DB::transaction(function () use ($booking, $bookings, $override, $confirmPrice, $expected, $staff, $money, $signed, &$review, &$repriced, &$approved) {
            // Read again under a lock: someone else may have restored it meanwhile
            $locked = Booking::query()->lockForUpdate()->find($booking->id);
            if ($locked->status !== BookingStatus::Cancelled) {
                return "Booking {$booking->reference} is not cancelled: there is nothing to restore.";
            }

            $problems = $bookings->restoreProblems($locked, lock: true);
            if ($problems['blocking']) {
                return "Booking {$booking->reference} can't be restored: ".implode(' ', $problems['blocking']);
            }
            if ($problems['availability'] && ! $override) {
                return "Booking {$booking->reference} was not restored: ".implode(' ', $problems['availability'])
                    .' Tick "Restore anyway" to restore it regardless.';
            }

            // Today's price: a change is never restored without the admin's explicit approval of that exact price
            $price = $bookings->restorePrice($locked, lock: true);
            if ($price && $price['changed']) {
                $change = "{$money($price['old'])} when booked, {$money($price['new'])} today ({$signed($price['diff'])})";
                if (! $confirmPrice) {
                    $review = true;

                    return "Booking {$booking->reference} was not restored: its price has changed ({$change}). Approve the new price to restore it.";
                }
                if (! is_numeric($expected) || round((float) $expected, 2) !== $price['new']) {
                    $review = true;

                    return "Booking {$booking->reference} was not restored: the price changed again while you were reviewing it ({$change}). Check the new price and approve it again.";
                }
            }

            // The agent's reconfirm request (agent portal), if any, is answered by the restore; an earlier decline no
            // longer applies (cancelled again later, the agent can ask again)
            $approved = $locked->hasPendingReconfirm();
            $locked->forceFill([
                'status' => BookingStatus::Confirmed, 'cancelled_at' => null, 'cancel_reason' => null, 'restored_at' => now(),
                'reconfirm_requested_at' => null, 'reconfirm_request_note' => null,
                'reconfirm_declined_at' => null, 'reconfirm_decline_reason' => null,
            ])->save();
            if ($price && $price['changed']) {
                $bookings->applyRestorePrice($locked, $price);
                $repriced = $price;
            }
            // Payments may have been recorded while it was cancelled: the totals first, then the hold
            $locked->syncPaymentTotals();
            // Nothing paid: a new hold from now, then cancelled automatically again if still nothing is paid
            $hours = (int) config('cruise.hold_hours');
            $locked->forceFill(['hold_until' => $hours > 0 && (float) $locked->amount_paid <= 0 ? now()->addHours($hours) : null]);

            // The hidden super admin is not named (as on payments)
            $who = $staff->isSuperAdmin() ? 'an administrator' : $staff->name;
            $hold = $locked->holdForDisplay();
            $note = '['.now()->format('j M Y, H:i')."] Restored to confirmed by {$who}."
                .($approved ? " Agent's reconfirm request approved." : '')
                .($problems['availability'] ? ' Availability overridden: '.implode(' ', $problems['availability']) : '')
                .($repriced
                    ? " Price changed since booking: {$money($repriced['old'])} → {$money($repriced['new'])} ({$signed($repriced['diff'])}), new price approved by {$who}."
                        .($repriced['adminDiscount'] > 0 ? " Admin discount kept: −{$money($repriced['adminDiscount'])}, net total {$money($repriced['grandTotal'])}." : '')
                        .' Received '.$money($repriced['paid']).', still due '.$money($repriced['due']).'.'
                        .($repriced['overpaid'] > 0 ? " Received {$money($repriced['overpaid'])} more than the new total: refund it." : '')
                    : ($price ? '' : ' Price not checked: a cabin type is no longer offered on this sailing, so it keeps its price.'))
                .($hold
                    ? " Nothing paid: held again for {$hold['hours']} hours, until ".$hold['until']->format('j M Y, H:i').' Cairo time, then cancelled automatically if still unpaid.'
                    : ' Already paid in part or in full: no hold.');
            $locked->forceFill(['admin_notes' => trim(($locked->admin_notes ? $locked->admin_notes."\n" : '').$note)])->save();

            return null;
        });

        if ($error) {
            // A price to approve: the booking page opens its dialog with today's price
            return redirect()->route('admin.bookings.show', $booking)->with('error', $error)
                ->with('restore_price_review', $review);
        }

        // After the transaction: the booking is restored whatever happens to the emails
        $booking->refresh();
        if ($approved) {
            $notifier->reconfirmAnswered($booking);
        }
        [$sent, $failed] = $this->sendRestoredEmails($booking);
        $line = '['.now()->format('j M Y, H:i').'] '.($sent ? 'Restore email sent to '.implode(' and ', $sent).'.' : '')
            .($failed ? ($sent ? ' ' : '').'Restore email could not be sent to '.implode(' and ', $failed).'.' : '');
        $booking->forceFill(['admin_notes' => trim($booking->admin_notes."\n".$line)])->save();

        $hold = $booking->holdForDisplay();
        $status = "Booking {$booking->reference} restored to confirmed."
            .($approved ? ' The agent\'s reconfirm request is approved.' : '')
            .($repriced ? " New price {$money($repriced['new'])} (was {$money($repriced['old'])}), still due {$money($repriced['due'])}." : '')
            .($hold ? " Held {$hold['hours']} hours, until ".$hold['until']->format('j M Y, H:i').' Cairo time.' : '')
            .($sent ? ' Emailed to '.implode(' and ', $sent).'.' : '');
        $redirect = redirect()->route('admin.bookings.show', $booking)->with('status', $status);

        return $failed
            ? $redirect->with('error', 'The restore email could not be sent to '.implode(' and ', $failed).': let them know yourself.')
            : $redirect;
    }

    /**
     * Decline the agent's request to reconfirm their cancelled booking (Admin → Bookings → Reconfirm requests, or the
     * booking page). Same people as restoring (gate cancel-bookings, also on the route). The booking stays cancelled
     * and leaves the Reconfirm requests tab; the agent sees the decline and the optional reason on their booking page
     * (App\Services\AgentReconfirm::decline()) and is emailed (App\Mail\ReconfirmDeclined, sent now like the restore
     * email; the team notes record whether it went out, and a failure is reported to the admin).
     */
    public function declineReconfirm(Request $request, Booking $booking, AgentReconfirm $reconfirm): RedirectResponse
    {
        $this->visible($booking);
        Gate::authorize('cancel-bookings');
        $data = $request->validate(['decline_reason' => ['nullable', 'string', 'max:1000']]);

        if (! $reconfirm->decline($booking, $request->user(), $data['decline_reason'] ?? null)) {
            return redirect()->route('admin.bookings.show', $booking)
                ->with('error', "Booking {$booking->reference} has no reconfirm request waiting: it was already answered.");
        }

        // After the decline is saved: the email never undoes it
        $booking->refresh();
        $email = $booking->agent?->email;
        $sent = false;
        if ($email) {
            try {
                Mail::to($email, $booking->agent->name)->send(new ReconfirmDeclined($booking, $booking->reconfirm_decline_reason));
                $sent = true;
            } catch (Throwable $e) {
                report($e);
            }
        }
        $line = '['.now()->format('j M Y, H:i').'] '.match (true) {
            ! $email => 'Decline email not sent: the agent account no longer exists.',
            $sent => "Decline email sent to the agent ({$email}).",
            default => "Decline email could not be sent to the agent ({$email}).",
        };
        $booking->forceFill(['admin_notes' => trim($booking->admin_notes."\n".$line)])->save();

        $redirect = redirect()->route('admin.bookings.show', $booking)
            ->with('status', "Reconfirm request for booking {$booking->reference} declined. The booking stays cancelled."
                .($sent ? " The agent was emailed ({$email})." : ''));

        return $sent ? $redirect : $redirect->with('error', $email
            ? "The decline email could not be sent to {$email}: let the agent know yourself."
            : 'The agent account no longer exists, so no email was sent.');
    }

    /**
     * The restore email (App\Mail\BookingRestored): to the booking's contact email and, on an agent booking, to the
     * agent as well when that is another address. Sent now, like the booking email; a failure is reported.
     *
     * @return array{0: list<string>, 1: list<string>} the addresses sent to, and those that failed
     */
    private function sendRestoredEmails(Booking $booking): array
    {
        $to = [$booking->contact_email => null];
        $agent = $booking->isAgentBooking() ? $booking->agent : null;
        if ($agent?->email && strcasecmp($agent->email, $booking->contact_email) !== 0) {
            $to[$agent->email] = $agent->name;
        }

        $sent = $failed = [];
        foreach ($to as $email => $greet) {
            try {
                Mail::to($email)->send(new BookingRestored($booking, $greet));
                $sent[] = $email;
            } catch (Throwable $e) {
                report($e);
                $failed[] = $email;
            }
        }

        return [$sent, $failed];
    }

    /**
     * Assign the booking to a staff member, or unassign it (empty seller_id). Done by admins and supervisors; any
     * admin, supervisor or seller can be chosen (not customers, agents or the hidden super admin). The column is
     * still called seller_id: it holds whoever the booking is assigned to.
     */
    public function assignSeller(Request $request, Booking $booking, StaffNotifier $notifier): RedirectResponse
    {
        $this->visible($booking);
        $staff = array_map(fn (UserRole $role) => $role->value, UserRole::staff());
        $data = $request->validate([
            'seller_id' => ['nullable', Rule::exists('users', 'id')->whereIn('role', $staff)],
        ], ['seller_id.exists' => 'Choose an admin, supervisor or seller.']);

        $booking->update(['seller_id' => $data['seller_id'] ?? null]);
        // The bell of the person it was given to: only when it changed, and not when someone takes it themselves
        if ($booking->wasChanged('seller_id') && $booking->seller_id) {
            $notifier->assigned($booking, $booking->seller()->first(), $request->user());
        }
        $seller = $booking->seller()->value('name');

        return back()->with('status', $seller
            ? "Booking {$booking->reference} assigned to {$seller}."
            : "Booking {$booking->reference} is no longer assigned to a seller.");
    }

    public function storePayment(Request $request, Booking $booking, BookingPayments $payments): RedirectResponse
    {
        $this->visible($booking);
        Gate::authorize('view-booking', $booking);
        $data = $request->validate([
            'type' => ['required', Rule::enum(PaymentType::class)],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'received_at' => ['required', 'date', 'before_or_equal:now'],
            // Step 63: email the guest a receipt (what was received, what is left, by when)
            'notify_guest' => ['nullable', 'boolean'],
            // Sent only by the late payment form of a departed sailing, shown to admins once they press "Accept a
            // late payment" (BookingPayments::record() checks the gate too)
            'late_payment' => ['nullable', 'boolean'],
            // Optional proof, several files: photos or PDFs (checked on the content), each within the upload limit
            'receipts' => ['nullable', 'array', 'max:'.PaymentReceipt::MAX_FILES],
            'receipts.*' => ['file', 'mimes:'.implode(',', PaymentReceipt::TYPES), 'max:'.intdiv(PaymentReceipt::maxBytes(), 1024)],
        ], [
            'amount.min' => __('admin_payments.errors.amount_positive'),
            'receipts.max' => 'Attach at most '.PaymentReceipt::MAX_FILES.' receipts at a time.',
            'receipts.*.mimes' => 'Receipt :position must be a photo (JPG, PNG, WebP) or a PDF.',
            // "uploaded": PHP refused it before Laravel saw it, almost always because of its size
            'receipts.*.max' => $tooBig = 'Receipt :position is too large: the limit is '.PaymentReceipt::maxLabel().' per file. Send a smaller photo or PDF.',
            'receipts.*.uploaded' => $tooBig,
        ]);
        unset($data['receipts'], $data['notify_guest'], $data['late_payment']);
        // Step 63: was the deposit still missing before this payment? (then this one may complete it)
        $depositWasMissing = $booking->depositOutstanding() > 0;

        // Files first; if the entry can't be saved, they are removed again (no orphan files)
        $stored = [];
        try {
            foreach ($request->file('receipts', []) as $file) {
                $stored[] = PaymentReceipt::store($file, $booking);
            }

            // Locked, checked again on the locked booking (at most what is still due / received), totals and status
            // updated: step 46. Over the limit → a ValidationException on "amount", the files go below
            $payment = $payments->record($booking, $data, $request->user(), $stored, $request->boolean('late_payment'));
        } catch (Throwable $e) {
            foreach ($stored as $receipt) {
                Storage::disk(PaymentReceipt::DISK)->delete($receipt['path']);
            }
            throw $e;
        }

        $what = $data['type'] === PaymentType::Refund->value ? 'Refund' : ($payment->after_departure ? 'Late payment (after departure)' : 'Payment');
        $with = match (count($stored)) {
            0 => '.',
            1 => ' with 1 receipt.',
            default => ' with '.count($stored).' receipts.',
        };

        // A payment on a cancelled booking (e.g. cancelled for non-payment): it stays cancelled until restored (not
        // once the sailing has departed: it can't be restored any more)
        $still = $data['type'] === PaymentType::Payment->value && $booking->status === BookingStatus::Cancelled && ! $payment->after_departure
            ? ' The booking is still cancelled: restore it if the guest is keeping it.'
            : '';

        // Step 63: the guest's receipt (payments only, on a booking that is not cancelled)
        $emailed = '';
        if ($request->boolean('notify_guest') && $data['type'] === PaymentType::Payment->value && $booking->status !== BookingStatus::Cancelled) {
            $purpose = match (true) {
                $depositWasMissing && $booking->depositIsPaid() => 'deposit',
                $booking->isDepositPlan() => 'balance',
                default => 'full',
            };
            try {
                Mail::to($booking->contact_email)->send(new \App\Mail\PaymentReceived($booking, (float) $data['amount'], $purpose));
                $emailed = " Receipt emailed to {$booking->contact_email}.";
                $booking->forceFill(['admin_notes' => trim(($booking->admin_notes ? $booking->admin_notes."\n" : '').'['.now()->format('j M Y, H:i').'] Payment receipt ('.$purpose.', '.config('cruise.currency_symbol').number_format((float) $data['amount'], 2).') emailed to the guest.')])->save();
            } catch (Throwable $e) {
                report($e);
                $emailed = ' The receipt email could not be sent: let the guest know yourself.';
            }
        }

        return back()->with('status', "{$what} of ".config('cruise.currency_symbol').number_format($data['amount'], 2).' recorded'.$with.$still.$emailed);
    }

    /**
     * Give or change the booking's admin discount (step 46): a fixed USD amount or a percent of the total before
     * it, with a reason. Admins only (gate discount-bookings, also on the route). The limits are checked on the locked
     * booking in BookingPayments::applyDiscount().
     */
    public function applyDiscount(Request $request, Booking $booking, BookingPayments $payments): RedirectResponse
    {
        $this->visible($booking);
        Gate::authorize('discount-bookings');
        $data = $request->validate([
            'discount_type' => ['required', Rule::enum(AdminDiscountType::class)],
            'discount_value' => ['required', 'numeric', 'gt:0', 'max:1000000', Rule::when($request->input('discount_type') === AdminDiscountType::Percentage->value, ['max:100'])],
            'discount_reason' => ['required', 'string', 'max:500'],
        ], [
            'discount_value.gt' => __('admin_payments.errors.discount_positive'),
            'discount_value.max' => $request->input('discount_type') === AdminDiscountType::Percentage->value
                ? __('admin_payments.errors.percent_max')
                : __('validation.max.numeric', ['attribute' => __('admin_payments.discount.value'), 'max' => '1,000,000']),
            'discount_reason.required' => __('admin_payments.errors.reason_required'),
        ], [
            'discount_type' => __('admin_payments.discount.type'),
            'discount_value' => __('admin_payments.discount.value'),
            'discount_reason' => __('admin_payments.discount.reason'),
        ]);

        $had = $booking->hasAdminDiscount();
        $payments->applyDiscount($booking, AdminDiscountType::from($data['discount_type']), (float) $data['discount_value'], trim($data['discount_reason']), $request->user());

        return redirect()->route('admin.bookings.show', $booking)->with('status', __($had ? 'admin_payments.discount.updated' : 'admin_payments.discount.saved', [
            'amount' => config('cruise.currency_symbol').number_format((float) $booking->admin_discount_amount, 2),
            'net' => config('cruise.currency_symbol').number_format((float) $booking->grand_total, 2),
            'due' => config('cruise.currency_symbol').number_format($booking->amountDue(), 2),
        ]));
    }

    /** Take the admin discount off (step 46): same people as giving it. */
    public function removeDiscount(Request $request, Booking $booking, BookingPayments $payments): RedirectResponse
    {
        $this->visible($booking);
        Gate::authorize('discount-bookings');
        $payments->removeDiscount($booking, $request->user());

        return redirect()->route('admin.bookings.show', $booking)->with('status', __('admin_payments.discount.removed', [
            'net' => config('cruise.currency_symbol').number_format((float) $booking->grand_total, 2),
        ]));
    }

    /**
     * One receipt of a payment, for staff who can see the booking (sellers: their assigned bookings). Opens in the
     * browser (photos, PDF), or downloads with ?download=1 under the name it was uploaded with.
     */
    public function receipt(Request $request, Booking $booking, Payment $payment, PaymentReceipt $receipt): StreamedResponse
    {
        $this->visible($booking);
        Gate::authorize('view-booking', $booking);
        abort_unless($payment->booking_id === $booking->id && $receipt->payment_id === $payment->id && $receipt->fileExists(), 404);

        $disk = Storage::disk(PaymentReceipt::DISK);
        $headers = [
            // The type found from the content when it was checked, never the browser's guess
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];
        // A photo never runs anything (not set on PDFs: Chrome's PDF viewer refuses sandboxed documents)
        if ($receipt->isImage()) {
            $headers['Content-Security-Policy'] = 'sandbox';
        }

        return $request->boolean('download')
            ? $disk->download($receipt->path, $receipt->name, $headers)
            : $disk->response($receipt->path, $receipt->name, $headers);
    }

    public function destroyPayment(Booking $booking, Payment $payment): RedirectResponse
    {
        $this->visible($booking);
        abort_unless($payment->booking_id === $booking->id, 404);

        // Its receipt files go with it (Payment::booted)
        $payment->delete();
        $booking->syncPaymentTotals();

        return back()->with('status', 'Payment entry removed.');
    }

    /** The super admin's test accounts' bookings: 404 for everyone else in the panel (App\Support\TestAccounts). */
    private function visible(Booking $booking): void
    {
        TestAccounts::guard($booking, request()->user());
    }

    /**
     * Which line of the cancellation policy (config/cruise.php) applies today.
     */
    private function cancellationRule(Booking $booking): array
    {
        $days = (int) today()->diffInDays($booking->sailing->departure_date, false);
        // Step 63: a deposit booking follows the deposit policy's wording (same periods)
        $rows = $booking->isDepositPlan() ? \App\Support\Terms::depositCancellation(false)['rows'] : config('cruise.terms.cancellation');

        $row = match (true) {
            $days >= 121 => $rows[0],
            $days >= 61 => $rows[1],
            $days >= 15 => $rows[2],
            default => $rows[3],
        };

        return ['days' => $days, 'when' => $row[0], 'penalty' => $row[1]];
    }
}
