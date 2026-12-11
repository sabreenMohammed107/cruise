<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bookings paused for one cruise (Admin → Cruises: the list's Pause / Resume button, or "Pause bookings for this
 * cruise" in its form) while its prices and cabins are updated. The cruise stays on the website; every sailing of it
 * refuses bookings (Cruise::isBookingAvailable(), next to the whole-site pause in App\Support\BookingPause).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cruises', function (Blueprint $table) {
            $table->boolean('is_booking_paused')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('cruises', function (Blueprint $table) {
            $table->dropColumn('is_booking_paused');
        });
    }
};
