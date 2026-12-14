<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 58: where a promo code / flash offer works (App\Models\PromoCode::conditionsRefusal()), with the same conditions
 * as the offers (App\Models\Offer):
 *
 *   cruise_ids / sailing_ids              whole cruises (new sailings too) and / or single sailings, as the packages
 *                                         store them (App\Models\CruisePackage); both empty = every cruise
 *   sailing_starts_on / sailing_ends_on   only sailings departing in this window (both days included)
 *   cruise_nights                         only cruises of these lengths, e.g. [7]
 *   departure_ports                       only cruises departing from these ports (English names, as
 *                                         cruises.departure_port stores them)
 *   cabin_categories                      only these cabin types (slugs): every cabin of the booking
 *
 * All empty: the code works on every cruise, as every existing code does.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->json('cruise_ids')->nullable()->after('target_audience');
            $table->json('sailing_ids')->nullable()->after('cruise_ids');
            $table->date('sailing_starts_on')->nullable()->after('sailing_ids');
            $table->date('sailing_ends_on')->nullable()->after('sailing_starts_on');
            $table->json('cruise_nights')->nullable()->after('sailing_ends_on');
            $table->json('departure_ports')->nullable()->after('cruise_nights');
            $table->json('cabin_categories')->nullable()->after('departure_ports');
        });
    }

    public function down(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->dropColumn([
                'cruise_ids', 'sailing_ids', 'sailing_starts_on', 'sailing_ends_on', 'cruise_nights', 'departure_ports',
                'cabin_categories',
            ]);
        });
    }
};
