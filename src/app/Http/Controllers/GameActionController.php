<?php

namespace App\Http\Controllers;

use App\Domain\Games\AdvanceGamePhase;
use App\Domain\Games\ParticipantSession;
use App\Domain\Games\SubmitBid;
use App\Domain\Games\SubmitMiniGameAnswer;
use App\Http\Requests\SubmitBidRequest;
use App\Http\Requests\SubmitMiniGameAnswerRequest;
use App\Models\GameSession;
use Illuminate\Http\RedirectResponse;

class GameActionController extends Controller
{
    public function bid(SubmitBidRequest $request, GameSession $game, ParticipantSession $sessions, SubmitBid $action): RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $action->handle($game, $participant, $request->integer('amount'), $request->validated('idempotency_key'));

        return back(303)->with('success', 'Votre mise secrète est enregistrée.');
    }

    public function answer(
        SubmitMiniGameAnswerRequest $request,
        GameSession $game,
        ParticipantSession $sessions,
        SubmitMiniGameAnswer $answers,
        AdvanceGamePhase $advance,
    ): RedirectResponse {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $result = $answers->handle(
            $game,
            $participant,
            $request->validated('answer'),
            $request->validated('idempotency_key'),
        );

        if ($result['all_answered']) {
            $advance->handle(
                $game->fresh(),
                $result['state_version'],
                "all-answered:{$result['answer']->mini_game_session_id}:{$result['answer']->mini_game_content_id}",
            );
        }

        return back(303)->with('success', 'Réponse verrouillée.');
    }
}
