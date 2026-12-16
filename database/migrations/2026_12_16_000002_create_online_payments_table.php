<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 63: each time a guest is sent to EasyKash to pay (App\Services\OnlinePayments), one row: what for
 * (deposit, balance or full), the USD amount it settles, what EasyKash was asked to charge (in the currency the guest
 * booked in) and the reference EasyKash sends back (customer_reference). Once EasyKash confirms it (callback or
 * inquiry) it is "paid" and points at the payment recorded on the booking, so a second confirmation of the same
 * attempt never records it twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20)->default('easykash');
            $table->string('purpose', 10); // deposit | balance | full
            $table->decimal('amount', 10, 2); // USD, what the booking is credited with
            $table->decimal('charge_amount', 12, 2); // in charge_currency, what the guest is asked to pay
            $table->char('charge_currency', 3);
            $table->string('customer_reference', 40)->nullable()->unique();
            $table->string('status', 10)->default('pending'); // pending | paid | failed
            $table->text('redirect_url')->nullable();
            $table->string('provider_reference', 60)->nullable(); // easykashRef
            $table->string('provider_method', 60)->nullable(); // "Credit & Debit Card", "Mobile Wallet", …
            $table->json('payload')->nullable(); // the last answer from EasyKash, for staff
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payments');
    }
};
