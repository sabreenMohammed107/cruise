<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When staff last restored the booking from cancelled to confirmed (Admin\BookingController::restore(), step 57).
 * A restored booking with nothing paid is held again for config cruise.hold_hours (24) hours from this moment, so the
 * hold is counted from here instead of from confirmed_at (Booking::holdStartedAt()). Null: never restored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('restored_at')->nullable()->after('hold_until');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('restored_at');
        });
    }
};
