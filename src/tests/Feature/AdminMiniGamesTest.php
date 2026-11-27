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
                ->has('mini_games', 23)
                ->where('totals.games', 23)
                ->where('totals.questions', 529));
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
                // Every question of the draw offers its correct answer among the choices.
                ->where('questions', fn ($questions) => collect($questions)
                    ->every(fn ($question) => in_array($question['correct_answer'], $question['options'], true))));

        $this->assertDatabaseCount('game_sessions', 0);
        $this->assertDatabaseCount('answers', 0);
    }

    public function test_admin_logic_tester_draws_three_distinct_categories(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)->get(route('admin.mini-games.show', 'logic'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mini_game.slug', 'logic')
                ->has('questions', 3)
                ->where('questions', fn ($questions) => collect($questions)
                    ->pluck('metadata.logic_category')->unique()->count() === 3));
    }

    public function test_organizer_cannot_open_the_game_tester(): void
    {
        $organizer = User::factory()->create();
        $miniGame = MiniGameType::query()->firstOrFail();

        $this->actingAs($organizer)->get(route('admin.mini-games.show', $miniGame->slug))->assertForbidden();
    }

    public function test_every_system_game_has_valid_testable_content(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $miniGames = MiniGameType::query()->with(['contents' => fn ($query) => $query->where('active', true)])->get();

        $this->assertCount(23, $miniGames);

        foreach ($miniGames as $miniGame) {
            $this->assertNotEmpty($miniGame->instructions, "Les règles de {$miniGame->slug} sont absentes.");
            $this->assertNotEmpty($miniGame->mechanic, "La mécanique de {$miniGame->slug} est absente.");
            $this->assertNotEmpty($miniGame->contents, "Le jeu {$miniGame->slug} n'a aucune question active.");

            $this->actingAs($admin)->get(route('admin.mini-games.show', $miniGame->slug))->assertOk();

            foreach ($miniGame->contents as $content) {
                $correctAnswer = (string) ($content->correct_answer['value'] ?? '');
                $this->assertNotSame('', trim($correctAnswer), "Une réponse de {$miniGame->slug} est vide.");

                if ($miniGame->input_type === 'choice') {
                    $this->assertContains($correctAnswer, $content->options ?? [], "La bonne réponse de {$content->content_key} n'est pas proposée.");
                }

                if ($miniGame->input_type === 'number') {
                    $this->assertIsNumeric($correctAnswer, "La réponse de {$content->content_key} doit être numérique.");
                }
            }
        }
    }
}
