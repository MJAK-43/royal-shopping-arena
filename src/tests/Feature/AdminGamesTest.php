<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\GameSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminGamesTest extends TestCase
{
    use RefreshDatabase;

    private function createGame(User $organizer): GameSession
    {
        $this->actingAs($organizer)->post(route('games.store'), [
            'name' => 'Jeu à contrôler',
            'team_count' => 3,
            'max_participants' => 12,
            'store_count' => 25,
            'stores_per_inauguration' => 3,
            'phase_duration_seconds' => 60,
            'question_duration_seconds' => 45,
            'destiny_gift_enabled' => true,
            'last_place_revenge_enabled' => true,
            'mystery_box_price' => 600,
        ])->assertRedirect();

        return GameSession::query()->latest('id')->firstOrFail();
    }

    public function test_only_an_admin_can_list_every_game(): void
    {
        $organizer = User::factory()->create();
        $game = $this->createGame($organizer);

        $this->actingAs($organizer)->get(route('admin.games.index'))->assertForbidden();

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin)->get(route('admin.games.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/games/Index')
                ->has('games', 1)
                ->where('games.0.code', $game->code)
                ->where('games.0.organizer.email', $organizer->email)
                ->where('games.0.participants_count', 0)
                ->where('games.0.teams_count', 3));
    }

    public function test_admin_can_open_another_organizers_game(): void
    {
        $organizer = User::factory()->create();
        $game = $this->createGame($organizer);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)->get(route('games.lobby', $game))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('games/Lobby')
                ->where('viewer.is_staff', true));
    }
}
