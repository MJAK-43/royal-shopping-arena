<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auction_advantages', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('name', 100);
            $table->text('description');
            $table->json('compatible_game_types')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('bids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_round_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount');
            $table->timestamp('submitted_at');
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();
            $table->unique(['game_round_id', 'team_id']);
        });

        Schema::create('mini_game_types', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 100);
            $table->string('input_type', 30);
            $table->text('instructions');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('auction_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_round_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('winning_bid_id')->nullable()->constrained('bids')->nullOnDelete();
            $table->foreignId('winner_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('auction_advantage_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('mini_game_type_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('highest_amount')->default(0);
            $table->json('tie_break')->nullable();
            $table->timestamp('resolved_at');
            $table->timestamps();
        });

        Schema::create('mini_game_contents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mini_game_type_id')->constrained()->cascadeOnDelete();
            $table->string('content_key', 100)->unique();
            $table->text('prompt');
            $table->json('options')->nullable();
            $table->json('correct_answer');
            $table->json('metadata')->nullable();
            $table->unsignedTinyInteger('difficulty')->default(1);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('mini_game_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_round_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_type_id')->constrained()->restrictOnDelete();
            $table->string('status', 24)->default('active');
            $table->unsignedSmallInteger('question_count');
            $table->unsignedSmallInteger('current_position')->default(0);
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('game_content_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_round_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('mini_game_content_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->timestamp('presented_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['game_session_id', 'mini_game_content_id']);
            $table->unique(['mini_game_session_id', 'position']);
        });

        Schema::create('answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_content_id')->constrained()->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->json('answer');
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->unique(
                ['mini_game_session_id', 'mini_game_content_id', 'participant_id'],
                'answers_session_content_participant_unique',
            );
        });

        Schema::create('mini_game_team_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mini_game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('score')->default(0);
            $table->unsignedSmallInteger('correct_answers')->default(0);
            $table->timestamps();
            $table->unique(['mini_game_session_id', 'team_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mini_game_team_scores');
        Schema::dropIfExists('answers');
        Schema::dropIfExists('game_content_usage');
        Schema::dropIfExists('mini_game_sessions');
        Schema::dropIfExists('mini_game_contents');
        Schema::dropIfExists('auction_results');
        Schema::dropIfExists('mini_game_types');
        Schema::dropIfExists('bids');
        Schema::dropIfExists('auction_advantages');
    }
};
