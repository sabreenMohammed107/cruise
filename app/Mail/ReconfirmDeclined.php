<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To the agent when the team declined their request to reconfirm a booking cancelled for non-payment
 * (Admin\BookingController::declineReconfirm(), App\Services\AgentReconfirm::decline()): the booking stays cancelled,
 * with the reason the team gave, if any, and a link to the booking in the agent portal. Not to the guest: the agent
 * asked, the agent is answered. In the language the booking was made in; words in lang/{en,ar}/emails.php.
 */
class ReconfirmDeclined extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Booking $booking, public ?string $reason = null)
    {
        // Set here, not in envelope()/content(): Mailable::send() switches to $this->locale before building them
        $this->locale($booking->emailLocale());
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('emails.reconfirm_declined_subject', ['ref' => $this->booking->reference]));
    }

    public function content(): Content
    {
        $booking = $this->booking->loadMissing(['agent', 'sailing.cruise', 'travellers']);
        $guest = $booking->primaryTraveller();

        return new Content(view: 'mail.reconfirm-declined', with: [
            'booking' => $booking,
            'reason' => $this->reason,
            'name' => $booking->agent?->first_name ?: $booking->agent?->name,
            'guest' => $guest ? trim($guest->first_name.' '.$guest->last_name) : null,
            'url' => route('agent.bookings.show', $booking),
        ]);
    }
}
