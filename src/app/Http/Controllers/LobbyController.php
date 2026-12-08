<?php

namespace App\Http\Controllers;

use App\Domain\Games\Landscapes;
use App\Domain\Games\ParticipantSession;
use App\Enums\UserRole;
use App\Models\GameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LobbyController extends Controller
{
    public function show(Request $request, GameSession $game, ParticipantSession $sessions): Response|RedirectResponse
    {
        // A restarted game sends everyone to the game that replaced it.
        if ($game->restarted_as_id && ($next = GameSession::query()->find($game->restarted_as_id))) {
            return to_route('games.lobby', $next);
        }
        $participant = $sessions->resolve($request, $game);
        $user = $request->user();
        $staffCanView = $user && ($game->organizer_id === $user->id || $user->role === UserRole::Admin);

        abort_unless($staffCanView || $participant, 403);
        $canManage = (bool) $staffCanView;
        $staffCanView = $sessions->viewsAsOrganizer($request, $game, $canManage, $participant);

        if ($game->status->value !== 'lobby') {
            return to_route('games.play', $game);
        }

        $participant?->update(['last_seen_at' => now()]);
        $game->load([
            'settings',
            'teams' => fn ($query) => $query->with(['participants' => fn ($participants) => $participants->orderBy('nickname')]),
        ]);

        return Inertia::render('games/Lobby', [
            'game' => [
                'code' => $game->code,
                'name' => $game->name,
                'status' => $game->status,
                'current_round' => $game->current_round,
                // The scene: landscape of the round, the organiser's choices and the characters' style.
                'landscape' => Landscapes::forRound($game, $game->current_round ?: 1),
                // What a liquidation does to the loser, and the store target that wins in bankruptcy mode.
                'rules' => [
                    'liquidation_mode' => $game->settings?->liquidation_mode ?? 'elimination',
                    'stores_to_win' => $game->settings?->isBankruptcyMode() ? $game->settings->stores_to_win : null,
                    'game_mode' => $game->settings?->game_mode ?? 'stores',
                    'round_limit' => $game->settings?->isPlayersMode() ? (int) $game->settings->round_limit : null,
                ],
                // Every rule the organiser can still change, with the stores already owned (the mall cannot shrink below).
                'settings' => $game->settings ? $game->settings->editable() + ['owned_store_count' => $game->stores()->whereNotNull('owner_team_id')->count()] : null,
                'ambiance' => [
                    'landscapes' => array_values((array) ($game->settings?->landscapes ?? [])),
                    'character_style' => $game->settings?->character_style ?? 'expressive',
                    'landscape_options' => Landscapes::options(Landscapes::ALL),
                    'character_style_options' => Landscapes::options(Landscapes::CHARACTER_STYLES),
                ],
                'current_phase' => $game->current_phase ? [
                    'value' => $game->current_phase->value,
                    'label' => $game->current_phase->label(),
                ] : null,
                'state_version' => $game->state_version,
                'phase_deadline_at' => $game->phase_deadline_at?->toIso8601String(),
                'participant_count' => $game->participants()->count(),
                'max_participants' => $game->settings->max_participants,
                'teams' => $game->teams,
                // Games that may be drawn in this game; null in the settings means all of them.
                'selected_mini_game_type_ids' => $game->settings->mini_game_type_ids,
            ],
            'mini_games' => $staffCanView ? GameSessionController::selectableMiniGames() : [],
            'viewer' => [
                'is_staff' => (bool) $staffCanView,
                'can_switch_view' => $canManage && $participant !== null,
                'participant_id' => $participant?->id,
                'can_start' => (bool) $staffCanView
                    && $game->status->value === 'lobby'
                    && $game->participants()->where('is_ready', false)->doesntExist()
                    && $game->participants()->distinct()->count('team_id') >= 2,
            ],
        ]);
    }
}
