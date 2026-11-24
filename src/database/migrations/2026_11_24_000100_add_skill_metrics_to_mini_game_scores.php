<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mini_game_team_scores', function (Blueprint $table) {
            $table->unsignedInteger('moves_count')->default(0)->after('error_count');
            $table->unsignedInteger('tie_break_score')->default(0)->after('moves_count');
        });
    }

    public function down(): void
    {
        Schema::table('mini_game_team_scores', fn (Blueprint $table) => $table->dropColumn(['moves_count', 'tie_break_score']));
    }
};
