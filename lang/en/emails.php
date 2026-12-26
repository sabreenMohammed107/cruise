<?php

/*
| Booking emails (App\Mail\BookingConfirmed to the guest, App\Mail\NewBookingForTeam to the team), step 20.
| Sent in the language the guest booked in (bookings.locale). Same keys in lang/ar/emails.php.
*/

return [
    'brand' => 'Safer Cruise',
    'tagline' => 'by :site',

    // Guest: booking confirmation
    'guest_subject' => 'Your cruise is booked: :ref',
    'guest_title' => 'Your cruise is booked',
    'guest_greeting' => 'Hello :name,',
    'guest_intro' => 'Thank you for booking with Safer Cruise. We have received your booking and your cabin is held for you.',
    // The hold (bookings.hold_until): nothing paid by then, the booking is cancelled automatically
    'hold_note' => 'Your booking is held for :hours hours, until :date, :time Cairo time. If no payment is received by then, it is cancelled automatically.',
    'next_title' => 'What happens next',
    'next_contact' => 'Our team will contact you within :hours hours on :phone to arrange payment.',
    'next_no_online' => 'There is nothing to pay online.',
    'next_documents' => 'Bring a passport valid for at least six months to check-in.',
    'view_booking' => 'View your booking',
    'questions' => 'Questions? Message us on WhatsApp.',
    // Short policy at the end of the guest's booking email (mail/partials/cancellation-policy, text from config/cruise_terms.php)
    'policy_title' => 'Cancellation & Modification Policy',
    'policy_changes' => 'Changes to your booking',
    'policy_link' => 'Read the full cancellation policy',
    'whatsapp' => 'WhatsApp',

    // Guest: booking cancelled automatically, nothing paid within the hold (App\Mail\BookingCancelled)
    'cancelled_subject' => 'Your booking :ref was cancelled',
    'cancelled_title' => 'Your booking was cancelled',
    'cancelled_intro' => "We didn't receive a payment for this booking within :hours hours of booking, so it was cancelled automatically and its cabin released.",
    'cancelled_again' => 'Still want to sail? You can book again at any time, subject to availability.',
    'cancelled_button' => 'Book again',
    'cancelled_paid' => 'Already paid? Message us on WhatsApp with your payment receipt and we will sort it out.',
    // ... cancelled again after a restore (step 57): nothing paid within the new hold
    'cancelled_intro_restored' => "We didn't receive a payment for this booking within :hours hours of it being restored, so it was cancelled automatically and its cabin released.",

    // Guest (and agent): booking restored by our team (App\Mail\BookingRestored, step 57), the booking email's layout
    'restored_subject' => 'Your booking :ref is active again',
    'restored_title' => 'Your booking is active again',
    'restored_intro' => 'Good news: our team has restored your booking :ref. It is active again under the same reference, and your cabin is held for you.',
    'restored_hold_title' => 'New :hours-hour hold to complete payment',
    'restored_hold' => 'Your booking is held for :hours hours from now, until :date, :time Cairo time. Please complete your payment before then: if no payment is received, the booking is cancelled automatically.',

    // Team: new booking
    'team_subject' => 'New booking :ref: arrange payment',
    'team_title' => 'New booking :ref',
    'team_intro' => 'Contact the guest within :hours hours to arrange payment of :amount.',
    'booked_in' => 'Booked in',
    'language_names' => ['en' => 'English', 'ar' => 'Arabic'],
    'booked_at' => 'Booked on',
    'account' => 'Account',
    'guest_checkout' => 'Guest checkout (no account)',
    'open_admin' => 'Open in admin',
    'call' => 'Call',
    'email_guest' => 'Email',

    // Shared booking details
    'reference' => 'Booking reference',
    'status' => 'Status',
    'confirmed' => 'Confirmed',
    'trip' => 'Your trip',
    'trip_team' => 'Trip',
    'cruise' => 'Cruise',
    'ship' => 'Ship',
    'sailing_code' => 'Sailing',
    'departs' => 'Departs',
    'returns' => 'Returns',
    'duration' => 'Duration',
    'route' => 'Route',
    'cabins_title' => 'Cabins and guests',
    // The packages of the sailing (Admin → Cruises → Packages): :name is the package name
    'package_offer' => 'You can also enjoy the :name',
    'cabin_n' => 'Cabin :n',
    'travellers' => 'Travellers',
    'primary' => 'Primary guest',
    'born' => 'Born :date',
    'contact' => 'Contact',
    'price_title' => 'Price',
    'fare' => 'Cruise fare',
    'fees' => 'Port & departure taxes',
    'tax_included' => 'Tax included',
    'discount' => 'Discount',
    'discount_code' => 'Discount (:code)',
    // Given by the team after booking (step 46)
    'admin_discount' => 'Special discount',
    'offer' => 'Offer: :name', // time-limited offers (Admin → Offers)
    'agent_discount' => 'Agent commission', // agent bookings: already in the fare
    'agent_saved' => ':amount saved',
    'total' => 'Total',
    'paid' => 'Paid',
    'due' => 'Amount due',
    'prices_note' => 'Prices in US dollars, for the whole cruise.',
    // Guest email of a booking made in EGP (bookings.display_currency): the booked currency only, no exchange rate
    // and no USD amount (step 62). The team email stays in USD.
    'prices_note_display' => 'Prices in :currency, for the whole cruise.',
    'currency_names' => ['EGP' => 'Egyptian pounds'],
    // Team email only (internal): the amount the guest's voucher shows, without the exchange rate (step 62)
    'guest_currency' => 'The guest booked in :currency: their voucher and email show :total.',

    // Customer: forgot password (App\Notifications\ResetPassword)
    'reset_subject' => 'Reset your Safer Cruise password',
    'reset_title' => 'Reset your password',
    'reset_intro' => 'We received a request to reset the password for your Safer Cruise account. Click the button below to choose a new one.',
    'reset_button' => 'Choose a new password',
    'reset_expires' => 'This link expires in :minutes minutes.',
    'reset_ignore' => "If you didn't ask for this, you can ignore this email: your password stays the same.",
    'reset_footer' => 'You received this email because a password reset was requested for your account on Safer Cruise.',

    // Approved agent: sign-in details (App\Notifications\AgentApproved)
    'agent_subject' => 'Your Safer Cruise agent account is ready',
    'agent_title' => 'Welcome aboard, partner',
    'agent_intro' => 'Your agent application for :company has been approved. Sign in on the website to see your agent rates on every cruise and book for your clients.',
    'agent_details' => 'Your sign-in details',
    'agent_email' => 'Email',
    'agent_password' => 'Temporary password',
    'agent_change_password' => 'For your security, change this password after you sign in: My account → Password.',
    'agent_button' => 'Sign in',
    'agent_footer' => 'You received this email because your agent application on Safer Cruise was approved.',

    // To the agent: the team declined their request to reconfirm a cancelled booking (App\Mail\ReconfirmDeclined)
    'reconfirm_declined_subject' => 'Your request to reconfirm booking :ref was declined',
    'reconfirm_declined_title' => 'Reconfirm request declined',
    'reconfirm_declined_intro' => 'Our team has reviewed your request to reconfirm booking :ref and could not reconfirm it. The booking stays cancelled and its cabins are not held.',
    'reconfirm_declined_booking' => 'Booking',
    'reconfirm_declined_reason' => 'Reason from our team',
    'reconfirm_declined_next' => 'If your client would still like to travel, please contact us or make a new booking from the website.',
    'reconfirm_declined_button' => 'View the booking',
    'reconfirm_declined_footer' => 'You received this email because you asked to reconfirm this booking from the Safer Cruise agent portal.',

    // Guest booking without an account: one is made for them, sign-in details in the booking email (App\Services\GuestAccounts)
    'new_account_title' => 'Welcome aboard: your Safer Cruise account is ready',
    'new_account_intro' => 'We created an account for you with this email, so you can sign in at any time to see this booking, its payment status and your future trips.',
    'new_account_button' => 'Sign in to my account',
    'new_account_change_password' => 'For your security, change this password after you sign in: My account → Password. Lost it? Use "Forgot password?" on the sign-in page.',
    'team_account_created' => 'New account created with this booking; sign-in details were sent to the guest.',

    // Step 63: deposit plan, online payment, balance reminders
    'deposit_title' => 'Your deposit plan',
    'deposit_line' => 'Deposit (:percent%)',
    'remaining_line' => 'Remaining balance',
    'due_line' => 'Balance due by',
    'due_value' => ':date (:days days before departure)',
    'price_locked' => 'Your price is locked in once the deposit is paid.',
    'deposit_warning' => 'If the remaining balance is not paid :days days before departure, the booking is cancelled and the deposit is kept.',
    'deposit_policy_title' => 'Cancellation policy for your deposit booking',
    'next_pay_online' => 'Pay :amount online now to secure your booking.',
    'pay_online_button' => 'Pay :amount now',
    'paid_subject' => 'Payment received · :ref',
    'paid_title' => 'We received your payment',
    'paid_intro' => 'Thank you! We received your payment of :amount for booking :ref.',
    'paid_deposit_intro' => 'Thank you! We received your deposit of :amount for booking :ref. Your price is locked in; your booking will be confirmed once the remaining balance is paid.',
    'paid_balance_left' => 'Remaining balance: :amount, due by :date.',
    // Part paid on the full plan (no balance due date): pending until the rest is paid
    'paid_partial_left' => 'Partly paid — awaiting the rest of the amount: :amount. Your booking will be confirmed once it is paid in full.',
    'paid_in_full' => 'Your booking is now paid in full.',
    'paid_team_subject' => '[Paid online] :ref · :amount',
    'paid_team_intro' => 'Booking :ref was paid online through EasyKash (:purpose): :amount, charged :charge.',
    'reminder_subject' => 'Reminder: your balance is due in :days days · :ref',
    'reminder_title' => 'Your remaining balance is due soon',
    'reminder_intro' => 'The remaining balance of your booking :ref is due by :date, :days days from today. Please pay it by then to keep your booking: otherwise it is cancelled and the deposit is kept.',
    'reminder_button' => 'Pay the remaining balance',
    'reminder_offline' => 'Our team can also help you pay by bank transfer or cash: just reply to this email or message us on WhatsApp.',
    'reminder_team_subject' => '[Balance due in :days days] :ref · :amount',
    'reminder_team_intro' => 'The balance of booking :ref is due by :date (:days days). The guest was sent a reminder.',
    'overdue_team_subject' => '[Cancelled · balance not paid] :ref · :amount',
    'overdue_team_intro' => 'The balance of booking :ref was due on :date and was not paid, so the booking was cancelled automatically and its cabins released. The money received is kept under the deposit policy (no refund). The guest was emailed.',
    // To the guest: a deposit booking cancelled because the balance wasn't paid in time (App\Mail\BookingCancelled, "balance")
    'cancelled_balance_intro' => 'The remaining balance of this booking was due by :date (:days days before departure) and was not received, so the booking was cancelled and its cabin released. As set out in the deposit policy, the :amount already paid is not refunded.',

    'footer_rights' => '© :year Safer. All rights reserved.',
    'footer_why' => 'You received this email because a booking was made on Safer Cruise with this address.',
];
