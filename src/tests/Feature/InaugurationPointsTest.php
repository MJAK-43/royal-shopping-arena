<?php

namespace Tests\Feature;

use App\Domain\Games\Bots\BotRoster;
use App\Domain\Games\MiniGameEngine;
use App\Enums\GamePhaseType;
use App\Events\GameStateChanged;
use App\Models\AuctionResult;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\MiniGameType;
use App\Models\PointTransaction;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Every team that plays an inauguration game earns points, whatever the game. */
class InaugurationPointsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed(DatabaseSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public static function miniGames(): array
    {
        return array_map(fn (string $slug) => [$slug], [
            'general_knowledge', 'visual_memory', 'logic', 'royal_pyramid', 'royal_baccalaureate', 'extreme_wheel',
            'rock_paper_scissors', 'royal_duel', 'word_scramble', 'count_words', 'mystery_timer', 'royal_puzzle',
            'click_royal', 'royal_number', 'royal_coin_flip', 'color_war', 'royal_secret_code', 'mystery_images',
            'royal_reflex', 'royal_sequence', 'royal_minefield', 'sequence', 'deduction',
        ]);
    }

    /** Plays one inauguration game with computer players only and returns the points each team earned in it. */
    private function play(string $slug): array
    {
        $teamCount = in_array($slug, [...MiniGameEngine::CAPTAIN_DUELS, 'color_war'], true) ? 2 : 3;
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => "Points {$slug}", 'team_count' => $teamCount, 'max_participants' => 12, 'store_count' => 6,
            'stores_per_inauguration' => 2, 'phase_duration_seconds' => 20, 'question_duration_seconds' => 15, 'mystery_box_price' => 600,
        ])->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();
        app(BotRoster::class)->fill($game, 'hard');
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => $game->fresh()->state_version, 'idempotency_key' => 'start'])
            ->assertSessionHasNoErrors();
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update(['mini_game_type_id' => MiniGameType::query()->where('slug', $slug)->value('id')]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $this->artisan('games:play-bots', ['--passes' => 1])->assertSuccessful();
        $game->refresh();
        $this->actingAs($organizer)->post(route('games.mini-game.launch', $game), ['expected_version' => $game->state_version, 'idempotency_key' => 'launch'])
            ->assertSessionHasNoErrors();
        $session = MiniGameSession::query()->where('game_session_id', $game->id)->firstOrFail();

        for ($tick = 0; $tick < 3000 && $game->fresh()->current_phase === GamePhaseType::Inauguration; $tick++) {
            Carbon::setTestNow(now()->addMilliseconds(500));
            $this->artisan('games:play-bots', ['--passes' => 1])->assertSuccessful();
            $this->artisan('games:advance-expired')->assertSuccessful();
        }
        $this->assertNotSame(GamePhaseType::Inauguration, $game->fresh()->current_phase, "{$slug} never ended.");
        // Let the ranking phase resolve, where the ranking points are given.
        for ($tick = 0; $tick < 60 && $game->fresh()->current_phase === GamePhaseType::Ranking; $tick++) {
            Carbon::setTestNow(now()->addSeconds(1));
            $this->artisan('games:advance-expired')->assertSuccessful();
        }

        return $game->teams()->orderBy('id')->get()->mapWithKeys(fn ($team) => [
            $team->id => (int) PointTransaction::query()->where('team_id', $team->id)->where('amount', '>', 0)->sum('amount'),
        ])->all() + ['scores' => $session->scores()->orderBy('team_id')->pluck('score', 'team_id')->all()];
    }

    #[DataProvider('miniGames')]
    public function test_every_team_that_plays_earns_points(string $slug): void
    {
        $result = $this->play($slug);
        $scores = $result['scores'];
        unset($result['scores']);
        fwrite(STDERR, sprintf("\n%-20s earned=%s scores=%s", $slug, json_encode(array_values($result)), json_encode(array_values($scores))));
        foreach ($result as $teamId => $earned) {
            $this->assertGreaterThan(0, $earned, "In {$slug}, a team earned no point.");
        }
    }
}
