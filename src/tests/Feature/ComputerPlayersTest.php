<?php

namespace Tests\Feature;

use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Events\GameStateChanged;
use App\Models\Answer;
use App\Models\AuctionResult;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\MemoryGameAttempt;
use App\Models\MiniGameSession;
use App\Models\MiniGameType;
use App\Models\Participant;
use App\Models\StoreDistributionBatch;
use App\Models\SurpriseEvent;
use App\Models\User;
use App\Models\WordGameAttempt;
use Database\Seeders\MiniGameCatalogSeeder;
use Database\Seeders\PowerCardCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ComputerPlayersTest extends TestCase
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

    /** @return array{0: GameSession, 1: User, 2: array{model: Participant, token: string}} */
    private function soloGame(int $teamCount = 3, array $extra = []): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Partie solo',
            'team_count' => $teamCount,
            'max_participants' => 12,
            'store_count' => 6,
            'stores_per_inauguration' => 2,
            'phase_duration_seconds' => 20,
            'question_duration_seconds' => 15,
            'mystery_box_price' => 600,
        ] + $extra)->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();
        $token = bin2hex(random_bytes(32));
        $human = $game->participants()->create([
            'team_id' => $game->teams()->orderBy('id')->value('id'),
            'nickname' => 'Moi',
            'session_token_hash' => hash('sha256', $token),
            'is_captain' => true,
            'is_ready' => true,
            'last_seen_at' => now(),
        ]);

        return [$game, $organizer, ['model' => $human, 'token' => $token]];
    }

    /** Advances the clock, then lets the timers and the computer players play. */
    private function tick(int $seconds = 1): void
    {
        Carbon::setTestNow(now()->addSeconds($seconds));
        $this->artisan('games:advance-expired')->assertSuccessful();
        $this->artisan('cards:resolve-expired')->assertSuccessful();
        $this->artisan('games:play-bots', ['--passes' => 1])->assertSuccessful();
    }

    private function bots(GameSession $game)
    {
        return $game->participants()->where('is_bot', true)->orderBy('id')->get();
    }

    public function test_the_organiser_fills_the_empty_teams_with_computer_players(): void
    {
        [$game, $organizer, $human] = $this->soloGame(4);

        $this->actingAs(User::factory()->create())->post(route('games.bots.add', $game), ['level' => 'hard'])->assertForbidden();
        $this->actingAs($organizer)->post(route('games.bots.add', $game), ['level' => 'impossible'])->assertSessionHasErrors('level');
        $this->actingAs($organizer)->post(route('games.bots.add', $game), ['level' => 'hard'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $bots = $this->bots($game);
        $this->assertCount(3, $bots);
        $this->assertTrue($bots->every(fn (Participant $bot) => $bot->is_captain && $bot->is_ready && $bot->bot_level === 'hard' && $bot->avatar === 'robot'));
        $this->assertSame(4, $game->participants()->distinct()->count('team_id'));
        $this->actingAs($organizer)->post(route('games.bots.add', $game), ['level' => 'easy'])->assertSessionHasErrors('bots');

        // A human cannot join or move to a team played by the computer.
        $this->post(route('join.store'), [
            'code' => $game->code,
            'nickname' => 'Invité',
            'avatar' => 'crown-fox',
            'team_id' => $bots->first()->team_id,
        ])->assertSessionHasErrors('team_id');
        $this->withCookie('rsa_reconnect', $human['token'])->post(route('games.team', $game), ['team_id' => $bots->first()->team_id])
            ->assertSessionHasErrors('team_id');

        $this->actingAs($organizer)->post(route('games.bots.remove', $game))->assertRedirect();
        $this->assertCount(0, $this->bots($game));
        $this->actingAs($organizer)->post(route('games.bots.add', $game), ['level' => 'medium', 'count' => 1])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->bots($game));

        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => $game->fresh()->state_version, 'idempotency_key' => 'start-solo'])
            ->assertSessionHasNoErrors();
        $this->assertSame(GameStatus::InProgress, $game->fresh()->status);
        $this->actingAs($organizer)->post(route('games.bots.remove', $game))->assertSessionHasErrors('game');
    }

    public function test_one_human_plays_a_full_round_against_computer_players(): void
    {
        $quiz = MiniGameType::query()->where('slug', 'general_knowledge')->value('id');
        [$game, $organizer, $human] = $this->soloGame(3, ['mini_game_type_ids' => [$quiz]]);
        $this->actingAs($organizer)->post(route('games.bots.add', $game), ['level' => 'medium'])->assertSessionHasNoErrors();
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => $game->fresh()->state_version, 'idempotency_key' => 'start-full'])
            ->assertSessionHasNoErrors();
        $humanTeamId = $human['model']->team_id;
        $botIds = $this->bots($game)->pluck('id');
        $phases = [];

        for ($step = 0; $step < 500; $step++) {
            $game->refresh();
            if ($game->status !== GameStatus::InProgress || $game->current_round > 1) {
                break;
            }
            $phases[$game->current_phase->value] = true;
            $this->humanTurn($game, $organizer, $human, $humanTeamId, $step);
            $this->tick(2);
        }

        $game->refresh();
        $stuck = LiquidationMatch::query()->with(['type', 'questions'])->latest('id')->first();
        $this->assertTrue($game->current_round > 1 || $game->status === GameStatus::Completed, 'The game is stuck in '.$game->current_phase?->value
            .' ('.json_encode([$stuck?->type?->slug, $stuck?->duel_mode, $stuck?->questions->count()]).')');
        foreach ([GamePhaseType::Inauguration, GamePhaseType::StoreDistribution, GamePhaseType::Liquidation, GamePhaseType::Resolution] as $phase) {
            $this->assertArrayHasKey($phase->value, $phases);
        }
        $this->assertGreaterThan(0, Answer::query()->whereIn('participant_id', $botIds)->count());
        $match = LiquidationMatch::query()->firstOrFail();
        $this->assertNotNull($match->second_team_id);
        $this->assertNotNull($match->resolved_at);
        $this->assertSame('completed', StoreDistributionBatch::query()->firstOrFail()->status->value);
    }

    /** The human only does what nobody else can do for them: launch the game and make their own choices. */
    private function humanTurn(GameSession $game, User $organizer, array $human, int $teamId, int $step): void
    {
        $cookie = ['rsa_reconnect' => $human['token']];
        if (MiniGameSession::query()->where('game_session_id', $game->id)->where('status', 'briefing')->exists()) {
            $this->actingAs($organizer)->post(route('games.mini-game.launch', $game), ['expected_version' => $game->state_version, 'idempotency_key' => "launch-{$step}"]);
        }
        $round = $game->rounds()->where('number', $game->current_round)->first();
        $match = $round ? LiquidationMatch::query()->where('game_round_id', $round->id)->first() : null;
        $active = $game->teams()->where('status', 'active')->get();
        $target = $active->first(fn ($team) => $team->id !== $teamId && ($active->count() <= 2 || ! $team->is_immune));
        if ($game->current_phase === GamePhaseType::FirstLiquidationSelection && $match?->selector_team_id === $teamId && $target) {
            $this->withCookies($cookie)->post(route('games.liquidation.first', $game), ['team_id' => $target->id, 'idempotency_key' => "first-{$step}"]);
        }
        if ($game->current_phase === GamePhaseType::OpponentSelection && $match?->first_team_id === $teamId && $target) {
            $this->withCookies($cookie)->post(route('games.liquidation.opponent', $game), ['team_id' => $target->id, 'idempotency_key' => "opponent-{$step}"]);
        }
        $batch = $round ? StoreDistributionBatch::query()->where('game_round_id', $round->id)->first() : null;
        if ($game->current_phase === GamePhaseType::StoreDistribution && $batch?->winner_team_id === $teamId && $batch->status->value !== 'completed') {
            $stores = $batch->allocations()->pluck('store_id');
            $this->withCookies($cookie)->post(route('games.distribution', $game), [
                'allocations' => $stores->map(fn ($id) => ['store_id' => $id, 'team_id' => $teamId])->all(),
                'immune_store_id' => $stores->first(),
                'idempotency_key' => "distribution-{$step}",
            ]);
        }
        $gift = SurpriseEvent::query()->where('game_session_id', $game->id)->where('status', 'ready_to_open')->where('recipient_team_id', $teamId)->first();
        if ($game->current_phase === GamePhaseType::SurpriseEvent && $gift) {
            $this->withCookies($cookie)->post(route('games.surprise.open', $game), ['idempotency_key' => "gift-{$step}"]);
        }
    }

    /** @return list<array{0: string}> */
    public static function miniGames(): array
    {
        return array_map(fn (string $slug) => [$slug], [
            'general_knowledge', 'visual_memory', 'logic', 'royal_pyramid', 'royal_baccalaureate', 'extreme_wheel',
            'rock_paper_scissors', 'royal_duel', 'word_scramble', 'count_words', 'mystery_timer', 'royal_puzzle',
            'click_royal', 'royal_number', 'royal_coin_flip', 'color_war', 'royal_secret_code', 'mystery_images',
            'royal_reflex', 'royal_sequence', 'royal_minefield', 'sequence', 'deduction',
        ]);
    }

    #[DataProvider('miniGames')]
    public function test_a_computer_player_plays_every_mini_game(string $slug): void
    {
        [$game, $organizer] = $this->soloGame(3);
        $this->actingAs($organizer)->post(route('games.bots.add', $game), ['level' => 'hard', 'count' => 1])->assertSessionHasNoErrors();
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => $game->fresh()->state_version, 'idempotency_key' => 'start-mini'])
            ->assertSessionHasNoErrors();
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update(['mini_game_type_id' => MiniGameType::query()->where('slug', $slug)->value('id')]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $session = MiniGameSession::query()->firstOrFail();
        $this->assertSame($slug, $session->type->slug);
        $bot = $this->bots($game)->firstOrFail();

        // During the briefing, the computer player declares itself ready.
        $this->artisan('games:play-bots', ['--passes' => 1])->assertSuccessful();
        $this->assertTrue($session->readiness()->where('participant_id', $bot->id)->exists());
        $game->refresh();
        $this->actingAs($organizer)->post(route('games.mini-game.launch', $game), ['expected_version' => $game->state_version, 'idempotency_key' => 'launch-mini'])
            ->assertSessionHasNoErrors();

        $acted = fn () => $game->events()->where('idempotency_key', 'like', "bot:{$bot->id}:%")->where('event_type', '!=', 'mini_game.ready')->exists()
            || Answer::query()->where('participant_id', $bot->id)->exists()
            || WordGameAttempt::query()->where('participant_id', $bot->id)->exists()
            || MemoryGameAttempt::query()->where('participant_id', $bot->id)->where(fn ($query) => $query->whereNotNull('first_selected_index')->orWhere('matched_pairs', '>', 0))->exists();
        for ($second = 0; $second < 240 && ! $acted(); $second++) {
            Carbon::setTestNow(now()->addMilliseconds(500));
            $this->artisan('games:play-bots', ['--passes' => 1])->assertSuccessful();
            $this->artisan('games:advance-expired')->assertSuccessful();
        }
        $this->assertTrue($acted(), "The computer player did not play {$slug}.");
    }
}
