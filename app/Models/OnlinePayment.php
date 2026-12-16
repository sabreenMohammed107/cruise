<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One trip of the guest to EasyKash to pay (step 63, App\Services\OnlinePayments): what for (deposit, balance,
 * full), the USD amount it settles on the booking, and what EasyKash was asked to charge in the booked currency.
 * "paid" once EasyKash confirms it (callback or inquiry); payment_id is then the payment recorded on the booking.
 */
class OnlinePayment extends Model
{
    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const FAILED = 'failed';

    protected $fillable = [
        'booking_id', 'provider', 'purpose', 'amount', 'charge_amount', 'charge_currency', 'customer_reference', 'status',
        'redirect_url', 'provider_reference', 'provider_method', 'payload', 'payment_id', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'charge_amount' => 'decimal:2',
            'payload' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function isPaid(): bool
    {
        return $this->status === self::PAID;
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }
}
