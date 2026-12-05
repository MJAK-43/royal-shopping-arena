<?php

namespace App\Http\Controllers;

use App\Domain\Games\ExtremeWheel;
use App\Domain\Games\ParticipantSession;
use App\Models\GameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ExtremeWheelController extends Controller
{
    /** A player spins La Roue Extrême: the server draws the turn. */
    public function spin(Request $request, GameSession $game, ParticipantSession $participants, ExtremeWheel $wheel): RedirectResponse
    {
        $validated = $request->validate(['idempotency_key' => ['required', 'string', 'max:100']]);
        $participant = $participants->resolve($request, $game);
        abort_unless($participant, 403);
        $wheel->spin($game, $participant, $validated['idempotency_key']);

        return back(303);
    }
}
