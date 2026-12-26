<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin → Bookings → Reconfirm requests: the team approves an agent's request to reconfirm a booking cancelled for
 * non-payment (restore, which clears the request) or declines it (Admin\BookingController::declineReconfirm()).
 *
 *   reconfirm_declined_at      when the team declined the agent's request; the agent sees it and can't ask again.
 *                              Cleared when the booking is restored.
 *   reconfirm_decline_reason   what the team wrote to the agent, optional
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('reconfirm_declined_at')->nullable()->after('reconfirm_request_note');
            $table->text('reconfirm_decline_reason')->nullable()->after('reconfirm_declined_at');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['reconfirm_declined_at', 'reconfirm_decline_reason']);
        });
    }
};
