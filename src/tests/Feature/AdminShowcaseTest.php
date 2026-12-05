<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The admin's demo pages of the animations and of the characters. */
class AdminShowcaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_admin_opens_the_demo_pages(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)->get(route('admin.showcase.animations'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/showcase/Animations')
                ->has('cards', 23)->has('landscapes', 7));
        $this->actingAs($admin)->get(route('admin.showcase.characters'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/showcase/Characters')
                ->has('character_styles', 3)->has('emotes', 8));
    }

    public function test_only_the_admin_opens_them(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.showcase.animations'))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('admin.showcase.characters'))->assertForbidden();
        auth()->logout();
        $this->get(route('admin.showcase.animations'))->assertRedirect();
    }
}
