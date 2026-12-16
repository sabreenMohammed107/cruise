<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 64: the homepage hero can have its own design for English pages (config/home.php: fields 'image_en',
 * 'image_mobile_en'). The existing image_path / image_mobile_path stay the Arabic design (what the site shows today,
 * so nothing moves and the current photo stays); English pages fall back to them while these are empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_sections', function (Blueprint $table) {
            $table->string('image_path_en')->nullable()->after('image_mobile_path');
            $table->string('image_mobile_path_en')->nullable()->after('image_path_en');
        });
    }

    public function down(): void
    {
        Schema::table('home_sections', function (Blueprint $table) {
            $table->dropColumn(['image_path_en', 'image_mobile_path_en']);
        });
    }
};
