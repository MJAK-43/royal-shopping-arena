<?php

namespace App\Http\Controllers;

use App\Domain\Games\Landscapes;
use App\Enums\GameStatus;
use App\Enums\UserRole;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The organiser sets the scene: the landscape of each round and the style of the characters, before or during the game. */
class GameAmbianceController extends Controller
{
    public function update(Request $request, GameSession $game): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && ($game->organizer_id === $user->id || $user->role === UserRole::Admin), 403);
        abort_if(in_array($game->status, [GameStatus::Completed, GameStatus::Cancelled], true), 403);
        $validated = $request->validate([
            'landscapes' => ['present', 'array', 'max:12'],
            'landscapes.*' => ['string', Rule::in(array_keys(Landscapes::ALL))],
            'character_style' => ['required', Rule::in(array_keys(Landscapes::CHARACTER_STYLES))],
        ]);

        $game->settings()->update([
            // An empty list lets the landscapes follow each other automatically.
            'landscapes' => $validated['landscapes'] === [] ? null : json_encode(array_values($validated['landscapes'])),
            'character_style' => $validated['character_style'],
        ]);
        $game->increment('state_version');
        GameStateChanged::dispatch($game->fresh());

        return back(303)->with('success', 'Ambiance enregistrée.');
    }
}
