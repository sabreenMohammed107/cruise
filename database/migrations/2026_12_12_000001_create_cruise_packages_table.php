<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cruise packages (Admin → Cruises → Packages), e.g. "Ultimate Experience Bundle": what a cruise comes with
 * (drinks package, internet, specialty dining, 30% off shisha …). Information only: shown to the guest after booking
 * (voucher, booking email) and to the team on the booking page, never added to the price. A package is on every
 * sailing (cruise_ids and sailing_ids both null, new sailings included), or on every sailing of the cruises it lists
 * (new ones too) and on the single sailings it lists; every booking of those sailings shows it
 * (App\Models\CruisePackage::forSailing()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cruise_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_ar')->nullable();
            $table->text('description')->nullable();
            $table->text('description_ar')->nullable();
            // What's included, one entry per line in the form
            $table->json('items');
            $table->json('items_ar')->nullable();
            // Free text such as "120$ per person · children and infants free": shown only, not priced
            $table->string('note')->nullable();
            $table->string('note_ar')->nullable();
            // Both null: every sailing. Else whole cruises (their sailings, new ones too) and / or single sailings
            $table->json('cruise_ids')->nullable();
            $table->json('sailing_ids')->nullable();
            $table->unsignedInteger('sort_order')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cruise_packages');
    }
};
