<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\MiniGameType;
use App\Models\User;
use Database\Seeders\MiniGameCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminMiniGamesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MiniGameCatalogSeeder::class);
    }

    public function test_only_admin_can_view_the_system_game_catalog(): void
    {
        $organizer = User::factory()->create();
        $this->actingAs($organizer)->get(route('admin.mini-games.index'))->assertForbidden();

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin)->get(route('admin.mini-games.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/mini-games/Index')
                ->has('mini_games', 12)
                ->where('totals.games', 12)
                ->where('totals.questions', 43));
    }

    public function test_admin_can_test_a_game_with_its_answers_without_creating_a_session(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $miniGame = MiniGameType::query()->where('slug', 'general_knowledge')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.mini-games.show', $miniGame->slug))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/mini-games/Test')
                ->where('mini_game.slug', 'general_knowledge')
                ->has('questions', 10)
                ->where('questions.0.prompt', 'Quelle est la capitale de la France ?')
                ->where('questions.0.correct_answer', 'Paris'));

        $this->assertDatabaseCount('game_sessions', 0);
        $this->assertDatabaseCount('answers', 0);
    }

    public function test_organizer_cannot_open_the_game_tester(): void
    {
        $organizer = User::factory()->create();
        $miniGame = MiniGameType::query()->firstOrFail();

        $this->actingAs($organizer)->get(route('admin.mini-games.show', $miniGame->slug))->assertForbidden();
    }
}
