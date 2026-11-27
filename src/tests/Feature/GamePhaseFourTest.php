<?php

namespace Tests\Feature;

use App\Domain\Games\InaugurationRankingResolver;
use App\Domain\Games\LiquidationEngine;
use App\Domain\Games\LiquidationSelectionEngine;
use App\Domain\Games\StoreDistributionEngine;
use App\Domain\Games\TransferStoreOwnership;
use App\Domain\Games\VictoryEvaluator;
use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\MiniGameStatus;
use App\Enums\TeamStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\MiniGameSession;
use App\Models\MiniGameType;
use App\Models\Participant;
use App\Models\User;
use Database\Seeders\MiniGameCatalogSeeder;
use Database\Seeders\PowerCardCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GamePhaseFourTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed(MiniGameCatalogSeeder::class);
        $this->seed(PowerCardCatalogSeeder::class);
    }

    /** @return array{game: GameSession, organizer: User, players: array<int, array{model: Participant, token: string}>} */
    private function createStartedGame(int $representedTeams = 3): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Tournoi Phase 4',
            'team_count' => 3,
            'max_participants' => 12,
            'store_count' => 7,
            'stores_per_inauguration' => 2,
            'phase_duration_seconds' => 60,
            'question_duration_seconds' => 19,
            'destiny_gift_enabled' => true,
            'last_place_revenge_enabled' => true,
            'mystery_box_price' => 600,
        ])->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();
        $players = [];
        foreach ($game->teams()->orderBy('id')->take($representedTeams)->get() as $index => $team) {
            $token = bin2hex(random_bytes(32));
            $players[] = [
                'model' => $game->participants()->create([
                    'team_id' => $team->id,
                    'nickname' => "Capitaine {$index}",
                    'session_token_hash' => hash('sha256', $token),
                    'is_captain' => true,
                    'is_ready' => true,
                    'last_seen_at' => now(),
                ]),
                'token' => $token,
            ];
        }
        $this->actingAs($organizer)->post(route('games.start', $game), [
            'expected_version' => 0,
            'idempotency_key' => 'phase-four-start',
        ])->assertRedirect();

        return ['game' => $game->fresh(), 'organizer' => $organizer, 'players' => $players];
    }

    private function createRanking(GameSession $game, array $scores): MiniGameSession
    {
        $round = $game->rounds()->where('number', 1)->firstOrFail();
        $session = MiniGameSession::query()->create([
            'game_session_id' => $game->id,
            'game_round_id' => $round->id,
            'mini_game_type_id' => MiniGameType::query()->firstOrFail()->id,
            'status' => MiniGameStatus::Completed,
            'question_count' => 1,
            'current_position' => 1,
            'started_at' => now(),
            'completed_at' => now(),
        ]);
        foreach ($game->teams()->orderBy('id')->take(count($scores))->get() as $index => $team) {
            $session->scores()->create(['team_id' => $team->id, 'score' => $scores[$index]]);
        }

        return $session;
    }

    public function test_ranking_tie_is_resolved_once_with_verifiable_proof(): void
    {
        ['game' => $game] = $this->createStartedGame();
        $session = $this->createRanking($game, [300, 300, 100]);

        $resolved = app(InaugurationRankingResolver::class)->resolve($game);

        $this->assertContains($resolved->winner_team_id, $session->scores()->where('score', 300)->pluck('team_id')->all());
        $this->assertCount(2, $resolved->winner_tie_break['candidate_team_ids']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $resolved->winner_tie_break['nonce']);
        $this->assertSame($resolved->winner_team_id, app(InaugurationRankingResolver::class)->resolve($game)->winner_team_id);
    }

    public function test_winning_captain_distributes_exact_lot_and_grants_one_immunity(): void
    {
        ['game' => $game, 'players' => $players] = $this->createStartedGame();
        $session = $this->createRanking($game, [500, 300, 100]);
        $session->update(['winner_team_id' => $players[0]['model']->team_id]);
        $game->update(['current_phase' => GamePhaseType::StoreDistribution, 'phase_deadline_at' => now()->addMinute()]);
        $batch = app(StoreDistributionEngine::class)->start($game->fresh('settings'));
        $storeIds = $batch->allocations()->orderBy('store_id')->pluck('store_id');

        $this->withCookie('rsa_reconnect', $players[1]['token'])->post(route('games.distribution', $game), [
            'allocations' => $storeIds->map(fn ($id) => ['store_id' => $id, 'team_id' => $players[1]['model']->team_id])->all(),
            'immune_store_id' => $storeIds->first(),
            'idempotency_key' => 'forbidden-distribution',
        ])->assertSessionHasErrors('distribution');

        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.distribution', $game), [
            'allocations' => [
                ['store_id' => $storeIds[0], 'team_id' => $players[1]['model']->team_id],
                ['store_id' => $storeIds[1], 'team_id' => $players[2]['model']->team_id],
            ],
            'immune_store_id' => $storeIds[1],
            'idempotency_key' => 'valid-distribution',
        ])->assertRedirect();

        $this->assertSame('completed', $batch->fresh()->status->value);
        $this->assertSame(2, $game->stores()->whereNotNull('owner_team_id')->count());
        $this->assertSame(1, $game->teams()->where('is_immune', true)->count());
        $this->assertTrue($players[2]['model']->team->fresh()->is_immune);
        $this->assertDatabaseCount('store_ownership_history', 2);

        $game->update(['current_phase' => GamePhaseType::FirstLiquidationSelection]);
        $match = app(LiquidationSelectionEngine::class)->start($game->fresh());
        $this->assertSame($players[2]['model']->team_id, $match->selector_team_id);
        $this->withCookie('rsa_reconnect', $players[2]['token'])->get(route('games.play', $game))
            ->assertInertia(fn (Assert $page) => $page
                ->where('phase_data.liquidation.selector.id', $players[2]['model']->team_id)
                ->where('phase_guide.action_required', true));

        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.liquidation.first', $game), [
            'team_id' => $players[1]['model']->team_id,
            'idempotency_key' => 'wrong-first-selector',
        ])->assertSessionHasErrors('team_id');

        $this->withCookie('rsa_reconnect', $players[2]['token'])->post(route('games.liquidation.first', $game), [
            'team_id' => $players[1]['model']->team_id,
            'idempotency_key' => 'immune-recipient-selects',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();
        $this->assertSame($players[1]['model']->team_id, $match->fresh()->first_team_id);
    }

    public function test_immunity_is_ignored_when_only_two_active_teams_remain(): void
    {
        ['game' => $game, 'players' => $players] = $this->createStartedGame();
        $session = $this->createRanking($game, [500, 300, 100]);
        $session->update(['winner_team_id' => $players[0]['model']->team_id]);
        $players[2]['model']->team()->update(['status' => TeamStatus::Eliminated]);
        $players[1]['model']->team()->update(['is_immune' => true]);
        $game->update(['current_phase' => GamePhaseType::FirstLiquidationSelection]);
        app(LiquidationSelectionEngine::class)->start($game);

        $this->withCookie('rsa_reconnect', $players[0]['token'])->get(route('games.play', $game))->assertOk();

        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.liquidation.first', $game), [
            'team_id' => $players[1]['model']->team_id,
            'idempotency_key' => 'last-two-selection',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertSame($players[1]['model']->team_id, LiquidationMatch::query()->firstOrFail()->first_team_id);
    }

    public function test_three_question_duel_eliminates_loser_and_transfers_all_assets(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'players' => $players] = $this->createStartedGame();
        $session = $this->createRanking($game, [500, 300, 100]);
        $session->update(['winner_team_id' => $players[0]['model']->team_id]);
        $game->teams()->whereKey($players[1]['model']->team_id)->update(['points' => 250]);
        $game->teams()->whereKey($players[2]['model']->team_id)->update(['points' => 125]);
        app(TransferStoreOwnership::class)->handle($game->stores()->firstOrFail(), $players[2]['model']->team, 'test_setup', 'phase-four-owned-store');

        $game->update(['current_phase' => GamePhaseType::FirstLiquidationSelection]);
        app(LiquidationSelectionEngine::class)->start($game);
        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.liquidation.first', $game), [
            'team_id' => $players[1]['model']->team_id,
            'idempotency_key' => 'choose-first',
        ])->assertRedirect();
        $game->update(['current_phase' => GamePhaseType::OpponentSelection]);
        $this->withCookie('rsa_reconnect', $players[1]['token'])->post(route('games.liquidation.opponent', $game), [
            'team_id' => $players[2]['model']->team_id,
            'idempotency_key' => 'choose-opponent',
        ])->assertRedirect();
        LiquidationMatch::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'general_knowledge')->value('id'),
            'duel_mode' => 'standard',
        ]);
        $game->update(['current_phase' => GamePhaseType::Liquidation, 'phase_deadline_at' => now()->addMinute()]);
        app(LiquidationEngine::class)->start($game->fresh('settings'));
        $selectedDuel = LiquidationMatch::query()->with('type')->firstOrFail();
        $this->assertContains($selectedDuel->type->gameplay_scope, ['liquidation', 'both']);
        $this->assertTrue(
            LiquidationMatch::query()->firstOrFail()->questions()->firstOrFail()->deadline_at
                ->between(now()->addSeconds(17), now()->addSeconds(20)),
        );
        $this->withCookie('rsa_reconnect', $players[1]['token'])->get(route('games.play', $game))->assertOk();

        for ($position = 1; $position <= 3; $position++) {
            $match = LiquidationMatch::query()->firstOrFail();
            $question = $match->questions()->whereNull('resolved_at')->with('content')->firstOrFail();
            $correct = $question->content->correct_answer['value'];
            $wrong = collect($question->content->options)->first(fn ($option) => $option !== $correct) ?? 'réponse fausse';
            $this->withCookie('rsa_reconnect', $players[1]['token'])->post(route('games.liquidation.answer', $game), [
                'answer' => $correct,
                'idempotency_key' => "duel-first-{$position}",
            ])->assertRedirect();
            $this->withCookie('rsa_reconnect', $players[2]['token'])->post(route('games.liquidation.answer', $game), [
                'answer' => $wrong,
                'idempotency_key' => "duel-second-{$position}",
            ])->assertRedirect();
        }

        $game->refresh();
        $this->assertSame(GamePhaseType::Resolution, $game->current_phase);
        $this->actingAs($organizer)->post(route('games.advance', $game), [
            'expected_version' => $game->state_version,
            'idempotency_key' => 'resolve-assets',
        ])->assertRedirect();

        $this->assertSame(TeamStatus::Eliminated, $players[2]['model']->team->fresh()->status);
        $this->assertSame(0, $players[2]['model']->team->fresh()->points);
        $this->assertSame(375, $players[1]['model']->team->fresh()->points);
        $this->assertSame($players[1]['model']->team_id, $game->stores()->firstOrFail()->owner_team_id);
        $resolvedMatch = LiquidationMatch::query()->firstOrFail();
        $this->assertNotNull($resolvedMatch->assets_transferred_at);
        $this->assertSame(0, $resolvedMatch->questions()->whereHas('content', fn ($query) => $query->where('mini_game_type_id', '!=', $resolvedMatch->mini_game_type_id))->count());
    }

    public function test_liquidation_can_use_secret_rock_paper_scissors_until_three_victories(): void
    {
        ['game' => $game, 'players' => $players] = $this->createStartedGame();
        $session = $this->createRanking($game, [500, 300, 100]);
        $session->update(['winner_team_id' => $players[0]['model']->team_id]);
        $game->update(['current_phase' => GamePhaseType::FirstLiquidationSelection]);
        app(LiquidationSelectionEngine::class)->start($game);
        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.liquidation.first', $game), [
            'team_id' => $players[1]['model']->team_id,
            'idempotency_key' => 'rps-choose-first',
        ])->assertRedirect();
        $game->update(['current_phase' => GamePhaseType::OpponentSelection]);
        $this->withCookie('rsa_reconnect', $players[1]['token'])->post(route('games.liquidation.opponent', $game), [
            'team_id' => $players[2]['model']->team_id,
            'idempotency_key' => 'rps-choose-opponent',
        ])->assertRedirect();
        $match = LiquidationMatch::query()->firstOrFail();
        $match->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'rock_paper_scissors')->value('id'),
            'duel_mode' => 'rps',
            'question_count' => 5,
        ]);
        $game->update(['current_phase' => GamePhaseType::Liquidation]);
        app(LiquidationEngine::class)->start($game->fresh('settings'));
        $this->assertTrue($game->fresh()->phase_deadline_at->between(now()->addSeconds(8), now()->addSeconds(11)));

        foreach ([['Pierre', 'Pierre'], ['Pierre', 'Ciseaux'], ['Feuille', 'Pierre'], ['Ciseaux', 'Feuille']] as $round => $choices) {
            foreach ([$players[1], $players[2]] as $index => $player) {
                $this->withCookie('rsa_reconnect', $player['token'])->post(route('games.liquidation.answer', $game), [
                    'answer' => $choices[$index],
                    'idempotency_key' => "liquidation-rps-{$round}-{$index}",
                ])->assertRedirect()->assertSessionHasNoErrors();
            }
            // Both symbols are revealed on the game page before the duel continues.
            $this->withCookie('rsa_reconnect', $players[1]['token'])->get(route('games.play', $game))->assertOk()
                ->assertInertia(fn ($page) => $page->has('phase_data.liquidation.rps_reveal', 2)
                    ->where('game.teams.0.avatar', fn ($avatar) => $avatar !== null));
            $game->refresh();
            $this->withCookie('rsa_reconnect', $players[1]['token'])->post(route('games.liquidation.rps.continue', $game), [
                'expected_version' => $game->state_version,
                'idempotency_key' => "liquidation-rps-continue-{$round}",
            ])->assertRedirect()->assertSessionHasNoErrors();
        }

        $match->refresh();
        $this->assertSame(6, $match->question_count);
        $this->assertSame(3, $match->first_score);
        $this->assertSame(0, $match->second_score);
        $this->assertSame($players[1]['model']->team_id, $match->winner_team_id);
        $this->assertSame(GamePhaseType::Resolution, $game->fresh()->current_phase);
    }

    public function test_liquidation_can_use_color_war_with_all_members_of_both_teams(): void
    {
        ['game' => $game, 'players' => $players] = $this->createStartedGame();
        $session = $this->createRanking($game, [500, 300, 100]);
        $session->update(['winner_team_id' => $players[0]['model']->team_id]);
        $game->update(['current_phase' => GamePhaseType::FirstLiquidationSelection]);
        app(LiquidationSelectionEngine::class)->start($game);
        $this->withCookie('rsa_reconnect', $players[0]['token'])->post(route('games.liquidation.first', $game), [
            'team_id' => $players[1]['model']->team_id,
            'idempotency_key' => 'color-choose-first',
        ])->assertRedirect();
        $game->update(['current_phase' => GamePhaseType::OpponentSelection]);
        $this->withCookie('rsa_reconnect', $players[1]['token'])->post(route('games.liquidation.opponent', $game), [
            'team_id' => $players[2]['model']->team_id,
            'idempotency_key' => 'color-choose-opponent',
        ])->assertRedirect();
        $match = LiquidationMatch::query()->firstOrFail();
        $match->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'color_war')->value('id'),
            'duel_mode' => 'color_war',
            'question_count' => 1,
        ]);
        $game->update(['current_phase' => GamePhaseType::Liquidation]);
        $question = app(LiquidationEngine::class)->start($game->fresh('settings'));

        try {
            Carbon::setTestNow($question->opened_at->copy()->addSeconds(3));
            $this->withCookie('rsa_reconnect', $players[1]['token'])->post(route('games.color-war.click', $game), [
                'count' => 8,
                'idempotency_key' => 'liquidation-red-clicks',
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->withCookie('rsa_reconnect', $players[2]['token'])->post(route('games.color-war.click', $game), [
                'count' => 5,
                'idempotency_key' => 'liquidation-blue-clicks',
            ])->assertRedirect()->assertSessionHasNoErrors();
            Carbon::setTestNow($question->opened_at->copy()->addSeconds(34));
            $game->refresh();
            $this->actingAs($game->organizer)->post(route('games.advance', $game), [
                'expected_version' => $game->state_version,
                'idempotency_key' => 'liquidation-color-resolve',
            ])->assertRedirect()->assertSessionHasNoErrors();
        } finally {
            Carbon::setTestNow();
        }

        $match->refresh();
        $this->assertSame($players[1]['model']->team_id, $match->winner_team_id);
        $this->assertSame(8, $match->first_score);
        $this->assertSame(5, $match->second_score);
        $this->assertSame(GamePhaseType::Resolution, $game->fresh()->current_phase);
    }

    public function test_last_active_team_receives_neutral_stores_and_wins(): void
    {
        ['game' => $game, 'players' => $players] = $this->createStartedGame();
        $winner = $players[0]['model']->team;
        $game->teams()->whereKeyNot($winner->id)->update(['status' => TeamStatus::Eliminated]);

        $resolved = app(VictoryEvaluator::class)->evaluate($game);

        $this->assertSame($winner->id, $resolved?->id);
        $this->assertSame(GameStatus::Completed, $game->fresh()->status);
        $this->assertSame($winner->id, $game->fresh()->winner_team_id);
        $this->assertSame(0, $game->stores()->where('owner_team_id', '!=', $winner->id)->orWhereNull('owner_team_id')->count());
    }
}
