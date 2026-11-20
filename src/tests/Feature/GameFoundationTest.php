<?php

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Models\GameSession;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function gamePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Finale de Noël',
            'team_count' => 4,
            'max_participants' => 20,
            'store_count' => 25,
            'stores_per_inauguration' => 3,
            'phase_duration_seconds' => 60,
            'question_duration_seconds' => 45,
            'destiny_gift_enabled' => true,
            'last_place_revenge_enabled' => true,
            'mystery_box_price' => 600,
        ], $overrides);
    }

    private function createGame(?User $organizer = null, array $overrides = []): GameSession
    {
        $organizer ??= User::factory()->create();
        $this->actingAs($organizer)->post(route('games.store'), $this->gamePayload($overrides))->assertRedirect();

        return GameSession::query()->latest('id')->firstOrFail();
    }

    public function test_guest_cannot_create_a_game(): void
    {
        $this->post(route('games.store'), $this->gamePayload())->assertRedirect(route('login'));
        $this->assertDatabaseCount('game_sessions', 0);
    }

    public function test_organizer_creates_a_configured_lobby_and_teams_atomically(): void
    {
        $organizer = User::factory()->create();
        $game = $this->createGame($organizer);

        $this->assertSame($organizer->id, $game->organizer_id);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $game->code);
        $this->assertSame(GameStatus::Lobby, $game->status);
        $this->assertSame(4, $game->teams()->count());
        $this->assertSame(25, $game->settings->store_count);
        $this->assertSame(20, $game->settings->max_participants);
        $this->assertSame(45, $game->settings->question_duration_seconds);
    }

    public function test_game_codes_are_unique(): void
    {
        $first = $this->createGame();
        $second = $this->createGame();

        $this->assertNotSame($first->code, $second->code);
    }

    public function test_player_can_join_and_first_team_member_becomes_captain(): void
    {
        $game = $this->createGame();
        $team = $game->teams()->firstOrFail();

        $response = $this->post(route('join.store'), [
            'code' => $game->code,
            'nickname' => 'Nova',
            'team_id' => $team->id,
        ]);

        $response->assertRedirect(route('games.lobby', $game));
        $response->assertCookie('rsa_reconnect');
        $participant = Participant::query()->firstOrFail();
        $this->assertTrue($participant->is_captain);
        $this->assertSame(64, strlen($participant->session_token_hash));
        $this->assertNotSame($participant->session_token_hash, $response->getCookie('rsa_reconnect')?->getValue());
    }

    public function test_qr_join_link_prefills_the_open_game(): void
    {
        $game = $this->createGame();

        $this->get(route('join.create', ['code' => $game->code]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Join')
                ->where('code', $game->code)
                ->where('game.code', $game->code)
                ->where('game.name', $game->name)
                ->has('game.teams', 4));
    }

    public function test_reconnect_cookie_restores_the_lobby_and_can_toggle_ready(): void
    {
        $game = $this->createGame();
        $token = bin2hex(random_bytes(32));
        $participant = $game->participants()->create([
            'team_id' => $game->teams()->firstOrFail()->id,
            'nickname' => 'Orion',
            'session_token_hash' => hash('sha256', $token),
            'last_seen_at' => now(),
        ]);

        $this->withCookie('rsa_reconnect', $token)->get(route('join.create'))->assertRedirect(route('games.lobby', $game));
        $this->withCookie('rsa_reconnect', $token)->post(route('games.ready', $game))->assertRedirect();
        $this->assertTrue($participant->fresh()->is_ready);
    }

    public function test_player_cannot_join_a_team_from_another_game(): void
    {
        $game = $this->createGame();
        $otherGame = $this->createGame();

        $this->post(route('join.store'), [
            'code' => $game->code,
            'nickname' => 'Intrus',
            'team_id' => $otherGame->teams()->firstOrFail()->id,
        ])->assertSessionHasErrors('team_id');

        $this->assertDatabaseCount('participants', 0);
    }

    public function test_lobby_capacity_is_enforced_server_side(): void
    {
        $game = $this->createGame(overrides: ['team_count' => 2, 'max_participants' => 2]);
        $team = $game->teams()->firstOrFail();

        foreach (['Alpha', 'Bravo'] as $nickname) {
            $this->post(route('join.store'), compact('nickname') + ['code' => $game->code, 'team_id' => $team->id])->assertRedirect();
        }

        $this->post(route('join.store'), ['code' => $game->code, 'nickname' => 'Charlie', 'team_id' => $team->id])
            ->assertSessionHasErrors('code');
        $this->assertDatabaseCount('participants', 2);
    }
}
