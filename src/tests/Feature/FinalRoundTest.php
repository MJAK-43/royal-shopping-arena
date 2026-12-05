<?php

namespace Tests\Feature;

use App\Domain\Games\AdjustTeamPoints;
use App\Domain\Games\AdvanceGamePhase;
use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Events\GameStateChanged;
use App\Models\Answer;
use App\Models\CardActivation;
use App\Models\CardInstance;
use App\Models\GameSession;
use App\Models\MiniGameContent;
use App\Models\MiniGameSession;
use App\Models\MiniGameType;
use App\Models\Participant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class FinalRoundTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed(DatabaseSeeder::class);
    }

    /** @return array{game: GameSession, organizer: User, players: list<array{token: string, model: Participant}>} */
    private function createGame(int $teamCount): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Vers la finale', 'team_count' => $teamCount, 'max_participants' => 8, 'store_count' => 6,
            'stores_per_inauguration' => 2, 'phase_duration_seconds' => 60, 'mystery_box_price' => 600,
            'mini_game_type_ids' => [MiniGameType::query()->where('slug', 'general_knowledge')->value('id')],
        ])->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();
        $players = [];
        foreach ($game->teams()->orderBy('id')->get() as $index => $team) {
            $token = bin2hex(random_bytes(32));
            $players[] = ['token' => $token, 'model' => $game->participants()->create([
                'team_id' => $team->id, 'nickname' => "Finaliste {$index}", 'session_token_hash' => hash('sha256', $token),
                'is_captain' => true, 'is_ready' => true, 'last_seen_at' => now(),
            ])];
        }
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => 0, 'idempotency_key' => 'start'])->assertSessionHasNoErrors();

        return ['game' => $game->fresh('settings'), 'organizer' => $organizer, 'players' => $players];
    }

    private function advance(GameSession $game, string $key): GameSession
    {
        $game->refresh();

        return app(AdvanceGamePhase::class)->handle($game, $game->state_version, $key);
    }

    /** Ends the round's last phase so that the next round starts. */
    private function endRound(GameSession $game, string $key): GameSession
    {
        $game->update(['current_phase' => GamePhaseType::SurpriseEvent]);

        return $this->advance($game, $key);
    }

    /** Finishes the final's game with the given scores, then leaves the ranking. */
    private function finishFinal(GameSession $game, array $scores, string $key): GameSession
    {
        $session = MiniGameSession::query()->where('game_session_id', $game->id)->latest('id')->firstOrFail();
        $session->update(['status' => 'completed']);
        foreach ($scores as $teamId => $score) {
            $session->scores()->updateOrCreate(['team_id' => $teamId], ['score' => $score, 'response_time_ms' => 1000]);
        }
        $game->update(['current_phase' => GamePhaseType::Ranking]);

        return $this->advance($game, $key);
    }

    public function test_with_two_teams_left_the_next_round_is_a_final_whose_winner_wins_the_game(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame(3);
        [$first, $second, $third] = collect($players)->map(fn ($player) => $player['model']->team_id)->all();
        $game->teams()->whereKey($third)->update(['status' => 'eliminated']);
        $game->stores()->orderBy('id')->limit(2)->update(['owner_team_id' => $second]);

        $game = $this->endRound($game, 'to-final');

        $round = $game->rounds()->where('number', $game->current_round)->firstOrFail();
        $this->assertTrue($round->is_final);
        $this->assertSame(GamePhaseType::Inauguration, $game->current_phase);
        $this->assertSame(1, MiniGameSession::query()->where('game_round_id', $round->id)->count());
        $this->withCookie('rsa_reconnect', $players[0]['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('game.is_final', true)->has('game.finalists', 2));

        $game = $this->finishFinal($game, [$first => 300, $second => 100], 'final-ranking');

        $this->assertSame(GameStatus::Completed, $game->status);
        $this->assertSame($first, $game->winner_team_id);
        $this->assertSame('eliminated', $game->teams()->find($second)->status->value);
        // The winner takes every store, including those of the other finalist.
        $this->assertSame($game->stores()->count(), $game->stores()->where('owner_team_id', $first)->count());
    }

    public function test_a_tie_in_the_final_is_settled_by_another_final_game(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame(3);
        [$first, $second, $third] = collect($players)->map(fn ($player) => $player['model']->team_id)->all();
        $game->teams()->whereKey($third)->update(['status' => 'eliminated']);
        $game = $this->endRound($game, 'to-final');
        $finalRound = $game->current_round;

        $game = $this->finishFinal($game, [$first => 200, $second => 200], 'final-tie');

        $this->assertSame(GameStatus::InProgress, $game->status);
        $this->assertSame($finalRound + 1, $game->current_round);
        $this->assertTrue($game->rounds()->where('number', $game->current_round)->value('is_final'));
        $this->assertSame(GamePhaseType::Inauguration, $game->current_phase);
    }

    public function test_a_game_started_with_two_teams_has_no_final(): void
    {
        ['game' => $game] = $this->createGame(2);

        $game = $this->endRound($game, 'next-round');

        $this->assertFalse($game->rounds()->where('number', $game->current_round)->value('is_final'));
        $this->assertSame(GamePhaseType::Auction, $game->current_phase);
    }

    public function test_the_finished_game_shows_a_souvenir_to_share(): void
    {
        ['game' => $game, 'players' => $players] = $this->createGame(3);
        [$first, $second, $third] = collect($players)->map(fn ($player) => $player['model']->team_id)->all();
        $game->teams()->whereKey($third)->update(['status' => 'eliminated']);
        $game = $this->endRound($game, 'to-final');
        // The first finalist answered in the final it wins, and played a card twice.
        $session = MiniGameSession::query()->where('game_session_id', $game->id)->latest('id')->firstOrFail();
        $contentId = MiniGameContent::query()->where('mini_game_type_id', $session->mini_game_type_id)->value('id');
        Answer::query()->create([
            'game_session_id' => $game->id, 'mini_game_session_id' => $session->id, 'mini_game_content_id' => $contentId,
            'team_id' => $first, 'participant_id' => $players[0]['model']->id, 'answer' => ['value' => 'A'], 'submitted_at' => now(),
        ]);
        $card = CardInstance::query()->where('game_session_id', $game->id)->firstOrFail();
        foreach (['card-1', 'card-2'] as $key) {
            CardActivation::query()->create([
                'game_session_id' => $game->id, 'card_instance_id' => $card->id, 'source_team_id' => $first,
                'participant_id' => $players[0]['model']->id, 'status' => 'resolved', 'idempotency_key' => $key,
            ]);
        }
        // The second finalist fell to 100 points, then climbed back.
        app(AdjustTeamPoints::class)->handle($game->teams()->findOrFail($second), -($game->teams()->findOrFail($second)->points - 100), 'test', 'fall');
        app(AdjustTeamPoints::class)->handle($game->teams()->findOrFail($second), 700, 'test', 'climb');

        $game = $this->finishFinal($game, [$first => 300, $second => 100], 'final-ranking');

        $this->withCookie('rsa_reconnect', $players[1]['token'])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('finale.recap.best_player.id', $players[0]['model']->id)
                ->where('finale.recap.best_player.wins', 1)
                ->where('finale.recap.best_player.cards', 2)
                ->where('finale.recap.top_card.count', 2)
                ->where('finale.recap.comeback.team.id', $second)
                ->where('finale.recap.comeback.from', 100)
                ->has('finale.recap.teams', 3)
                ->where('finale.recap.teams.0.is_winner', true)
                ->has('finale.recap.teams.0.players', 1));
    }
}
