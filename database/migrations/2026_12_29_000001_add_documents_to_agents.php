<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The agent's commercial register and tax card: asked on the "Become an agent" form, kept on the application and
 * copied to the agent account on approval, which is refused while one is missing (App\Services\AgentAccounts).
 * Each column holds the file's place on the private disk (App\Support\AgentDocuments), never a public address.
 * Null for the applications and agents from before: they keep working, nothing is asked of them to sign in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_requests', function (Blueprint $table) {
            $table->string('commercial_register_path')->nullable()->after('phone');
            $table->string('tax_card_path')->nullable()->after('commercial_register_path');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('commercial_register_path')->nullable()->after('country');
            $table->string('tax_card_path')->nullable()->after('commercial_register_path');
        });
    }

    public function down(): void
    {
        Schema::table('agent_requests', fn (Blueprint $table) => $table->dropColumn(['commercial_register_path', 'tax_card_path']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['commercial_register_path', 'tax_card_path']));
    }
};
