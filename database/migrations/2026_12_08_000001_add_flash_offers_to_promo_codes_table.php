<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 48: flash promo codes / happy hours. A promo code gets a currency (fixed amounts in USD or EGP), a minimum
 * booking amount, a limit per guest, whether it stacks with the automatic offers, who may use it (all / b2c / b2b),
 * a schedule (one time: starts_at → ends_at; or every week on some days between two times, all in Africa/Cairo) and
 * an optional pop-up with its own English / Arabic copy (App\Models\PromoCode, App\Services\FlashOfferService).
 *
 * Existing codes keep working as before: one_time, no dates = always, for everyone, stacking, no pop-up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->string('currency', 3)->default('USD')->after('value');
            $table->decimal('min_booking_amount', 10, 2)->nullable()->after('currency');
            $table->unsignedInteger('max_uses_per_user')->nullable()->after('max_uses');
            $table->boolean('stackable')->default(true)->after('max_uses_per_user');
            $table->string('target_audience', 10)->default('all')->after('stackable');

            $table->string('schedule_type', 20)->default('one_time')->after('target_audience');
            $table->json('recurring_days')->nullable()->after('ends_at');
            $table->string('daily_start_time', 5)->nullable()->after('recurring_days');
            $table->string('daily_end_time', 5)->nullable()->after('daily_start_time');
            $table->date('valid_from')->nullable()->after('daily_end_time');
            $table->date('valid_until')->nullable()->after('valid_from');

            $table->boolean('show_popup')->default(false)->after('valid_until');
            $table->string('popup_title')->nullable()->after('show_popup');
            $table->string('popup_title_ar')->nullable()->after('popup_title');
            $table->string('popup_headline')->nullable()->after('popup_title_ar');
            $table->string('popup_headline_ar')->nullable()->after('popup_headline');
            $table->string('popup_description')->nullable()->after('popup_headline_ar');
            $table->string('popup_description_ar')->nullable()->after('popup_description');
            $table->string('popup_terms', 500)->nullable()->after('popup_description_ar');
            $table->string('popup_terms_ar', 500)->nullable()->after('popup_terms');
        });
    }

    public function down(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->dropColumn([
                'currency', 'min_booking_amount', 'max_uses_per_user', 'stackable', 'target_audience', 'schedule_type',
                'recurring_days', 'daily_start_time', 'daily_end_time', 'valid_from', 'valid_until', 'show_popup',
                'popup_title', 'popup_title_ar', 'popup_headline', 'popup_headline_ar', 'popup_description',
                'popup_description_ar', 'popup_terms', 'popup_terms_ar',
            ]);
        });
    }
};
