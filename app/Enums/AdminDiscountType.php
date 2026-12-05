<?php

namespace App\Enums;

/** A booking's admin discount (step 46, App\Services\BookingPayments): an amount in USD, or a percent of the total. */
enum AdminDiscountType: string
{
    case Fixed = 'fixed';
    case Percentage = 'percentage';
}
