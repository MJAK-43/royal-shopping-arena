<?php

namespace App\Http\Controllers;

use App\Domain\Games\Landscapes;
use App\Enums\UserRole;
use App\Models\CardDefinition;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin's demo pages: every animation of the game, and every character, played on demand without a game.
 */
class AdminShowcaseController extends Controller
{
    public function animations(Request $request): Response
    {
        $this->authorizeAdmin($request);

        return Inertia::render('admin/showcase/Animations', [
            'cards' => CardDefinition::query()->orderBy('name')->get(['key', 'name', 'description']),
            'landscapes' => Landscapes::options(Landscapes::ALL),
        ]);
    }

    public function characters(Request $request): Response
    {
        $this->authorizeAdmin($request);

        return Inertia::render('admin/showcase/Characters', [
            'character_styles' => Landscapes::options(Landscapes::CHARACTER_STYLES),
            'emotes' => PlayerEmoteController::EMOTES,
        ]);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === UserRole::Admin, 403);
    }
}
