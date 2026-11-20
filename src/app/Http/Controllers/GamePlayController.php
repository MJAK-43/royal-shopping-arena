<?php

namespace App\Http\Controllers;

use App\Domain\Games\ParticipantSession;
use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\UserRole;
use App\Models\Answer;
use App\Models\AuctionResult;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GamePlayController extends Controller
{
    public function show(Request $request, GameSession $game, ParticipantSession $sessions): Response|RedirectResponse
    {
        $participant = $sessions->resolve($request, $game);
        $user = $request->user();
        $isStaff = (bool) ($user && ($game->organizer_id === $user->id || $user->role === UserRole::Admin));
        abort_unless($isStaff || $participant, 403);

        if ($game->status === GameStatus::Lobby) {
            return to_route('games.lobby', $game);
        }

        $participant?->update(['last_seen_at' => now()]);
        $game->load('settings');
        $round = $game->rounds()->where('number', $game->current_round)->first();
        $phaseData = [];

        if ($round && $game->current_phase === GamePhaseType::Auction) {
            $phaseData = [
                'bid_count' => $game->bids()->where('game_round_id', $round->id)->count(),
                'eligible_team_count' => $game->teams()->where('status', 'active')->where('points', '>', 0)->whereHas('participants')->count(),
                'own_bid' => $participant ? $game->bids()->where('game_round_id', $round->id)->where('team_id', $participant->team_id)->value('amount') : null,
                'can_bid' => (bool) ($participant?->is_captain && $participant->team?->points > 0),
            ];
        }

        if ($round && $game->current_phase === GamePhaseType::AdvantageReveal) {
            $result = AuctionResult::query()->where('game_round_id', $round->id)->with(['winner:id,name,color', 'advantage:id,key,name,description', 'miniGameType:id,slug,name'])->first();
            $phaseData = ['auction_result' => $result ? [
                'winner' => $result->winner,
                'amount' => $result->highest_amount,
                'advantage' => $result->advantage,
                'mini_game_type' => $result->miniGameType,
            ] : null];
        }

        $miniGame = $round ? MiniGameSession::query()->where('game_round_id', $round->id)->with('type:id,slug,name,input_type,instructions')->first() : null;
        if ($miniGame && $game->current_phase === GamePhaseType::Inauguration) {
            $usage = $miniGame->usages()->whereNull('resolved_at')->with('content:id,mini_game_type_id,prompt,options,metadata')->latest('position')->first();
            $phaseData = [
                'mini_game' => [
                    'id' => $miniGame->id,
                    'type' => $miniGame->type,
                    'position' => $miniGame->current_position,
                    'question_count' => $miniGame->question_count,
                    'question' => $usage?->content,
                    'answer_count' => $usage ? Answer::query()->where('mini_game_session_id', $miniGame->id)->where('mini_game_content_id', $usage->mini_game_content_id)->count() : 0,
                    'participant_count' => $game->participants()->whereIn('team_id', $miniGame->scores()->pluck('team_id'))->count(),
                    'has_answered' => (bool) ($participant && $usage && Answer::query()->where('mini_game_session_id', $miniGame->id)->where('mini_game_content_id', $usage->mini_game_content_id)->where('participant_id', $participant->id)->exists()),
                ],
            ];
        }

        if ($miniGame && $game->current_phase === GamePhaseType::Ranking) {
            $phaseData = [
                'ranking' => $miniGame->scores()->with('team:id,name,color')->orderByDesc('score')->orderBy('id')->get(),
                'mini_game_name' => $miniGame->type->name,
            ];
        }

        return Inertia::render('games/Play', [
            'game' => [
                'code' => $game->code,
                'name' => $game->name,
                'status' => $game->status->value,
                'current_round' => $game->current_round,
                'current_phase' => $game->current_phase ? [
                    'value' => $game->current_phase->value,
                    'label' => $game->current_phase->label(),
                ] : null,
                'state_version' => $game->state_version,
                'phase_deadline_at' => $game->phase_deadline_at?->toIso8601String(),
                'teams' => $game->teams()->get(['id', 'name', 'color', 'points'])->map(fn ($team) => [
                    'id' => $team->id,
                    'name' => $team->name,
                    'color' => $team->color,
                    'points' => $isStaff || $participant?->team_id === $team->id ? $team->points : null,
                ]),
            ],
            'viewer' => [
                'is_staff' => $isStaff,
                'participant_id' => $participant?->id,
                'team_id' => $participant?->team_id,
                'is_captain' => (bool) $participant?->is_captain,
            ],
            'phase_data' => $phaseData,
        ]);
    }
}
