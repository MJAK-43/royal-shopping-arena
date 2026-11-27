<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mystery_image_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_content_id')->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->string('guess', 60);
            $table->boolean('is_correct')->default(false);
            $table->unsignedInteger('elapsed_ms');
            $table->timestamps();
            $table->index(['mini_game_session_id', 'mini_game_content_id', 'team_id'], 'mystery_attempts_round_team_index');
        });

        Schema::create('reflex_presses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_content_id')->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('round');
            $table->boolean('false_start')->default(false);
            $table->unsignedInteger('reaction_ms')->nullable();
            $table->integer('server_delta_ms');
            $table->unsignedTinyInteger('rank')->nullable();
            $table->integer('points')->default(0);
            $table->timestamps();
            $table->unique(['mini_game_session_id', 'mini_game_content_id', 'participant_id'], 'reflex_press_once_per_round');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reflex_presses');
        Schema::dropIfExists('mystery_image_attempts');
    }
};
