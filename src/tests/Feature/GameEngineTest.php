<?php

namespace Tests\Feature;

use App\Domain\Games\AdjustTeamPoints;
use App\Domain\Games\LiquidationSelectionEngine;
use App\Domain\Games\PowerShopEngine;
use App\Domain\Games\StoreDistributionEngine;
use App\Domain\Games\TransferStoreOwnership;
use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\StoreStatus;
use App\Enums\TeamStatus;
use App\Events\GameStateChanged;
use App\Models\AuctionResult;
use App\Models\GameSession;
use App\Models\MiniGameType;
use App\Models\Participant;
use App\Models\ShopVisit;
use App\Models\User;
use Database\Seeders\MiniGameCatalogSeeder;
use Database\Seeders\PowerCardCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class GameEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed(MiniGameCatalogSeeder::class);
        $this->seed(PowerCardCatalogSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{GameSession, User} */
    private function createReadyGame(array $overrides = []): array
    {
        $organizer = User::factory()->create();
        $payload = array_merge([
            'name' => 'Finale royale',
            'team_count' => 3,
            'max_participants' => 12,
            'store_count' => 7,
            'stores_per_inauguration' => 2,
            'phase_duration_seconds' => 60,
            'destiny_gift_enabled' => true,
            'last_place_revenge_enabled' => true,
            'mystery_box_price' => 600,
        ], $overrides);
        $this->actingAs($organizer)->post(route('games.store'), $payload)->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();

        foreach ($game->teams()->orderBy('id')->take(2)->get() as $index => $team) {
            Participant::query()->create([
                'game_session_id' => $game->id,
                'team_id' => $team->id,
                'nickname' => 'Joueur '.($index + 1),
                'session_token_hash' => hash('sha256', "token-{$game->id}-{$index}"),
                'is_captain' => true,
                'is_ready' => true,
                'last_seen_at' => now(),
            ]);
        }

        return [$game, $organizer];
    }

    private function controlPayload(GameSession $game, string $key): array
    {
        return ['expected_version' => $game->fresh()->state_version, 'idempotency_key' => $key];
    }

    private function start(GameSession $game, User $organizer): GameSession
    {
        $this->actingAs($organizer)
            ->post(route('games.start', $game), $this->controlPayload($game, 'start-game'))
            ->assertRedirect();

        return $game->fresh();
    }

    public function test_start_creates_the_first_round_phase_stores_and_auditable_event(): void
    {
        [$game, $organizer] = $this->createReadyGame();
        $game = $this->start($game, $organizer);

        $this->assertSame(GameStatus::InProgress, $game->status);
        $this->assertSame(GamePhaseType::Auction, $game->current_phase);
        $this->assertSame(1, $game->current_round);
        $this->assertSame(1, $game->state_version);
        $this->assertNotNull($game->phase_deadline_at);
        $this->assertDatabaseCount('game_rounds', 1);
        $this->assertDatabaseCount('game_phases', 1);
        $this->assertDatabaseCount('stores', 7);
        $this->assertDatabaseHas('game_event_logs', [
            'game_session_id' => $game->id,
            'sequence' => 1,
            'event_type' => 'game.started',
            'idempotency_key' => 'start-game',
        ]);
        Event::assertDispatched(GameStateChanged::class);
    }

    public function test_start_requires_two_represented_teams_and_every_player_ready(): void
    {
        [$game, $organizer] = $this->createReadyGame();
        $game->participants()->firstOrFail()->update(['is_ready' => false]);

        $this->actingAs($organizer)
            ->post(route('games.start', $game), $this->controlPayload($game, 'not-ready'))
            ->assertSessionHasErrors('game');

        $this->assertSame(GameStatus::Lobby, $game->fresh()->status);
        $this->assertDatabaseCount('game_rounds', 0);
    }

    public function test_only_the_organizer_or_an_admin_can_control_a_game(): void
    {
        [$game] = $this->createReadyGame();
        $outsider = User::factory()->create();

        $this->actingAs($outsider)
            ->post(route('games.start', $game), $this->controlPayload($game, 'forbidden'))
            ->assertForbidden();
    }

    public function test_pause_and_resume_preserve_the_phase_timer(): void
    {
        Carbon::setTestNow('2026-11-20 12:00:00');
        [$game, $organizer] = $this->createReadyGame(['phase_duration_seconds' => 90]);
        $game = $this->start($game, $organizer);
        $game->update(['phase_deadline_at' => now()->addSeconds(90)]);

        Carbon::setTestNow('2026-11-20 12:00:25');
        $this->actingAs($organizer)->post(route('games.pause', $game), $this->controlPayload($game, 'pause'))->assertRedirect();
        $game->refresh();
        $this->assertSame(GameStatus::Paused, $game->status);
        $this->assertSame(65, $game->phase_remaining_seconds);
        $this->assertNull($game->phase_deadline_at);

        Carbon::setTestNow('2026-11-20 12:05:00');
        $this->post(route('games.resume', $game), $this->controlPayload($game, 'resume'))->assertRedirect();
        $game->refresh();
        $this->assertSame(GameStatus::InProgress, $game->status);
        $this->assertTrue($game->phase_deadline_at->equalTo(now()->addSeconds(65)));
    }

    public function test_phase_transition_is_versioned_idempotent_and_cycles_to_a_new_round(): void
    {
        [$game, $organizer] = $this->createReadyGame();
        $game = $this->start($game, $organizer);

        $payload = $this->controlPayload($game, 'advance-once');
        $this->actingAs($organizer)->post(route('games.advance', $game), $payload)->assertRedirect();
        $this->post(route('games.advance', $game), $payload)->assertRedirect();
        $game->refresh();

        $this->assertSame(GamePhaseType::AdvantageReveal, $game->current_phase);
        $this->assertSame(2, $game->state_version);
        $this->assertSame(2, $game->phases()->count());

        AuctionResult::query()->firstOrFail()->update([
            'mini_game_type_id' => MiniGameType::query()->where('slug', 'general_knowledge')->value('id'),
        ]);
        // Only question games for this cycle: a random duel in the liquidation could need extra rounds.
        $game->settings()->update(['mini_game_type_ids' => json_encode(
            MiniGameType::query()->whereIn('slug', ['general_knowledge', 'deduction'])->pluck('id')->all(),
        )]);

        $this->post(route('games.advance', $game), [
            'expected_version' => 1,
            'idempotency_key' => 'stale-command',
        ])->assertStatus(409);

        for ($index = 0; $game->fresh()->current_round === 1 && $index < 30; $index++) {
            $game->refresh();
            if ($game->current_phase === GamePhaseType::Inauguration
                && $game->miniGameSessions()->where('status', 'briefing')->exists()) {
                $this->post(route('games.mini-game.launch', $game), $this->controlPayload($game, "engine-launch-{$index}"))->assertRedirect();
                $game->refresh();
            }
            if ($game->current_phase === GamePhaseType::StoreDistribution) {
                $batch = $game->distributions()->with('allocations')->firstOrFail();
                $captain = $game->participants()->where('team_id', $batch->winner_team_id)->firstOrFail();
                app(StoreDistributionEngine::class)->submit(
                    $game,
                    $captain,
                    $batch->allocations->values()->map(fn ($allocation, $position) => [
                        'store_id' => $allocation->store_id,
                        // One store per team: the winner keeps the first one and gives the others away.
                        'team_id' => collect([$batch->winner_team_id])->merge($game->teams()->where('status', 'active')->whereKeyNot($batch->winner_team_id)->pluck('id'))
                            ->get($position % $game->teams()->where('status', 'active')->count()),
                    ])->all(),
                    $batch->allocations->first()->store_id,
                    'engine-cycle-distribution',
                );
                $game->refresh();
            }
            if ($game->current_phase === GamePhaseType::PowerShop) {
                while ($visit = ShopVisit::query()->where('game_session_id', $game->id)->where('status', 'open')->first()) {
                    $captain = $game->participants()->where('team_id', $visit->team_id)->firstOrFail();
                    app(PowerShopEngine::class)->skip($game, $captain, "engine-cycle-shop-{$visit->id}");
                }
                $game->refresh();
            }
            if ($game->current_phase === GamePhaseType::FirstLiquidationSelection) {
                $match = $game->liquidationMatches()->firstOrFail();
                $captain = $game->participants()->where('team_id', $match->selector_team_id)->firstOrFail();
                $target = $game->teams()->where('status', TeamStatus::Active->value)->where('is_immune', false)->whereKeyNot($match->selector_team_id)->firstOrFail();
                app(LiquidationSelectionEngine::class)->selectFirst($game, $captain, $target->id, 'engine-cycle-first');
                $game->refresh();
            }
            if ($game->current_phase === GamePhaseType::OpponentSelection) {
                $match = $game->liquidationMatches()->firstOrFail();
                $captain = $game->participants()->where('team_id', $match->first_team_id)->firstOrFail();
                $target = $game->teams()->where('status', TeamStatus::Active->value)->where('is_immune', false)->whereKeyNot($match->first_team_id)->firstOrFail();
                app(LiquidationSelectionEngine::class)->selectOpponent($game, $captain, $target->id, 'engine-cycle-opponent');
                $game->refresh();
            }
            $this->post(route('games.advance', $game), $this->controlPayload($game, "cycle-{$index}"))->assertRedirect();
        }

        $game->refresh();
        $this->assertSame(2, $game->current_round);
        // The liquidation left two teams out of three: round 2 is the final, straight to its decisive game.
        $this->assertSame(2, $game->teams()->where('status', 'active')->count());
        $this->assertTrue($game->rounds()->where('number', 2)->value('is_final'));
        $this->assertSame(GamePhaseType::Inauguration, $game->current_phase);
        $this->assertDatabaseCount('game_rounds', 2);
    }

    public function test_expired_phase_is_advanced_by_the_scheduler_command(): void
    {
        [$game, $organizer] = $this->createReadyGame();
        $game = $this->start($game, $organizer);
        $game->update(['phase_deadline_at' => now()->subSecond()]);

        $this->artisan('games:advance-expired')->assertSuccessful();

        $this->assertSame(GamePhaseType::AdvantageReveal, $game->fresh()->current_phase);
        $this->assertDatabaseHas('game_event_logs', ['idempotency_key' => "timer:{$game->id}:1"]);
    }

    public function test_point_transactions_are_atomic_traceable_and_idempotent(): void
    {
        [$game] = $this->createReadyGame();
        $team = $game->teams()->firstOrFail();
        $points = app(AdjustTeamPoints::class);

        $first = $points->handle($team, 1000, 'seed', 'points-1');
        $retry = $points->handle($team, 1000, 'seed', 'points-1');

        $this->assertSame($first->id, $retry->id);
        $this->assertSame(1000, $team->fresh()->points);
        $this->assertDatabaseCount('point_transactions', 1);
        $this->expectExceptionMessage('solde de points');
        $points->handle($team, -1001, 'purchase', 'points-2');
    }

    public function test_store_has_one_owner_and_every_transfer_is_recorded_once(): void
    {
        [$game, $organizer] = $this->createReadyGame();
        $game = $this->start($game, $organizer);
        $store = $game->stores()->firstOrFail();
        $team = $game->teams()->firstOrFail();
        $transfer = app(TransferStoreOwnership::class);

        $first = $transfer->handle($store, $team, 'inauguration', 'store-1', $organizer);
        $retry = $transfer->handle($store, $team, 'inauguration', 'store-1', $organizer);

        $this->assertSame($first->id, $retry->id);
        $this->assertSame($team->id, $store->fresh()->owner_team_id);
        $this->assertSame(StoreStatus::Owned, $store->fresh()->status);
        $this->assertDatabaseCount('store_ownership_history', 1);
    }
}
