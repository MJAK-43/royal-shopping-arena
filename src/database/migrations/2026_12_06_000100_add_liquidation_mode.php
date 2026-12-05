<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a liquidation does to the losing team: it is eliminated (the classic game), or it goes bankrupt and stays
 * in the game with nothing. In bankruptcy mode, the first team to own `stores_to_win` stores wins.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_settings', function (Blueprint $table) {
            $table->string('liquidation_mode', 20)->default('elimination')->after('character_style');
            $table->unsignedSmallInteger('stores_to_win')->nullable()->after('liquidation_mode');
        });
    }

    public function down(): void
    {
        Schema::table('game_settings', fn (Blueprint $table) => $table->dropColumn(['liquidation_mode', 'stores_to_win']));
    }
};
