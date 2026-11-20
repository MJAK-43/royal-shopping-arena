<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_sessions', function (Blueprint $table) {
            $table->string('current_phase', 48)->nullable()->after('current_round');
            $table->unsignedBigInteger('state_version')->default(0)->after('current_phase');
            $table->timestamp('phase_deadline_at')->nullable()->after('state_version');
            $table->unsignedInteger('phase_remaining_seconds')->nullable()->after('phase_deadline_at');
            $table->timestamp('paused_at')->nullable()->after('started_at');
            $table->timestamp('completed_at')->nullable()->after('paused_at');
            $table->unsignedBigInteger('winner_team_id')->nullable()->after('completed_at');
            $table->foreign('winner_team_id')->references('id')->on('teams')->nullOnDelete();
        });

        Schema::create('game_rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['game_session_id', 'number']);
        });

        Schema::create('game_phases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_round_id')->constrained()->cascadeOnDelete();
            $table->string('phase', 48);
            $table->unsignedSmallInteger('position');
            $table->timestamp('started_at');
            $table->timestamp('deadline_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['game_round_id', 'position']);
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->string('name', 80);
            $table->string('category', 50);
            $table->string('status', 24)->default('neutral');
            $table->timestamp('assigned_at')->nullable();
            $table->unsignedSmallInteger('immune_until_round')->nullable();
            $table->timestamps();
            $table->unique(['game_session_id', 'name']);
        });

        Schema::create('store_ownership_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('to_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->string('reason', 80);
            $table->string('actor_type', 80)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('idempotency_key', 100);
            $table->json('metadata')->nullable();
            $table->timestamp('transferred_at');
            $table->timestamps();
            $table->unique(['game_session_id', 'idempotency_key']);
        });

        Schema::create('point_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('amount');
            $table->unsignedBigInteger('balance_after');
            $table->string('reason', 80);
            $table->string('reference_type', 80)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('idempotency_key', 100);
            $table->timestamp('created_at');
            $table->unique(['game_session_id', 'idempotency_key']);
            $table->index(['team_id', 'created_at']);
        });

        Schema::create('game_event_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('sequence');
            $table->string('actor_type', 80)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('event_type', 80);
            $table->json('payload')->nullable();
            $table->string('idempotency_key', 100)->nullable();
            $table->timestamp('occurred_at');
            $table->unique(['game_session_id', 'sequence']);
            $table->unique(['game_session_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_event_logs');
        Schema::dropIfExists('point_transactions');
        Schema::dropIfExists('store_ownership_history');
        Schema::dropIfExists('stores');
        Schema::dropIfExists('game_phases');
        Schema::dropIfExists('game_rounds');

        Schema::table('game_sessions', function (Blueprint $table) {
            $table->dropForeign(['winner_team_id']);
            $table->dropColumn([
                'current_phase',
                'state_version',
                'phase_deadline_at',
                'phase_remaining_seconds',
                'paused_at',
                'completed_at',
                'winner_team_id',
            ]);
        });
    }
};
