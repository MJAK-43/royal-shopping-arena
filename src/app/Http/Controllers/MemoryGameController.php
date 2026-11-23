<?php

namespace App\Http\Controllers;

use App\Domain\Games\AdvanceGamePhase;
use App\Domain\Games\FlipMemoryCard;
use App\Domain\Games\ParticipantSession;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MemoryGameController extends Controller
{
    public function flip(
        Request $request,
        GameSession $game,
        ParticipantSession $sessions,
        FlipMemoryCard $cards,
        AdvanceGamePhase $advance,
    ): JsonResponse {
        $validated = $request->validate(['card_index' => ['required', 'integer', 'between:0,15']]);
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);

        $result = $cards->handle($game, $participant, (int) $validated['card_index']);
        if ($result['all_completed']) {
            $advance->handle(
                $game->fresh(),
                $result['state_version'],
                'memory-all-completed:'.$game->current_round,
            );
        } else {
            GameStateChanged::dispatch($game->fresh());
        }

        return response()->json($result);
    }
}
