<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('word_game_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_content_id')->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('attempt_number');
            $table->string('submitted_word', 40);
            $table->unsignedTinyInteger('well_placed')->default(0);
            $table->boolean('is_correct')->default(false);
            $table->unsignedInteger('elapsed_ms')->default(0);
            $table->string('idempotency_key', 100);
            $table->timestamps();
            $table->unique(
                ['mini_game_session_id', 'mini_game_content_id', 'participant_id', 'attempt_number'],
                'word_attempts_session_content_participant_number_unique',
            );
            $table->unique(['game_session_id', 'idempotency_key'], 'word_attempts_game_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('word_game_attempts');
    }
};
