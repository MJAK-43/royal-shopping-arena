<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The landscape of each round and the style of the players' characters, chosen by the organiser. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_settings', function (Blueprint $table) {
            $table->json('landscapes')->nullable()->after('mini_game_type_ids');
            $table->string('character_style', 20)->default('expressive')->after('landscapes');
        });
    }

    public function down(): void
    {
        Schema::table('game_settings', fn (Blueprint $table) => $table->dropColumn(['landscapes', 'character_style']));
    }
};
