<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mini_game_sessions', function (Blueprint $table) {
            $table->foreignId('winner_team_id')->nullable()->after('mini_game_type_id')->constrained('teams')->nullOnDelete();
            $table->json('winner_tie_break')->nullable()->after('winner_team_id');
        });

        Schema::create('store_distribution_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_round_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('winner_team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('immune_store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->string('status', 24)->default('pending');
            $table->unsignedSmallInteger('store_count');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('store_distribution_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_distribution_batch_id')
                ->constrained(indexName: 'distribution_allocations_batch_foreign')
                ->cascadeOnDelete();
            $table->foreignId('store_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('recipient_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('liquidation_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_round_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('selector_team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('first_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('second_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('winner_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('loser_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->string('status', 30)->default('selecting_first');
            $table->unsignedSmallInteger('first_score')->default(0);
            $table->unsignedSmallInteger('second_score')->default(0);
            $table->unsignedSmallInteger('question_count')->default(3);
            $table->unsignedSmallInteger('current_position')->default(0);
            $table->json('tie_break')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('assets_transferred_at')->nullable();
            $table->timestamps();
        });

        Schema::create('liquidation_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('liquidation_match_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_content_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->timestamp('opened_at');
            $table->timestamp('deadline_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['liquidation_match_id', 'position']);
            $table->unique(
                ['game_session_id', 'mini_game_content_id'],
                'liquidation_questions_session_content_unique',
            );
        });

        Schema::create('liquidation_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('liquidation_match_id')->constrained()->cascadeOnDelete();
            $table->foreignId('liquidation_question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->json('answer');
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->unique(
                ['liquidation_question_id', 'participant_id'],
                'liquidation_answers_question_participant_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('liquidation_answers');
        Schema::dropIfExists('liquidation_questions');
        Schema::dropIfExists('liquidation_matches');
        Schema::dropIfExists('store_distribution_allocations');
        Schema::dropIfExists('store_distribution_batches');

        Schema::table('mini_game_sessions', function (Blueprint $table) {
            $table->dropForeign(['winner_team_id']);
            $table->dropColumn(['winner_team_id', 'winner_tie_break']);
        });
    }
};
