<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Notification;

/**
 * In-panel notification (bell in layouts/admin): a booking was just made on the website (or from the chat).
 * Sent by BookingService::confirm() to the staff who assign bookings (App\Services\StaffNotifier::newBooking).
 *
 * Database channel only, and not queued: QUEUE_CONNECTION is "database", and with no worker running a queued
 * notification would never arrive. Writing one row per recipient is quick enough to do in the request.
 */
class NewBookingCreatedNotification extends Notification
{
    public function __construct(public Booking $booking) {}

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
        $customer = self::customerName($booking);
        $total = config('cruise.currency_symbol').number_format((float) $booking->grand_total, 2);

        return [
            'type' => 'new_booking',
            'booking_reference' => $booking->reference,
            'cruise_name' => $cruise,
            'customer_name' => $customer,
            'grand_total' => (float) $booking->grand_total,
            'currency' => $booking->currency,
            'url' => route('admin.bookings.show', $booking->reference),
            'message' => "New booking {$booking->reference}: {$customer}, {$cruise}, {$total}.",
        ];
    }

    /** The primary guest's name, else the account's name, else the contact email. */
    public static function customerName(Booking $booking): string
    {
        $guest = $booking->primaryTraveller();
        $name = $guest ? trim("{$guest->first_name} {$guest->last_name}") : '';

        return $name ?: ($booking->user?->name ?: $booking->contact_email);
    }
}
