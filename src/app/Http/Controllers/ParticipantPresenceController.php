<?php

namespace App\Http\Controllers;

use App\Domain\Games\ChangeParticipantTeam;
use App\Domain\Games\ParticipantSession;
use App\Domain\Games\ToggleMiniGameReady;
use App\Enums\GameStatus;
use App\Http\Requests\ChangeParticipantTeamRequest;
use App\Models\GameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ParticipantPresenceController extends Controller
{
    public function changeTeam(
        ChangeParticipantTeamRequest $request,
        GameSession $game,
        ParticipantSession $sessions,
        ChangeParticipantTeam $action,
    ): RedirectResponse {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);

        $action->handle($game, $participant, $request->integer('team_id'));

        return back()->with('success', 'Votre équipe a été modifiée. Confirmez de nouveau que vous êtes prêt.');
    }

    public function ready(Request $request, GameSession $game, ParticipantSession $sessions): RedirectResponse
    {
        abort_unless($game->status === GameStatus::Lobby, 409);
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);

        $participant->update([
            'is_ready' => ! $participant->is_ready,
            'last_seen_at' => now(),
        ]);

        return back();
    }

    public function touch(Request $request, GameSession $game, ParticipantSession $sessions): RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $participant->update(['last_seen_at' => now()]);

        return back(303);
    }

    public function miniGameReady(Request $request, GameSession $game, ParticipantSession $sessions, ToggleMiniGameReady $action): RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $ready = $action->handle($game, $participant);

        return back(303)->with('success', $ready ? "Vous êtes prêt pour l'épreuve." : 'Votre statut prêt a été retiré.');
    }
}
