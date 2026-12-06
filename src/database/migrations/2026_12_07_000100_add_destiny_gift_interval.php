<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * In bankruptcy mode nobody is eliminated, so the Destiny gift cannot wait for "5 then 3 teams left": it comes back
 * every `destiny_gift_interval` rounds instead (rounds 3, 6, 9… by default).
 * A team the organiser withdraws during a game leaves it like an eliminated team, marked by `withdrawn_at`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('destiny_gift_interval')->default(3)->after('destiny_gift_enabled');
        });
        Schema::table('teams', function (Blueprint $table) {
            $table->timestamp('withdrawn_at')->nullable()->after('is_immune');
        });
    }

    public function down(): void
    {
        Schema::table('teams', fn (Blueprint $table) => $table->dropColumn('withdrawn_at'));
        Schema::table('game_settings', fn (Blueprint $table) => $table->dropColumn('destiny_gift_interval'));
    }
};
