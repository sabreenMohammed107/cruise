<?php

// Admin → Bookings → a booking: payments, refunds and the admin discount (step 46). The panel shows in English;
// Arabic in lang/ar/admin_payments.php (same keys). Amounts are USD, e.g. "$1,970.00".
return [
    'title' => 'Payment',
    'total_before' => 'Total before discount',
    'admin_discount' => 'Admin discount',
    'net_total' => 'Net total',
    'total' => 'Total',
    'received' => 'Received (net of refunds)',
    'still_due' => 'Still due',
    'paid_in_full' => 'Paid in full',
    'paid_in_full_note' => 'Nothing is left to pay: no more payments can be recorded. A refund can still be recorded below.',
    'an_administrator' => 'an administrator',

    // Payment form
    'form_title' => 'Record a payment or refund',
    'form_title_refund' => 'Record a refund',
    'type' => 'Type',
    'type_payment' => 'Payment received',
    'type_refund' => 'Refund sent',
    'amount' => 'Amount ($)',
    'max_payment' => 'At most :amount (still due).',
    'max_refund' => 'At most :amount (received).',
    'record' => 'Record',

    // The sailing has departed: nothing is recorded (no payment, no refund), except a late payment an admin accepts
    'type_late_payment' => 'Late payment received (after departure)',
    'after_departure' => 'After departure',
    'departed_note' => 'The sailing departed on :date: no payments or refunds can be recorded, and what is still due stays overdue.',
    'departed_note_admin' => 'The sailing departed on :date: payments are closed to everyone and what is still due stays overdue. To accept a late payment, press the button below.',
    'late_unlock' => 'Accept a late payment (with excuse)',

    'discount' => [
        'add' => 'Add admin discount',
        'edit' => 'Edit admin discount',
        'remove' => 'Remove discount',
        'remove_confirm' => 'Remove the admin discount of :amount? The net total goes back to :base.',
        'dialog_title' => 'Admin discount',
        'dialog_intro' => 'Taken off the total before discount (:base), after the offers and promo code. The guest\'s voucher and account show the new total.',
        'type' => 'Discount type',
        'fixed' => 'Fixed amount ($)',
        'percentage' => 'Percentage (%)',
        'value' => 'Discount value',
        'reason' => 'Reason',
        'reason_placeholder' => 'E.g. price adjustment agreed with the guest',
        'preview' => 'Preview',
        'preview_discount' => 'Discount',
        'preview_net' => 'New net total',
        'preview_due' => 'Still due',
        'preview_paid' => 'Paid in full',
        'received_note' => 'Already received: :amount. The net total can\'t go below it: refund the difference first.',
        'save' => 'Save discount',
        'cancel' => 'Cancel',
        'by' => 'by :name, :date',
        'percent_of' => ':value% of :base',
        'saved' => 'Admin discount of :amount saved. Net total :net, still due :due.',
        'updated' => 'Admin discount changed to :amount. Net total :net, still due :due.',
        'removed' => 'Admin discount removed. Net total :net.',
        'admins_only' => 'Only admins can give a discount.',
    ],

    'errors' => [
        'amount_positive' => 'Enter an amount above zero.',
        'payment_too_much' => 'This payment of :amount is more than what is still due (:max). Enter at most :max.',
        'paid_in_full' => 'This booking is already paid in full (:total): no more payments can be recorded.',
        'refund_too_much' => 'A refund can\'t be more than what was received (:max).',
        'refund_nothing' => 'Nothing has been received on this booking: there is nothing to refund.',
        'departed' => 'The sailing has already departed (:date): no payments or refunds can be recorded.',
        'discount_positive' => 'Enter a discount above zero.',
        'percent_max' => 'A percentage discount can be at most 100.',
        'discount_too_much' => 'The discount can\'t take the whole total (:total). To drop the booking, cancel it instead.',
        'below_received' => 'With this discount the net total would be :net, below the :received already received. Give at most :max, or refund the difference first.',
        'discount_cancelled' => 'This booking is cancelled: a discount can\'t be given on it.',
        'reason_required' => 'Write the reason for the discount.',
    ],

    // A line in the team notes after each change (the history of the discount)
    'note_set' => '[:when] Admin discount :label (:amount) by :who: total :base → net :net. Reason: :reason',
    'note_late' => '[:when] Late payment of :amount accepted after the sailing departed (:date) by :who.',
    'note_removed' => '[:when] Admin discount of :amount removed by :who: net total back to :base.',
];
