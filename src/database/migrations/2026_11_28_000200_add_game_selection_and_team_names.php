<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_settings', function (Blueprint $table) {
            // Null means every active game of the catalog may be drawn.
            $table->json('mini_game_type_ids')->nullable()->after('mystery_box_price');
        });
        Schema::table('teams', function (Blueprint $table) {
            // A renamed team is displayed under its own name instead of its captain's nickname.
            $table->boolean('name_customized')->default(false)->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('teams', fn (Blueprint $table) => $table->dropColumn('name_customized'));
        Schema::table('game_settings', fn (Blueprint $table) => $table->dropColumn('mini_game_type_ids'));
    }
};
