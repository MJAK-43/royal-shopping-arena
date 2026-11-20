<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Enums\TeamStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\Participant;
use App\Models\User;
use Database\Seeders\MiniGameCatalogSeeder;
use Database\Seeders\PowerCardCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GamePhaseSevenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed([MiniGameCatalogSeeder::class, PowerCardCatalogSeeder::class]);
    }

    private function createStartedGame(): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Finale premium',
            'team_count' => 3,
            'max_participants' => 6,
            'store_count' => 6,
            'stores_per_inauguration' => 2,
            'phase_duration_seconds' => 60,
            'destiny_gift_enabled' => true,
            'last_place_revenge_enabled' => true,
            'mystery_box_price' => 600,
            'card_inventory_limit' => 3,
        ])->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();
        foreach ($game->teams as $index => $team) {
            Participant::query()->create([
                'game_session_id' => $game->id,
                'team_id' => $team->id,
                'nickname' => "Joueur {$index}",
                'session_token_hash' => hash('sha256', "premium-{$game->id}-{$index}"),
                'is_captain' => true,
                'is_ready' => true,
                'last_seen_at' => now(),
            ]);
        }
        $this->actingAs($organizer)->post(route('games.start', $game), [
            'expected_version' => 0,
            'idempotency_key' => 'start-premium',
        ])->assertRedirect();

        return [$game->fresh(), $organizer];
    }

    public function test_completed_game_exposes_mall_final_ranking_and_public_final_points(): void
    {
        [$game, $organizer] = $this->createStartedGame();
        $teams = $game->teams()->orderBy('id')->get();
        $winner = $teams->first();
        $winner->update(['points' => 1250]);
        $teams->skip(1)->each(fn ($team, $index) => $team->update([
            'points' => 600 - ($index * 100),
            'status' => TeamStatus::Eliminated,
        ]));
        $game->stores()->update(['owner_team_id' => $winner->id, 'status' => 'owned', 'assigned_at' => now()]);
        $game->update([
            'status' => GameStatus::Completed,
            'winner_team_id' => $winner->id,
            'completed_at' => now(),
            'phase_deadline_at' => null,
        ]);

        $this->actingAs($organizer)->get(route('games.play', $game))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('games/Play')
                ->where('game.winner.name', $winner->name)
                ->where('game.winner.stores_count', 6)
                ->where('game.teams.1.points', 500)
                ->where('mall.stores.0.owner.id', $winner->id)
                ->where('finale.ranking.0.id', $winner->id)
                ->where('finale.ranking.0.points', 1250)
                ->where('finale.distinctions.fortune.id', $winner->id)
                ->has('mall.stores', 6)
                ->has('finale.ranking', 3));
    }

    public function test_installable_shell_assets_are_present_and_manifest_is_valid(): void
    {
        $manifestPath = public_path('manifest.webmanifest');
        $manifest = json_decode(file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);

        $this->assertFileExists($manifestPath);
        $this->assertFileExists(public_path('sw.js'));
        $this->assertSame('Royal Shopping Arena', $manifest['name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/', $manifest['start_url']);
        $this->assertNotEmpty($manifest['icons']);
    }
}
