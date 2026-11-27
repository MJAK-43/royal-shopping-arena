<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('liquidation_matches', function (Blueprint $table) {
            $table->json('runtime_state')->nullable()->after('duel_mode');
        });

        Schema::create('secret_code_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_content_id')->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->json('submitted_order');
            $table->json('correct_positions');
            $table->unsignedTinyInteger('correct_count');
            $table->unsignedInteger('elapsed_ms');
            $table->boolean('completed')->default(false);
            $table->timestamps();
            $table->index(['mini_game_session_id', 'team_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('secret_code_attempts');
        Schema::table('liquidation_matches', function (Blueprint $table) {
            $table->dropColumn('runtime_state');
        });
    }
};
