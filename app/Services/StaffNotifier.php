<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\ContactMessage;
use App\Models\User;
use App\Notifications\BookingAssignedNotification;
use App\Notifications\ContactMessageAssignedNotification;
use App\Notifications\NewBookingCreatedNotification;
use App\Notifications\ReconfirmRequestedNotification;
use App\Support\TestAccounts;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * In-panel notifications for staff (the bell in layouts/admin, Admin\NotificationController). Like the booking emails
 * (D5), a failure here is reported and never stops the booking or the assignment: both are already saved.
 */
class StaffNotifier
{
    /**
     * A new booking: to everyone who assigns bookings (gate "assign-bookings": admins, supervisors, the super admin).
     * Not sellers, customers or agents. A booking of the super admin's test accounts goes to the super admin only,
     * since nobody else in the panel can open it (App\Support\TestAccounts).
     */
    public function newBooking(Booking $booking): void
    {
        $this->toBookingTeam($booking, new NewBookingCreatedNotification($booking));
    }

    /**
     * An agent asked to reconfirm their booking cancelled for non-payment (agent portal, App\Services\AgentReconfirm):
     * to the same people as a new booking. Admins restore it (gate cancel-bookings); supervisors see the request.
     */
    public function reconfirmRequested(Booking $booking, bool $priceChanged = false): void
    {
        $this->toBookingTeam($booking, new ReconfirmRequestedNotification($booking, $priceChanged));
    }

    /**
     * The team answered the agent's reconfirm request (restored the booking, or declined the request): its bell
     * notifications still unread, for everyone, are marked read, so nobody opens a request that is already handled.
     */
    public function reconfirmAnswered(Booking $booking): void
    {
        try {
            DatabaseNotification::query()
                ->where('type', ReconfirmRequestedNotification::class)
                ->whereNull('read_at')
                ->where('data->booking_reference', $booking->reference)
                ->update(['read_at' => now()]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Admins, supervisors and the super admin; a test account's booking to the super admin only. */
    private function toBookingTeam(Booking $booking, BaseNotification $notification): void
    {
        try {
            $roles = TestAccounts::owns($booking)
                ? [UserRole::SuperAdmin]
                : [UserRole::Admin, UserRole::Supervisor, UserRole::SuperAdmin];
            $staff = User::whereIn('role', $roles)->get();

            if ($staff->isNotEmpty()) {
                Notification::send($staff, $notification);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The booking was assigned to $to by $by. Nothing when it was unassigned, assigned to oneself, or is a test
     * account's booking (the person assigned could not open it).
     */
    public function assigned(Booking $booking, ?User $to, User $by): void
    {
        if (! $to || $to->is($by) || TestAccounts::owns($booking)) {
            return;
        }

        try {
            $to->notify(new BookingAssignedNotification($booking, $by));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** A contact message was assigned to $to by $by (step 61). Nothing when unassigned or taken by oneself. */
    public function contactMessageAssigned(ContactMessage $message, ?User $to, User $by): void
    {
        if (! $to || $to->is($by)) {
            return;
        }

        try {
            $to->notify(new ContactMessageAssignedNotification($message, $by));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
