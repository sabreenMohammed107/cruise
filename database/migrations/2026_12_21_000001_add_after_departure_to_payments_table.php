<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Once a sailing has departed nothing more is recorded on its bookings (no payment, no refund), except a late
 * payment an admin accepted with "Accept a late payment" (BookingPayments::record()). Such a payment is marked here,
 * and "After departure" on the booking page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->boolean('after_departure')->default(false)->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('after_departure');
        });
    }
};
