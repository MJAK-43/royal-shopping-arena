<?php

namespace Tests\Feature;

use App\Domain\Games\MiniGameSelector;
use App\Events\GameStateChanged;
use App\Models\AuctionResult;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\MiniGameType;
use App\Models\User;
use Database\Seeders\MiniGameCatalogSeeder;
use Database\Seeders\PowerCardCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LobbySettingsAndSelectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed(MiniGameCatalogSeeder::class);
        $this->seed(PowerCardCatalogSeeder::class);
    }

    /** @return array{0: GameSession, 1: User, 2: array<int, array{model: mixed, token: string}>} */
    private function lobby(array $membersPerTeam = [1, 1], array $extra = []): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Soirée test',
            'team_count' => 3,
            'max_participants' => 12,
            'store_count' => 9,
            'stores_per_inauguration' => 2,
            'phase_duration_seconds' => 60,
            'mystery_box_price' => 600,
        ] + $extra)->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();
        $teams = $game->teams()->orderBy('id')->get();
        $participants = [];
        foreach ($membersPerTeam as $teamIndex => $count) {
            foreach (range(1, $count) as $member) {
                $token = bin2hex(random_bytes(32));
                $participants[] = ['model' => $game->participants()->create([
                    'team_id' => $teams[$teamIndex]->id,
                    'nickname' => "Joueur {$teamIndex}-{$member}",
                    'session_token_hash' => hash('sha256', $token),
                    'is_captain' => $member === 1,
                    'is_ready' => true,
                    'last_seen_at' => now(),
                ]), 'token' => $token];
            }
        }

        return [$game, $organizer, $participants];
    }

    public function test_organiser_renames_a_team_before_the_start_and_it_replaces_the_captain_name(): void
    {
        [$game, $organizer, $participants] = $this->lobby();
        $team = $game->teams()->orderBy('id')->firstOrFail();

        $this->actingAs($organizer)->post(route('games.teams.rename', [$game, $team]), ['name' => 'Les Lions'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Les Lions', $team->fresh()->name);
        $this->actingAs($organizer)->post(route('games.teams.rename', [$game, $game->teams()->orderBy('id')->skip(1)->firstOrFail()]), ['name' => 'Les Lions'])
            ->assertSessionHasErrors('name');
        $this->actingAs(User::factory()->create())->post(route('games.teams.rename', [$game, $team]), ['name' => 'Pirates'])
            ->assertForbidden();

        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => $game->fresh()->state_version, 'idempotency_key' => 'start'])
            ->assertRedirect();
        $this->withCookie('rsa_reconnect', $participants[0]['token'])->get(route('games.play', $game))
            ->assertInertia(fn (Assert $page) => $page->where('game.teams.0.display_name', 'Les Lions')
                ->where('game.teams.1.display_name', 'Joueur 1-1'));
        $this->actingAs($organizer)->post(route('games.teams.rename', [$game, $team]), ['name' => 'Trop tard'])
            ->assertSessionHasErrors('game');
    }

    public function test_only_the_games_selected_for_the_game_are_drawn(): void
    {
        $mystery = MiniGameType::query()->where('slug', 'mystery_images')->value('id');
        $sequence = MiniGameType::query()->where('slug', 'royal_sequence')->value('id');
        [$game, $organizer] = $this->lobby(extra: ['mini_game_type_ids' => [$mystery, $sequence]]);
        $this->assertSame([$mystery, $sequence], $game->settings->mini_game_type_ids);

        foreach (range(1, 20) as $draw) {
            $this->assertContains(app(MiniGameSelector::class)->choose($game->fresh(), 1)->slug, ['mystery_images', 'royal_sequence']);
        }

        $this->actingAs($organizer)->get(route('games.lobby', $game))
            ->assertInertia(fn (Assert $page) => $page->where('game.selected_mini_game_type_ids', [$mystery, $sequence])
                ->where('mini_games', fn ($games) => collect($games)->pluck('slug')->contains('general_knowledge')));
        $this->actingAs($organizer)->post(route('games.mini-games.select', $game), ['mini_game_type_ids' => [$mystery]])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('mystery_images', app(MiniGameSelector::class)->choose($game->fresh(), 1)->slug);
        $this->actingAs($organizer)->post(route('games.mini-games.select', $game), ['mini_game_type_ids' => []])
            ->assertSessionHasErrors('mini_game_type_ids');

        // Selecting every game is stored as "all", so new catalog games stay available.
        $all = MiniGameType::query()->where('active', true)->whereIn('gameplay_scope', ['inauguration', 'both'])->pluck('id')->all();
        $this->actingAs($organizer)->post(route('games.mini-games.select', $game), ['mini_game_type_ids' => $all])->assertRedirect();
        $this->assertNull($game->settings()->value('mini_game_type_ids'));
    }

    public function test_duel_games_are_played_by_the_captains_of_two_real_teams(): void
    {
        [$game, $organizer, $participants] = $this->lobby([2, 2]);
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => 0, 'idempotency_key' => 'start-duel'])->assertRedirect();
        $this->artisan('games:advance-expired')->assertSuccessful();
        AuctionResult::query()->firstOrFail()->update(['mini_game_type_id' => MiniGameType::query()->where('slug', 'royal_coin_flip')->value('id')]);
        $this->artisan('games:advance-expired')->assertSuccessful();
        $session = MiniGameSession::query()->firstOrFail();
        $this->assertSame('briefing', $session->status->value);
        $game->refresh();
        $this->actingAs($organizer)->post(route('games.mini-game.launch', $game), ['expected_version' => $game->state_version, 'idempotency_key' => 'launch-duel'])
            ->assertSessionHasNoErrors();

        [$captainOne, $memberOne, $captainTwo] = $participants;
        $this->withCookie('rsa_reconnect', $memberOne['token'])->post(route('games.answer', $game), ['answer' => 'Pile', 'idempotency_key' => 'member'])
            ->assertSessionHasErrors('answer');
        $this->withCookie('rsa_reconnect', $memberOne['token'])->get(route('games.play', $game))
            ->assertInertia(fn (Assert $page) => $page->where('phase_data.mini_game.has_answered', true)
                ->where('phase_data.mini_game.participant_count', 2)
                ->has('phase_data.mini_game.royal_coin_flip.players', 2));
        $this->withCookie('rsa_reconnect', $captainOne['token'])->post(route('games.answer', $game), ['answer' => 'Pile', 'idempotency_key' => 'captain-1'])
            ->assertSessionHasNoErrors();
        $this->withCookie('rsa_reconnect', $captainTwo['token'])->post(route('games.answer', $game), ['answer' => 'Face', 'idempotency_key' => 'captain-2'])
            ->assertSessionHasNoErrors();
        $this->withCookie('rsa_reconnect', $captainOne['token'])->get(route('games.play', $game))
            ->assertInertia(fn (Assert $page) => $page->where('phase_data.mini_game.all_answered', true));
    }

    public function test_players_on_the_same_wifi_have_their_own_request_limit(): void
    {
        [$game, , $participants] = $this->lobby([1, 1]);
        auth()->logout();

        // 2 × 20 requests from one IP address: above the old shared limit of 30, but fine per player.
        foreach (range(1, 20) as $attempt) {
            foreach ($participants as $participant) {
                $this->withCookie('rsa_reconnect', $participant['token'])->post(route('games.ready', $game))->assertRedirect();
            }
        }
        foreach (range(21, 30) as $attempt) {
            $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.ready', $game))->assertRedirect();
        }
        $this->withCookie('rsa_reconnect', $participants[0]['token'])->post(route('games.ready', $game))->assertStatus(429);
    }
}
