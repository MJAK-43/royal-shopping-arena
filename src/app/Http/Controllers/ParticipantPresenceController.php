<?php

namespace App\Http\Controllers;

use App\Domain\Games\ParticipantSession;
use App\Enums\GameStatus;
use App\Models\GameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ParticipantPresenceController extends Controller
{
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
}
