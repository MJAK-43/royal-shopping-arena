<?php

namespace App\Http\Controllers;

use App\Domain\Games\Bots\BotRoster;
use App\Enums\GameStatus;
use App\Enums\UserRole;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Settings the organiser can still change in the lobby, before the game starts. */
class LobbySettingsController extends Controller
{
    public function renameTeam(Request $request, GameSession $game, Team $team): RedirectResponse
    {
        $this->authorizeLobby($request, $game);
        abort_unless($team->game_session_id === $game->id, 404);
        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:40',
                Rule::unique('teams', 'name')->where('game_session_id', $game->id)->ignore($team->id),
            ],
        ], [
            'name.unique' => 'Une autre équipe porte déjà ce nom.',
        ]);

        $team->update(['name' => trim($validated['name']), 'name_customized' => true]);
        $game->increment('state_version');
        GameStateChanged::dispatch($game->fresh());

        return back(303)->with('success', 'Nom de l’équipe enregistré.');
    }

    public function selectMiniGames(Request $request, GameSession $game): RedirectResponse
    {
        $this->authorizeLobby($request, $game);
        $selectable = GameSessionController::selectableMiniGames()->pluck('id');
        $validated = $request->validate([
            'mini_game_type_ids' => ['required', 'array', 'min:1'],
            'mini_game_type_ids.*' => ['integer', Rule::in($selectable->all())],
        ], [
            'mini_game_type_ids.required' => 'Sélectionnez au moins un jeu.',
            'mini_game_type_ids.min' => 'Sélectionnez au moins un jeu.',
        ]);

        $ids = collect($validated['mini_game_type_ids'])->map(fn (mixed $id) => (int) $id)->unique()->values();
        // Storing null when everything is selected keeps future catalog games available automatically.
        $game->settings()->update(['mini_game_type_ids' => $ids->count() === $selectable->count() ? null : json_encode($ids->all())]);
        $game->increment('state_version');
        GameStateChanged::dispatch($game->fresh());

        return back(303)->with('success', 'Sélection des jeux enregistrée.');
    }

    /** Fills the empty teams with computer players, so that a single person can play a full game. */
    public function addBots(Request $request, GameSession $game, BotRoster $roster): RedirectResponse
    {
        $this->authorizeLobby($request, $game);
        $validated = $request->validate([
            'level' => ['required', Rule::in(array_keys(BotRoster::LEVELS))],
            'count' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);
        $added = $roster->fill($game, $validated['level'], isset($validated['count']) ? (int) $validated['count'] : null);

        return back(303)->with('success', $added > 1 ? "{$added} joueurs ordinateurs ont rejoint la partie." : 'Un joueur ordinateur a rejoint la partie.');
    }

    public function removeBots(Request $request, GameSession $game, BotRoster $roster): RedirectResponse
    {
        $this->authorizeLobby($request, $game);
        $roster->clear($game);

        return back(303)->with('success', 'Les joueurs ordinateurs ont quitté la partie.');
    }

    private function authorizeLobby(Request $request, GameSession $game): void
    {
        $user = $request->user();
        abort_unless($user && ($game->organizer_id === $user->id || $user->role === UserRole::Admin), 403);
        if ($game->status !== GameStatus::Lobby) {
            throw ValidationException::withMessages(['game' => 'La partie a déjà commencé : ce réglage est verrouillé.']);
        }
    }
}
