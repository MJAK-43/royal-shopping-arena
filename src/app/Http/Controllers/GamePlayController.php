<?php

namespace App\Http\Controllers;

use App\Domain\Games\ExtremeWheel;
use App\Domain\Games\GameRecap;
use App\Domain\Games\Landscapes;
use App\Domain\Games\LiquidationSelectionEngine;
use App\Domain\Games\MemoryGameDeck;
use App\Domain\Games\MiniGameEngine;
use App\Domain\Games\ParticipantSession;
use App\Domain\Games\RoyalMinefield;
use App\Domain\Games\RoyalSequence;
use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\UserRole;
use App\Models\Answer;
use App\Models\AuctionResult;
use App\Models\CardActivation;
use App\Models\CardInstance;
use App\Models\GameRound;
use App\Models\GameSession;
use App\Models\LiquidationAnswer;
use App\Models\LiquidationMatch;
use App\Models\MemoryGameAttempt;
use App\Models\MiniGameSession;
use App\Models\MysteryImageAttempt;
use App\Models\Participant;
use App\Models\PlayerRoundScore;
use App\Models\ReflexPress;
use App\Models\RoyalSequenceAnswer;
use App\Models\SecretCodeAttempt;
use App\Models\ShopVisit;
use App\Models\StoreDistributionBatch;
use App\Models\SurpriseEvent;
use App\Models\TeamCardEffect;
use App\Models\WordGameAttempt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GamePlayController extends Controller
{
    public function show(Request $request, GameSession $game, ParticipantSession $sessions, MemoryGameDeck $memoryDecks, MiniGameEngine $miniGameEngine): Response|RedirectResponse
    {
        // A restarted game sends everyone to the game that replaced it.
        if ($game->restarted_as_id && ($next = GameSession::query()->find($game->restarted_as_id))) {
            return to_route('games.lobby', $next);
        }
        $participant = $sessions->resolve($request, $game);
        $user = $request->user();
        $isStaff = (bool) ($user && ($game->organizer_id === $user->id || $user->role === UserRole::Admin));
        abort_unless($isStaff || $participant, 403);
        $canManage = $isStaff;
        $isStaff = $sessions->viewsAsOrganizer($request, $game, $canManage, $participant);

        if ($game->status === GameStatus::Lobby) {
            return to_route('games.lobby', $game);
        }

        $participant?->update(['last_seen_at' => now()]);
        $game->load('settings');
        $teamLeaders = $game->participants()
            ->orderByDesc('is_captain')
            ->orderBy('id')
            ->get(['team_id', 'nickname', 'avatar'])
            ->groupBy('team_id')
            ->map(fn ($participants) => $participants->first());
        // A team's avatar is its captain's avatar (or its first player's).
        $teamAvatars = $teamLeaders->map(fn ($leader) => $leader->avatar)->all();
        $teamPlayerNames = $teamLeaders
            ->map(fn ($leader) => $leader->nickname)
            // A team renamed by the organiser keeps its own name instead of its captain's nickname.
            ->except($game->teams()->where('name_customized', true)->pluck('id')->all())
            ->all();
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
                // Every bid, once the auction is closed: the main screen reveals them from the lowest to the highest.
                'bids' => $game->bids()->where('game_round_id', $round->id)->where('amount', '>', 0)->with('team:id,name,color')
                    ->orderBy('amount')->orderByDesc('id')->get()
                    ->map(fn ($bid) => ['team' => $bid->team, 'amount' => (int) $bid->amount])->values(),
            ] : null];
        }

        $miniGame = $round ? MiniGameSession::query()->where('game_round_id', $round->id)->with('type:id,slug,name,input_type,mechanic,instructions,cover_image')->first() : null;
        if ($miniGame && $game->current_phase === GamePhaseType::Inauguration) {
            $usage = $miniGame->usages()->whereNull('resolved_at')->with('content:id,mini_game_type_id,prompt,options,correct_answer,metadata')->latest('position')->first();
            $isMemory = $miniGame->type->slug === 'visual_memory';
            if ($isMemory && $miniGame->status->value === 'active' && ! $miniGame->memoryAttempts()->exists()) {
                $memoryDecks->prepare($miniGame, now());
            }
            $memoryAttempt = $isMemory && $participant
                ? MemoryGameAttempt::query()->where('mini_game_session_id', $miniGame->id)->where('participant_id', $participant->id)->first()
                : null;
            $memoryLeaderboard = $isMemory
                ? MemoryGameAttempt::query()->where('mini_game_session_id', $miniGame->id)
                    ->with('participant:id,nickname,avatar')->get()
                    ->sort(fn ($left, $right) => [
                        -$left->matched_pairs,
                        $left->error_count,
                        $left->duration_ms ?? PHP_INT_MAX,
                    ] <=> [
                        -$right->matched_pairs,
                        $right->error_count,
                        $right->duration_ms ?? PHP_INT_MAX,
                    ])->values()->map(fn ($attempt) => [
                        'participant' => $attempt->participant,
                        'matched_pairs' => $attempt->matched_pairs,
                        'error_count' => $attempt->error_count,
                        'duration_ms' => $attempt->duration_ms,
                        'completed' => (bool) $attempt->completed_at,
                    ])
                : collect();
            $ownAnswer = ! $isMemory && $participant && $usage
                ? Answer::query()
                    ->where('mini_game_session_id', $miniGame->id)
                    ->where('mini_game_content_id', $usage->mini_game_content_id)
                    ->where('participant_id', $participant->id)
                    ->first()
                : null;
            $answerCount = $isMemory
                ? MemoryGameAttempt::query()->where('mini_game_session_id', $miniGame->id)->whereNotNull('completed_at')->count()
                : ($usage ? Answer::query()->where('mini_game_session_id', $miniGame->id)->where('mini_game_content_id', $usage->mini_game_content_id)->count() : 0);
            $isCaptainDuel = in_array($miniGame->type->slug, MiniGameEngine::CAPTAIN_DUELS, true);
            $participantCount = $game->participants()->whereIn('team_id', $miniGame->scores()->pluck('team_id'))
                ->when($isCaptainDuel, fn ($query) => $query->where('is_captain', true))->count();
            $clickEligibleTeamIds = collect();
            $clickEligible = true;
            if ($miniGame->type->slug === 'click_royal' && $usage) {
                $clickEligibleTeamIds = $miniGame->scores()->pluck('team_id');
                if ($usage->position === 2) {
                    $maximum = (int) $miniGame->scores()->max('score');
                    $clickEligibleTeamIds = $miniGame->scores()->where('score', $maximum)->pluck('team_id');
                }
                $participantCount = $game->participants()->whereIn('team_id', $clickEligibleTeamIds)->count();
                $clickEligible = ! $participant || $clickEligibleTeamIds->contains($participant->team_id);
            }
            $royalNumberEligibleIds = collect();
            $royalNumberEligible = true;
            if ($miniGame->type->slug === 'royal_number') {
                $royalNumberEligibleIds = collect($miniGame->runtime_state['eligible_participant_ids'] ?? [])
                    ->map(fn (mixed $id) => (int) $id);
                $participantCount = $royalNumberEligibleIds->count();
                $royalNumberEligible = ! $participant || $royalNumberEligibleIds->contains($participant->id);
            }
            $pyramidFeedback = null;
            if ($miniGame->type->slug === 'royal_pyramid' && $ownAnswer && $usage) {
                $submitted = $this->parsePyramidPlacements((string) data_get($ownAnswer->answer, 'value', ''));
                $correct = $this->parsePyramidPlacements((string) data_get($usage->content->correct_answer, 'value', ''));
                $pyramidFeedback = collect($correct)
                    ->mapWithKeys(fn (int $level, string $item) => [$item => ($submitted[$item] ?? null) === $level])
                    ->all();
            }
            $wordAttempts = $miniGame->type->slug === 'word_scramble' && $participant && $usage
                ? WordGameAttempt::query()
                    ->where('mini_game_session_id', $miniGame->id)
                    ->where('mini_game_content_id', $usage->mini_game_content_id)
                    ->where('participant_id', $participant->id)
                    ->orderBy('attempt_number')
                    ->get()
                : collect();
            $rpsPlayers = $miniGame->type->slug === 'rock_paper_scissors'
                ? $game->participants()->whereIn('team_id', $miniGame->scores()->pluck('team_id'))->where('is_captain', true)
                    ->orderBy('id')->get(['id', 'nickname', 'avatar', 'team_id'])
                : collect();
            $rpsReveal = $miniGame->type->slug === 'rock_paper_scissors' && $answerCount >= 2 && $usage
                ? Answer::query()
                    ->where('mini_game_session_id', $miniGame->id)
                    ->where('mini_game_content_id', $usage->mini_game_content_id)
                    ->with('participant:id,nickname,avatar,team_id')
                    ->get()
                    ->map(fn (Answer $answer) => [
                        'participant' => $answer->participant,
                        'choice' => (string) data_get($answer->answer, 'value', ''),
                    ])
                : collect();
            $royalDuelPlayers = $miniGame->type->slug === 'royal_duel'
                ? $game->participants()->whereIn('team_id', $miniGame->scores()->pluck('team_id'))->where('is_captain', true)
                    ->orderBy('id')->get(['id', 'nickname', 'avatar', 'team_id'])
                : collect();
            $royalDuelAnswers = $miniGame->type->slug === 'royal_duel' && $usage
                ? Answer::query()
                    ->where('mini_game_session_id', $miniGame->id)
                    ->where('mini_game_content_id', $usage->mini_game_content_id)
                    ->with('participant:id,nickname,avatar,team_id')
                    ->get()
                : collect();
            $royalDuelReveal = $answerCount >= 2
                ? $royalDuelAnswers->map(fn (Answer $answer) => [
                    'participant' => $answer->participant,
                    'choice' => (string) data_get($answer->answer, 'value', ''),
                ])->values()
                : collect();
            $royalDuelState = $miniGame->type->slug === 'royal_duel' ? $miniGameEngine->royalDuelState($game, $miniGame) : null;
            // Cards still in each captain's hand for the current game.
            $royalDuelInventory = $royalDuelState
                ? $royalDuelPlayers->mapWithKeys(fn ($duelist) => [$duelist->id => $royalDuelState['hands'][(string) $duelist->id] ?? MiniGameEngine::ROYAL_DUEL_HAND])
                : collect();
            $royalChancePlayers = in_array($miniGame->type->slug, ['royal_number', 'royal_coin_flip'], true)
                ? $game->participants()->whereIn('team_id', $miniGame->scores()->pluck('team_id'))
                    ->when($isCaptainDuel, fn ($query) => $query->where('is_captain', true))
                    ->orderBy('id')->get(['id', 'nickname', 'avatar', 'team_id'])
                : collect();
            $royalChanceAnswers = in_array($miniGame->type->slug, ['royal_number', 'royal_coin_flip'], true) && $usage
                ? Answer::query()
                    ->where('mini_game_session_id', $miniGame->id)
                    ->where('mini_game_content_id', $usage->mini_game_content_id)
                    ->with('participant:id,nickname,avatar,team_id')
                    ->get()
                : collect();
            $royalChanceRevealed = $usage && $participantCount > 0 && $answerCount >= $participantCount;
            $royalNumberReveal = $miniGame->type->slug === 'royal_number' && $royalChanceRevealed
                ? $royalChanceAnswers->map(function (Answer $entry) use ($usage) {
                    $guess = (int) data_get($entry->answer, 'value', 0);
                    $target = (int) data_get($usage->content->correct_answer, 'value', 0);

                    return [
                        'participant' => $entry->participant,
                        'value' => $guess,
                        'difference' => abs($guess - $target),
                    ];
                })->sortBy('difference')->values()
                : collect();
            $royalCoinReveal = $miniGame->type->slug === 'royal_coin_flip' && $royalChanceRevealed
                ? $royalChanceAnswers->map(fn (Answer $entry) => [
                    'participant' => $entry->participant,
                    'choice' => (string) data_get($entry->answer, 'value', ''),
                ])->values()
                : collect();
            $colorWarState = $miniGame->type->slug === 'color_war' ? ($miniGame->runtime_state ?? []) : [];
            $colorWarTeams = $miniGame->type->slug === 'color_war'
                ? $game->teams()->whereIn('id', collect(data_get($colorWarState, 'assignments.red', []))
                    ->merge(data_get($colorWarState, 'assignments.blue', [])))->get(['id', 'name', 'color'])
                : collect();
            $viewerColor = $participant && $miniGame->type->slug === 'color_war'
                ? (collect(data_get($colorWarState, 'assignments.red', []))->contains($participant->team_id) ? 'red'
                    : (collect(data_get($colorWarState, 'assignments.blue', []))->contains($participant->team_id) ? 'blue' : null))
                : null;
            $secretCodeAttempts = $miniGame->type->slug === 'royal_secret_code' && $usage
                ? SecretCodeAttempt::query()->where('mini_game_session_id', $miniGame->id)
                    ->where('mini_game_content_id', $usage->mini_game_content_id)->get()
                : collect();
            $secretCodeOwn = $participant && $miniGame->type->slug === 'royal_secret_code'
                ? $secretCodeAttempts->where('team_id', $participant->team_id)
                    ->sortByDesc(fn (SecretCodeAttempt $attempt) => [$attempt->completed ? 1 : 0, $attempt->correct_count, -$attempt->elapsed_ms])->first()
                : null;
            $secretCodeProgress = $miniGame->type->slug === 'royal_secret_code'
                ? $miniGame->scores()->with('team:id,name,color')->get()->map(function ($score) use ($secretCodeAttempts) {
                    $best = $secretCodeAttempts->where('team_id', $score->team_id)
                        ->sortByDesc(fn (SecretCodeAttempt $attempt) => [$attempt->completed ? 1 : 0, $attempt->correct_count, -$attempt->elapsed_ms])->first();

                    return [
                        'team' => $score->team,
                        'correct_count' => (int) ($best?->correct_count ?? 0),
                        'completed' => (bool) $best?->completed,
                        'elapsed_ms' => $best?->elapsed_ms,
                    ];
                })->sortByDesc('correct_count')->values()
                : collect();
            $mysteryImages = $miniGame->type->slug === 'mystery_images' ? $this->mysteryImagesState($miniGame, $usage, $participant) : null;
            $royalReflex = $miniGame->type->slug === 'royal_reflex' ? $this->royalReflexState($miniGame, $usage, $participant) : null;
            $royalSequence = $miniGame->type->slug === 'royal_sequence' ? $this->royalSequenceState($miniGame, $usage, $participant) : null;
            $royalMinefield = $miniGame->type->slug === 'royal_minefield' ? $this->royalMinefieldState($miniGame, $participant) : null;
            $countWordsReveal = collect();
            $countWordsCorrect = null;
            if ($miniGame->type->slug === 'count_words' && $answerCount >= $participantCount && $usage) {
                $countWordsCorrect = (int) data_get($usage->content->correct_answer, 'value', 0);
                $limitMs = ((int) data_get($usage->content->metadata, 'seconds', 45)) * 1000;
                $countWordsReveal = Answer::query()->where('mini_game_session_id', $miniGame->id)
                    ->where('mini_game_content_id', $usage->mini_game_content_id)
                    ->with('participant:id,nickname,avatar,team_id')->get()
                    ->map(function (Answer $entry) use ($countWordsCorrect, $limitMs, $usage) {
                        $submitted = (int) data_get($entry->answer, 'value', 0);
                        $difference = abs($submitted - $countWordsCorrect);
                        $base = match ($difference) {
                            0 => 100, 1 => 70, 2 => 40, 3 => 20, default => 0
                        };
                        $elapsedMs = max(0, (int) $usage->presented_at->diffInMilliseconds($entry->submitted_at));
                        $bonus = $difference === 0 ? max(0, min(50, (int) round(50 * (1 - $elapsedMs / max(1, $limitMs))))) : 0;

                        return ['participant' => $entry->participant, 'answer' => $submitted, 'difference' => $difference, 'points' => $base + $bonus, 'elapsed_ms' => $elapsedMs];
                    })->sortBy([['difference', 'asc'], ['elapsed_ms', 'asc']])->values();
            }
            $timerReveal = collect();
            if ($miniGame->type->slug === 'mystery_timer' && $answerCount >= $participantCount && $usage) {
                $targetMs = (int) data_get($usage->content->metadata, 'target_ms', 0);
                $timerReveal = Answer::query()->where('mini_game_session_id', $miniGame->id)
                    ->where('mini_game_content_id', $usage->mini_game_content_id)
                    ->with('participant:id,nickname,avatar,team_id')->get()
                    ->map(fn (Answer $entry) => [
                        'participant' => $entry->participant,
                        'elapsed_ms' => (int) data_get($entry->answer, 'value', 0),
                        'difference_ms' => abs((int) data_get($entry->answer, 'value', 0) - $targetMs),
                    ])->sortBy('difference_ms')->values();
            }
            $puzzleReveal = collect();
            if ($miniGame->type->slug === 'royal_puzzle' && $answerCount >= $participantCount && $usage) {
                $puzzleReveal = Answer::query()->where('mini_game_session_id', $miniGame->id)
                    ->where('mini_game_content_id', $usage->mini_game_content_id)
                    ->with('participant:id,nickname,avatar,team_id')->get()
                    ->map(function (Answer $entry) {
                        $metrics = $this->parseMetricPayload((string) data_get($entry->answer, 'value', ''));

                        return ['participant' => $entry->participant] + $metrics;
                    })->sort(fn (array $left, array $right) => [
                        -($left['complete'] ?? 0), -($left['correct'] ?? 0),
                        $left['elapsed'] ?? PHP_INT_MAX, $left['moves'] ?? PHP_INT_MAX,
                    ] <=> [
                        -($right['complete'] ?? 0), -($right['correct'] ?? 0),
                        $right['elapsed'] ?? PHP_INT_MAX, $right['moves'] ?? PHP_INT_MAX,
                    ])->values();
            }
            $clickReveal = collect();
            if ($miniGame->type->slug === 'click_royal' && $answerCount >= $participantCount && $usage) {
                $clickReveal = Answer::query()->where('mini_game_session_id', $miniGame->id)
                    ->where('mini_game_content_id', $usage->mini_game_content_id)
                    ->with('participant:id,nickname,avatar,team_id')->get()
                    ->map(function (Answer $entry) use ($usage) {
                        $metrics = $this->parseMetricPayload((string) data_get($entry->answer, 'value', ''));
                        $seconds = max(1, (int) data_get($usage->content->metadata, 'seconds', 30));

                        return [
                            'participant' => $entry->participant,
                            'clicks' => (int) ($metrics['clicks'] ?? 0),
                            'clicks_per_second' => round((int) ($metrics['clicks'] ?? 0) / $seconds, 2),
                        ];
                    })->sortByDesc('clicks')->values();
            }
            $phaseData = [
                'mini_game' => [
                    'id' => $miniGame->id,
                    'status' => $miniGame->status->value,
                    'type' => $miniGame->type,
                    'position' => $miniGame->current_position,
                    'question_count' => $miniGame->question_count,
                    'question' => $usage?->content,
                    'presented_at' => $usage?->presented_at?->toIso8601String(),
                    'answer_count' => $answerCount,
                    'participant_count' => $participantCount,
                    'all_answered' => $participantCount > 0 && $answerCount >= $participantCount,
                    'has_answered' => $isMemory
                        ? (bool) $memoryAttempt?->completed_at
                        : ((bool) $ownAnswer
                            || ($miniGame->type->slug === 'click_royal' && ! $clickEligible)
                            // Teammates watch while their captain plays the duel.
                            || ($isCaptainDuel && $participant && ! $participant->is_captain)
                            || ($miniGame->type->slug === 'royal_number' && ! $royalNumberEligible)),
                    'own_answer' => $ownAnswer ? (string) data_get($ownAnswer->answer, 'value', '') : null,
                    'wheel' => $miniGame->type->slug === 'extreme_wheel' && $participant ? ExtremeWheel::stateOf($miniGame, $participant->id) : null,
                    'pyramid_feedback' => $pyramidFeedback,
                    'word' => $miniGame->type->slug === 'word_scramble' ? [
                        'attempt_count' => $wordAttempts->count(),
                        'error_count' => $wordAttempts->where('is_correct', false)->count(),
                        'best_well_placed' => $wordAttempts->max('well_placed') ?? 0,
                        'attempts' => $wordAttempts->map(fn (WordGameAttempt $attempt) => [
                            'word' => $attempt->submitted_word,
                            'well_placed' => $attempt->well_placed,
                            'is_correct' => $attempt->is_correct,
                        ])->values(),
                    ] : null,
                    'rps' => $miniGame->type->slug === 'rock_paper_scissors' ? [
                        'players' => $rpsPlayers,
                        'scores' => $miniGame->scores()->pluck('score', 'team_id'),
                        'reveal' => $rpsReveal,
                    ] : null,
                    'royal_duel' => $miniGame->type->slug === 'royal_duel' ? [
                        'players' => $royalDuelPlayers,
                        'scores' => $miniGame->scores()->pluck('score', 'team_id'),
                        'submitted_participant_ids' => $royalDuelAnswers->pluck('participant_id'),
                        'reveal' => $royalDuelReveal,
                        'inventory' => $royalDuelInventory,
                        'game' => $royalDuelState['game'] ?? 1,
                        'games' => MiniGameEngine::ROYAL_DUEL_GAMES,
                        'confrontation' => $royalDuelState['confrontation'] ?? 1,
                    ] : null,
                    'royal_number' => $miniGame->type->slug === 'royal_number' ? [
                        'players' => $royalChancePlayers,
                        'participant_scores' => $miniGame->runtime_state['participant_scores'] ?? [],
                        'eligible' => $royalNumberEligible,
                        'eligible_participant_ids' => $royalNumberEligibleIds,
                        'submitted_participant_ids' => $royalChanceAnswers->pluck('participant_id'),
                        'sudden_death' => (bool) data_get($miniGame->runtime_state, 'sudden_death', false),
                        'target' => $royalChanceRevealed ? (int) data_get($usage?->content?->correct_answer, 'value', 0) : null,
                        'reveal' => $royalNumberReveal,
                    ] : null,
                    'royal_coin_flip' => $miniGame->type->slug === 'royal_coin_flip' ? [
                        'players' => $royalChancePlayers,
                        'scores' => $miniGame->scores()->pluck('score', 'team_id'),
                        'submitted_participant_ids' => $royalChanceAnswers->pluck('participant_id'),
                        'sudden_death' => $miniGame->current_position > 5,
                        'result' => $royalChanceRevealed ? (string) data_get($usage?->content?->correct_answer, 'value', '') : null,
                        'reveal' => $royalCoinReveal,
                    ] : null,
                    'color_war' => $miniGame->type->slug === 'color_war' ? [
                        'assignments' => data_get($colorWarState, 'assignments', ['red' => [], 'blue' => []]),
                        'teams' => $colorWarTeams,
                        'red_clicks' => (int) data_get($colorWarState, 'current.red_clicks', 0),
                        'blue_clicks' => (int) data_get($colorWarState, 'current.blue_clicks', 0),
                        'personal_clicks' => $participant ? (int) data_get($colorWarState, 'current.participant_clicks.'.$participant->id, 0) : 0,
                        'viewer_color' => $viewerColor,
                        'duration_seconds' => (int) data_get($colorWarState, 'duration_seconds', 30),
                    ] : null,
                    'royal_secret_code' => $miniGame->type->slug === 'royal_secret_code' ? [
                        'own' => $secretCodeOwn ? [
                            'submitted_order' => $secretCodeOwn->submitted_order,
                            'correct_positions' => $secretCodeOwn->correct_positions,
                            'correct_count' => $secretCodeOwn->correct_count,
                            'attempts' => $secretCodeAttempts->where('team_id', $participant?->team_id)->count(),
                            'completed' => $secretCodeOwn->completed,
                        ] : null,
                        'progress' => $secretCodeProgress,
                    ] : null,
                    'mystery_images' => $mysteryImages,
                    'royal_reflex' => $royalReflex,
                    'royal_sequence' => $royalSequence,
                    'royal_minefield' => $royalMinefield,
                    'count_words' => $miniGame->type->slug === 'count_words' ? [
                        'correct_count' => $countWordsCorrect,
                        'results' => $countWordsReveal,
                    ] : null,
                    'mystery_timer' => $miniGame->type->slug === 'mystery_timer' ? [
                        'target_ms' => (int) data_get($usage?->content?->metadata, 'target_ms', 0),
                        'countdown_seconds' => (int) data_get($usage?->content?->metadata, 'countdown_seconds', 3),
                        'results' => $timerReveal,
                    ] : null,
                    'royal_puzzle' => $miniGame->type->slug === 'royal_puzzle' ? [
                        'results' => $puzzleReveal,
                    ] : null,
                    'click_royal' => $miniGame->type->slug === 'click_royal' ? [
                        'eligible' => $clickEligible,
                        'eligible_team_ids' => $clickEligibleTeamIds,
                        'results' => $clickReveal,
                    ] : null,
                    'ready_count' => $miniGame->readiness()->count(),
                    'is_ready' => (bool) ($participant && $miniGame->readiness()->where('participant_id', $participant->id)->exists()),
                    'memory' => $isMemory ? $memoryDecks->state($memoryAttempt) : null,
                    'memory_leaderboard' => $memoryLeaderboard,
                ],
            ];
        }

        if ($miniGame && $game->current_phase === GamePhaseType::Ranking) {
            $completedUsage = $miniGame->usages()->with('content')->latest('position')->first();
            $phaseData = [
                'ranking' => $miniGame->scores()->with('team:id,name,color')
                    ->when(in_array($miniGame->type->slug, ['visual_memory', 'mystery_images'], true), fn ($query) => $query
                        ->orderByDesc('correct_answers')->orderBy('error_count')->orderBy('response_time_ms'))
                    ->when($miniGame->type->slug === 'word_scramble', fn ($query) => $query
                        ->orderByDesc('correct_answers')->orderByDesc('score')->orderBy('error_count')->orderBy('response_time_ms'))
                    ->when($miniGame->type->slug === 'count_words', fn ($query) => $query
                        ->orderByDesc('correct_answers')->orderByDesc('score')->orderBy('error_count')->orderBy('response_time_ms'))
                    ->when($miniGame->type->slug === 'mystery_timer', fn ($query) => $query
                        ->orderBy('error_count')->orderBy('id'))
                    ->when($miniGame->type->slug === 'royal_puzzle', fn ($query) => $query
                        ->orderByDesc('correct_answers')->orderBy('error_count')->orderBy('response_time_ms')->orderBy('moves_count'))
                    ->when($miniGame->type->slug === 'click_royal', fn ($query) => $query
                        ->orderByDesc('score')->orderByDesc('tie_break_score'))
                    ->when($miniGame->type->slug === 'royal_sequence', fn ($query) => $query
                        ->orderByDesc('correct_answers')->orderByDesc('tie_break_score')->orderBy('response_time_ms')->orderByDesc('moves_count'))
                    ->when($miniGame->type->slug === 'royal_minefield', fn ($query) => $query
                        ->orderByDesc('score')->orderByDesc('tie_break_score'))
                    ->when(! in_array($miniGame->type->slug, ['visual_memory', 'mystery_images', 'word_scramble', 'count_words', 'mystery_timer', 'royal_puzzle', 'click_royal', 'royal_sequence', 'royal_minefield'], true), fn ($query) => $query
                        ->orderByDesc('score')->orderBy('response_time_ms'))
                    ->orderBy('id')->get(),
                // Players mode: every player's rank and points, and what each team earned with them.
                'players' => $game->settings?->isPlayersMode() ? $this->playerRanking($round) : null,
                'mini_game_name' => $miniGame->type->name,
                'mini_game_slug' => $miniGame->type->slug,
                'auction_advantage' => ($auction = AuctionResult::query()->where('game_round_id', $round->id)->with(['advantage:id,key,name,description', 'winner:id,name,color'])->first())?->winner_team_id && $auction->advantage ? [
                    'key' => $auction->advantage->key,
                    'name' => $auction->advantage->name,
                    'description' => $auction->advantage->description,
                    'team_id' => $auction->winner_team_id,
                    'team' => $auction->winner,
                ] : null,
                'secret_code_reveal' => $miniGame->type->slug === 'royal_secret_code' ? [
                    'images' => data_get($completedUsage?->content?->metadata, 'images', []),
                    'order' => explode('|', (string) data_get($completedUsage?->content?->correct_answer, 'value', '')),
                ] : null,
            ];
        }

        if ($round && $game->current_phase === GamePhaseType::Rewards) {
            $revenge = SurpriseEvent::query()->where('game_round_id', $round->id)->where('type', 'last_place_revenge')
                ->with('recipient:id,name,color')->first();
            $phaseData = ['revenge' => $revenge ? [
                'recipient' => $revenge->recipient,
                'reward_type' => $revenge->reward_type,
                'reward_payload' => $revenge->reward_payload,
                'tie_break' => $revenge->tie_break,
            ] : null];
        }

        if ($round && $game->current_phase === GamePhaseType::SurpriseEvent) {
            $surprise = SurpriseEvent::query()->where('game_round_id', $round->id)->where('type', 'destiny_gift')
                ->with('recipient:id,name,color')->first();
            $ownVote = $surprise && $participant
                ? $surprise->votes()->where('voter_team_id', $participant->team_id)->value('target_team_id')
                : null;
            $phaseData = ['surprise' => $surprise ? [
                'id' => $surprise->id,
                'status' => $surprise->status,
                'threshold' => $surprise->active_team_threshold,
                'vote_count' => $surprise->votes()->count(),
                'eligible_team_count' => $game->teams()->where('status', 'active')->count(),
                'own_vote_team_id' => $ownVote,
                'can_vote' => (bool) ($participant?->is_captain && $surprise->status === 'voting' && ! $ownVote),
                'recipient' => $surprise->recipient,
                'can_open' => (bool) ($participant?->is_captain && $surprise->status === 'ready_to_open' && $participant->team_id === $surprise->recipient_team_id),
                'reward_type' => $surprise->reward_type,
                'reward_payload' => $surprise->reward_payload,
                'tie_break' => $surprise->tie_break,
            ] : null];
        }

        if ($round && $game->current_phase === GamePhaseType::StoreDistribution) {
            $batch = StoreDistributionBatch::query()->where('game_round_id', $round->id)
                ->with(['winner:id,name,color', 'allocations.store:id,name,category', 'allocations.recipient:id,name,color'])
                ->first();
            $phaseData = ['distribution' => $batch ? [
                'id' => $batch->id,
                'status' => $batch->status->value,
                'winner' => $batch->winner,
                'immune_store_id' => $batch->immune_store_id,
                'allocations' => $batch->allocations,
                'can_distribute' => (bool) ($participant?->is_captain && $participant->team_id === $batch->winner_team_id && $batch->status->value === 'pending'),
            ] : null];
        }

        if ($round && in_array($game->current_phase, [GamePhaseType::FirstLiquidationSelection, GamePhaseType::OpponentSelection, GamePhaseType::Liquidation, GamePhaseType::Resolution], true)) {
            $match = LiquidationMatch::query()->where('game_round_id', $round->id)
                ->with(['selector:id,name,color', 'firstTeam:id,name,color', 'secondTeam:id,name,color', 'winner:id,name,color', 'loser:id,name,color', 'type:id,slug,name,input_type,mechanic,instructions,cover_image'])
                ->first();
            if ($match) {
                $activeCount = $game->teams()->where('status', 'active')->count();
                $chooserId = $game->current_phase === GamePhaseType::FirstLiquidationSelection ? $match->selector_team_id : $match->first_team_id;
                $excludedId = $game->current_phase === GamePhaseType::FirstLiquidationSelection ? $match->selector_team_id : $match->first_team_id;
                $eligible = $game->teams()->where('status', 'active')->whereKeyNot($excludedId)
                    ->when($activeCount > 2, fn ($query) => $query->where('is_immune', false))
                    ->get(['id', 'name', 'color', 'points', 'is_immune']);
                $question = $game->current_phase === GamePhaseType::Liquidation
                    ? $match->questions()->whereNull('resolved_at')->with('content:id,prompt,options')->latest('position')->first()
                    : null;
                $liquidationAnswerCount = $question?->answers()->count() ?? 0;
                $isRpsDuel = $match->duel_mode === 'rps';
                $isColorWar = $match->duel_mode === 'color_war';
                $rpsPlayers = $isRpsDuel && $match->first_team_id && $match->second_team_id
                    ? $game->participants()->whereIn('team_id', [$match->first_team_id, $match->second_team_id])
                        ->where('is_captain', true)->orderBy('id')->get(['id', 'nickname', 'avatar', 'team_id'])
                    : collect();
                $rpsReveal = $isRpsDuel && $liquidationAnswerCount >= 2 && $question
                    ? $question->answers()->with('participant:id,nickname,avatar,team_id')->get()
                        ->map(fn (LiquidationAnswer $answer) => [
                            'participant' => $answer->participant,
                            'choice' => (string) data_get($answer->answer, 'value', ''),
                        ])
                    : collect();
                $liquidationColorState = $isColorWar ? ($match->runtime_state ?? []) : [];
                $liquidationViewerColor = $participant && $isColorWar
                    ? ($participant->team_id === $match->first_team_id ? 'red'
                        : ($participant->team_id === $match->second_team_id ? 'blue' : null))
                    : null;
                $playersMode = (bool) $game->settings?->isPlayersMode();
                $isFirstSelection = $game->current_phase === GamePhaseType::FirstLiquidationSelection;
                $selectionEngine = app(LiquidationSelectionEngine::class);
                $roundPoints = $playersMode ? PlayerRoundScore::query()->where('game_round_id', $round->id)->pluck('points', 'participant_id') : collect();
                $playerCard = fn (?Participant $player) => $player ? [
                    'id' => $player->id,
                    'nickname' => $player->nickname,
                    'avatar' => $player->avatar,
                    'team_id' => $player->team_id,
                    'round_points' => (int) ($roundPoints[$player->id] ?? 0),
                ] : null;
                $duelistIds = array_filter([$match->first_participant_id, $match->second_participant_id]);
                $phaseData = ['liquidation' => [
                    'id' => $match->id,
                    'players_mode' => $playersMode,
                    'first_player' => $playersMode ? $playerCard($match->firstParticipant) : null,
                    'second_player' => $playersMode ? $playerCard($match->secondParticipant) : null,
                    'eligible_players' => $playersMode && in_array($game->current_phase, [GamePhaseType::FirstLiquidationSelection, GamePhaseType::OpponentSelection], true)
                        ? $selectionEngine->eligiblePlayers($game, $match, $isFirstSelection)->map($playerCard)->values()
                        : [],
                    'status' => $match->status->value,
                    'type' => $match->type,
                    'duel_mode' => $match->duel_mode,
                    'selector' => $match->selector,
                    'first_team' => $match->firstTeam,
                    'second_team' => $match->secondTeam,
                    'winner' => $match->winner,
                    'loser' => $match->loser,
                    'first_score' => $match->first_score,
                    'second_score' => $match->second_score,
                    'first_response_time_ms' => $match->first_response_time_ms,
                    'second_response_time_ms' => $match->second_response_time_ms,
                    'position' => $match->current_position + ($question ? 1 : 0),
                    'question_count' => $match->question_count,
                    'question' => $question ? [
                        'id' => $question->content->id,
                        'prompt' => $question->override_prompt ?? $question->content->prompt,
                        'options' => $question->override_options ?? $question->content->options,
                    ] : null,
                    'answer_count' => $liquidationAnswerCount,
                    'participant_count' => $playersMode ? count($duelistIds) : ($match->first_team_id && $match->second_team_id
                        ? $game->participants()->whereIn('team_id', [$match->first_team_id, $match->second_team_id])
                            ->when($isRpsDuel, fn ($query) => $query->where('is_captain', true))->count()
                        : 0),
                    'has_answered' => (bool) ($participant && $question && $question->answers()->where('participant_id', $participant->id)->exists()),
                    'is_duelist' => $playersMode
                        ? (bool) ($participant && in_array($participant->id, $duelistIds, true))
                        : (bool) ($participant && in_array($participant->team_id, [$match->first_team_id, $match->second_team_id], true)),
                    'can_play' => $playersMode
                        ? (bool) ($participant && in_array($participant->id, $duelistIds, true))
                        : (bool) ($participant && in_array($participant->team_id, [$match->first_team_id, $match->second_team_id], true)
                            && (! $isRpsDuel || $participant->is_captain)),
                    'rps_players' => $rpsPlayers,
                    'rps_reveal' => $rpsReveal,
                    'color_war' => $isColorWar ? [
                        'assignments' => data_get($liquidationColorState, 'assignments', ['red' => [], 'blue' => []]),
                        'teams' => collect([$match->firstTeam, $match->secondTeam])->filter()->values(),
                        'red_clicks' => (int) data_get($liquidationColorState, 'current.red_clicks', 0),
                        'blue_clicks' => (int) data_get($liquidationColorState, 'current.blue_clicks', 0),
                        'personal_clicks' => $participant ? (int) data_get($liquidationColorState, 'current.participant_clicks.'.$participant->id, 0) : 0,
                        'viewer_color' => $liquidationViewerColor,
                        'presented_at' => $question?->opened_at?->toIso8601String(),
                    ] : null,
                    'can_choose' => $playersMode
                        ? $selectionEngine->canChoose($match, $participant, $isFirstSelection)
                        : (bool) ($participant?->is_captain && $participant->team_id === $chooserId),
                    'eligible_teams' => $eligible,
                ]];
            }
        }

        // At the end of each liquidation round, everyone sees the standings: stores first, then points.
        if ($game->current_phase === GamePhaseType::Resolution && isset($phaseData['liquidation'])) {
            // What the loser hands over when the phase ends (its points and stores), and what becomes of it.
            $phaseData['liquidation']['transfer'] = $this->liquidationTransfer($game, $phaseData['liquidation']['loser']?->id, $match ?? null);
            $phaseData['liquidation']['standings'] = $game->teams()->withCount('stores')->get(['id', 'name', 'color', 'points', 'status', 'is_immune'])
                ->sort(fn ($left, $right) => [$left->status->value === 'eliminated', -$left->stores_count, -$left->points]
                    <=> [$right->status->value === 'eliminated', -$right->stores_count, -$right->points])
                ->values()
                ->map(fn ($team, $index) => [
                    'position' => $index + 1,
                    'id' => $team->id,
                    'name' => $teamPlayerNames[$team->id] ?? $team->name,
                    'color' => $team->color,
                    'avatar' => $teamAvatars[$team->id] ?? null,
                    'points' => (int) $team->points,
                    'stores_count' => $team->stores_count,
                    'status' => $team->status->value,
                    'is_immune' => $team->is_immune,
                ]);
        }

        $inventory = $participant ? CardInstance::query()->where('game_session_id', $game->id)->where('owner_team_id', $participant->team_id)
            ->whereIn('status', ['owned', 'pending'])->with('stock.definition:id,key,name,description,effect_handler,activation_windows,target_mode,hostile,counter_card')
            ->get()->map(fn ($card) => [
                'id' => $card->id,
                'status' => $card->status->value,
                'price' => $card->stock->price,
                'definition' => $card->stock->definition,
                'can_activate' => $participant->is_captain && $card->stock->definition->usableIn($game->current_phase),
                'windows_label' => $card->stock->definition->windowsLabel(),
            ]) : collect();

        if ($round && $game->current_phase === GamePhaseType::PowerShop) {
            $visit = $participant ? ShopVisit::query()->where('game_round_id', $round->id)->where('team_id', $participant->team_id)->first() : null;
            $visible = $visit?->visible_card_instance_ids
                ? CardInstance::query()->whereIn('id', $visit->visible_card_instance_ids)->where('status', 'available')->with('stock.definition:id,key,name,description')->get()
                : collect();
            $availableCount = CardInstance::query()->where('game_session_id', $game->id)->where('status', 'available')->count();
            $phaseData = ['shop' => [
                'visit_status' => $visit?->status->value,
                'selection_order' => $visit?->selection_order,
                'can_shop' => (bool) ($participant?->is_captain && $visit?->status->value === 'open'),
                'visible_cards' => $visible->map(fn ($card) => ['id' => $card->id, 'price' => $card->stock->price, 'definition' => $card->stock->definition]),
                'mystery_available' => $availableCount > 2,
                'mystery_price' => $game->settings->mystery_box_price,
                'inventory_count' => $inventory->count(),
                'inventory_limit' => $game->settings->card_inventory_limit,
            ]];
        }

        $canIntervene = $inventory->contains(fn ($card) => $card['definition']->key === 'royal_intervention');
        $pendingCards = CardActivation::query()->where('game_session_id', $game->id)->where('status', 'pending_reaction')
            ->with(['instance.stock.definition:id,key,name,description', 'sourceTeam:id,name,color', 'reactions'])->get()
            ->filter(fn ($activation) => $isStaff || $canIntervene || $participant?->team_id === $activation->source_team_id || in_array($participant?->team_id, $activation->target_team_ids ?? [], true))
            ->map(fn ($activation) => [
                'id' => $activation->id,
                'source_team' => $activation->sourceTeam,
                'definition' => $activation->instance->stock->definition,
                'target_team_ids' => $activation->target_team_ids,
                'reaction_deadline_at' => $activation->reaction_deadline_at?->toIso8601String(),
                'has_reacted' => (bool) ($participant && $activation->reactions->contains('responder_team_id', $participant->team_id)),
                'can_refuse' => (bool) ($participant?->is_captain && $activation->instance->stock->definition->key === 'poisoned_gift' && in_array($participant->team_id, $activation->target_team_ids ?? [], true)),
            ])->values();

        // The cards played during this round, with what they did, for everyone to follow.
        $teamNames = $game->teams()->pluck('name', 'id');
        // The last power card played, announced to every player and on the main screen: what it does, who plays
        // it, the teams it targets, then what happened. It stays up during the reaction window and 25 s after.
        $lastActivation = CardActivation::query()->where('game_session_id', $game->id)
            ->with('instance.stock.definition:id,key,name,description,hostile')->latest('id')->first();
        $announcementUntil = $lastActivation
            ? ($lastActivation->status->value === 'pending_reaction' ? $lastActivation->reaction_deadline_at : $lastActivation->resolved_at)?->copy()->addSeconds(25)
            : null;
        $cardAnnouncement = $lastActivation && $announcementUntil?->isFuture() ? [
            'id' => $lastActivation->id,
            'card' => $lastActivation->instance->stock->definition->name,
            'card_key' => $lastActivation->instance->stock->definition->key,
            'description' => $lastActivation->instance->stock->definition->description,
            'hostile' => $lastActivation->instance->stock->definition->hostile,
            'source' => $teamPlayerNames[$lastActivation->source_team_id] ?? $game->teams()->whereKey($lastActivation->source_team_id)->value('name'),
            'targets' => collect($lastActivation->target_team_ids ?? [])
                ->map(fn ($id) => $teamPlayerNames[$id] ?? $game->teams()->whereKey($id)->value('name') ?? '—')->values(),
            // Avatars and colours, for the main screen's animated announcement.
            'source_team' => ['id' => $lastActivation->source_team_id, 'avatar' => $teamAvatars[$lastActivation->source_team_id] ?? null, 'color' => $game->teams()->whereKey($lastActivation->source_team_id)->value('color')],
            'target_teams' => collect($lastActivation->target_team_ids ?? [])->map(fn ($id) => [
                'id' => (int) $id,
                'name' => $teamPlayerNames[$id] ?? $game->teams()->whereKey($id)->value('name') ?? '—',
                'avatar' => $teamAvatars[$id] ?? null,
                'color' => $game->teams()->whereKey($id)->value('color'),
            ])->values(),
            'status' => $lastActivation->status->value,
            'reaction_deadline_at' => $lastActivation->reaction_deadline_at?->toIso8601String(),
            'result' => $lastActivation->status->value === 'resolved'
                ? $this->describeCardResult($lastActivation->instance->stock->definition->key, $lastActivation->effect_payload ?? [])
                : null,
            'failed' => isset($lastActivation->effect_payload['failed']),
            'visible_until' => $announcementUntil->toIso8601String(),
            'transfer' => $this->cardTransfer($game, $lastActivation, $teamPlayerNames, $teamAvatars),
        ] : null;

        $recentActivations = $round ? CardActivation::query()->where('game_round_id', $round->id)->where('status', 'resolved')
            ->with('instance.stock.definition:id,key,name')->latest('id')->limit(6)->get()
            ->map(fn ($activation) => [
                'id' => $activation->id,
                'card' => $activation->instance->stock->definition->name,
                'source' => $teamPlayerNames[$activation->source_team_id] ?? $teamNames[$activation->source_team_id] ?? '—',
                'targets' => collect($activation->target_team_ids ?? [])->map(fn ($id) => $teamPlayerNames[$id] ?? $teamNames[$id] ?? '—')->values(),
                'result' => $this->describeCardResult($activation->instance->stock->definition->key, $activation->effect_payload ?? []),
                'failed' => isset($activation->effect_payload['failed']),
            ])->values() : collect();

        $latestReveal = $participant ? CardActivation::query()->where('game_session_id', $game->id)->where('source_team_id', $participant->team_id)
            ->where('status', 'resolved')->whereHas('instance.stock.definition', fn ($query) => $query->where('key', 'royal_spy'))
            // The report shows the spied team at that moment: it is kept for the round only.
            ->where('game_round_id', $round?->id)->latest('id')->first() : null;
        // The spy's report, private to the team that played it, with the name of the spied team.
        $spyReport = $latestReveal && isset($latestReveal->effect_payload['revealed_team_id']) ? [
            'activation_id' => $latestReveal->id,
            'team' => $teamPlayerNames[$latestReveal->effect_payload['revealed_team_id']]
                ?? $game->teams()->whereKey($latestReveal->effect_payload['revealed_team_id'])->value('name'),
            'points' => (int) ($latestReveal->effect_payload['points'] ?? 0),
            'stores_count' => $game->stores()->where('owner_team_id', $latestReveal->effect_payload['revealed_team_id'])->count(),
            'cards' => $latestReveal->effect_payload['cards'] ?? [],
        ] : null;

        if ($cardAnnouncement && $spyReport && $spyReport['activation_id'] === $cardAnnouncement['id']) {
            $cardAnnouncement['report'] = $spyReport;
        }

        $teams = $game->teams()->withCount('stores')->get(['id', 'name', 'color', 'points', 'status', 'is_immune', 'withdrawn_at']);
        $finalRanking = $game->status === GameStatus::Completed
            ? $teams->sort(fn ($left, $right) => [$right->stores_count, $right->points] <=> [$left->stores_count, $left->points])->values()
            : collect();
        $winner = $game->winner()->withCount('stores')->first();
        $phaseGuide = $this->phaseGuide($game, $participant, $isStaff, $phaseData, $teamPlayerNames);
        $finale = $game->status === GameStatus::Completed ? [
            'rounds' => $game->rounds()->count(),
            'liquidations' => $game->liquidationMatches()->whereNotNull('resolved_at')
                ->with(['winner:id,name,color', 'loser:id,name,color'])->orderBy('id')->get()
                ->map(fn ($match) => [
                    'round' => $match->gameRound?->number ?? $match->game_round_id,
                    'winner' => $match->winner,
                    'loser' => $match->loser,
                    'score' => [$match->first_score, $match->second_score],
                ]),
            'ranking' => $finalRanking->map(fn ($team, $index) => [
                'position' => $index + 1,
                'id' => $team->id,
                'name' => $team->name,
                'display_name' => $teamPlayerNames[$team->id] ?? $team->name,
                'color' => $team->color,
                'points' => $team->points,
                'stores_count' => $team->stores_count,
                'status' => $team->status->value,
            ]),
            'distinctions' => [
                'fortune' => $teams->sortByDesc('points')->first()?->only(['id', 'name', 'color', 'points']),
                'empire' => $teams->sortByDesc('stores_count')->first()?->only(['id', 'name', 'color', 'stores_count']),
            ],
            'recap' => app(GameRecap::class)->build($game),
        ] : null;

        return Inertia::render('games/Play', [
            'game' => [
                'code' => $game->code,
                'name' => $game->name,
                'status' => $game->status->value,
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
                // The final: the two finalists face each other in one decisive game.
                'is_final' => (bool) $round?->is_final,
                'finalists' => $round?->is_final ? $game->teams()->where('status', 'active')->orderBy('id')->get(['id', 'name', 'color'])
                    ->map(fn ($team) => [
                        'id' => $team->id,
                        'name' => $teamPlayerNames[$team->id] ?? $team->name,
                        'color' => $team->color,
                        'avatar' => $teamAvatars[$team->id] ?? null,
                    ]) : [],
                'current_phase' => $game->current_phase ? [
                    'value' => $game->current_phase->value,
                    'label' => $game->current_phase->label(),
                ] : null,
                'state_version' => $game->state_version,
                'phase_deadline_at' => $game->phase_deadline_at?->toIso8601String(),
                'winner' => $winner ? [
                    'id' => $winner->id,
                    'name' => $winner->name,
                    'display_name' => $teamPlayerNames[$winner->id] ?? $winner->name,
                    'color' => $winner->color,
                    'points' => $winner->points,
                    'stores_count' => $winner->stores_count,
                ] : null,
                'teams' => $teams->map(fn ($team) => [
                    'id' => $team->id,
                    'name' => $team->name,
                    'display_name' => $teamPlayerNames[$team->id] ?? $team->name,
                    'color' => $team->color,
                    'avatar' => $teamAvatars[$team->id] ?? null,
                    'points' => $game->status === GameStatus::Completed || $isStaff || $participant?->team_id === $team->id ? $team->points : null,
                    'status' => $team->status->value,
                    'withdrawn' => $team->withdrawn_at !== null,
                    'is_immune' => $team->is_immune,
                    'stores_count' => $team->stores_count,
                ]),
            ],
            'mall' => [
                'stores' => $game->stores()->with('owner:id,name,color')->orderBy('id')->get(['id', 'name', 'category', 'owner_team_id'])
                    ->map(fn ($store) => [
                        'id' => $store->id,
                        'name' => $store->name,
                        'category' => $store->category,
                        'owner' => $store->owner,
                    ]),
            ],
            'finale' => $finale,
            'viewer' => [
                'is_staff' => $isStaff,
                'can_switch_view' => $canManage && $participant !== null,
                'participant_id' => $participant?->id,
                'nickname' => $participant?->nickname,
                'avatar' => $participant?->avatar,
                'team_id' => $participant?->team_id,
                'is_captain' => (bool) $participant?->is_captain,
            ],
            'phase_data' => $phaseData,
            'phase_guide' => $phaseGuide,
            'cards' => [
                'inventory' => $inventory,
                'targets' => $game->teams()->where('status', 'active')->get(['id', 'name', 'color']),
                'stores' => $game->stores()->whereNotNull('owner_team_id')->get(['id', 'name', 'owner_team_id']),
                'pending_activations' => $pendingCards,
                'recent_activations' => $recentActivations,
                'announcement' => $cardAnnouncement,
                'latest_reveal' => $spyReport,
            ],
        ]);
    }

    /** @return array{title: string, description: string, action_required: bool}|null */
    private function phaseGuide(GameSession $game, ?Participant $participant, bool $isStaff, array $phaseData, array $teamPlayerNames): ?array
    {
        if ($game->status === GameStatus::Completed || ! $game->current_phase) {
            return null;
        }

        if ($game->status === GameStatus::Paused) {
            return [
                'title' => 'Partie en pause',
                'description' => "Aucune action n'est attendue avant la reprise par l'organisateur.",
                'action_required' => false,
            ];
        }

        $guide = match ($game->current_phase) {
            GamePhaseType::Auction => [
                'title' => ($phaseData['can_bid'] ?? false) ? 'À votre capitaine de miser' : 'Les capitaines actifs doivent miser',
                'description' => "Chaque capitaine engage secrètement des points. Seule l'équipe gagnante paie sa mise et reçoit l'avantage annoncé.",
                'action_required' => (bool) ($phaseData['can_bid'] ?? false),
            ],
            GamePhaseType::AdvantageReveal => [
                'title' => "Tout le monde observe l'avantage",
                'description' => "L'organisateur présente le résultat de l'enchère et les règles de la prochaine épreuve avant de la lancer.",
                'action_required' => $isStaff,
            ],
            GamePhaseType::Inauguration => [
                'title' => ($phaseData['mini_game']['status'] ?? null) === 'briefing'
                    ? ($isStaff ? "Présentez les règles puis lancez l'épreuve" : 'Lisez les règles et confirmez que vous êtes prêt')
                    : (($participant && ! ($phaseData['mini_game']['has_answered'] ?? true)) ? 'À vous de répondre' : 'Tous les joueurs actifs répondent'),
                'description' => ($phaseData['mini_game']['type']['instructions'] ?? 'Répondez avant la fin du chrono. La réponse majoritaire devient celle de votre équipe.'),
                'action_required' => ($phaseData['mini_game']['status'] ?? null) === 'briefing'
                    ? (bool) ($isStaff || ($participant && ! ($phaseData['mini_game']['is_ready'] ?? false)))
                    : (bool) ($participant && ! ($phaseData['mini_game']['has_answered'] ?? true)),
            ],
            GamePhaseType::Ranking => [
                'title' => "L'organisateur présente le classement",
                'description' => "Les scores sont figés. Le classement détermine les récompenses et l'ordre d'accès à la boutique des pouvoirs.",
                'action_required' => $isStaff,
            ],
            GamePhaseType::Rewards => [
                'title' => "L'organisateur attribue les récompenses",
                'description' => 'Tout le monde vérifie les gains avant le passage à la boutique des pouvoirs.',
                'action_required' => $isStaff,
            ],
            GamePhaseType::PowerShop => [
                'title' => ($phaseData['shop']['can_shop'] ?? false) ? 'À votre capitaine de choisir' : 'Une équipe visite la boutique des pouvoirs',
                'description' => "L'équipe appelée peut acheter une seule carte ou quitter la boutique sans achat. Les autres équipes patientent.",
                'action_required' => (bool) ($phaseData['shop']['can_shop'] ?? false),
            ],
            GamePhaseType::StoreDistribution => [
                'title' => ($phaseData['distribution']['can_distribute'] ?? false)
                    ? 'À votre capitaine de répartir les magasins'
                    : ($this->teamDisplayName($phaseData['distribution']['winner'] ?? null, $teamPlayerNames, "L'équipe gagnante").' doit répartir les magasins'),
                'description' => "Le vainqueur attribue tout le lot et désigne un magasin immunisé. Son bénéficiaire choisira ensuite l'équipe envoyée en liquidation.",
                'action_required' => (bool) ($phaseData['distribution']['can_distribute'] ?? false),
            ],
            GamePhaseType::FirstLiquidationSelection => [
                'title' => ($phaseData['liquidation']['can_choose'] ?? false)
                    ? 'À votre capitaine de désigner une équipe'
                    : ($this->teamDisplayName($phaseData['liquidation']['selector'] ?? null, $teamPlayerNames, "L'équipe immunisée").' doit désigner une équipe'),
                'description' => "Le bénéficiaire du magasin immunisé choisit l'équipe qui part en liquidation. Cette équipe choisira ensuite son adversaire.",
                'action_required' => (bool) ($phaseData['liquidation']['can_choose'] ?? false),
            ],
            GamePhaseType::OpponentSelection => [
                'title' => ($phaseData['liquidation']['can_choose'] ?? false)
                    ? 'À votre capitaine de choisir son adversaire'
                    : ($this->teamDisplayName($phaseData['liquidation']['first_team'] ?? null, $teamPlayerNames, "L'équipe désignée").' doit choisir son adversaire'),
                'description' => "L'équipe envoyée en liquidation choisit une autre équipe active et non immunisée à affronter.",
                'action_required' => (bool) ($phaseData['liquidation']['can_choose'] ?? false),
            ],
            GamePhaseType::Liquidation => [
                'title' => ($phaseData['liquidation']['is_duelist'] ?? false) ? 'Votre équipe dispute la liquidation' : 'Les deux équipes désignées répondent',
                'description' => 'Les joueurs des deux équipes répondent avant la fin du chrono. La majorité de chaque équipe produit sa réponse collective.',
                'action_required' => (bool) (($phaseData['liquidation']['is_duelist'] ?? false) && ! ($phaseData['liquidation']['has_answered'] ?? true)),
            ],
            GamePhaseType::Resolution => [
                'title' => "L'organisateur annonce le résultat",
                'description' => 'Le perdant est éliminé et ses points ainsi que ses magasins sont transférés au vainqueur.',
                'action_required' => $isStaff,
            ],
            GamePhaseType::SurpriseEvent => [
                'title' => ($phaseData['surprise']['can_open'] ?? false)
                    ? 'À votre capitaine d’ouvrir le cadeau'
                    : (($phaseData['surprise']['can_vote'] ?? false) ? 'À votre capitaine de voter' : 'Événement surprise en cours'),
                'description' => ($phaseData['surprise']['status'] ?? null) === 'voting'
                    ? 'Chaque capitaine vote secrètement pour une équipe, y compris la sienne. Le bénéficiaire ouvrira ensuite le cadeau.'
                    : "Seul le capitaine de l'équipe bénéficiaire peut révéler le cadeau.",
                'action_required' => (bool) (($phaseData['surprise']['can_vote'] ?? false) || ($phaseData['surprise']['can_open'] ?? false)),
            ],
            GamePhaseType::VictoryCheck => [
                'title' => "L'organisateur vérifie la victoire",
                'description' => 'La partie se termine si une équipe contrôle tous les magasins ou reste seule active.',
                'action_required' => $isStaff,
            ],
        };

        // Players mode: players are designated and ranked one by one, and there is no mall.
        if ($game->settings?->isPlayersMode()) {
            $liquidation = $phaseData['liquidation'] ?? [];
            $firstName = $liquidation['first_player']['nickname'] ?? 'Le joueur désigné';
            $guide = match ($game->current_phase) {
                GamePhaseType::Inauguration => ['description' => ($phaseData['mini_game']['type']['instructions'] ?? 'Répondez avant la fin du chrono.')
                    .' Chaque joueur est classé seul : ses points vont à son équipe.'] + $guide,
                GamePhaseType::Ranking => ['description' => 'Chaque joueur marque 300, 200 ou 100 points selon son rang, 50 s’il a joué. L’équipe qui a marqué le plus de points désigne un joueur adverse pour la liquidation.'] + $guide,
                GamePhaseType::FirstLiquidationSelection => [
                    'title' => ($liquidation['can_choose'] ?? false)
                        ? 'À votre capitaine de désigner un joueur adverse'
                        : ($this->teamDisplayName($liquidation['selector'] ?? null, $teamPlayerNames, "L'équipe en tête").' désigne un joueur adverse'),
                    'description' => 'L’équipe qui a marqué le plus de points envoie un joueur d’une autre équipe en liquidation. Ce joueur choisira ensuite son adversaire.',
                    'action_required' => (bool) ($liquidation['can_choose'] ?? false),
                ],
                GamePhaseType::OpponentSelection => [
                    'title' => ($liquidation['can_choose'] ?? false) ? 'À vous de choisir votre adversaire' : "{$firstName} choisit son adversaire",
                    'description' => 'Le joueur désigné choisit un joueur d’une autre équipe. Le gagnant du duel prend à l’équipe adverse les points que le perdant a marqués pendant cette manche.',
                    'action_required' => (bool) ($liquidation['can_choose'] ?? false),
                ],
                GamePhaseType::Liquidation => [
                    'title' => ($liquidation['is_duelist'] ?? false) ? 'À vous de jouer le duel' : 'Les deux joueurs désignés s’affrontent',
                    'description' => 'Seuls les deux joueurs désignés jouent, chacun sur son téléphone. Les autres suivent le duel.',
                    'action_required' => (bool) (($liquidation['is_duelist'] ?? false) && ! ($liquidation['has_answered'] ?? true)),
                ],
                GamePhaseType::Resolution => ['description' => 'Les deux joueurs restent dans leur équipe. L’équipe du gagnant prend les points que le perdant a marqués pendant cette manche.'] + $guide,
                GamePhaseType::VictoryCheck => ['description' => 'Après la dernière manche, l’équipe qui a le plus de points gagne. En cas d’égalité, une épreuve décisive départage les équipes.'] + $guide,
                default => $guide,
            };
        }

        return $guide;
    }

    /** @param array<int, string> $teamPlayerNames */
    private function teamDisplayName(mixed $team, array $teamPlayerNames, string $fallback): string
    {
        $teamId = data_get($team, 'id');

        return ($teamId && isset($teamPlayerNames[$teamId]))
            ? $teamPlayerNames[$teamId]
            : (data_get($team, 'name') ?: $fallback);
    }

    /** @return array<string, int> */
    private function parseMetricPayload(string $value): array
    {
        $metrics = [];
        foreach (explode(';', $value) as $part) {
            [$key, $number] = array_pad(explode(':', $part, 2), 2, 0);
            $metrics[$key] = max(0, (int) $number);
        }

        return $metrics;
    }

    /** @return array<string, int> */
    private function parsePyramidPlacements(string $value): array
    {
        $placements = [];

        foreach (explode('|', $value) as $placement) {
            [$item, $level] = array_pad(explode(':', $placement, 2), 2, null);
            if ($item !== null && $item !== '' && is_numeric($level)) {
                $placements[$item] = (int) $level;
            }
        }

        return $placements;
    }

    /** @return array<string, mixed> */
    private function mysteryImagesState(MiniGameSession $miniGame, mixed $usage, ?Participant $participant): array
    {
        $scores = $miniGame->scores()->with('team:id,name,color')->orderBy('team_id')->get();
        $attempts = $usage
            ? MysteryImageAttempt::query()->where('mini_game_session_id', $miniGame->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)->with('participant:id,nickname')->orderBy('id')->get()
            : collect();
        $seconds = (int) data_get($usage?->content?->metadata, 'seconds', 45);
        $closesAt = $usage?->presented_at?->copy()->addSeconds($seconds);
        $foundTeamIds = $attempts->where('is_correct', true)->pluck('team_id')->unique();
        $revealed = $usage && (now()->gte($closesAt) || ($scores->isNotEmpty() && $foundTeamIds->count() >= $scores->count()));

        return [
            'seconds' => $seconds,
            'closes_at' => $closesAt?->toIso8601String(),
            'revealed' => $revealed,
            // The word only leaves the server once the round is over for every team.
            'word' => $revealed ? explode('|', (string) data_get($usage?->content?->correct_answer, 'value', ''))[0] : null,
            'team_found' => (bool) ($participant && $foundTeamIds->contains($participant->team_id)),
            'team_attempts' => $participant
                ? $attempts->where('team_id', $participant->team_id)->map(fn (MysteryImageAttempt $attempt) => [
                    'id' => $attempt->id,
                    'guess' => $attempt->guess,
                    'is_correct' => $attempt->is_correct,
                    'nickname' => $attempt->participant?->nickname,
                ])->values()
                : collect(),
            'progress' => $scores->map(function ($score) use ($attempts) {
                $teamAttempts = $attempts->where('team_id', $score->team_id);
                $found = $teamAttempts->firstWhere('is_correct', true);

                return [
                    'team' => $score->team,
                    'found' => (bool) $found,
                    'errors' => $teamAttempts->where('is_correct', false)->count(),
                    'elapsed_ms' => $found?->elapsed_ms,
                    'words_found' => (int) $score->correct_answers,
                    'total_errors' => (int) $score->error_count,
                    'total_time_ms' => (int) $score->response_time_ms,
                ];
            })->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function royalReflexState(MiniGameSession $miniGame, mixed $usage, ?Participant $participant): array
    {
        $state = $miniGame->runtime_state ?? [];
        $config = array_merge(MiniGameEngine::REFLEX_DEFAULT_CONFIG, $state['config'] ?? []);
        $eligibleTeamIds = collect($state['eligible_team_ids'] ?? [])->map(fn (mixed $id) => (int) $id);
        $signalAt = $usage ? data_get($state, 'current.signal_at') : null;
        $presses = $usage
            ? ReflexPress::query()->where('mini_game_session_id', $miniGame->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)->with('participant:id,nickname,avatar,team_id')->get()
            : collect();
        $valid = $presses->where('false_start', false)->sortBy([['reaction_ms', 'asc'], ['id', 'asc']])->values();
        $results = $valid->map(fn (ReflexPress $press, int $index) => [
            'participant' => $press->participant,
            'team_id' => $press->team_id,
            'false_start' => false,
            'reaction_ms' => $press->reaction_ms,
            'rank' => $index + 1,
            'points' => match ($index) {
                0 => (int) $config['first_points'],
                1 => (int) $config['second_points'],
                default => 0,
            },
        ])->concat($presses->where('false_start', true)->map(fn (ReflexPress $press) => [
            'participant' => $press->participant,
            'team_id' => $press->team_id,
            'false_start' => true,
            'reaction_ms' => null,
            'rank' => null,
            'points' => -abs((int) $config['false_start_penalty']),
        ]))->values();
        $own = $participant ? $results->first(fn (array $entry) => $entry['participant']?->id === $participant->id) : null;
        $teamPoints = collect($state['team_points'] ?? []);
        $falseStarts = ReflexPress::query()->where('mini_game_session_id', $miniGame->id)->where('false_start', true)
            ->with('participant:id,nickname,team_id')->orderBy('id')->get();

        return [
            // Lets each device estimate its clock offset so that every button turns gold at the same instant.
            'server_now' => now()->format('Y-m-d\TH:i:s.vP'),
            'countdown_ends_at' => $usage ? data_get($state, 'current.countdown_ends_at') : null,
            'signal_at' => $signalAt,
            'window_seconds' => MiniGameEngine::REFLEX_WINDOW_SECONDS,
            'config' => $config,
            'tie_break' => (bool) ($state['tie_break'] ?? false),
            'eligible' => ! $participant || $eligibleTeamIds->contains($participant->team_id),
            'eligible_team_ids' => $eligibleTeamIds->values(),
            'own' => $own,
            'results' => ($signalAt && now()->gte($signalAt)) || $own ? $results : collect(),
            'teams' => $miniGame->scores()->with('team:id,name,color')->orderBy('team_id')->get()->map(fn ($score) => [
                'team' => $score->team,
                'points' => (int) $teamPoints->get((string) $score->team_id, 0),
                'false_starts' => $falseStarts->where('team_id', $score->team_id)->count(),
            ])->sortByDesc('points')->values(),
            'false_start_log' => $falseStarts->map(fn (ReflexPress $press) => [
                'round' => $press->round,
                'nickname' => $press->participant?->nickname,
                'team_id' => $press->team_id,
            ])->values(),
            'history' => $state['history'] ?? [],
        ];
    }

    /** @return array<string, mixed> */
    private function royalSequenceState(MiniGameSession $miniGame, mixed $usage, ?Participant $participant): array
    {
        $state = $miniGame->runtime_state ?? [];
        $current = $usage ? ($state['current'] ?? null) : null;
        $eligible = collect($state['eligible_team_ids'] ?? [])->map(fn (mixed $id) => (int) $id);
        $answers = $usage
            ? RoyalSequenceAnswer::query()->where('mini_game_session_id', $miniGame->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)->with('participant:id,nickname')->get()->keyBy('team_id')
            : collect();
        $displayEnded = $current && now()->gte($current['display_ends_at']);
        $revealed = $current && (now()->gte($current['answer_ends_at']) || ($eligible->isNotEmpty() && $answers->count() >= $eligible->count()));
        $own = $participant ? $answers->get($participant->team_id) : null;

        return [
            'server_now' => now()->format('Y-m-d\TH:i:s.vP'),
            'config' => array_replace_recursive(RoyalSequence::DEFAULT_CONFIG, $state['config'] ?? []),
            'tie_break' => (bool) ($state['tie_break'] ?? false),
            'eligible' => ! $participant || $eligible->contains($participant->team_id),
            'round' => $current ? [
                'length' => $current['length'],
                'display_ms' => $current['display_ms'],
                'answer_seconds' => $current['answer_seconds'],
                'mode' => $current['mode'],
                'palette' => RoyalSequence::palette($current['mode']),
                'countdown_ends_at' => $current['countdown_ends_at'],
                'display_ends_at' => $current['display_ends_at'],
                'answer_ends_at' => $current['answer_ends_at'],
            ] : null,
            // The sequence is only sent while it is being shown, then again once the round is revealed.
            'sequence' => $current && (! $displayEnded || $revealed) ? $current['sequence'] : null,
            'revealed' => (bool) $revealed,
            'team_answer' => $own ? [
                'sequence' => $own->sequence,
                'nickname' => $own->participant?->nickname,
                'correct_positions' => $revealed ? $own->correct_positions : null,
            ] : null,
            'teams' => $miniGame->scores()->with('team:id,name,color')->orderBy('team_id')->get()->map(function ($score) use ($answers, $revealed, $eligible) {
                $answer = $answers->get($score->team_id);

                return [
                    'team' => $score->team,
                    'playing' => $eligible->contains($score->team_id),
                    'answered' => (bool) $answer,
                    'round_correct' => $revealed ? ($answer?->correct_count ?? 0) : null,
                    'round_elapsed_ms' => $revealed ? $answer?->elapsed_ms : null,
                    'total_correct' => (int) $score->correct_answers,
                    'perfect' => (int) $score->tie_break_score,
                    'total_time_ms' => (int) $score->response_time_ms,
                    'points' => (int) $score->score,
                ];
            })->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function royalMinefieldState(MiniGameSession $miniGame, ?Participant $participant): array
    {
        $state = $miniGame->runtime_state ?? [];
        $board = $state['board'] ?? null;
        $activeTeamId = $board ? RoyalMinefield::activeTeamId($board) : null;
        $scores = $miniGame->scores()->with('team:id,name,color')->orderBy('team_id')->get()->keyBy('team_id');

        return [
            'server_now' => now()->format('Y-m-d\TH:i:s.vP'),
            'config' => $state['config'] ?? null,
            'turn_ends_at' => $state['turn_ends_at'] ?? null,
            // Only opened cells leave the server: hidden bombs and values stay secret.
            'board' => $board ? [
                'kind' => $board['kind'],
                'cell_count' => count($board['cells']),
                'bomb_count' => collect($board['cells'])->where('type', 'bomb')->count(),
                'revealed' => (object) $board['revealed'],
                'order' => $board['order'],
                'points' => (object) $board['points'],
                'finished' => $board['finished'],
            ] : null,
            'active_team_id' => $activeTeamId,
            'can_pick' => (bool) ($participant && $participant->is_captain && $participant->team_id === $activeTeamId),
            'is_captain' => (bool) $participant?->is_captain,
            'main_points' => $state['main_points'] ?? null,
            'teams' => $scores->map(fn ($score) => [
                'team' => $score->team,
                'points' => (int) $score->score,
                'cells' => (int) $score->correct_answers,
                'bombs' => (int) $score->error_count,
            ])->sortByDesc('points')->values(),
        ];
    }

    /** @param array<string, mixed> $payload */
    private function describeCardResult(string $key, array $payload): string
    {
        if (isset($payload['failed'])) {
            return 'Sans effet : '.$payload['failed'];
        }
        if (! empty($payload['cancelled_for_team_ids'])) {
            return 'Annulée par une contre-carte.';
        }

        return match (true) {
            array_key_exists('stolen_card_id', $payload) => $payload['stolen_card_id'] ? 'Une carte a été volée.' : 'Bloquée : aucune carte volée.',
            array_key_exists('points_transferred', $payload) => "{$payload['points_transferred']} points transférés.",
            array_key_exists('exchanged', $payload) => 'Les points ont été échangés.',
            array_key_exists('points_gained', $payload) => "+{$payload['points_gained']} points pour l’équipe.",
            array_key_exists('points_lost', $payload) => "{$payload['points_lost']} points perdus.",
            $key === 'red_card' => 'Les points du meilleur joueur visé ne compteront pas pour cette inauguration.',
            $key === 'multiplier_x2' => 'Les points des joueurs de l’équipe seront doublés pour cette inauguration.',
            array_key_exists('stores_transferred', $payload) => "{$payload['stores_transferred']} boutique(s) transférée(s).",
            array_key_exists('distribution_controller_team_id', $payload) => 'La distribution a changé de main.',
            array_key_exists('vetoed_team_id', $payload) => 'Le premier choix de liquidation est refusé.',
            array_key_exists('replacement_team_id', $payload) => 'La première équipe désignée est remplacée.',
            $key === 'royal_spy' => 'Inventaire et points révélés.',
            default => 'Effet activé.',
        };
    }

    /**
     * What a resolved card moved between two teams, for the animated effect: coins, stores, a card, the spy's look,
     * or a shield when a counter card blocked it.
     *
     * @param  array<int, string>  $names
     * @param  array<int, string|null>  $avatars
     * @return array<string, mixed>|null
     */
    private function cardTransfer(GameSession $game, CardActivation $activation, array $names, array $avatars): ?array
    {
        $payload = $activation->effect_payload ?? [];
        $targetId = $activation->target_team_ids[0] ?? null;
        if ($activation->status->value !== 'resolved' || isset($payload['failed']) || ! $targetId) {
            return null;
        }
        $key = $activation->instance->stock->definition->key;
        $blocked = $activation->reactions()->whereIn('reaction_type', ['cancel', 'refuse'])->exists()
            || ! empty($payload['cancelled_for_team_ids']);
        $kind = match (true) {
            $blocked => 'shield',
            in_array($key, ['total_robbery', 'half_and_half', 'royal_tax', 'royal_exchange', 'diverted_points', 'royal_curse'], true) => 'points',
            in_array($key, ['double_heist', 'devils_pact', 'poisoned_gift'], true) => 'stores',
            $key === 'black_market' => 'card',
            $key === 'royal_spy' => 'spy',
            default => 'power',
        };
        $side = fn (int $teamId) => [
            'name' => $names[$teamId] ?? $game->teams()->whereKey($teamId)->value('name') ?? '—',
            'avatar' => $avatars[$teamId] ?? null,
            'color' => $game->teams()->whereKey($teamId)->value('color'),
        ];
        // What is taken goes from the target to the player; a poisoned gift, a spy's look or a blocked card go the other way.
        $towardsTarget = $blocked || in_array($key, ['poisoned_gift', 'royal_spy', 'royal_curse'], true) || $kind === 'power';

        $points = (int) ($payload['points_transferred'] ?? 0);
        $stores = (int) ($payload['stores_transferred'] ?? 0);

        return [
            'kind' => $kind,
            'from' => $side($towardsTarget ? $activation->source_team_id : $targetId),
            'to' => $side($towardsTarget ? $targetId : $activation->source_team_id),
            // What moved, shown above the team that receives it.
            'amount' => match (true) {
                $blocked => 'Bloquée !',
                $points > 0 => "+{$points} pts",
                isset($payload['points_lost']) => '-'.((int) $payload['points_lost']).' pts',
                $stores > 0 => '+'.$stores.' boutique'.($stores > 1 ? 's' : ''),
                $kind === 'card' => '+1 carte',
                default => null,
            },
        ];
    }

    /**
     * What the loser of a liquidation hands over to the winner, announced on the resolution screen before it moves:
     * its points (kept by a Guardian Angel in bankruptcy mode) and its stores, and whether it is eliminated, saved
     * by a Guardian Angel or bankrupt (it stays in the game with nothing).
     *
     * @return array{points: int, stores: int, outcome: string}|null
     */
    /** Players mode: every player of the round, from the best, with the points they brought to their team. */
    private function playerRanking(GameRound $round): array
    {
        $scores = PlayerRoundScore::query()->where('game_round_id', $round->id)
            ->with(['participant:id,nickname,avatar,team_id', 'team:id,name,color'])->get()
            ->sortBy(fn (PlayerRoundScore $score) => [$score->position ?? PHP_INT_MAX, -$score->points, $score->participant_id])->values();

        return [
            'entries' => $scores->map(fn (PlayerRoundScore $score) => [
                'participant_id' => $score->participant_id,
                'nickname' => $score->participant?->nickname,
                'avatar' => $score->participant?->avatar,
                'team' => $score->team,
                'position' => $score->position,
                'points' => $score->points,
                'cancelled' => $score->cancelled,
            ])->all(),
            'teams' => $scores->groupBy('team_id')->map(fn ($own, $teamId) => [
                'team' => $own->first()->team,
                'points' => (int) $own->sum('points'),
            ])->sortByDesc('points')->values()->all(),
        ];
    }

    private function liquidationTransfer(GameSession $game, ?int $loserId, ?LiquidationMatch $match = null): ?array
    {
        $loser = $loserId ? $game->teams()->withCount('stores')->find($loserId) : null;
        if (! $loser) {
            return null;
        }
        // Players mode: the winner's team takes the points the losing player brought in the round.
        if ($match?->first_participant_id) {
            $loserPlayerId = $match->loser_team_id === $match->first_team_id ? $match->first_participant_id : $match->second_participant_id;
            $score = PlayerRoundScore::query()->where('game_round_id', $match->game_round_id)->where('participant_id', $loserPlayerId)->first();
            $points = $match->assets_transferred_at
                ? (int) ($score?->transferred ?? 0)
                : min(max(0, (int) ($score?->points ?? 0) - (int) ($score?->transferred ?? 0)), (int) $loser->points);

            return [
                'points' => $points,
                'stores' => 0,
                'outcome' => 'player',
                'player' => Participant::query()->whereKey($loserPlayerId)->first(['id', 'nickname', 'avatar', 'team_id']),
            ];
        }
        $guardian = TeamCardEffect::query()->where('game_session_id', $game->id)->where('team_id', $loser->id)
            ->where('effect_key', 'guardian_angel')->whereNull('consumed_at')->exists();
        $bankruptcy = (bool) $game->settings?->isBankruptcyMode();

        return [
            'points' => $bankruptcy && $guardian ? 0 : (int) $loser->points,
            'stores' => (int) $loser->stores_count,
            'outcome' => $bankruptcy ? 'bankrupt' : ($guardian ? 'saved' : 'eliminated'),
        ];
    }
}
