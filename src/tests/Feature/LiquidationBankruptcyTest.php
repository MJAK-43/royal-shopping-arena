<?php

namespace Tests\Feature;

use App\Domain\Games\LiquidationEngine;
use App\Domain\Games\TransferStoreOwnership;
use App\Domain\Games\VictoryEvaluator;
use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\LiquidationStatus;
use App\Enums\TeamStatus;
use App\Events\GameStateChanged;
use App\Models\CardActivation;
use App\Models\CardInstance;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\Team;
use App\Models\TeamCardEffect;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * The bankruptcy option: the team that loses a liquidation is not eliminated. It hands everything over to the
 * winner and stays in the game with nothing; the first team to own the chosen number of stores wins.
 */
class LiquidationBankruptcyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed(DatabaseSeeder::class);
    }

    /** @return array{game: GameSession, organizer: User, teams: list<Team>, tokens: list<string>} */
    private function startedGame(array $options): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Faillite', 'team_count' => 3, 'max_participants' => 8, 'store_count' => 8,
            'stores_per_inauguration' => 2, 'phase_duration_seconds' => 60, 'mystery_box_price' => 600, ...$options,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $game = GameSession::query()->latest('id')->firstOrFail();
        $tokens = [];
        foreach ($game->teams()->orderBy('id')->get() as $index => $team) {
            $tokens[] = $token = bin2hex(random_bytes(32));
            $game->participants()->create([
                'team_id' => $team->id, 'nickname' => "Capitaine {$index}", 'session_token_hash' => hash('sha256', $token),
                'is_captain' => true, 'is_ready' => true, 'last_seen_at' => now(),
            ]);
        }
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => 0, 'idempotency_key' => 'start'])->assertSessionHasNoErrors();

        return ['game' => $game->fresh(), 'organizer' => $organizer, 'teams' => $game->teams()->orderBy('id')->get()->all(), 'tokens' => $tokens];
    }

    /** Gives the stores to a team, then resolves a liquidation won by `$winner` against `$loser`. */
    private function liquidate(GameSession $game, Team $winner, Team $loser, int $loserStores, int $loserPoints): LiquidationMatch
    {
        foreach ($game->stores()->whereNull('owner_team_id')->take($loserStores)->get() as $store) {
            app(TransferStoreOwnership::class)->handle($store, $loser, 'test_setup', "setup:{$store->id}");
        }
        $loser->update(['points' => $loserPoints]);
        $game->update(['current_phase' => GamePhaseType::Resolution]);
        LiquidationMatch::query()->create([
            'game_session_id' => $game->id,
            'game_round_id' => $game->rounds()->where('number', $game->current_round)->firstOrFail()->id,
            'selector_team_id' => $winner->id, 'first_team_id' => $winner->id, 'second_team_id' => $loser->id,
            'winner_team_id' => $winner->id, 'loser_team_id' => $loser->id,
            'status' => LiquidationStatus::Resolved, 'resolved_at' => now(),
        ]);

        return app(LiquidationEngine::class)->transferAssets($game->fresh('settings'));
    }

    public function test_the_organiser_chooses_bankruptcy_with_a_store_target(): void
    {
        $organizer = User::factory()->create();
        $base = ['name' => 'Faillite', 'team_count' => 3, 'max_participants' => 8, 'store_count' => 8,
            'stores_per_inauguration' => 2, 'phase_duration_seconds' => 60, 'mystery_box_price' => 600];

        $this->actingAs($organizer)->post(route('games.store'), [...$base, 'liquidation_mode' => 'bankruptcy'])->assertSessionHasErrors('stores_to_win');
        $this->actingAs($organizer)->post(route('games.store'), [...$base, 'liquidation_mode' => 'bankruptcy', 'stores_to_win' => 9])->assertSessionHasErrors('stores_to_win');
        $this->actingAs($organizer)->post(route('games.store'), [...$base, 'liquidation_mode' => 'bankruptcy', 'stores_to_win' => 5])->assertSessionHasNoErrors();
        $settings = GameSession::query()->latest('id')->firstOrFail()->settings;
        $this->assertSame('bankruptcy', $settings->liquidation_mode);
        $this->assertSame(5, $settings->stores_to_win);

        // The classic game ignores a target.
        $this->actingAs($organizer)->post(route('games.store'), [...$base, 'stores_to_win' => 5])->assertSessionHasNoErrors();
        $settings = GameSession::query()->latest('id')->firstOrFail()->settings;
        $this->assertSame('elimination', $settings->liquidation_mode);
        $this->assertNull($settings->stores_to_win);
    }

    public function test_the_loser_goes_bankrupt_and_stays_in_the_game(): void
    {
        ['game' => $game, 'teams' => $teams, 'tokens' => $tokens] = $this->startedGame(['liquidation_mode' => 'bankruptcy', 'stores_to_win' => 6]);
        $teams[0]->update(['points' => 100]);
        $game->update(['current_phase' => GamePhaseType::Resolution]);

        $this->liquidate($game, $teams[0], $teams[1], 2, 400);

        $loser = $teams[1]->fresh();
        $this->assertSame(TeamStatus::Active, $loser->status);
        $this->assertSame(0, $loser->points);
        $this->assertSame(0, $loser->stores()->count());
        $this->assertSame(500, $teams[0]->fresh()->points);
        $this->assertSame(2, $teams[0]->stores()->count());
        $this->assertSame(GameStatus::InProgress, $game->fresh()->status);
    }

    public function test_the_resolution_screen_announces_the_bankruptcy(): void
    {
        ['game' => $game, 'teams' => $teams, 'tokens' => $tokens] = $this->startedGame(['liquidation_mode' => 'bankruptcy', 'stores_to_win' => 6]);
        foreach ($game->stores()->take(3)->get() as $store) {
            app(TransferStoreOwnership::class)->handle($store, $teams[1], 'test_setup', "setup:{$store->id}");
        }
        $teams[1]->update(['points' => 350]);
        $game->update(['current_phase' => GamePhaseType::Resolution]);
        LiquidationMatch::query()->create([
            'game_session_id' => $game->id, 'game_round_id' => $game->rounds()->firstOrFail()->id,
            'selector_team_id' => $teams[0]->id, 'first_team_id' => $teams[0]->id, 'second_team_id' => $teams[1]->id,
            'winner_team_id' => $teams[0]->id, 'loser_team_id' => $teams[1]->id, 'status' => LiquidationStatus::Resolved, 'resolved_at' => now(),
        ]);

        $this->withCookie('rsa_reconnect', $tokens[2])->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('game.rules.liquidation_mode', 'bankruptcy')->where('game.rules.stores_to_win', 6)
                ->where('phase_data.liquidation.transfer', ['points' => 350, 'stores' => 3, 'outcome' => 'bankrupt']));
    }

    public function test_the_first_team_to_reach_the_store_target_wins(): void
    {
        ['game' => $game, 'teams' => $teams] = $this->startedGame(['liquidation_mode' => 'bankruptcy', 'stores_to_win' => 4]);
        foreach ($game->stores()->take(2)->get() as $store) {
            app(TransferStoreOwnership::class)->handle($store, $teams[0], 'test_setup', "setup-winner:{$store->id}");
        }
        $this->assertNull(app(VictoryEvaluator::class)->evaluate($game->fresh()));

        // Two more stores taken in a liquidation: four, the target.
        $this->liquidate($game, $teams[0], $teams[2], 2, 0);

        $game->refresh();
        $this->assertSame(GameStatus::Completed, $game->status);
        $this->assertSame($teams[0]->id, $game->winner_team_id);
        $this->assertSame(TeamStatus::Active, $teams[2]->fresh()->status);
    }

    public function test_the_guardian_angel_keeps_the_points_of_a_bankrupt_team(): void
    {
        ['game' => $game, 'teams' => $teams] = $this->startedGame(['liquidation_mode' => 'bankruptcy', 'stores_to_win' => 6]);
        $card = CardInstance::query()->where('game_session_id', $game->id)
            ->whereHas('stock.definition', fn ($query) => $query->where('key', 'guardian_angel'))->firstOrFail();
        $activation = CardActivation::query()->create([
            'game_session_id' => $game->id, 'card_instance_id' => $card->id, 'source_team_id' => $teams[1]->id,
            'participant_id' => $game->participants()->where('team_id', $teams[1]->id)->value('id'), 'status' => 'resolved', 'idempotency_key' => 'angel',
        ]);
        TeamCardEffect::query()->create([
            'game_session_id' => $game->id, 'team_id' => $teams[1]->id, 'card_activation_id' => $activation->id, 'effect_key' => 'guardian_angel',
        ]);

        $this->liquidate($game, $teams[0], $teams[1], 1, 300);

        $this->assertSame(300, $teams[1]->fresh()->points);
        $this->assertSame(0, $teams[1]->stores()->count());
        $this->assertSame(1, $teams[0]->stores()->count());
    }

    public function test_the_classic_game_still_eliminates_the_loser(): void
    {
        ['game' => $game, 'teams' => $teams] = $this->startedGame([]);

        $this->liquidate($game, $teams[0], $teams[1], 1, 200);

        $this->assertSame(TeamStatus::Eliminated, $teams[1]->fresh()->status);
    }
}
