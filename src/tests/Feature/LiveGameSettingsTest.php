<?php

namespace Tests\Feature;

use App\Domain\Games\SpecialEventEngine;
use App\Domain\Games\TransferStoreOwnership;
use App\Enums\GamePhaseType;
use App\Enums\TeamStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * The organiser changes a game while it is played: its rules (liquidation mode, store target, size of the mall,
 * stores per inauguration, durations…) and its teams (added, with or without a computer player, or withdrawn).
 * Players can join a game already started, and the Destiny gift comes back every N rounds in bankruptcy mode.
 */
class LiveGameSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed(DatabaseSeeder::class);
    }

    /** @return array{game: GameSession, organizer: User, teams: list<Team>} */
    private function game(bool $start = true, array $options = []): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Réglages', 'team_count' => 3, 'max_participants' => 8, 'store_count' => 8,
            'stores_per_inauguration' => 2, 'phase_duration_seconds' => 60, 'mystery_box_price' => 600, ...$options,
        ])->assertSessionHasNoErrors();
        $game = GameSession::query()->latest('id')->firstOrFail();
        foreach ($game->teams()->orderBy('id')->get() as $index => $team) {
            $game->participants()->create([
                'team_id' => $team->id, 'nickname' => "Capitaine {$index}", 'session_token_hash' => hash('sha256', "token-{$index}-{$game->id}"),
                'is_captain' => true, 'is_ready' => true, 'last_seen_at' => now(),
            ]);
        }
        if ($start) {
            $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => 0, 'idempotency_key' => 'start'])->assertSessionHasNoErrors();
        }

        return ['game' => $game->fresh('settings'), 'organizer' => $organizer, 'teams' => $game->teams()->orderBy('id')->get()->all()];
    }

    public function test_only_the_organiser_changes_the_rules_and_the_lobby_takes_them(): void
    {
        ['game' => $game, 'organizer' => $organizer] = $this->game(start: false);

        $this->actingAs(User::factory()->create())->post(route('games.settings.update', $game), ['store_count' => 10])->assertForbidden();
        $this->actingAs($organizer)->post(route('games.settings.update', $game), [
            'name' => 'Grande soirée', 'liquidation_mode' => 'bankruptcy', 'stores_to_win' => 9, 'store_count' => 12,
            'stores_per_inauguration' => 3, 'phase_duration_seconds' => 45, 'destiny_gift_interval' => 2,
        ])->assertSessionHasNoErrors();

        $settings = $game->fresh('settings')->settings;
        $this->assertSame('bankruptcy', $settings->liquidation_mode);
        $this->assertSame(9, $settings->stores_to_win);
        $this->assertSame(12, $settings->store_count);
        $this->assertSame(3, $settings->stores_per_inauguration);
        $this->assertSame(45, $settings->phase_duration_seconds);
        $this->assertSame(2, $settings->destiny_gift_interval);
        $this->assertSame('Grande soirée', $game->fresh()->name);
        // In the lobby the mall is not built yet.
        $this->assertSame(0, $game->stores()->count());

        // The target cannot exceed the mall, nor an inauguration open more stores than it has.
        $this->actingAs($organizer)->post(route('games.settings.update', $game), ['stores_to_win' => 13])->assertSessionHasErrors('stores_to_win');
        $this->actingAs($organizer)->post(route('games.settings.update', $game), ['stores_per_inauguration' => 13])->assertSessionHasErrors('stores_per_inauguration');
    }

    public function test_the_mall_grows_and_shrinks_during_the_game_but_keeps_its_owned_stores(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'teams' => $teams] = $this->game();
        $this->assertSame(8, $game->stores()->count());

        $this->actingAs($organizer)->post(route('games.settings.update', $game), ['store_count' => 11])->assertSessionHasNoErrors();
        $this->assertSame(11, $game->stores()->count());
        $this->assertSame(11, $game->stores()->whereNull('owner_team_id')->count());
        $this->assertSame(11, $game->stores()->distinct()->count('name'));

        foreach ($game->stores()->orderBy('id')->take(6)->get() as $store) {
            app(TransferStoreOwnership::class)->handle($store, $teams[0], 'test_setup', "setup:{$store->id}");
        }
        $this->actingAs($organizer)->post(route('games.settings.update', $game), ['store_count' => 5])->assertSessionHasErrors('store_count');
        $this->assertSame(11, $game->stores()->count());

        $this->actingAs($organizer)->post(route('games.settings.update', $game), ['store_count' => 7])->assertSessionHasNoErrors();
        $this->assertSame(7, $game->stores()->count());
        $this->assertSame(6, $game->stores()->where('owner_team_id', $teams[0]->id)->count());
        $this->assertSame(7, $game->fresh('settings')->settings->store_count);
    }

    public function test_the_mode_can_switch_to_bankruptcy_during_the_game(): void
    {
        ['game' => $game, 'organizer' => $organizer] = $this->game();

        $this->actingAs($organizer)->post(route('games.settings.update', $game), ['liquidation_mode' => 'bankruptcy', 'stores_to_win' => 4])
            ->assertSessionHasNoErrors();
        $this->assertTrue($game->fresh('settings')->settings->isBankruptcyMode());
        $this->actingAs($organizer)->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('game.rules.liquidation_mode', 'bankruptcy')->where('game.rules.stores_to_win', 4)
                ->where('game.settings.store_count', 8));
    }

    public function test_a_team_joins_during_the_game_played_by_the_computer(): void
    {
        ['game' => $game, 'organizer' => $organizer] = $this->game();

        $this->actingAs($organizer)->post(route('games.teams.add', $game), ['name' => 'Les Retardataires', 'bot_level' => 'hard'])
            ->assertSessionHasNoErrors();

        $team = $game->teams()->where('name', 'Les Retardataires')->firstOrFail();
        $this->assertSame(TeamStatus::Active, $team->status);
        $this->assertSame(0, (int) $team->points);
        $this->assertSame(4, $game->teams()->count());
        $this->assertSame(4, $game->fresh('settings')->settings->team_count);
        $bot = $team->participants()->firstOrFail();
        $this->assertTrue((bool) $bot->is_bot);
        $this->assertSame('hard', $bot->bot_level);
        $this->assertNotSame($team->color, $game->teams()->where('id', '!=', $team->id)->first()->color);

        $this->actingAs($organizer)->post(route('games.teams.add', $game), ['name' => 'Les Retardataires'])->assertSessionHasErrors('name');
    }

    public function test_a_withdrawn_team_leaves_the_game_and_its_stores_become_neutral(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'teams' => $teams] = $this->game();
        foreach ($game->stores()->take(2)->get() as $store) {
            app(TransferStoreOwnership::class)->handle($store, $teams[2], 'test_setup', "setup:{$store->id}");
        }

        $this->actingAs(User::factory()->create())->post(route('games.teams.remove', [$game, $teams[2]]))->assertForbidden();
        $this->actingAs($organizer)->post(route('games.teams.remove', [$game, $teams[2]]))->assertSessionHasNoErrors();

        $team = $teams[2]->fresh();
        $this->assertSame(TeamStatus::Eliminated, $team->status);
        $this->assertNotNull($team->withdrawn_at);
        $this->assertSame(0, $team->stores()->count());
        $this->assertSame(8, $game->stores()->whereNull('owner_team_id')->count());
        $this->actingAs($organizer)->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('game.teams.2.withdrawn', true)->where('game.teams.2.status', 'eliminated'));

        // Two teams must stay in the game.
        $this->actingAs($organizer)->post(route('games.teams.remove', [$game, $teams[1]]))->assertSessionHasErrors('team');
        $this->assertSame(TeamStatus::Active, $teams[1]->fresh()->status);
    }

    public function test_a_team_in_the_current_liquidation_cannot_be_withdrawn(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'teams' => $teams] = $this->game(options: ['team_count' => 4]);
        $game->update(['current_phase' => GamePhaseType::Liquidation]);
        $game->liquidationMatches()->create([
            'game_round_id' => $game->rounds()->firstOrFail()->id,
            'selector_team_id' => $teams[0]->id, 'first_team_id' => $teams[0]->id, 'second_team_id' => $teams[1]->id,
            'status' => 'in_progress',
        ]);

        $this->actingAs($organizer)->post(route('games.teams.remove', [$game, $teams[1]]))->assertSessionHasErrors('team');
        $this->actingAs($organizer)->post(route('games.teams.remove', [$game, $teams[3]]))->assertSessionHasNoErrors();
    }

    public function test_in_the_lobby_only_a_team_without_players_can_be_removed(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'teams' => $teams] = $this->game(start: false);
        $this->actingAs($organizer)->post(route('games.teams.add', $game))->assertSessionHasNoErrors();
        $empty = $game->teams()->latest('id')->firstOrFail();
        $this->assertSame('Équipe 4', $empty->name);

        $this->actingAs($organizer)->post(route('games.teams.remove', [$game, $teams[0]]))->assertSessionHasErrors('team');
        $this->actingAs($organizer)->post(route('games.teams.remove', [$game, $empty]))->assertSessionHasNoErrors();
        $this->assertModelMissing($empty);
        $this->assertSame(3, $game->fresh('settings')->settings->team_count);
    }

    public function test_a_player_joins_a_game_already_started(): void
    {
        ['game' => $game, 'organizer' => $organizer] = $this->game();
        $this->actingAs($organizer)->post(route('games.teams.add', $game), ['name' => 'Nouveaux'])->assertSessionHasNoErrors();
        $team = $game->teams()->where('name', 'Nouveaux')->firstOrFail();
        auth()->logout();

        $this->get(route('join.create', ['code' => $game->code]))->assertOk()
            ->assertInertia(fn ($page) => $page->where('game.code', $game->code)->where('game.teams', fn ($teams) => collect($teams)->contains('id', $team->id)));
        $this->post(route('join.store'), ['code' => $game->code, 'nickname' => 'Tardif', 'avatar' => 'crown-fox', 'team_id' => $team->id])
            ->assertRedirect(route('games.play', $game));
        $player = $team->participants()->firstOrFail();
        $this->assertTrue((bool) $player->is_captain);
        $this->assertTrue((bool) $player->is_ready);
    }

    public function test_in_bankruptcy_mode_the_destiny_gift_comes_every_few_rounds(): void
    {
        ['game' => $game] = $this->game(options: ['liquidation_mode' => 'bankruptcy', 'stores_to_win' => 5, 'destiny_gift_enabled' => true, 'destiny_gift_interval' => 3]);
        $engine = app(SpecialEventEngine::class);

        foreach ([1, 2] as $number) {
            $game->rounds()->firstOrCreate(['number' => $number], ['started_at' => now()]);
            $game->update(['current_round' => $number]);
            $this->assertNull($engine->startDestinyGift($game->fresh('settings')));
        }
        $game->rounds()->create(['number' => 3, 'started_at' => now()]);
        $game->update(['current_round' => 3]);
        $event = $engine->startDestinyGift($game->fresh('settings'));
        $this->assertNotNull($event);
        $this->assertSame('destiny:round:3', $event->trigger_key);
    }
}
