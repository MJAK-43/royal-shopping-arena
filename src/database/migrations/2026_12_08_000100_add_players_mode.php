<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Players mode: no stores, a fixed number of inauguration rounds, and every player ranked on their own.
 *
 * - `game_settings.game_mode` is `stores` (the conquest of the mall) or `players`; `round_limit` is the number of
 *   inauguration rounds of a Players game.
 * - `player_round_scores` keeps what each player brought to their team in a round: their rank in the inauguration
 *   game, their points, whether a Red card cancelled them, and how many a liquidation took away.
 * - A liquidation of the Players mode opposes two players: `*_participant_id` on the match.
 * - `game_rounds.contender_team_ids`: the teams tied at the end of a Players game, who play one more decisive round.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_settings', function (Blueprint $table) {
            $table->string('game_mode', 20)->default('stores')->after('liquidation_mode');
            $table->unsignedSmallInteger('round_limit')->nullable()->after('game_mode');
        });

        Schema::create('player_round_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_round_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mini_game_session_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->nullable();
            $table->integer('points')->default(0);
            $table->boolean('cancelled')->default(false);
            $table->integer('transferred')->default(0);
            $table->timestamps();
            $table->unique(['game_round_id', 'participant_id']);
        });

        Schema::table('liquidation_matches', function (Blueprint $table) {
            $table->foreignId('first_participant_id')->nullable()->after('second_team_id')->constrained('participants')->nullOnDelete();
            $table->foreignId('second_participant_id')->nullable()->after('first_participant_id')->constrained('participants')->nullOnDelete();
        });

        Schema::table('game_rounds', function (Blueprint $table) {
            $table->json('contender_team_ids')->nullable()->after('is_final');
        });
    }

    public function down(): void
    {
        Schema::table('game_rounds', fn (Blueprint $table) => $table->dropColumn('contender_team_ids'));
        Schema::table('liquidation_matches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('second_participant_id');
            $table->dropConstrainedForeignId('first_participant_id');
        });
        Schema::dropIfExists('player_round_scores');
        Schema::table('game_settings', fn (Blueprint $table) => $table->dropColumn(['game_mode', 'round_limit']));
    }
};
