<?php

namespace App\Http\Controllers;

use App\Domain\Games\AdvanceGamePhase;
use App\Domain\Games\CardActivationEngine;
use App\Domain\Games\LiquidationEngine;
use App\Domain\Games\LiquidationSelectionEngine;
use App\Domain\Games\ParticipantSession;
use App\Domain\Games\PowerShopEngine;
use App\Domain\Games\SpecialEventEngine;
use App\Domain\Games\StoreDistributionEngine;
use App\Domain\Games\SubmitBid;
use App\Domain\Games\SubmitMiniGameAnswer;
use App\Enums\UserRole;
use App\Http\Requests\CardActionRequest;
use App\Http\Requests\CardReactionRequest;
use App\Http\Requests\OpenDestinyGiftRequest;
use App\Http\Requests\PurchaseCardRequest;
use App\Http\Requests\SelectLiquidationTeamRequest;
use App\Http\Requests\SkipShopRequest;
use App\Http\Requests\SubmitBidRequest;
use App\Http\Requests\SubmitLiquidationAnswerRequest;
use App\Http\Requests\SubmitMiniGameAnswerRequest;
use App\Http\Requests\SubmitStoreDistributionRequest;
use App\Http\Requests\SurpriseVoteRequest;
use App\Models\CardActivation;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\MiniGameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GameActionController extends Controller
{
    public function surpriseVote(SurpriseVoteRequest $request, GameSession $game, ParticipantSession $sessions, SpecialEventEngine $events): RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $events->vote($game, $participant, $request->integer('target_team_id'), $request->validated('idempotency_key'));

        return back(303)->with('success', 'Votre vote secret est verrouillé.');
    }

    public function openDestinyGift(OpenDestinyGiftRequest $request, GameSession $game, ParticipantSession $sessions, SpecialEventEngine $events): RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $events->openDestinyGift($game, $participant, $request->validated('idempotency_key'));

        return back(303)->with('success', 'Le cadeau du Destin est révélé.');
    }

    public function purchaseCard(PurchaseCardRequest $request, GameSession $game, ParticipantSession $sessions, PowerShopEngine $shop): RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $shop->purchase($game, $participant, $request->integer('card_instance_id') ?: null, $request->boolean('mystery'), $request->validated('idempotency_key'));

        return back(303)->with('success', 'La carte rejoint votre inventaire.');
    }

    public function skipShop(SkipShopRequest $request, GameSession $game, ParticipantSession $sessions, PowerShopEngine $shop): RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $shop->skip($game, $participant, $request->validated('idempotency_key'));

        return back(303)->with('success', 'Votre équipe quitte la boutique.');
    }

    public function activateCard(CardActionRequest $request, GameSession $game, ParticipantSession $sessions, CardActivationEngine $cards): RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $cards->activate($game, $participant, $request->integer('card_instance_id'), $request->validated('target_team_ids', []), $request->validated('target_store_ids', []), $request->validated('idempotency_key'));

        return back(303)->with('success', 'La carte est activée.');
    }

    public function reactToCard(CardReactionRequest $request, GameSession $game, CardActivation $activation, ParticipantSession $sessions, CardActivationEngine $cards): RedirectResponse
    {
        abort_unless($activation->game_session_id === $game->id, 404);
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $cards->react($game, $participant, $activation->id, $request->integer('counter_card_instance_id') ?: null, $request->integer('protected_team_id'), $request->validated('reaction_type'), $request->validated('idempotency_key'));

        return back(303)->with('success', 'La réaction est verrouillée.');
    }

    public function resolveCard(GameSession $game, CardActivation $activation, ParticipantSession $sessions, Request $request, CardActivationEngine $cards): RedirectResponse
    {
        $user = $request->user();
        $canControl = $user && ($game->organizer_id === $user->id || $user->role === UserRole::Admin);
        abort_unless($activation->game_session_id === $game->id && ($sessions->resolve($request, $game) || $canControl), 403);
        $cards->resolve($activation);

        return back(303)->with('success', 'Le pouvoir est résolu.');
    }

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
        $selections->selectFirst($game, $participant, $request->integer('team_id'), $request->validated('idempotency_key'), $request->validated('participant_id'));

        return back(303)->with('success', $request->filled('participant_id') ? 'Le joueur est désigné.' : 'La première équipe est désignée.');
    }

    public function selectOpponent(SelectLiquidationTeamRequest $request, GameSession $game, ParticipantSession $sessions, LiquidationSelectionEngine $selections): RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);
        $selections->selectOpponent($game, $participant, $request->integer('team_id'), $request->validated('idempotency_key'), $request->validated('participant_id'));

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
        $deferRpsAdvance = LiquidationMatch::query()->whereKey($result['answer']->liquidation_match_id)->where('duel_mode', 'rps')->exists();
        if ($result['all_answered'] && ! $deferRpsAdvance) {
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

        $miniGameSlug = MiniGameSession::query()->whereKey($result['answer']->mini_game_session_id)->firstOrFail()->type()->value('slug');
        $deferReveal = in_array($miniGameSlug, ['royal_pyramid', 'rock_paper_scissors', 'royal_duel', 'royal_number', 'royal_coin_flip', 'count_words'], true);
        if ($result['all_answered'] && in_array($miniGameSlug, ['royal_duel', 'royal_number', 'royal_coin_flip'], true)) {
            $revealDeadline = now()->addSeconds(6);
            $game->update(['phase_deadline_at' => $revealDeadline]);
            $game->phases()->whereNull('completed_at')->latest('id')->first()?->update(['deadline_at' => $revealDeadline]);
        }
        if ($result['all_answered'] && ! $deferReveal) {
            $advance->handle(
                $game->fresh(),
                $result['state_version'],
                "all-answered:{$result['answer']->mini_game_session_id}:{$result['answer']->mini_game_content_id}",
            );
        }

        return back(303)->with('success', 'Réponse verrouillée.');
    }
}
