<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 46: a manual discount the team gives on a booking after it was made (Admin → Bookings → a booking →
 * "Add admin discount"). The booking is the invoice: grand_total is the net total, after this discount, like the
 * offers and promo code before it; grand_total + admin_discount_amount is the total before it
 * (App\Services\BookingPayments).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            // fixed | percentage (App\Enums\AdminDiscountType), null without a discount
            $table->string('admin_discount_type', 20)->nullable()->after('agent_discount_total');
            // What was typed: 30 ($30) or 5 (5%)
            $table->decimal('admin_discount_value', 10, 2)->nullable()->after('admin_discount_type');
            // What it takes off, in USD (the booking's currency)
            $table->decimal('admin_discount_amount', 10, 2)->default(0)->after('admin_discount_value');
            $table->string('admin_discount_reason', 500)->nullable()->after('admin_discount_amount');
            $table->foreignId('admin_discounted_by')->nullable()->after('admin_discount_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('admin_discounted_at')->nullable()->after('admin_discounted_by');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('admin_discounted_by');
            $table->dropColumn(['admin_discount_type', 'admin_discount_value', 'admin_discount_amount', 'admin_discount_reason', 'admin_discounted_at']);
        });
    }
};
