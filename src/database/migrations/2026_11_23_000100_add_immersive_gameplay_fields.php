<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->string('avatar', 40)->default('crown-fox')->after('nickname');
        });

        Schema::table('mini_game_types', function (Blueprint $table) {
            $table->string('mechanic', 40)->default('choice-grid')->after('input_type');
            $table->string('gameplay_scope', 24)->default('both')->after('mechanic')->index();
            $table->string('cover_image')->nullable()->after('instructions');
        });

        Schema::table('mini_game_team_scores', function (Blueprint $table) {
            $table->unsignedBigInteger('response_time_ms')->default(0)->after('correct_answers');
        });

        Schema::table('liquidation_matches', function (Blueprint $table) {
            $table->foreignId('mini_game_type_id')->nullable()->after('game_round_id')->constrained()->nullOnDelete();
            $table->unsignedBigInteger('first_response_time_ms')->default(0)->after('second_score');
            $table->unsignedBigInteger('second_response_time_ms')->default(0)->after('first_response_time_ms');
        });

        Schema::create('mini_game_readiness', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mini_game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->timestamp('ready_at');
            $table->timestamps();
            $table->unique(['mini_game_session_id', 'participant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mini_game_readiness');
        Schema::table('liquidation_matches', function (Blueprint $table) {
            $table->dropForeign(['mini_game_type_id']);
            $table->dropColumn(['mini_game_type_id', 'first_response_time_ms', 'second_response_time_ms']);
        });
        Schema::table('mini_game_team_scores', fn (Blueprint $table) => $table->dropColumn('response_time_ms'));
        Schema::table('mini_game_types', fn (Blueprint $table) => $table->dropColumn(['mechanic', 'gameplay_scope', 'cover_image']));
        Schema::table('participants', fn (Blueprint $table) => $table->dropColumn('avatar'));
    }
};
