<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('royal_sequence_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_content_id')->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('round');
            $table->json('sequence');
            $table->json('correct_positions');
            $table->unsignedTinyInteger('correct_count');
            $table->boolean('perfect')->default(false);
            $table->unsignedInteger('elapsed_ms');
            $table->timestamps();
            // One collective answer per team and per round.
            $table->unique(['mini_game_session_id', 'mini_game_content_id', 'team_id'], 'royal_sequence_answer_once_per_team');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('royal_sequence_answers');
    }
};
