<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 63, deposit booking: how the guest chose to pay (full, or a 15% deposit on sailings more than 90 days away),
 * the deposit, what is left to pay and the date the balance is due (60 days before departure).
 *
 * What was paid so far stays in amount_paid (payments − refunds, Booking::syncPaymentTotals()), which also keeps
 * remaining_amount (grand_total − amount_paid) up to date. payment_status gains deposit_paid and overdue
 * (a string column: no schema change needed). balance_reminders: which balance reminders were sent
 * (["7", "3", "overdue"]), so the daily command never sends one twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('payment_plan', 10)->default('full')->after('payment_status');
            $table->decimal('deposit_percentage', 5, 2)->nullable()->after('payment_plan');
            $table->decimal('deposit_amount', 10, 2)->nullable()->after('deposit_percentage');
            $table->decimal('remaining_amount', 10, 2)->default(0)->after('amount_paid');
            $table->date('balance_due_date')->nullable()->after('remaining_amount');
            $table->json('balance_reminders')->nullable()->after('balance_due_date');

            $table->index(['payment_plan', 'balance_due_date']);
        });

        // Bookings made before: everything still due is the remaining amount
        DB::table('bookings')->update([
            'remaining_amount' => DB::raw('CASE WHEN grand_total > amount_paid THEN grand_total - amount_paid ELSE 0 END'),
        ]);
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['payment_plan', 'balance_due_date']);
            $table->dropColumn(['payment_plan', 'deposit_percentage', 'deposit_amount', 'remaining_amount', 'balance_due_date', 'balance_reminders']);
        });
    }
};
