<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Step 63: a payment was received on a booking. Sent to the guest when staff record a payment in Admin → Bookings
 * with "Email the guest a receipt" ticked (on by default for deposit bookings), and after an online payment
 * (App\Services\OnlinePayments, off until EasyKash is set up). Says what came in, what is left and by when, and,
 * on a deposit booking, that the booking is cancelled and the deposit kept if the balance isn't paid in time.
 *
 * $purpose: "deposit" (this payment completed the deposit), "balance" or "full". $team: the team's copy (USD).
 * In the booking's language; the guest sees the currency they booked in.
 */
class PaymentReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Booking $booking,
        public float $amount,
        public string $purpose,
        public bool $team = false,
        public ?string $charge = null,
    ) {
        $this->locale($booking->emailLocale());
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->team
            ? __('emails.paid_team_subject', ['ref' => $this->booking->reference, 'amount' => BookingEmailData::money($this->amount)])
            : __('emails.paid_subject', ['ref' => $this->booking->reference]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.payment-received', with: [
            'booking' => $this->booking->loadMissing(BookingEmailData::RELATIONS),
            'amount' => $this->amount,
            'purpose' => $this->purpose,
            'charge' => $this->charge,
            'team' => $this->team,
        ]);
    }
}
