<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offers by departure port (step 55): a fourth condition next to cabin types, nationalities and cruise length.
 *
 *   departure_ports  the departure ports the offer is for, by English name as cruises.departure_port stores it, e.g.
 *                    ["Alexandria"] or ["Alexandria", "Istanbul"]. Empty = every port.
 *
 * Existing offers keep it empty, so they still apply to cruises from every port.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->json('departure_ports')->nullable()->after('cruise_nights');
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn('departure_ports');
        });
    }
};
