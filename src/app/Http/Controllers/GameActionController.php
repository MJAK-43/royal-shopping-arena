<?php

namespace App\Http\Controllers;

use App\Domain\Games\AdvanceGamePhase;
use App\Domain\Games\LiquidationEngine;
use App\Domain\Games\LiquidationSelectionEngine;
use App\Domain\Games\ParticipantSession;
use App\Domain\Games\StoreDistributionEngine;
use App\Domain\Games\SubmitBid;
use App\Domain\Games\SubmitMiniGameAnswer;
use App\Http\Requests\SelectLiquidationTeamRequest;
use App\Http\Requests\SubmitBidRequest;
use App\Http\Requests\SubmitLiquidationAnswerRequest;
use App\Http\Requests\SubmitMiniGameAnswerRequest;
use App\Http\Requests\SubmitStoreDistributionRequest;
use App\Models\GameSession;
use Illuminate\Http\RedirectResponse;

class GameActionController extends Controller
{
    public function distribute(SubmitStoreDistributionRequest $request, GameSession $game, ParticipantSession $sessions, StoreDistributionEngine $distribution): RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $distribution->submit($game, $participant, $request->validated('allocations'), $request->integer('immune_store_id'), $request->validated('idempotency_key'));

        return back(303)->with('success', 'La répartition est validée.');
    }

    public function selectFirst(SelectLiquidationTeamRequest $request, GameSession $game, ParticipantSession $sessions, LiquidationSelectionEngine $selections): RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $selections->selectFirst($game, $participant, $request->integer('team_id'), $request->validated('idempotency_key'));

        return back(303)->with('success', 'La première équipe est désignée.');
    }

    public function selectOpponent(SelectLiquidationTeamRequest $request, GameSession $game, ParticipantSession $sessions, LiquidationSelectionEngine $selections): RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $selections->selectOpponent($game, $participant, $request->integer('team_id'), $request->validated('idempotency_key'));

        return back(303)->with('success', "L'adversaire est désigné.");
    }

    public function liquidationAnswer(
        SubmitLiquidationAnswerRequest $request,
        GameSession $game,
        ParticipantSession $sessions,
        LiquidationEngine $liquidations,
        AdvanceGamePhase $advance,
    ): RedirectResponse {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $result = $liquidations->submitAnswer($game, $participant, $request->validated('answer'), $request->validated('idempotency_key'));
        if ($result['all_answered']) {
            $advance->handle($game->fresh(), $result['state_version'], "liquidation-all-answered:{$result['answer']->liquidation_question_id}");
        }

        return back(303)->with('success', 'Réponse du duel verrouillée.');
    }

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
