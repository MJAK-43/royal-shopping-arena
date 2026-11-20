<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('last_place_revenge_round')->nullable()->after('last_place_revenge_enabled');
        });

        Schema::create('surprise_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_round_id')->nullable()->constrained()->nullOnDelete();
            $table->string('trigger_key', 40);
            $table->string('type', 40);
            $table->unsignedTinyInteger('active_team_threshold')->nullable();
            $table->string('status', 30)->default('voting');
            $table->foreignId('recipient_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->string('reward_type', 40)->nullable();
            $table->json('reward_payload')->nullable();
            $table->json('tie_break')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['game_session_id', 'trigger_key']);
        });

        Schema::create('surprise_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('surprise_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('voter_team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('target_team_id')->constrained('teams')->cascadeOnDelete();
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->unique(['surprise_event_id', 'voter_team_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surprise_votes');
        Schema::dropIfExists('surprise_events');
        Schema::table('game_settings', fn (Blueprint $table) => $table->dropColumn('last_place_revenge_round'));
    }
};
