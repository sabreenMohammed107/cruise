<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To the guest (and to the agent, on an agent booking) when staff restored their cancelled booking to confirmed
 * (Admin\BookingController::restore(), step 57). The booking email's template (mail.booking-confirmed) with its own
 * title and intro: the booking is active again under the same reference and, with nothing paid, held for
 * config cruise.hold_hours (24) hours from the restore, until a day and time in Cairo, before it is cancelled
 * automatically. Booking details, the "View booking" link to the voucher and the cancellation policy as usual.
 * In the language the guest booked in; words in lang/{en,ar}/emails.php.
 */
class BookingRestored extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  ?string  $greet  the name to greet: the agent's on the agent's copy, else the primary guest's */
    public function __construct(public Booking $booking, public ?string $greet = null)
    {
        // Set here, not in envelope()/content(): Mailable::send() switches to $this->locale before building them
        $this->locale($booking->emailLocale());
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('emails.restored_subject', ['ref' => $this->booking->reference]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.booking-confirmed', with: [
            'booking' => $this->booking->loadMissing(BookingEmailData::RELATIONS),
            'password' => null,
            'restored' => true,
            'greet' => $this->greet,
        ]);
    }
}
