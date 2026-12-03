<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La Roue Extrême can end below zero (its wheel has -100 to -1000): an unsigned score made MySQL refuse
 * the result and the game stopped on the wheel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mini_game_team_scores', function (Blueprint $table) {
            $table->integer('score')->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('mini_game_team_scores', function (Blueprint $table) {
            $table->unsignedInteger('score')->default(0)->change();
        });
    }
};
