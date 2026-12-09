<?php

namespace Tests\Feature;

use App\Domain\Games\AdjustTeamPoints;
use App\Domain\Games\GameRecap;
use App\Domain\Games\LiquidationEngine;
use App\Domain\Games\PlayerPerformance;
use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\LiquidationStatus;
use App\Enums\MiniGameStatus;
use App\Events\GameStateChanged;
use App\Models\Answer;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\MiniGameContent;
use App\Models\MiniGameSession;
use App\Models\MiniGameType;
use App\Models\Participant;
use App\Models\PlayerRoundScore;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * The Players mode: no stores, every player ranked on their own, the best team sends a player of another team to a
 * one-to-one liquidation whose winner takes the loser's points of the round, and the most points after the last
 * round wins.
 */
class PlayersModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed(DatabaseSeeder::class);
    }

    /** @return array{game: GameSession, organizer: User, teams: list<Team>, players: list<array{token: string, model: Participant}>} */
    private function startedGame(int $roundLimit = 3, int $teamCount = 3): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Joueurs', 'team_count' => $teamCount, 'max_participants' => 12, 'store_count' => 8,
            'stores_per_inauguration' => 2, 'phase_duration_seconds' => 60, 'mystery_box_price' => 600,
            'game_mode' => 'players', 'round_limit' => $roundLimit,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $game = GameSession::query()->latest('id')->firstOrFail();
        $players = [];
        foreach ($game->teams()->orderBy('id')->get() as $index => $team) {
            foreach ([true, false] as $captain) {
                $token = bin2hex(random_bytes(32));
                $players[] = ['token' => $token, 'model' => $game->participants()->create([
                    'team_id' => $team->id, 'nickname' => ($captain ? 'Capitaine ' : 'Joueur ').$index,
                    'session_token_hash' => hash('sha256', $token), 'is_captain' => $captain, 'is_ready' => true, 'last_seen_at' => now(),
                ])];
            }
        }
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => 0, 'idempotency_key' => 'start'])->assertSessionHasNoErrors();

        return ['game' => $game->fresh('settings'), 'organizer' => $organizer, 'teams' => $game->teams()->orderBy('id')->get()->all(), 'players' => $players];
    }

    private function match(GameSession $game, Team $selector, LiquidationStatus $status = LiquidationStatus::SelectingFirst): LiquidationMatch
    {
        return LiquidationMatch::query()->create([
            'game_session_id' => $game->id,
            'game_round_id' => $game->rounds()->where('number', $game->current_round)->firstOrFail()->id,
            'selector_team_id' => $selector->id,
            'status' => $status,
        ]);
    }

    public function test_a_players_game_needs_a_number_of_rounds_and_has_no_mall(): void
    {
        $organizer = User::factory()->create();
        $base = ['name' => 'Joueurs', 'team_count' => 3, 'max_participants' => 8, 'store_count' => 8,
            'stores_per_inauguration' => 2, 'phase_duration_seconds' => 60, 'mystery_box_price' => 600, 'game_mode' => 'players'];
        $this->actingAs($organizer)->post(route('games.store'), $base)->assertSessionHasErrors('round_limit');

        ['game' => $game] = $this->startedGame(4);

        $this->assertTrue($game->settings->isPlayersMode());
        $this->assertSame(4, $game->settings->round_limit);
        $this->assertSame(0, $game->stores()->count());
        $deck = $game->cardStocks()->with('definition')->get()->mapWithKeys(fn ($stock) => [$stock->definition->key => $stock->initial_quantity]);
        $this->assertSame(5, $deck['royal_shield']);
        $this->assertArrayHasKey('red_card', $deck->all());
        $this->assertArrayNotHasKey('double_heist', $deck->all());
        $this->assertArrayNotHasKey('devils_pact', $deck->all());
        $this->assertGreaterThanOrEqual(5, $deck['royal_shield'] + $deck['royal_intervention']);
    }

    public function test_the_classic_deck_is_unchanged(): void
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Boutiques', 'team_count' => 2, 'max_participants' => 8, 'store_count' => 8,
            'stores_per_inauguration' => 2, 'phase_duration_seconds' => 60, 'mystery_box_price' => 600,
        ])->assertSessionHasNoErrors();
        $game = GameSession::query()->latest('id')->firstOrFail();
        foreach ($game->teams as $index => $team) {
            $game->participants()->create(['team_id' => $team->id, 'nickname' => "C{$index}", 'session_token_hash' => hash('sha256', "t{$index}"),
                'is_captain' => true, 'is_ready' => true, 'last_seen_at' => now()]);
        }
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => 0, 'idempotency_key' => 'start'])->assertSessionHasNoErrors();

        $keys = $game->cardStocks()->with('definition')->get()->pluck('definition.key')->all();
        $this->assertContains('double_heist', $keys);
        $this->assertNotContains('red_card', $keys);
        $this->assertNotContains('royal_treasure', $keys);
        $this->assertSame(8, $game->stores()->count());
    }

    public function test_a_team_earns_nothing_directly_from_a_game_in_players_mode(): void
    {
        ['teams' => $teams] = $this->startedGame();
        app(AdjustTeamPoints::class)->handle($teams[0], 300, 'mini_game_correct_answer', 'test-answer');
        app(AdjustTeamPoints::class)->handle($teams[0], 250, 'player_round_points', 'test-round');

        $this->assertSame(250, (int) $teams[0]->fresh()->points);
    }

    public function test_the_leading_team_designates_a_player_who_chooses_an_opponent(): void
    {
        ['game' => $game, 'teams' => $teams, 'players' => $players] = $this->startedGame();
        $game->update(['current_phase' => GamePhaseType::FirstLiquidationSelection]);
        $match = $this->match($game, $teams[0]);
        $target = $players[3]['model'];   // a player of the second team
        $opponent = $players[5]['model']; // a player of the third team

        // Only the captain of the leading team designates, and never a player of their own team.
        $this->withCookie($this->cookieName($game), $players[1]['token'])
            ->post(route('games.liquidation.first', $game), ['participant_id' => $target->id, 'idempotency_key' => 'not-captain'])
            ->assertSessionHasErrors('participant_id');
        $this->withCookie($this->cookieName($game), $players[0]['token'])
            ->post(route('games.liquidation.first', $game), ['participant_id' => $players[1]['model']->id, 'idempotency_key' => 'own-team'])
            ->assertSessionHasErrors('participant_id');
        $this->withCookie($this->cookieName($game), $players[0]['token'])
            ->post(route('games.liquidation.first', $game), ['participant_id' => $target->id, 'idempotency_key' => 'first'])
            ->assertSessionHasNoErrors();
        $match->refresh();
        $this->assertSame($target->id, $match->first_participant_id);
        $this->assertSame($teams[1]->id, $match->first_team_id);

        // Then the designated player, and only them, chooses an opponent in another team.
        $game->update(['current_phase' => GamePhaseType::OpponentSelection]);
        $this->withCookie($this->cookieName($game), $players[2]['token'])
            ->post(route('games.liquidation.opponent', $game), ['participant_id' => $opponent->id, 'idempotency_key' => 'captain-instead'])
            ->assertSessionHasErrors('participant_id');
        $this->withCookie($this->cookieName($game), $players[3]['token'])
            ->post(route('games.liquidation.opponent', $game), ['participant_id' => $opponent->id, 'idempotency_key' => 'opponent'])
            ->assertSessionHasNoErrors();
        $match->refresh();
        $this->assertSame($opponent->id, $match->second_participant_id);
        $this->assertSame(LiquidationStatus::InProgress, $match->status);
    }

    public function test_the_winner_takes_the_points_the_loser_brought_in_the_round_and_both_stay(): void
    {
        ['game' => $game, 'teams' => $teams, 'players' => $players] = $this->startedGame(roundLimit: 5);
        [$winnerTeam, $loserTeam] = [$teams[0], $teams[1]];
        $winnerTeam->update(['points' => 500]);
        $loserTeam->update(['points' => 900]);
        $round = $game->rounds()->where('number', $game->current_round)->firstOrFail();
        PlayerRoundScore::query()->create([
            'game_session_id' => $game->id, 'game_round_id' => $round->id, 'participant_id' => $players[3]['model']->id,
            'team_id' => $loserTeam->id, 'position' => 2, 'points' => 200,
        ]);
        $game->update(['current_phase' => GamePhaseType::Resolution]);
        LiquidationMatch::query()->create([
            'game_session_id' => $game->id, 'game_round_id' => $round->id, 'selector_team_id' => $teams[2]->id,
            'first_team_id' => $loserTeam->id, 'second_team_id' => $winnerTeam->id,
            'first_participant_id' => $players[3]['model']->id, 'second_participant_id' => $players[0]['model']->id,
            'winner_team_id' => $winnerTeam->id, 'loser_team_id' => $loserTeam->id,
            'status' => LiquidationStatus::Resolved, 'resolved_at' => now(),
        ]);

        app(LiquidationEngine::class)->transferAssets($game->fresh('settings'));

        $this->assertSame(700, (int) $winnerTeam->fresh()->points);
        $this->assertSame(700, (int) $loserTeam->fresh()->points);
        $this->assertSame('active', $loserTeam->fresh()->status->value);
        $this->assertSame($loserTeam->id, $players[3]['model']->fresh()->team_id);
        $this->assertSame(GameStatus::InProgress, $game->fresh()->status);
    }

    public function test_after_the_last_round_the_team_with_the_most_points_wins(): void
    {
        ['game' => $game, 'teams' => $teams, 'players' => $players] = $this->startedGame(roundLimit: 1);
        $teams[0]->update(['points' => 400]);
        $teams[1]->update(['points' => 300]);
        $teams[2]->update(['points' => 100]);
        $round = $game->rounds()->where('number', 1)->firstOrFail();
        PlayerRoundScore::query()->create([
            'game_session_id' => $game->id, 'game_round_id' => $round->id, 'participant_id' => $players[0]['model']->id,
            'team_id' => $teams[0]->id, 'position' => 1, 'points' => 300,
        ]);
        $game->update(['current_phase' => GamePhaseType::Resolution]);
        // The second team wins the duel against the first: 300 points change sides, 600 against 100.
        LiquidationMatch::query()->create([
            'game_session_id' => $game->id, 'game_round_id' => $round->id, 'selector_team_id' => $teams[2]->id,
            'first_team_id' => $teams[0]->id, 'second_team_id' => $teams[1]->id,
            'first_participant_id' => $players[0]['model']->id, 'second_participant_id' => $players[2]['model']->id,
            'winner_team_id' => $teams[1]->id, 'loser_team_id' => $teams[0]->id,
            'status' => LiquidationStatus::Resolved, 'resolved_at' => now(),
        ]);

        app(LiquidationEngine::class)->transferAssets($game->fresh('settings'));

        $game->refresh();
        $this->assertSame(GameStatus::Completed, $game->status);
        $this->assertSame($teams[1]->id, $game->winner_team_id);
    }

    public function test_teams_tied_after_the_last_round_play_a_decisive_round(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'teams' => $teams] = $this->startedGame(roundLimit: 1);
        $teams[0]->update(['points' => 400]);
        $teams[1]->update(['points' => 400]);
        $teams[2]->update(['points' => 100]);
        $game->update(['current_phase' => GamePhaseType::SurpriseEvent, 'phase_deadline_at' => now()]);

        $this->actingAs($organizer)->post(route('games.advance', $game), [
            'expected_version' => $game->fresh()->state_version, 'idempotency_key' => 'end-of-round',
        ])->assertSessionHasNoErrors();

        $game->refresh();
        $round = $game->rounds()->where('number', 2)->firstOrFail();
        $this->assertSame(GameStatus::InProgress, $game->status);
        $this->assertTrue($round->is_final);
        $this->assertEqualsCanonicalizing([$teams[0]->id, $teams[1]->id], $round->contender_team_ids);
        $this->assertSame(GamePhaseType::Inauguration, $game->current_phase);
    }

    public function test_the_number_of_rounds_can_change_during_the_game_but_not_below_the_current_round(): void
    {
        ['game' => $game, 'organizer' => $organizer] = $this->startedGame(roundLimit: 3);
        $game->update(['current_round' => 2]);

        $this->actingAs($organizer)->post(route('games.settings.update', $game), ['round_limit' => 1])->assertSessionHasErrors('round_limit');
        $this->actingAs($organizer)->post(route('games.settings.update', $game), ['round_limit' => 6])->assertSessionHasNoErrors();

        $this->assertSame(6, $game->settings->fresh()->round_limit);
    }

    public function test_the_royal_pyramid_ranks_players_by_the_objects_they_placed_right(): void
    {
        ['game' => $game, 'players' => $players] = $this->startedGame();
        $type = MiniGameType::query()->where('slug', 'royal_pyramid')->firstOrFail();
        $content = MiniGameContent::query()->where('mini_game_type_id', $type->id)->firstOrFail();
        $correct = collect(explode('|', (string) data_get($content->correct_answer, 'value')))->filter()->values();
        $this->assertGreaterThan(3, $correct->count());
        $round = $game->rounds()->where('number', $game->current_round)->firstOrFail();
        $session = MiniGameSession::query()->create([
            'game_session_id' => $game->id, 'game_round_id' => $round->id, 'mini_game_type_id' => $type->id,
            'status' => MiniGameStatus::Completed, 'question_count' => 1, 'current_position' => 1, 'started_at' => now(), 'completed_at' => now(),
        ]);
        $session->usages()->create([
            'game_session_id' => $game->id, 'game_round_id' => $round->id, 'mini_game_type_id' => $type->id,
            'mini_game_content_id' => $content->id, 'position' => 1, 'presented_at' => now(),
        ]);
        // Nobody finds the whole pyramid: one player puts every object but one on its floor, another only two.
        $wrong = fn (string $placement) => preg_replace_callback('/:(\d)$/', fn ($floor) => ':'.((int) $floor[1] === 4 ? 3 : (int) $floor[1] + 1), $placement);
        $answers = [
            0 => $correct->map(fn (string $placement, int $index) => $index === 0 ? $wrong($placement) : $placement),
            2 => $correct->map(fn (string $placement, int $index) => $index < 2 ? $placement : $wrong($placement)),
        ];
        foreach ($answers as $index => $placements) {
            Answer::query()->create([
                'game_session_id' => $game->id, 'mini_game_session_id' => $session->id, 'mini_game_content_id' => $content->id,
                'team_id' => $players[$index]['model']->team_id, 'participant_id' => $players[$index]['model']->id,
                'answer' => ['value' => $placements->implode('|')], 'submitted_at' => now(),
            ]);
        }

        $performance = app(PlayerPerformance::class)->measure($session, [$players[0]['model']->id, $players[2]['model']->id]);

        $this->assertSame([0, $correct->count() - 1], array_slice($performance[$players[0]['model']->id], 0, 2));
        $this->assertSame([0, 2], array_slice($performance[$players[2]['model']->id], 0, 2));
    }

    public function test_the_best_player_is_the_one_who_kept_the_most_points_for_their_team(): void
    {
        ['game' => $game, 'teams' => $teams, 'players' => $players] = $this->startedGame();
        $round = $game->rounds()->where('number', $game->current_round)->firstOrFail();
        // The first player scored the most, but a lost duel took all of it away.
        foreach ([[0, 1, 300, 300], [2, 2, 200, 0], [4, 3, 100, 0]] as [$index, $position, $points, $transferred]) {
            PlayerRoundScore::query()->create([
                'game_session_id' => $game->id, 'game_round_id' => $round->id, 'participant_id' => $players[$index]['model']->id,
                'team_id' => $players[$index]['model']->team_id, 'position' => $position, 'points' => $points, 'transferred' => $transferred,
            ]);
        }

        $best = app(GameRecap::class)->build($game->fresh('settings'))['best_player'];

        $this->assertSame($players[2]['model']->id, $best['id']);
        $this->assertSame(200, $best['points']);
        $this->assertSame($teams[1]->id, $best['team']['id']);
    }

    private function cookieName(GameSession $game): string
    {
        return 'rsa_reconnect';
    }
}
