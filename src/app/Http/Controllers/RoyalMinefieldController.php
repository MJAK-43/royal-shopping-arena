<?php

namespace App\Http\Controllers;

use App\Domain\Games\GameEventRecorder;
use App\Domain\Games\MiniGameEngine;
use App\Domain\Games\ParticipantSession;
use App\Domain\Games\RoyalMinefield;
use App\Enums\GamePhaseType;
use App\Enums\MiniGameStatus;
use App\Enums\UserRole;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RoyalMinefieldController extends Controller
{
    public function pick(
        Request $request,
        GameSession $game,
        ParticipantSession $participants,
        GameEventRecorder $events,
        MiniGameEngine $engine,
    ): RedirectResponse {
        $validated = $request->validate([
            'cell' => ['required', 'integer', 'min:0', 'max:63'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        $participant = $participants->resolve($request, $game);
        abort_unless($participant, 403);

        [$revealed, $fresh] = DB::transaction(function () use ($game, $participant, $validated, $events, $engine) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($event = $events->find($game, $validated['idempotency_key'])) {
                return [$event->payload['revealed'] ?? null, $game];
            }
            abort_unless($game->current_phase === GamePhaseType::Inauguration, 409);
            $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
                ->where('status', MiniGameStatus::Active)->lockForUpdate()->latest('id')->firstOrFail();
            abort_unless($session->type->slug === 'royal_minefield', 409);
            $board = $session->runtime_state['board'] ?? null;
            if (! $board || $board['finished']) {
                throw ValidationException::withMessages(['minefield' => 'Toutes les cases ont déjà été ouvertes.']);
            }
            if (RoyalMinefield::activeTeamId($board) !== $participant->team_id) {
                throw ValidationException::withMessages(['minefield' => 'Ce n’est pas le tour de votre équipe.']);
            }
            // The captain plays for the team, which prevents simultaneous picks from teammates.
            if (! $participant->is_captain) {
                throw ValidationException::withMessages(['minefield' => 'Seul le capitaine choisit la case de l’équipe.']);
            }
            $cell = (int) $validated['cell'];
            if (! in_array($cell, RoyalMinefield::hiddenCells($board), true)) {
                throw ValidationException::withMessages(['minefield' => 'Cette case est déjà ouverte.']);
            }

            $revealed = $engine->openMinefieldCell($game, $session, $cell, $participant->nickname, false);
            $game->increment('state_version');
            $events->record($game, 'royal_minefield.picked', [
                'mini_game_session_id' => $session->id,
                'cell' => $cell,
                'revealed' => $revealed,
            ], $validated['idempotency_key'], $participant);

            return [$revealed, $game->fresh()];
        });
        GameStateChanged::dispatch($fresh);

        $message = ($revealed['type'] ?? null) === 'bomb' ? 'Bombe ! Les points de l’équipe sont perdus.' : '+'.($revealed['value'] ?? 0).' points !';

        return back(303)->with('success', $message);
    }

    public function configure(Request $request, GameSession $game): RedirectResponse
    {
        $validated = $request->validate([
            'values' => ['required', 'array', 'min:1', 'max:10'],
            'values.*' => ['required', 'integer', 'min:10', 'max:1000'],
            'turn_seconds' => ['required', 'integer', 'min:10', 'max:60'],
            'order' => ['required', 'array'],
            'order.*' => ['integer'],
        ]);
        $user = $request->user();
        abort_unless($user && ($game->organizer_id === $user->id || $user->role === UserRole::Admin), 403);
        $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)->latest('id')->firstOrFail();
        abort_unless($session->status === MiniGameStatus::Briefing && $session->type->slug === 'royal_minefield', 409);

        $teamIds = $session->scores()->pluck('team_id')->map(fn (int $id) => $id)->sort()->values();
        $order = collect($validated['order'])->map(fn (mixed $id) => (int) $id)->values();
        if ($order->unique()->count() !== $order->count() || $order->sort()->values()->all() !== $teamIds->all()) {
            throw ValidationException::withMessages(['order' => 'L’ordre de passage doit contenir chaque équipe une seule fois.']);
        }
        $state = $session->runtime_state ?? [];
        $state['config'] = [
            'values' => array_values(array_map('intval', $validated['values'])),
            'turn_seconds' => (int) $validated['turn_seconds'],
            'order' => $order->all(),
        ];
        $session->update(['runtime_state' => $state]);
        $game->increment('state_version');
        GameStateChanged::dispatch($game->fresh());

        return back(303)->with('success', 'Configuration du Champ Miné Royal enregistrée.');
    }
}
