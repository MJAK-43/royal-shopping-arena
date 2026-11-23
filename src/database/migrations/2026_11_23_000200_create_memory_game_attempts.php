<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mini_game_team_scores', function (Blueprint $table) {
            $table->unsignedSmallInteger('error_count')->default(0)->after('correct_answers');
        });

        Schema::create('memory_game_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->json('deck');
            $table->json('matched_indices')->nullable();
            $table->unsignedTinyInteger('first_selected_index')->nullable();
            $table->unsignedTinyInteger('second_selected_index')->nullable();
            $table->unsignedTinyInteger('matched_pairs')->default(0);
            $table->unsignedSmallInteger('error_count')->default(0);
            $table->unsignedBigInteger('duration_ms')->nullable();
            $table->dateTime('pending_hide_at')->nullable();
            $table->dateTime('started_at');
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['mini_game_session_id', 'participant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memory_game_attempts');
        Schema::table('mini_game_team_scores', fn (Blueprint $table) => $table->dropColumn('error_count'));
    }
};
