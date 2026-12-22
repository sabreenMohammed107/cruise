<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agent portal (/agent): an agent can ask the team to reconfirm their booking that was cancelled automatically for
 * non-payment (App\Services\AgentReconfirm). The team then restores it from the booking page.
 *
 *   cancel_reason           why it was cancelled: "unpaid" (bookings:cancel-unpaid) or "staff" (Cancel booking in
 *                           the panel); null while it is not cancelled
 *   reconfirm_requested_at  when the agent asked for it to be reconfirmed; cleared when it is restored
 *   reconfirm_request_note  what the agent wrote with the request
 *
 * Bookings already cancelled get their reason from the note bookings:cancel-unpaid wrote ("Cancelled automatically").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('cancel_reason', 20)->nullable()->after('cancelled_at');
            $table->timestamp('reconfirm_requested_at')->nullable()->after('restored_at')->index();
            $table->text('reconfirm_request_note')->nullable()->after('reconfirm_requested_at');
        });

        // "unpaid" only when the last thing that happened was the automatic cancel: a booking cancelled automatically,
        // restored and then cancelled by staff was cancelled by staff
        DB::table('bookings')->where('status', 'cancelled')->select(['id', 'admin_notes'])->orderBy('id')
            ->each(function (object $booking) {
                $notes = (string) $booking->admin_notes;
                $auto = strrpos($notes, 'Cancelled automatically');
                $restored = strrpos($notes, 'Restored to confirmed');
                $unpaid = $auto !== false && ($restored === false || $auto > $restored);
                DB::table('bookings')->where('id', $booking->id)->update(['cancel_reason' => $unpaid ? 'unpaid' : 'staff']);
            });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['reconfirm_requested_at']);
            $table->dropColumn(['cancel_reason', 'reconfirm_requested_at', 'reconfirm_request_note']);
        });
    }
};
