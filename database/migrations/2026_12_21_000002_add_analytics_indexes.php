<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin → Analytics (App\Reports\AnalyticsReport) and the payments ledger read payments by type and day received, and
 * bookings by the day they were cancelled: indexes for those.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->index(['type', 'received_at']);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->index('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['type', 'received_at']);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['cancelled_at']);
        });
    }
};
