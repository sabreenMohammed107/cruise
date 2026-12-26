<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Support\Format;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Agent portal (/agent): an agent asks the team to reconfirm their booking cancelled automatically for non-payment.
 * The agent never restores it: the request is recorded on the booking (reconfirm_requested_at, a line in the admin
 * notes), the team is notified (StaffNotifier::reconfirmRequested()), and an admin restores it from the booking page
 * (Admin\BookingController::restore(), which checks the price and the cabins again and asks to approve a new price).
 *
 * Before the request, the agent is shown what stands in the way, with the same checks the restore makes:
 *   - cancelled by staff (cancel_reason "staff"): no request, they talk to the team
 *   - the team declined an earlier request (reconfirm_declined_at, decline()): no new request, the reason is shown
 *   - the sailing departed or was cancelled (BookingService::restoreProblems() "blocking"): no request
 *   - its cabins are no longer available (closed, sold out, capacity): a warning, the request can still be sent
 *   - today's price is not the booked price (BookingService::restorePrice()): old, new and the difference, and the
 *     request needs accept_price_change
 */
class AgentReconfirm
{
    public function __construct(private BookingService $bookings, private StaffNotifier $notifier) {}

    /**
     * Where a booking stands for a reconfirm request. Nothing for a booking that is not cancelled.
     *
     *   canRequest    the request button is shown (and accepted)
     *   reason        why not: "requested" (already sent), "by_staff", "declined" or "blocked"; null when it can be requested
     *   requestedAt   when the agent asked (reconfirm_requested_at), null if not yet
     *   declinedAt    when the team declined the request (reconfirm_declined_at), with declineReason, else null
     *   unavailable   its cabins are not available now (a warning: the team decides)
     *   price         BookingService::restorePrice(), null when it can't be priced today (a cabin type no longer offered)
     *   priceChanged  today's price is not the booked one: the request needs accept_price_change
     *
     * @return array{canRequest: bool, reason: ?string, requestedAt: ?\Carbon\CarbonInterface, declinedAt: ?\Carbon\CarbonInterface, declineReason: ?string, unavailable: bool, price: ?array, priceChanged: bool}|null
     */
    public function check(Booking $booking): ?array
    {
        if ($booking->status !== BookingStatus::Cancelled) {
            return null;
        }

        $result = [
            'canRequest' => false, 'reason' => null, 'requestedAt' => $booking->reconfirm_requested_at,
            'declinedAt' => $booking->reconfirm_declined_at, 'declineReason' => $booking->reconfirm_decline_reason,
            'unavailable' => false, 'price' => null, 'priceChanged' => false,
        ];

        if ($booking->cancel_reason !== Booking::CANCELLED_UNPAID) {
            return ['reason' => 'by_staff'] + $result;
        }
        if ($booking->reconfirm_declined_at && ! $booking->reconfirm_requested_at) {
            return ['reason' => 'declined'] + $result;
        }
        $problems = $this->bookings->restoreProblems($booking);
        if ($problems['blocking']) {
            return ['reason' => 'blocked'] + $result;
        }

        $price = $this->bookings->restorePrice($booking);
        $result = [
            'unavailable' => (bool) $problems['availability'],
            'price' => $price,
            'priceChanged' => (bool) ($price['changed'] ?? false),
        ] + $result;

        return $booking->reconfirm_requested_at
            ? ['reason' => 'requested'] + $result
            : ['canRequest' => true] + $result;
    }

    /**
     * Record the agent's request: checked again here (the page may be old), refused with a validation error on
     * "reconfirm" when it can't be requested, or on "accept_price_change" when the price changed and the agent didn't
     * tick that they accept it. The booking stays cancelled.
     *
     * @return array the check() it was recorded with
     */
    public function request(Booking $booking, User $agent, ?string $note, bool $acceptPriceChange): array
    {
        $check = DB::transaction(function () use ($booking, $agent, $note, $acceptPriceChange) {
            // Read again under a lock: two clicks, or the team restoring it at the same moment
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $check = $this->check($locked);

            if (! $check || ! $check['canRequest']) {
                throw ValidationException::withMessages([
                    'reconfirm' => __('agent.reconfirm.refused.'.($check['reason'] ?? 'not_cancelled')),
                ]);
            }
            if ($check['priceChanged'] && ! $acceptPriceChange) {
                throw ValidationException::withMessages(['accept_price_change' => __('agent.reconfirm.accept_required')]);
            }

            $note = trim((string) $note);
            $price = $check['price'];
            $line = '['.now()->format('j M Y, H:i')."] Agent {$agent->name}".($agent->company_name ? " ({$agent->company_name})" : '')
                .' asked to reconfirm this booking from the agent portal.'
                .match (true) {
                    ! $price => ' Today\'s price could not be worked out (a cabin type is no longer offered).',
                    $check['priceChanged'] => ' Price changed since booking: '.Format::money($price['old'], 2).' → '.Format::money($price['new'], 2)
                        .' ('.($price['diff'] > 0 ? '+' : '').Format::money($price['diff'], 2).'), accepted by the agent.',
                    default => ' Price unchanged ('.Format::money($price['new'], 2).').',
                }
                .($check['unavailable'] ? ' Its cabins are not available at the moment: check before restoring.' : '')
                .($note !== '' ? ' Agent\'s note: "'.$note.'"' : '');

            $locked->forceFill([
                'reconfirm_requested_at' => now(),
                'reconfirm_request_note' => $note !== '' ? $note : null,
                'admin_notes' => trim(($locked->admin_notes ? $locked->admin_notes."\n" : '').$line),
            ])->save();

            return $check;
        });

        // After the transaction: the request is saved whatever happens to the notification
        $this->notifier->reconfirmRequested($booking->fresh(), $check['priceChanged']);

        return $check;
    }

    /**
     * The team declines the agent's pending request (Admin\BookingController::declineReconfirm(), gate
     * cancel-bookings). The booking stays cancelled; the request leaves Admin → Bookings → Reconfirm requests; the
     * agent sees on their booking page that it was declined, with $reason, and can't ask again (restoring it later
     * still works, and clears this). Its unread bell notifications are marked read.
     *
     * @return bool false when there was no pending request to decline (already answered meanwhile)
     */
    public function decline(Booking $booking, User $staff, ?string $reason): bool
    {
        $declined = DB::transaction(function () use ($booking, $staff, $reason) {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if (! $locked->hasPendingReconfirm()) {
                return false;
            }

            $reason = trim((string) $reason);
            // The hidden super admin is not named (as on restores and payments)
            $who = $staff->isSuperAdmin() ? 'an administrator' : $staff->name;
            $line = '['.now()->format('j M Y, H:i')."] Agent's reconfirm request declined by {$who}."
                .($reason !== '' ? ' Reason given to the agent: "'.$reason.'"' : ' No reason given.')
                .' The booking stays cancelled.';

            $locked->forceFill([
                'reconfirm_requested_at' => null,
                'reconfirm_request_note' => null,
                'reconfirm_declined_at' => now(),
                'reconfirm_decline_reason' => $reason !== '' ? $reason : null,
                'admin_notes' => trim(($locked->admin_notes ? $locked->admin_notes."\n" : '').$line),
            ])->save();

            return true;
        });

        if ($declined) {
            $this->notifier->reconfirmAnswered($booking);
        }

        return $declined;
    }
}
