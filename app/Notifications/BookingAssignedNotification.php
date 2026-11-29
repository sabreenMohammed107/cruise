<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * In-panel notification (bell in layouts/admin): a booking was assigned to this staff member by someone else.
 * Sent by Admin\BookingController::assignSeller() (App\Services\StaffNotifier::assigned).
 *
 * Database channel only, not queued (see NewBookingCreatedNotification).
 */
class BookingAssignedNotification extends Notification
{
    public function __construct(public Booking $booking, public User $assignedBy) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $booking = $this->booking;
        $cruise = $booking->sailing?->cruise?->name ?? 'a cruise';

        return [
            'type' => 'booking_assigned',
            'booking_reference' => $booking->reference,
            'cruise_name' => $cruise,
            'assigned_by' => $this->assignedBy->name,
            'url' => route('admin.bookings.show', $booking->reference),
            'message' => "{$this->assignedBy->name} assigned booking {$booking->reference} ({$cruise}) to you.",
        ];
    }
}
