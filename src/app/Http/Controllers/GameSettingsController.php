<?php

namespace App\Http\Controllers;

use App\Domain\Games\Bots\BotRoster;
use App\Domain\Games\ManageTeams;
use App\Domain\Games\UpdateGameSettings;
use App\Enums\UserRole;
use App\Models\GameSession;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The organiser changes the rules and the teams of a game, before it starts or while it is played. */
class GameSettingsController extends Controller
{
    public function update(Request $request, GameSession $game, UpdateGameSettings $action): RedirectResponse
    {
        $user = $this->authorizeOrganiser($request, $game);
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'max_participants' => ['sometimes', 'integer', 'between:2,80'],
            'store_count' => ['sometimes', 'integer', 'between:4,100'],
            'stores_per_inauguration' => ['sometimes', 'integer', 'between:1,20'],
            'phase_duration_seconds' => ['sometimes', 'integer', 'between:15,600'],
            'question_duration_seconds' => ['sometimes', 'integer', 'between:10,300'],
            'destiny_gift_enabled' => ['sometimes', 'boolean'],
            'destiny_gift_interval' => ['sometimes', 'integer', 'between:1,20'],
            'last_place_revenge_enabled' => ['sometimes', 'boolean'],
            'mystery_box_price' => ['sometimes', 'integer', 'between:0,100000'],
            'card_inventory_limit' => ['sometimes', 'integer', 'between:1,10'],
            'liquidation_mode' => ['sometimes', 'in:elimination,bankruptcy'],
            'stores_to_win' => ['nullable', 'integer', 'between:2,100'],
            'round_limit' => ['nullable', 'integer', 'between:1,30'],
        ], [
            'liquidation_mode.in' => 'Choisissez le mode élimination ou le mode faillite.',
        ]);

        $changed = $action->handle($game, $validated, $user);

        return back(303)->with('success', $changed ? 'Réglages enregistrés : ils s’appliquent dès la phase suivante.' : 'Aucun réglage n’a changé.');
    }

    /** A new team, empty (players join it with the code) or played by the computer. */
    public function addTeam(Request $request, GameSession $game, ManageTeams $teams): RedirectResponse
    {
        $user = $this->authorizeOrganiser($request, $game);
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:60'],
            'bot_level' => ['nullable', Rule::in(array_keys(BotRoster::LEVELS))],
        ]);
        $team = $teams->add($game, $validated['name'] ?? null, $validated['bot_level'] ?? null, $user);

        return back(303)->with('success', "{$team->name} rejoint la partie.");
    }

    public function removeTeam(Request $request, GameSession $game, Team $team, ManageTeams $teams): RedirectResponse
    {
        $user = $this->authorizeOrganiser($request, $game);
        abort_unless($team->game_session_id === $game->id, 404);
        $teams->remove($game, $team, $user);

        return back(303)->with('success', "{$team->name} quitte la partie.");
    }

    private function authorizeOrganiser(Request $request, GameSession $game): User
    {
        $user = $request->user();
        abort_unless($user && ($game->organizer_id === $user->id || $user->role === UserRole::Admin), 403);

        return $user;
    }
}
