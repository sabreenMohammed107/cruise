<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case BankTransfer = 'bank_transfer';
    case Cash = 'cash';
    case Card = 'card';
    case PaymentLink = 'payment_link';
    // Paid by the guest on the website through EasyKash (step 63), recorded automatically (App\Services\OnlinePayments)
    case Online = 'online';

    /** For the admin panel and reports: "Bank transfer", "Online (EasyKash)". */
    public function label(): string
    {
        return $this === self::Online ? 'Online (EasyKash)' : ucfirst(str_replace('_', ' ', $this->value));
    }
}
