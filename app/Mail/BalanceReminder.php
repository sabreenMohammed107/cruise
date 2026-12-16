<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Step 63, deposit bookings (command bookings:balance-reminders):
 *   guest, $days 7 or 3   the balance is due by bookings.balance_due_date in $days days: pay it, or the booking is
 *                         cancelled and the deposit kept (in the guest's language and booked currency)
 *   team                  the same reminder ($overdue false), or: the date has passed and the balance is still due
 *                         ($overdue true), amounts in USD. Both in the booking's language, like the team's booking email.
 */
class BalanceReminder extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Booking $booking, public int $days, public bool $team = false, public bool $overdue = false)
    {
        $this->locale($booking->emailLocale());
    }

    public function envelope(): Envelope
    {
        $vars = ['ref' => $this->booking->reference, 'days' => $this->days, 'amount' => BookingEmailData::money($this->booking->amountDue())];

        return new Envelope(subject: match (true) {
            $this->team && $this->overdue => __('emails.overdue_team_subject', $vars),
            $this->team => __('emails.reminder_team_subject', $vars),
            default => __('emails.reminder_subject', $vars),
        });
    }

    public function content(): Content
    {
        return new Content(view: 'mail.balance-reminder', with: [
            'booking' => $this->booking->loadMissing(BookingEmailData::RELATIONS),
            'days' => $this->days,
            'team' => $this->team,
            'overdue' => $this->overdue,
        ]);
    }
}
