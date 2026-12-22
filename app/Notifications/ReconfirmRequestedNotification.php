<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Notification;

/**
 * In-panel notification (bell in layouts/admin): an agent asked, from the agent portal, for their booking that was
 * cancelled for non-payment to be reconfirmed (App\Services\AgentReconfirm). The team restores it from the booking
 * page. Sent by StaffNotifier::reconfirmRequested() to the same people as a new booking.
 *
 * Database channel only, not queued, like NewBookingCreatedNotification.
 */
class ReconfirmRequestedNotification extends Notification
{
    /** @param  bool  $priceChanged  today's price is not the price it was booked at */
    public function __construct(public Booking $booking, public bool $priceChanged = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $booking = $this->booking;
        $agent = $booking->agent;
        $who = $agent?->company_name ?: ($agent?->name ?: 'An agent');

        return [
            'type' => 'reconfirm_requested',
            'booking_reference' => $booking->reference,
            'url' => route('admin.bookings.show', $booking->reference),
            'message' => "{$who} asks to reconfirm cancelled booking {$booking->reference}"
                .($this->priceChanged ? ' (its price has changed).' : '.'),
        ];
    }
}
