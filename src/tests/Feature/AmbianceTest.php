<?php

namespace Tests\Feature;

use App\Domain\Games\Landscapes;
use App\Events\GameStateChanged;
use App\Events\PlayerEmoted;
use App\Models\GameSession;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** The organiser chooses the landscape of each round and the style of the characters. */
class AmbianceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([GameStateChanged::class]);
        $this->seed(DatabaseSeeder::class);
    }

    /** @return array{game: GameSession, organizer: User, token: string} */
    private function lobby(): array
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Ambiance', 'team_count' => 2, 'max_participants' => 8, 'store_count' => 6,
            'stores_per_inauguration' => 2, 'phase_duration_seconds' => 60, 'mystery_box_price' => 600,
        ])->assertRedirect();
        $game = GameSession::query()->latest('id')->firstOrFail();
        $token = bin2hex(random_bytes(32));
        foreach ($game->teams()->orderBy('id')->get() as $index => $team) {
            $game->participants()->create([
                'team_id' => $team->id, 'nickname' => "Joueur {$index}", 'session_token_hash' => hash('sha256', $index === 0 ? $token : "other-{$index}"),
                'is_captain' => true, 'is_ready' => true, 'last_seen_at' => now(),
            ]);
        }

        return ['game' => $game, 'organizer' => $organizer, 'token' => $token];
    }

    public function test_without_a_choice_the_landscapes_follow_each_other(): void
    {
        ['game' => $game] = $this->lobby();
        $keys = array_keys(Landscapes::ALL);

        $this->assertSame($keys[0], Landscapes::forRound($game, 1));
        $this->assertSame($keys[2], Landscapes::forRound($game, 3));
        $this->assertSame($keys[0], Landscapes::forRound($game, count($keys) + 1));
    }

    public function test_the_organiser_chooses_a_landscape_per_round_and_the_characters_style(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'token' => $token] = $this->lobby();

        $this->actingAs($organizer)->post(route('games.ambiance.update', $game), [
            'landscapes' => ['christmas', 'volcano'],
            'character_style' => 'illustrated',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $game->refresh();
        $this->assertSame(['christmas', 'volcano'], $game->settings->landscapes);
        $this->assertSame('volcano', Landscapes::forRound($game, 2));
        $this->assertSame('christmas', Landscapes::forRound($game, 3));
        auth()->logout();
        $this->withCookie('rsa_reconnect', $token)->get(route('games.lobby', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('game.landscape', 'christmas')->where('game.ambiance.character_style', 'illustrated'));

        // It can change during the game too, and an empty list goes back to the automatic order.
        $this->actingAs($organizer)->post(route('games.start', $game), ['expected_version' => $game->fresh()->state_version, 'idempotency_key' => 'start'])
            ->assertSessionHasNoErrors();
        $this->actingAs($organizer)->post(route('games.ambiance.update', $game), ['landscapes' => [], 'character_style' => 'relief'])
            ->assertSessionHasNoErrors();
        $this->assertNull($game->fresh()->settings->landscapes);
        $this->actingAs($organizer)->get(route('games.play', $game))->assertOk()
            ->assertInertia(fn ($page) => $page->where('game.landscape', 'palace')->where('game.ambiance.character_style', 'relief'));
    }

    public function test_only_the_organiser_sets_the_scene_with_known_landscapes(): void
    {
        ['game' => $game, 'organizer' => $organizer, 'token' => $token] = $this->lobby();

        $this->actingAs($organizer)->post(route('games.ambiance.update', $game), ['landscapes' => ['moon'], 'character_style' => 'expressive'])
            ->assertSessionHasErrors('landscapes.0');
        $this->actingAs(User::factory()->create())->post(route('games.ambiance.update', $game), ['landscapes' => [], 'character_style' => 'expressive'])
            ->assertForbidden();
    }

    public function test_a_player_sends_an_emote_that_plays_on_every_screen(): void
    {
        ['game' => $game, 'token' => $token] = $this->lobby();
        Event::fake([PlayerEmoted::class]);

        $this->withCredentials()->withCookie('rsa_reconnect', $token)->postJson(route('games.emote', $game), ['emote' => '🔥'])->assertNoContent();
        Event::assertDispatched(PlayerEmoted::class, fn (PlayerEmoted $event) => $event->emote === '🔥'
            && $event->broadcastWith()['team_id'] === $event->participant->team_id);

        $this->withCredentials()->withCookie('rsa_reconnect', $token)->postJson(route('games.emote', $game), ['emote' => '💩'])->assertUnprocessable();
        $this->defaultCookies = [];
        $this->postJson(route('games.emote', $game), ['emote' => '🔥'])->assertForbidden();
    }
}
