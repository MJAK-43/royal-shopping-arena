<?php

namespace App\Domain\Games;

use App\Enums\MiniGameStatus;
use App\Models\Answer;
use App\Models\AuctionResult;
use App\Models\GameContentUsage;
use App\Models\GameRound;
use App\Models\GameSession;
use App\Models\MemoryGameAttempt;
use App\Models\MiniGameContent;
use App\Models\MiniGameSession;
use App\Models\MysteryImageAttempt;
use App\Models\ReflexPress;
use App\Models\RoyalSequenceAnswer;
use App\Models\SecretCodeAttempt;
use App\Models\TeamCardEffect;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class MiniGameEngine
{
    private const CORRECT_POINTS = 100;

    /** Team scores are unsigned: Royal Reflex stores its signed total shifted by this offset. */
    public const REFLEX_SCORE_OFFSET = 100000;

    public const REFLEX_DEFAULT_CONFIG = ['rounds' => 5, 'first_points' => 100, 'second_points' => 50, 'false_start_penalty' => 100];

    public const REFLEX_COUNTDOWN_SECONDS = 3;

    public const REFLEX_WINDOW_SECONDS = 5;

    public const MYSTERY_IMAGES_REVEAL_SECONDS = 5;

    public const ROYAL_DUEL_GAMES = 5;

    public const ROYAL_DUEL_HAND = ['Roi' => 1, 'Citoyen' => 3, 'Esclave' => 1];

    public const ROYAL_DUEL_SECONDS = 15;

    /** Team-against-team duels: the captain of each of the two teams plays for the team. */
    public const CAPTAIN_DUELS = ['rock_paper_scissors', 'royal_duel', 'royal_coin_flip'];

    /** Difficulty of each Images Mystères round: 2 easy, 2 medium, then 1 hard. */
    public const MYSTERY_IMAGES_DIFFICULTIES = [1, 1, 2, 2, 3];

    /** Difficulty of each Suite Éclair round: 2 easy, 2 medium, then 1 hard. */
    public const SEQUENCE_DIFFICULTIES = [1, 1, 2, 2, 3];

    public function __construct(
        private readonly AdjustTeamPoints $points,
        private readonly GameEventRecorder $events,
        private readonly MemoryGameDeck $memoryDecks,
    ) {}

    public function start(GameSession $game): MiniGameSession
    {
        $round = GameRound::query()
            ->where('game_session_id', $game->id)
            ->where('number', $game->current_round)
            ->firstOrFail();

        if ($existing = MiniGameSession::query()->where('game_round_id', $round->id)->first()) {
            return $existing;
        }

        $auction = AuctionResult::query()->where('game_round_id', $round->id)->with('miniGameType')->firstOrFail();
        $availableCount = MiniGameContent::query()
            ->where('mini_game_type_id', $auction->mini_game_type_id)
            ->where('active', true)
            ->whereNotIn('id', GameContentUsage::query()->where('game_session_id', $game->id)->select('mini_game_content_id'))
            ->count();
        $representedTeamCount = $game->teams()->where('status', 'active')->whereHas('participants')->count();
        if (in_array($auction->miniGameType->slug, self::CAPTAIN_DUELS, true) && $representedTeamCount !== 2) {
            throw ValidationException::withMessages(['mini_game' => 'Ce duel nécessite exactement deux équipes représentées.']);
        }
        if ($auction->miniGameType->slug === 'royal_minefield' && ! RoyalMinefield::supports($representedTeamCount)) {
            throw ValidationException::withMessages(['mini_game' => 'Le Champ Miné Royal nécessite entre 2 et 7 équipes représentées.']);
        }
        if ($auction->miniGameType->slug === 'color_war' && ! in_array($representedTeamCount, [2, 4], true)) {
            throw ValidationException::withMessages(['mini_game' => 'La Guerre des Couleurs nécessite exactement deux ou quatre équipes représentées.']);
        }
        $questionCount = match ($auction->miniGameType->slug) {
            'visual_memory', 'extreme_wheel', 'mystery_timer', 'royal_puzzle', 'click_royal' => 1,
            'logic', 'royal_pyramid', 'royal_baccalaureate', 'word_scramble', 'count_words' => 3,
            'rock_paper_scissors' => 5,
            'royal_duel' => 5,
            'royal_number' => 3,
            'royal_coin_flip' => 5,
            'color_war', 'royal_secret_code' => 1,
            'mystery_images' => count(self::MYSTERY_IMAGES_DIFFICULTIES),
            'sequence' => count(self::SEQUENCE_DIFFICULTIES),
            'royal_sequence' => 3,
            'royal_minefield' => 1,
            'royal_reflex' => self::REFLEX_DEFAULT_CONFIG['rounds'],
            default => $round->number === 1 ? 10 : min(3, $availableCount),
        };
        if ($availableCount < $questionCount || $questionCount === 0) {
            throw ValidationException::withMessages(['mini_game' => 'La banque de contenus inédits est insuffisante pour cette manche.']);
        }

        $session = MiniGameSession::query()->create([
            'game_session_id' => $game->id,
            'game_round_id' => $round->id,
            'mini_game_type_id' => $auction->mini_game_type_id,
            'status' => MiniGameStatus::Briefing,
            'question_count' => $questionCount,
            'started_at' => now(),
        ]);

        $game->teams()->whereHas('participants')->where('status', 'active')->each(
            fn ($team) => $session->scores()->create(['team_id' => $team->id]),
        );
        if ($auction->miniGameType->slug === 'royal_number') {
            $participantIds = $game->participants()->whereIn('team_id', $session->scores()->pluck('team_id'))->orderBy('id')->pluck('id');
            $session->update(['runtime_state' => [
                'eligible_participant_ids' => $participantIds->all(),
                'participant_scores' => $participantIds->mapWithKeys(fn (int $id) => [(string) $id => 0])->all(),
                'sudden_death' => false,
            ]]);
        }
        if ($auction->miniGameType->slug === 'color_war') {
            $teamIds = $session->scores()->orderBy('team_id')->pluck('team_id')->values();
            $session->update(['runtime_state' => [
                'assignments' => [
                    'red' => $teamIds->filter(fn (int $id, int $index) => $index % 2 === 0)->values()->all(),
                    'blue' => $teamIds->filter(fn (int $id, int $index) => $index % 2 === 1)->values()->all(),
                ],
                'duration_seconds' => 30,
                'current' => ['red_clicks' => 0, 'blue_clicks' => 0, 'team_clicks' => [], 'participant_clicks' => []],
                'history' => [],
            ]]);
        }
        if ($auction->miniGameType->slug === 'royal_duel') {
            $session->update(['runtime_state' => $this->royalDuelState($game, $session)]);
        }
        if ($auction->miniGameType->slug === 'royal_secret_code') {
            $session->update(['runtime_state' => [
                'eligible_team_ids' => $session->scores()->orderBy('team_id')->pluck('team_id')->all(),
            ]]);
        }
        if ($auction->miniGameType->slug === 'royal_reflex') {
            $teamIds = $session->scores()->orderBy('team_id')->pluck('team_id');
            $session->update(['runtime_state' => [
                'config' => self::REFLEX_DEFAULT_CONFIG,
                'eligible_team_ids' => $teamIds->all(),
                'team_points' => $teamIds->mapWithKeys(fn (int $id) => [(string) $id => 0])->all(),
                'tie_break' => false,
                'current' => null,
                'history' => [],
            ]]);
            $session->scores()->update(['score' => self::REFLEX_SCORE_OFFSET]);
        }
        if ($auction->miniGameType->slug === 'royal_sequence') {
            $session->update(['runtime_state' => [
                'config' => RoyalSequence::DEFAULT_CONFIG,
                'eligible_team_ids' => $session->scores()->orderBy('team_id')->pluck('team_id')->all(),
                'tie_break' => false,
                'current' => null,
            ]]);
        }
        if ($auction->miniGameType->slug === 'royal_minefield') {
            $session->update(['runtime_state' => [
                'config' => [
                    'values' => RoyalMinefield::DEFAULT_VALUES,
                    'turn_seconds' => RoyalMinefield::DEFAULT_TURN_SECONDS,
                    'order' => $session->scores()->orderBy('team_id')->pluck('team_id')->all(),
                ],
                'board' => null,
                'main_points' => null,
                'turn_ends_at' => null,
            ]]);
        }

        $game->update(['phase_deadline_at' => null]);
        $game->phases()->whereNull('completed_at')->latest('id')->firstOrFail()->update(['deadline_at' => null]);
        $this->events->record($game, 'mini_game.briefing_opened', [
            'mini_game_session_id' => $session->id,
            'type' => $session->type()->value('slug'),
            'question_count' => $questionCount,
        ]);

        return $session->fresh('type');
    }

    public function launch(GameSession $game, MiniGameSession $session): MiniGameSession
    {
        if ($session->status !== MiniGameStatus::Briefing) {
            return $session;
        }

        $session->update(['status' => MiniGameStatus::Active, 'started_at' => now()]);
        $this->presentNext($game, $session);
        if ($session->type()->value('slug') === 'visual_memory') {
            $this->memoryDecks->prepare($session->fresh(['gameRound.gameSession']), now());
        }

        return $session->fresh('type');
    }

    /** @return array{complete: bool, position: int} */
    public function resolveCurrentQuestion(GameSession $game): array
    {
        $session = MiniGameSession::query()
            ->where('game_session_id', $game->id)
            ->where('status', MiniGameStatus::Active)
            ->lockForUpdate()
            ->latest('id')
            ->firstOrFail();
        $usage = $session->usages()->whereNull('resolved_at')->with('content')->latest('position')->firstOrFail();
        $isMemory = $session->type()->value('slug') === 'visual_memory';
        $typeSlug = $session->type()->value('slug');
        $correct = $isMemory ? null : $this->canonical($usage->content->correct_answer);
        $auction = AuctionResult::query()->where('game_round_id', $session->game_round_id)->with('advantage')->firstOrFail();
        // Players mode: the cards on the round's points apply to the players' ranking, once the game is over.
        $playersMode = $game->settings()->value('game_mode') === 'players';

        if ($typeSlug === 'rock_paper_scissors') {
            return $this->resolveRockPaperScissors($game, $session, $usage);
        }
        if ($typeSlug === 'royal_duel') {
            return $this->resolveRoyalDuel($game, $session, $usage);
        }
        if ($typeSlug === 'royal_number') {
            return $this->resolveRoyalNumber($game, $session, $usage);
        }
        if ($typeSlug === 'royal_coin_flip') {
            return $this->resolveRoyalCoinFlip($game, $session, $usage);
        }
        if ($typeSlug === 'color_war') {
            return $this->resolveColorWar($game, $session, $usage);
        }
        if ($typeSlug === 'royal_secret_code') {
            return $this->resolveRoyalSecretCode($game, $session, $usage);
        }
        if ($typeSlug === 'mystery_images') {
            return $this->resolveMysteryImages($game, $session, $usage);
        }
        if ($typeSlug === 'royal_reflex') {
            return $this->resolveRoyalReflex($game, $session, $usage);
        }
        if ($typeSlug === 'royal_sequence') {
            return $this->resolveRoyalSequence($game, $session, $usage);
        }
        if ($typeSlug === 'royal_minefield') {
            return $this->resolveRoyalMinefield($game, $session, $usage);
        }

        foreach ($session->scores()->with('team')->lockForUpdate()->get() as $score) {
            if ($isMemory) {
                $attempts = MemoryGameAttempt::query()->where('mini_game_session_id', $session->id)
                    ->where('team_id', $score->team_id)->get();
                $participantCount = max(1, $game->participants()->where('team_id', $score->team_id)->count());
                $pairs = $attempts->sum('matched_pairs') / $participantCount;
                $errors = $attempts->sum('error_count') / $participantCount;
                $elapsed = $attempts->sum(fn (MemoryGameAttempt $attempt) => $attempt->duration_ms
                    ?? max(1, (int) $attempt->started_at->diffInMilliseconds(now()))) / $participantCount;
                $performance = max(0, min(1000, (int) round($pairs * 125 - $errors * 20)));
                $score->update([
                    'score' => $performance,
                    'correct_answers' => (int) round($pairs),
                    'error_count' => (int) round($errors),
                    'response_time_ms' => (int) round($elapsed),
                ]);
                if ($performance > 0) {
                    $this->points->handle(
                        $score->team,
                        $performance,
                        'memory_game_performance',
                        "memory-game:{$session->id}:{$score->team_id}",
                        'mini_game_session',
                        $session->id,
                    );
                }

                continue;
            }
            $answers = Answer::query()
                ->where('mini_game_session_id', $session->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)
                ->where('team_id', $score->team_id)
                ->with('participant')
                ->get();
            if ($typeSlug === 'count_words') {
                $correctCount = (int) data_get($usage->content->correct_answer, 'value', 0);
                $limitMs = ((int) data_get($usage->content->metadata, 'seconds', 45)) * 1000;
                $performances = $answers->map(function (Answer $answer) use ($correctCount, $limitMs, $usage) {
                    $submitted = (int) data_get($answer->answer, 'value', 0);
                    $difference = abs($submitted - $correctCount);
                    $base = match ($difference) {
                        0 => 100, 1 => 70, 2 => 40, 3 => 20, default => 0
                    };
                    $elapsed = max(0, (int) $usage->presented_at->diffInMilliseconds($answer->submitted_at));
                    $speedBonus = $difference === 0 ? max(0, min(50, (int) round(50 * (1 - $elapsed / max(1, $limitMs))))) : 0;

                    return ['points' => $base + $speedBonus, 'exact' => $difference === 0 ? 1 : 0, 'difference' => $difference, 'elapsed' => $elapsed];
                });
                $roundPoints = (int) round($performances->avg('points') ?? 0);
                $score->increment('score', $roundPoints);
                $score->increment('correct_answers', (int) round($performances->avg('exact') ?? 0));
                $score->increment('error_count', (int) round($performances->avg('difference') ?? 0));
                $score->increment('response_time_ms', (int) round($performances->avg('elapsed') ?? 0));
                if ($roundPoints > 0) {
                    $this->points->handle($score->team, $roundPoints, 'count_words_performance', "count-words:{$session->id}:{$usage->id}:{$score->team_id}", 'game_content_usage', $usage->id);
                }

                continue;
            }
            if ($typeSlug === 'mystery_timer') {
                $targetMs = (int) data_get($usage->content->metadata, 'target_ms', data_get($usage->content->correct_answer, 'value', 0));
                $elapsedValues = $answers->map(fn (Answer $answer) => max(0, (int) data_get($answer->answer, 'value', 0)))->sort()->values();
                $elapsed = $elapsedValues->isEmpty() ? $targetMs + 30000 : (int) $elapsedValues->get(intdiv($elapsedValues->count(), 2));
                $difference = abs($elapsed - $targetMs);
                $timerScore = max(0, 1000 - (int) ceil($difference / 100));
                $score->increment('score', $timerScore);
                $score->increment('correct_answers', $difference === 0 ? 1 : 0);
                $score->increment('error_count', $difference);
                $score->increment('response_time_ms', $elapsed);
                if ($timerScore > 0) {
                    $this->points->handle($score->team, $timerScore, 'mystery_timer_precision', "mystery-timer:{$session->id}:{$score->team_id}", 'mini_game_session', $session->id);
                }

                continue;
            }
            if ($typeSlug === 'royal_puzzle') {
                $performance = $answers->map(fn (Answer $answer) => $this->parseMetricPayload((string) data_get($answer->answer, 'value', '')))
                    ->sort(fn (array $left, array $right) => [
                        -($left['complete'] ?? 0),
                        -($left['correct'] ?? 0),
                        $left['elapsed'] ?? PHP_INT_MAX,
                        $left['moves'] ?? PHP_INT_MAX,
                    ] <=> [
                        -($right['complete'] ?? 0),
                        -($right['correct'] ?? 0),
                        $right['elapsed'] ?? PHP_INT_MAX,
                        $right['moves'] ?? PHP_INT_MAX,
                    ])->first() ?? ['complete' => 0, 'correct' => 0, 'elapsed' => 180000, 'moves' => 500];
                $points = ($performance['complete'] ?? 0) === 1
                    ? 1000
                    : (int) round(min(16, $performance['correct'] ?? 0) / 16 * 800);
                $score->update([
                    'score' => $points,
                    'correct_answers' => (int) ($performance['complete'] ?? 0),
                    'error_count' => max(0, 16 - (int) ($performance['correct'] ?? 0)),
                    'moves_count' => max(0, (int) ($performance['moves'] ?? 0)),
                    'response_time_ms' => max(0, (int) ($performance['elapsed'] ?? 180000)),
                ]);
                if ($points > 0) {
                    $this->points->handle($score->team, $points, 'royal_puzzle_performance', "royal-puzzle:{$session->id}:{$score->team_id}", 'mini_game_session', $session->id);
                }

                continue;
            }
            if ($typeSlug === 'click_royal') {
                $clicks = (int) ($answers->map(fn (Answer $answer) => $this->parseMetricPayload((string) data_get($answer->answer, 'value', ''))['clicks'] ?? 0)->max() ?? 0);
                if ($usage->position === 1) {
                    $score->update(['score' => $clicks, 'response_time_ms' => 30000]);
                    if ($clicks > 0) {
                        $this->points->handle($score->team, min(1000, $clicks), 'click_royal_score', "click-royal:{$session->id}:{$score->team_id}", 'mini_game_session', $session->id);
                    }
                } elseif ($answers->isNotEmpty()) {
                    $score->update(['tie_break_score' => $clicks]);
                }

                continue;
            }
            if ($typeSlug === 'word_scramble') {
                $performances = $answers->map(fn (Answer $answer) => $this->parseWordPerformance((string) ($answer->answer['value'] ?? '')));
                $found = (int) round($performances->avg('found') ?? 0);
                $placed = (int) round($performances->avg('placed') ?? 0);
                $errors = (int) round($performances->avg('errors') ?? 0);
                $elapsed = (int) round($performances->avg('elapsed') ?? 0);
                $score->increment('score', $found ? 100 : $placed);
                $score->increment('correct_answers', $found);
                $score->increment('error_count', $errors);
                $score->increment('response_time_ms', $elapsed);
                if ($found) {
                    $award = $session->gameRound->number === 1 ? ($usage->position === 1 ? 334 : 333) : self::CORRECT_POINTS;
                    $this->points->handle(
                        $score->team,
                        $award,
                        'word_scramble_solved',
                        "word-scramble:{$session->id}:{$usage->id}:{$score->team_id}",
                        'game_content_usage',
                        $usage->id,
                    );
                }

                continue;
            }
            if ($typeSlug === 'royal_baccalaureate') {
                $validWords = (int) round($answers->avg(fn (Answer $answer) => $this->baccalaureateScore($answer, $usage->content)) ?? 0);
                $maximum = $session->gameRound->number === 1 ? ($usage->position === 1 ? 334 : 333) : self::CORRECT_POINTS;
                $award = (int) round($maximum * $validWords / 5);
                $responseTime = $answers->isEmpty() ? 0 : (int) round($answers->avg(
                    fn (Answer $answer) => max(0, (int) $usage->presented_at->diffInMilliseconds($answer->submitted_at)),
                ));
                $score->increment('score', $award);
                $score->increment('correct_answers', $validWords);
                $score->increment('response_time_ms', $responseTime);
                if ($award > 0) {
                    $this->points->handle(
                        $score->team,
                        $award,
                        'baccalaureate_performance',
                        "baccalaureate:{$session->id}:{$usage->id}:{$score->team_id}",
                        'game_content_usage',
                        $usage->id,
                    );
                }

                continue;
            }
            if ($typeSlug === 'extreme_wheel') {
                $totals = $answers->map(fn (Answer $answer) => (float) ($answer->answer['value'] ?? 0))->sort()->values();
                $wheelScore = $totals->isEmpty() ? 0 : (int) round($totals->get(intdiv($totals->count(), 2)));
                $wheelScore = max(-10000, min(10000, $wheelScore));
                $responseTime = $answers->isEmpty() ? 0 : (int) round($answers->avg(
                    fn (Answer $answer) => max(0, (int) $usage->presented_at->diffInMilliseconds($answer->submitted_at)),
                ));
                $score->increment('score', $wheelScore);
                $score->increment('correct_answers', 3);
                $score->increment('response_time_ms', $responseTime);
                $pointAward = $session->gameRound->number === 1 ? max(0, min(1000, $wheelScore)) : max(0, $wheelScore);
                if ($pointAward > 0) {
                    $this->points->handle(
                        $score->team,
                        $pointAward,
                        'extreme_wheel_result',
                        "extreme-wheel:{$session->id}:{$score->team_id}",
                        'mini_game_session',
                        $session->id,
                    );
                }

                continue;
            }
            $selected = $this->teamAnswer($answers);
            if ($selected !== null && hash_equals($correct, $selected)) {
                $responseTime = $this->teamResponseTime($answers, $selected, $usage->presented_at);
                $award = in_array($session->type()->value('slug'), ['logic', 'royal_pyramid'], true) && $session->gameRound->number === 1
                    ? ($usage->position === 1 ? 334 : 333)
                    : self::CORRECT_POINTS;
                $multiplier = TeamCardEffect::query()->where('game_session_id', $game->id)->where('team_id', $score->team_id)
                    ->where('effect_key', 'multiplier_x5')->whereNull('consumed_at')->where('expires_after_round', '>=', $game->current_round)->exists();
                if ($multiplier) {
                    $award *= 5;
                }
                $royalAdvantage = TeamCardEffect::query()->where('game_session_id', $game->id)->where('team_id', $score->team_id)
                    ->where('effect_key', 'royal_advantage')->whereNull('consumed_at')->where('expires_after_round', '>=', $game->current_round)->first();
                if ($royalAdvantage && ! $playersMode) {
                    $award += self::CORRECT_POINTS;
                    $royalAdvantage->update(['consumed_at' => now()]);
                }
                $handicap = TeamCardEffect::query()->where('game_session_id', $game->id)->where('team_id', $score->team_id)
                    ->where('effect_key', 'poisoned_gift_handicap')->whereNull('consumed_at')->first();
                if ($handicap) {
                    $award = max(0, $award - (int) ($handicap->payload['points_penalty'] ?? 100));
                    $handicap->update(['consumed_at' => now()]);
                }
                if ($auction->winner_team_id === $score->team_id && $auction->advantage?->key === 'double_score') {
                    $award *= 2;
                }
                if ($session->gameRound->number === 1) {
                    $award = min($award, max(0, 1000 - (int) $score->score));
                }
                $score->increment('score', $award);
                $score->increment('correct_answers');
                $score->increment('response_time_ms', $responseTime);
                $diverted = TeamCardEffect::query()->where('game_session_id', $game->id)->where('team_id', $score->team_id)
                    ->where('effect_key', 'diverted_points')->whereNull('consumed_at')->where('expires_after_round', '>=', $game->current_round)->first();
                if ($diverted && ($targetId = $diverted->payload['target_team_ids'][0] ?? null)) {
                    $target = $game->teams()->lockForUpdate()->find($targetId);
                    $transfer = min($award, (int) ($target?->points ?? 0));
                    if ($transfer > 0) {
                        $this->points->handle($target, -$transfer, 'card_diverted_points', "mini-game:{$session->id}:{$usage->id}:{$score->team_id}:diverted-out");
                        $this->points->handle($score->team, $transfer, 'card_diverted_points', "mini-game:{$session->id}:{$usage->id}:{$score->team_id}:diverted-in");
                    }
                } else {
                    $this->points->handle(
                        $score->team,
                        $award,
                        'mini_game_correct_answer',
                        "mini-game:{$session->id}:{$usage->id}:{$score->team_id}",
                        'game_content_usage',
                        $usage->id,
                    );
                }
            }
        }

        if ($typeSlug === 'click_royal' && $usage->position === 1) {
            $maximum = (int) $session->scores()->max('score');
            if ($session->scores()->where('score', $maximum)->count() > 1) {
                $session->update(['question_count' => 2]);
            }
        }

        $usage->update(['resolved_at' => now()]);
        $complete = $session->current_position >= $session->question_count;

        if ($complete) {
            if ($auction->winner_team_id && $auction->advantage?->key === 'score_bonus') {
                $bonusScore = $session->scores()->where('team_id', $auction->winner_team_id)->first();
                if ($bonusScore) {
                    $bonus = $session->gameRound->number === 1 ? min(200, max(0, 1000 - (int) $bonusScore->score)) : 200;
                    $bonusScore->increment('score', $bonus);
                    $this->points->handle(
                        $bonusScore->team,
                        $bonus,
                        'auction_score_bonus',
                        "auction-score-bonus:{$session->id}",
                        'auction_result',
                        $auction->id,
                    );
                }
            }
            $session->update(['status' => MiniGameStatus::Completed, 'completed_at' => now()]);
            if (! $playersMode) {
                TeamCardEffect::query()->where('game_session_id', $game->id)->whereIn('effect_key', ['multiplier_x5', 'diverted_points'])
                    ->whereNull('consumed_at')->where('expires_after_round', '<=', $game->current_round)->update(['consumed_at' => now()]);
            }
        } else {
            $this->presentNext($game, $session);
        }

        $this->events->record($game, 'mini_game.question_resolved', [
            'mini_game_session_id' => $session->id,
            'position' => $usage->position,
            'complete' => $complete,
        ]);

        return ['complete' => $complete, 'position' => $usage->position];
    }

    private function presentNext(GameSession $game, MiniGameSession $session): void
    {
        $usedInGame = GameContentUsage::query()->where('game_session_id', $game->id)->select('mini_game_content_id');
        $base = MiniGameContent::query()
            ->where('mini_game_type_id', $session->mini_game_type_id)
            ->where('active', true)
            ->whereNotIn('id', $usedInGame);
        if ($session->type()->value('slug') === 'logic') {
            $usedCategories = $session->usages()->with('content:id,metadata')->get()
                ->pluck('content.metadata.logic_category')->filter()->values()->all();
            $base->whereNotNull('metadata->logic_category');
            if ($usedCategories !== []) {
                $base->whereNotIn('metadata->logic_category', $usedCategories);
            }
        }
        if ($session->type()->value('slug') === 'count_words') {
            $base->where('metadata->round', $session->current_position + 1);
        }
        if ($session->type()->value('slug') === 'click_royal') {
            $base->where('metadata->round', $session->current_position + 1);
        }
        if ($session->type()->value('slug') === 'royal_sequence') {
            $base->where('metadata->round', min(3, $session->current_position + 1));
        }
        if ($session->type()->value('slug') === 'mystery_images') {
            $base->where('metadata->round', self::MYSTERY_IMAGES_DIFFICULTIES[min($session->current_position, count(self::MYSTERY_IMAGES_DIFFICULTIES) - 1)]);
        }
        if ($session->type()->value('slug') === 'sequence') {
            $base->where('metadata->round', self::SEQUENCE_DIFFICULTIES[min($session->current_position, count(self::SEQUENCE_DIFFICULTIES) - 1)]);
        }
        $available = $base->withMax('usages', 'id')->get();
        if ($available->isEmpty() && in_array($session->type()->value('slug'), ['mystery_images', 'sequence', 'royal_sequence'], true)) {
            // Every unused puzzle of this difficulty was already played in this game: take any other one.
            $available = MiniGameContent::query()->where('mini_game_type_id', $session->mini_game_type_id)->where('active', true)
                ->whereNotIn('id', $usedInGame)->withMax('usages', 'id')->get();
        }
        if ($available->isEmpty()) {
            throw ValidationException::withMessages(['mini_game' => 'Aucun contenu inédit ne reste pour cette partie.']);
        }
        $oldestUsage = $available->min(fn (MiniGameContent $content) => (int) ($content->usages_max_id ?? 0));
        $rotationPool = $available->filter(fn (MiniGameContent $content) => (int) ($content->usages_max_id ?? 0) === $oldestUsage)->values();
        $content = $rotationPool->get(random_int(0, $rotationPool->count() - 1));
        $position = $session->current_position + 1;
        $session->usages()->create([
            'game_session_id' => $game->id,
            'game_round_id' => $session->game_round_id,
            'mini_game_type_id' => $session->mini_game_type_id,
            'mini_game_content_id' => $content->id,
            'position' => $position,
            'presented_at' => now(),
        ]);
        $session->update(['current_position' => $position]);
        if ($session->type()->value('slug') === 'color_war') {
            $state = $session->runtime_state ?? [];
            $state['current'] = ['red_clicks' => 0, 'blue_clicks' => 0, 'team_clicks' => [], 'participant_clicks' => []];
            $session->update(['runtime_state' => $state]);
        }
        if ($session->type()->value('slug') === 'royal_reflex') {
            $minimum = max(1000, (int) data_get($content->metadata, 'min_delay_ms', 2000));
            $maximum = max($minimum, (int) data_get($content->metadata, 'max_delay_ms', 6000));
            $delay = random_int($minimum, $maximum);
            $state = $session->runtime_state ?? [];
            // Stored with milliseconds: database timestamps such as presented_at are truncated to the second.
            $countdownEndsAt = now()->addSeconds(self::REFLEX_COUNTDOWN_SECONDS);
            $state['current'] = [
                'position' => $position,
                'delay_ms' => $delay,
                'countdown_ends_at' => $countdownEndsAt->format('Y-m-d\TH:i:s.vP'),
                'signal_at' => $countdownEndsAt->copy()->addMilliseconds($delay)->format('Y-m-d\TH:i:s.vP'),
            ];
            $session->update(['runtime_state' => $state]);
        }
        if ($session->type()->value('slug') === 'royal_sequence') {
            $state = $session->runtime_state ?? [];
            $state['current'] = RoyalSequence::present($state['config'] ?? [], $position, now());
            $session->update(['runtime_state' => $state]);
        }
        if ($session->type()->value('slug') === 'royal_minefield') {
            $state = $session->runtime_state ?? [];
            $teamIds = $session->scores()->pluck('team_id')->map(fn (int $id) => (int) $id);
            $order = collect($state['config']['order'] ?? [])->map(fn (mixed $id) => (int) $id)
                ->filter(fn (int $id) => $teamIds->contains($id))->merge($teamIds)->unique()->values()->all();
            $state['board'] = RoyalMinefield::newBoard($order, $state['config']['values'] ?? RoyalMinefield::DEFAULT_VALUES);
            $state['turn_ends_at'] = now()->addSeconds($this->minefieldTurnSeconds($state))->format('Y-m-d\TH:i:s.vP');
            $session->update(['runtime_state' => $state]);
        }

        $deadline = match ($session->type()->value('slug')) {
            'royal_pyramid' => $session->started_at->copy()->addSeconds(180),
            'royal_baccalaureate' => now()->addSeconds(60),
            'extreme_wheel' => now()->addSeconds(180),
            'rock_paper_scissors' => now()->addSeconds(10),
            'royal_duel' => now()->addSeconds(self::ROYAL_DUEL_SECONDS),
            'royal_number' => now()->addSeconds(30),
            'royal_coin_flip' => now()->addSeconds(15),
            'color_war' => now()->addSeconds(3 + (int) data_get($session->runtime_state, 'duration_seconds', 30)),
            'royal_secret_code' => now()->addSeconds(183),
            'royal_sequence' => Carbon::parse($session->runtime_state['current']['answer_ends_at'])->addSeconds(RoyalSequence::REVEAL_SECONDS),
            'royal_minefield' => Carbon::parse($session->runtime_state['turn_ends_at']),
            'mystery_images' => now()->addSeconds((int) data_get($content->metadata, 'seconds', 45) + self::MYSTERY_IMAGES_REVEAL_SECONDS),
            // The deadline uses the longest possible delay so that it never reveals when the signal will fire.
            'royal_reflex' => now()->addSeconds(self::REFLEX_COUNTDOWN_SECONDS + self::REFLEX_WINDOW_SECONDS)
                ->addMilliseconds(max(1000, (int) data_get($content->metadata, 'max_delay_ms', 6000))),
            'word_scramble' => now()->addSeconds(45),
            'count_words' => now()->addSeconds((int) data_get($content->metadata, 'seconds', 45)),
            'mystery_timer' => now()->addMilliseconds((int) data_get($content->metadata, 'target_ms', 30000) + 33000),
            'royal_puzzle' => now()->addSeconds(
                (int) data_get($content->metadata, 'preview_seconds', 5)
                + (int) data_get($content->metadata, 'countdown_seconds', 3)
                + (int) data_get($content->metadata, 'seconds', 180),
            ),
            'click_royal' => now()->addSeconds(
                (int) data_get($content->metadata, 'countdown_seconds', 3)
                + (int) data_get($content->metadata, 'seconds', 30),
            ),
            default => now()->addSeconds($game->settings->question_duration_seconds),
        };
        $game->update(['phase_deadline_at' => $deadline]);
        $game->phases()->whereNull('completed_at')->latest('id')->firstOrFail()->update(['deadline_at' => $deadline]);
    }

    private function teamAnswer(Collection $answers): ?string
    {
        if ($answers->isEmpty()) {
            return null;
        }

        $canonical = $answers->mapWithKeys(fn (Answer $answer) => [$answer->id => $this->canonical($answer->answer)]);
        $counts = array_count_values($canonical->values()->all());
        $maximum = max($counts);
        $leaders = array_keys(array_filter($counts, fn (int $count) => $count === $maximum));
        if (count($leaders) === 1) {
            return $leaders[0];
        }

        $captain = $answers->first(fn (Answer $answer) => $answer->participant?->is_captain);
        $captainAnswer = $captain ? $canonical->get($captain->id) : null;

        return $captainAnswer && in_array($captainAnswer, $leaders, true) ? $captainAnswer : null;
    }

    private function teamResponseTime(Collection $answers, string $selected, mixed $presentedAt): int
    {
        $times = $answers
            ->filter(fn (Answer $answer) => $this->canonical($answer->answer) === $selected)
            ->map(fn (Answer $answer) => max(0, (int) $presentedAt->diffInMilliseconds($answer->submitted_at)))
            ->sort()
            ->values();
        if ($times->isEmpty()) {
            return 0;
        }

        $middle = intdiv($times->count(), 2);

        return $times->count() % 2 === 1
            ? (int) $times->get($middle)
            : (int) round(($times->get($middle - 1) + $times->get($middle)) / 2);
    }

    public function canonical(array $answer): string
    {
        $value = trim((string) ($answer['value'] ?? ''));

        // Prefixing prevents PHP from coercing numeric answer keys ("7") to integers during vote counting.
        return 'value:'.mb_strtolower($value, 'UTF-8');
    }

    public function baccalaureateScore(Answer $answer, MiniGameContent $content): int
    {
        $words = explode('|', (string) ($answer->answer['value'] ?? ''));
        $letter = $this->plainWord((string) data_get($content->metadata, 'letter', ''));
        $categories = data_get($content->metadata, 'categories', []);
        $score = 0;

        foreach ($categories as $index => $category) {
            $word = $this->plainWord($words[$index] ?? '');
            $accepted = array_map(fn (string $value) => $this->plainWord($value), $category['accepted_words'] ?? []);
            if ($word !== '' && str_starts_with($word, $letter) && ($accepted === [] || in_array($word, $accepted, true))) {
                $score++;
            }
        }

        return $score;
    }

    /** Accents, case, spaces and punctuation are ignored: "loreal" matches "L'Oréal". */
    private function plainWord(string $value): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii(trim($value)), 'UTF-8'));
    }

    /** @return array{complete: bool, position: int} */
    private function resolveRockPaperScissors(GameSession $game, MiniGameSession $session, GameContentUsage $usage): array
    {
        $answers = Answer::query()
            ->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)
            ->orderBy('id')
            ->get();
        $first = $answers->get(0);
        $second = $answers->get(1);
        $firstChoice = $first ? $this->canonical($first->answer) : null;
        $secondChoice = $second ? $this->canonical($second->answer) : null;
        $winner = $this->rpsWinner($firstChoice, $secondChoice);

        if (! $first && ! $second) {
            $usage->update(['resolved_at' => now()]);
            $session->update([
                'status' => MiniGameStatus::Completed,
                'completed_at' => now(),
                'question_count' => $usage->position,
            ]);
            $this->events->record($game, 'mini_game.rps_round_resolved', [
                'mini_game_session_id' => $session->id,
                'position' => $usage->position,
                'winner' => 0,
                'complete' => true,
                'reason' => 'double_timeout',
            ]);

            return ['complete' => true, 'position' => $usage->position];
        }

        foreach ($answers as $answer) {
            $session->scores()->where('team_id', $answer->team_id)->increment(
                'response_time_ms',
                max(0, (int) $usage->presented_at->diffInMilliseconds($answer->submitted_at)),
            );
        }
        if ($winner === 1 && $first) {
            $session->scores()->where('team_id', $first->team_id)->increment('score');
            $session->scores()->where('team_id', $first->team_id)->increment('correct_answers');
        } elseif ($winner === 2 && $second) {
            $session->scores()->where('team_id', $second->team_id)->increment('score');
            $session->scores()->where('team_id', $second->team_id)->increment('correct_answers');
        } else {
            $session->increment('question_count');
        }

        $usage->update(['resolved_at' => now()]);
        $winningScore = (int) $session->scores()->max('score');
        $complete = $winningScore >= 3;
        if ($complete) {
            $winnerScore = $session->scores()->with('team')->orderByDesc('score')->orderBy('response_time_ms')->firstOrFail();
            $session->update(['status' => MiniGameStatus::Completed, 'completed_at' => now()]);
            $award = $session->gameRound->number === 1 ? 1000 : 300;
            $this->points->handle(
                $winnerScore->team,
                $award,
                'rock_paper_scissors_victory',
                "rps-victory:{$session->id}",
                'mini_game_session',
                $session->id,
            );
        } else {
            $this->presentNext($game, $session->fresh());
        }
        $this->events->record($game, 'mini_game.rps_round_resolved', [
            'mini_game_session_id' => $session->id,
            'position' => $usage->position,
            'winner' => $winner,
            'complete' => $complete,
        ]);

        return ['complete' => $complete, 'position' => $usage->position];
    }

    /**
     * Royal Duel: 5 games, each played with a full hand (1 Roi, 3 Citoyens, 1 Esclave).
     * A confrontation with different cards wins the game (1 point); identical cards are discarded and
     * the game goes on with the remaining cards; if both hands run out, each team scores 1 point.
     * A captain who plays no card in time loses the game. A tie after 5 games adds a deciding game.
     *
     * @return array{complete: bool, position: int}
     */
    private function resolveRoyalDuel(GameSession $game, MiniGameSession $session, GameContentUsage $usage): array
    {
        $state = $this->royalDuelState($game, $session);
        $answers = Answer::query()
            ->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)
            ->get()
            ->keyBy('participant_id');
        $players = collect($state['players'])->map(fn (mixed $id) => (int) $id)->values();
        $cards = $players->mapWithKeys(fn (int $id) => [$id => $answers->has($id) ? (string) data_get($answers->get($id)->answer, 'value') : null]);
        foreach ($answers as $answer) {
            $session->scores()->where('team_id', $answer->team_id)->increment(
                'response_time_ms',
                max(0, (int) $usage->presented_at->diffInMilliseconds($answer->submitted_at)),
            );
        }

        [$firstId, $secondId] = [$players->get(0), $players->get(1)];
        [$firstCard, $secondCard] = [$cards->get($firstId), $cards->get($secondId)];
        $winnerId = null;
        $gameOver = true;
        if ($firstCard && $secondCard && $firstCard === $secondCard) {
            // Same card: both are discarded and the game continues with the remaining cards.
            foreach ([$firstId, $secondId] as $id) {
                $state['hands'][(string) $id][$firstCard] = max(0, (int) $state['hands'][(string) $id][$firstCard] - 1);
            }
            $gameOver = array_sum($state['hands'][(string) $firstId]) === 0;
            $outcome = $gameOver ? 'draw' : 'tie';
        } elseif ($firstCard && $secondCard) {
            $winnerId = $this->royalDuelWinner('value:'.mb_strtolower($firstCard), 'value:'.mb_strtolower($secondCard)) === 1 ? $firstId : $secondId;
            $outcome = 'win';
        } elseif ($firstCard || $secondCard) {
            // The captain who did not play in time loses the game.
            $winnerId = $firstCard ? $firstId : $secondId;
            $outcome = 'forfeit';
        } else {
            $outcome = 'none';
        }

        $teamOf = $game->participants()->whereIn('id', $players)->pluck('team_id', 'id');
        if ($outcome === 'draw') {
            $session->scores()->whereIn('team_id', $teamOf->values())->increment('score');
        } elseif ($winnerId) {
            $session->scores()->where('team_id', $teamOf->get($winnerId))->increment('score');
            $session->scores()->where('team_id', $teamOf->get($winnerId))->increment('correct_answers');
        }

        $state['history'][] = [
            'game' => $state['game'],
            'confrontation' => $state['confrontation'],
            'cards' => $cards->all(),
            'outcome' => $outcome,
            'winner_participant_id' => $winnerId,
        ];
        $complete = false;
        if ($gameOver) {
            $points = $session->scores()->pluck('score');
            $complete = $state['game'] >= self::ROYAL_DUEL_GAMES && $points->unique()->count() > 1;
            $state['game']++;
            $state['confrontation'] = 1;
            $state['hands'] = $players->mapWithKeys(fn (int $id) => [(string) $id => self::ROYAL_DUEL_HAND])->all();
        } else {
            $state['confrontation']++;
        }
        $session->update(['runtime_state' => $state]);
        $usage->update(['resolved_at' => now()]);

        if ($complete) {
            $winnerScore = $session->scores()->with('team')->orderByDesc('score')->orderBy('response_time_ms')->firstOrFail();
            $session->update(['status' => MiniGameStatus::Completed, 'completed_at' => now()]);
            $this->points->handle(
                $winnerScore->team,
                $session->gameRound->number === 1 ? 1000 : 300,
                'royal_duel_victory',
                "royal-duel-victory:{$session->id}",
                'mini_game_session',
                $session->id,
            );
        } else {
            if ($usage->position >= $session->question_count) {
                $session->increment('question_count');
            }
            $this->presentNext($game, $session->fresh());
        }

        $this->events->record($game, 'mini_game.royal_duel_round_resolved', [
            'mini_game_session_id' => $session->id,
            'position' => $usage->position,
            'outcome' => $outcome,
            'winner_participant_id' => $winnerId,
            'complete' => $complete,
        ]);

        return ['complete' => $complete, 'position' => $usage->position];
    }

    /** @return array{players: list<int>, game: int, confrontation: int, hands: array<string, array<string, int>>, history: list<array<string, mixed>>} */
    public function royalDuelState(GameSession $game, MiniGameSession $session): array
    {
        $state = $session->runtime_state ?? [];
        if (! isset($state['players'])) {
            $players = $game->participants()->whereIn('team_id', $session->scores()->pluck('team_id'))
                ->where('is_captain', true)->orderBy('id')->pluck('id')->all();
            $state = [
                'players' => $players,
                'game' => 1,
                'confrontation' => 1,
                'hands' => collect($players)->mapWithKeys(fn (int $id) => [(string) $id => self::ROYAL_DUEL_HAND])->all(),
                'history' => [],
            ];
        }

        return $state;
    }

    /** @return array{complete: bool, position: int} */
    private function resolveRoyalNumber(GameSession $game, MiniGameSession $session, GameContentUsage $usage): array
    {
        $state = $session->runtime_state ?? [];
        $participantScores = collect($state['participant_scores'] ?? [])->mapWithKeys(
            fn (mixed $score, string|int $id) => [(string) $id => (int) $score],
        );
        $eligibleIds = collect($state['eligible_participant_ids'] ?? [])->map(fn (mixed $id) => (int) $id)->values();
        if ($eligibleIds->isEmpty()) {
            $eligibleIds = $game->participants()->whereIn('team_id', $session->scores()->pluck('team_id'))->pluck('id');
        }
        foreach ($eligibleIds as $participantId) {
            $participantScores->put((string) $participantId, (int) $participantScores->get((string) $participantId, 0));
        }

        $target = (int) data_get($usage->content->correct_answer, 'value', 0);
        $answers = Answer::query()
            ->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)
            ->whereIn('participant_id', $eligibleIds)
            ->with('participant:id,nickname,avatar,team_id')
            ->get();
        $distances = $answers->mapWithKeys(fn (Answer $answer) => [
            $answer->participant_id => abs((int) data_get($answer->answer, 'value', 0) - $target),
        ]);
        $nearestIds = $distances->isEmpty()
            ? $eligibleIds
            : $distances->filter(fn (int $distance) => $distance === $distances->min())->keys()->map(fn (mixed $id) => (int) $id)->values();

        if ($usage->position <= 3) {
            foreach ($nearestIds as $participantId) {
                if ($distances->has($participantId)) {
                    $participantScores->put((string) $participantId, (int) $participantScores->get((string) $participantId, 0) + 1);
                }
            }
        }

        foreach ($session->scores()->get() as $teamScore) {
            $teamParticipantIds = $game->participants()->where('team_id', $teamScore->team_id)->pluck('id')->map(fn (int $id) => (string) $id);
            $best = (int) $teamParticipantIds->map(fn (string $id) => $participantScores->get($id, 0))->max();
            $elapsed = $answers->where('team_id', $teamScore->team_id)
                ->sum(fn (Answer $answer) => max(0, (int) $usage->presented_at->diffInMilliseconds($answer->submitted_at)));
            $teamScore->update([
                'score' => $best,
                'correct_answers' => $best,
                'response_time_ms' => (int) $teamScore->response_time_ms + $elapsed,
            ]);
        }

        $complete = false;
        $winnerParticipantId = null;
        if ($usage->position < 3) {
            $nextEligibleIds = $eligibleIds;
        } elseif ($usage->position === 3) {
            $maximum = (int) $participantScores->max();
            $nextEligibleIds = $participantScores->filter(fn (int $score) => $score === $maximum)->keys()->map(fn (string $id) => (int) $id)->values();
            $complete = $nextEligibleIds->count() === 1;
        } else {
            $nextEligibleIds = $nearestIds;
            $complete = $distances->isNotEmpty() && $nextEligibleIds->count() === 1;
        }
        if ($complete) {
            $winnerParticipantId = (int) $nextEligibleIds->first();
        }

        $state = [
            'eligible_participant_ids' => $nextEligibleIds->all(),
            'participant_scores' => $participantScores->all(),
            'sudden_death' => $usage->position >= 3 && ! $complete,
            'winner_participant_id' => $winnerParticipantId,
        ];
        $usage->update(['resolved_at' => now()]);
        $session->update(['runtime_state' => $state]);

        if ($complete) {
            $winner = $game->participants()->findOrFail($winnerParticipantId);
            $winnerScore = $session->scores()->where('team_id', $winner->team_id)->firstOrFail();
            $winnerScore->update(['score' => max(1, (int) $winnerScore->score)]);
            $session->update(['status' => MiniGameStatus::Completed, 'completed_at' => now()]);
            $this->points->handle(
                $winner->team,
                $session->gameRound->number === 1 ? 1000 : 300,
                'royal_number_victory',
                "royal-number-victory:{$session->id}",
                'mini_game_session',
                $session->id,
            );
        } else {
            if ($usage->position >= $session->question_count) {
                $session->increment('question_count');
            }
            $this->presentNext($game, $session->fresh());
        }

        $this->events->record($game, 'mini_game.royal_number_round_resolved', [
            'mini_game_session_id' => $session->id,
            'position' => $usage->position,
            'target' => $target,
            'nearest_participant_ids' => $nearestIds->all(),
            'complete' => $complete,
        ]);

        return ['complete' => $complete, 'position' => $usage->position];
    }

    /** @return array{complete: bool, position: int} */
    private function resolveRoyalCoinFlip(GameSession $game, MiniGameSession $session, GameContentUsage $usage): array
    {
        $result = (string) data_get($usage->content->correct_answer, 'value', '');
        $answers = Answer::query()
            ->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)
            ->orderBy('id')
            ->get();
        $correctAnswers = $answers->filter(fn (Answer $answer) => (string) data_get($answer->answer, 'value', '') === $result);

        foreach ($answers as $answer) {
            $session->scores()->where('team_id', $answer->team_id)->increment(
                'response_time_ms',
                max(0, (int) $usage->presented_at->diffInMilliseconds($answer->submitted_at)),
            );
        }
        foreach ($correctAnswers as $answer) {
            $session->scores()->where('team_id', $answer->team_id)->increment('score');
            $session->scores()->where('team_id', $answer->team_id)->increment('correct_answers');
        }

        $usage->update(['resolved_at' => now()]);
        $scores = $session->scores()->get();
        $complete = false;
        if ($usage->position === 5) {
            $complete = $scores->pluck('score')->unique()->count() > 1;
        } elseif ($usage->position > 5) {
            $complete = $correctAnswers->pluck('participant_id')->unique()->count() === 1;
        }

        if ($complete) {
            $winnerScore = $session->scores()->with('team')->orderByDesc('score')->orderBy('response_time_ms')->firstOrFail();
            if ($usage->position > 5) {
                $winnerAnswer = $correctAnswers->first();
                $winnerScore = $session->scores()->with('team')->where('team_id', $winnerAnswer->team_id)->firstOrFail();
            }
            $session->update(['status' => MiniGameStatus::Completed, 'completed_at' => now()]);
            $this->points->handle(
                $winnerScore->team,
                $session->gameRound->number === 1 ? 1000 : 300,
                'royal_coin_flip_victory',
                "royal-coin-flip-victory:{$session->id}",
                'mini_game_session',
                $session->id,
            );
        } else {
            if ($usage->position >= $session->question_count) {
                $session->increment('question_count');
            }
            $this->presentNext($game, $session->fresh());
        }

        $this->events->record($game, 'mini_game.royal_coin_flip_round_resolved', [
            'mini_game_session_id' => $session->id,
            'position' => $usage->position,
            'result' => $result,
            'correct_participant_ids' => $correctAnswers->pluck('participant_id')->all(),
            'complete' => $complete,
        ]);

        return ['complete' => $complete, 'position' => $usage->position];
    }

    /** @return array{complete: bool, position: int} */
    private function resolveColorWar(GameSession $game, MiniGameSession $session, GameContentUsage $usage): array
    {
        $state = $session->runtime_state ?? [];
        $current = $state['current'] ?? [];
        $red = (int) ($current['red_clicks'] ?? 0);
        $blue = (int) ($current['blue_clicks'] ?? 0);
        $teamClicks = collect($current['team_clicks'] ?? []);
        $usage->update(['resolved_at' => now()]);

        $state['history'][] = [
            'position' => $usage->position,
            'red_clicks' => $red,
            'blue_clicks' => $blue,
            'winner' => $red === $blue ? null : ($red > $blue ? 'red' : 'blue'),
        ];
        $session->update(['runtime_state' => $state]);

        if ($red === $blue) {
            $session->increment('question_count');
            $this->presentNext($game, $session->fresh());
            $this->events->record($game, 'mini_game.color_war_tied', [
                'mini_game_session_id' => $session->id,
                'position' => $usage->position,
                'clicks' => $red,
            ]);

            return ['complete' => false, 'position' => $usage->position];
        }

        $winningColor = $red > $blue ? 'red' : 'blue';
        $winningTeamIds = collect(data_get($state, "assignments.{$winningColor}", []))->map(fn (mixed $id) => (int) $id);
        foreach ($session->scores()->get() as $score) {
            $clicks = (int) $teamClicks->get((string) $score->team_id, $teamClicks->get($score->team_id, 0));
            $score->update([
                'score' => ($winningTeamIds->contains($score->team_id) ? 100000 : 0) + $clicks,
                'correct_answers' => $clicks,
            ]);
        }

        $winnerScore = $session->scores()->with('team')->whereIn('team_id', $winningTeamIds)
            ->orderByDesc('correct_answers')->orderBy('id')->firstOrFail();
        $session->update(['status' => MiniGameStatus::Completed, 'completed_at' => now()]);
        $this->points->handle(
            $winnerScore->team,
            $session->gameRound->number === 1 ? 1000 : 300,
            'color_war_victory',
            "color-war-victory:{$session->id}",
            'mini_game_session',
            $session->id,
        );
        $this->events->record($game, 'mini_game.color_war_resolved', [
            'mini_game_session_id' => $session->id,
            'position' => $usage->position,
            'winning_color' => $winningColor,
            'red_clicks' => $red,
            'blue_clicks' => $blue,
            'winner_team_id' => $winnerScore->team_id,
        ]);

        return ['complete' => true, 'position' => $usage->position];
    }

    /** @return array{complete: bool, position: int} */
    private function resolveRoyalSecretCode(GameSession $game, MiniGameSession $session, GameContentUsage $usage): array
    {
        $eligibleTeamIds = collect($session->runtime_state['eligible_team_ids'] ?? $session->scores()->pluck('team_id')->all());
        foreach ($session->scores()->with('team')->get() as $score) {
            $attempts = SecretCodeAttempt::query()
                ->where('mini_game_session_id', $session->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)
                ->where('team_id', $score->team_id)
                ->orderByDesc('completed')->orderByDesc('correct_count')->orderBy('elapsed_ms')->get();
            $best = $attempts->first();
            $completed = (bool) $best?->completed;
            $correct = (int) ($best?->correct_count ?? 0);
            $score->update([
                'score' => $completed ? 1000 : $correct * 100,
                'correct_answers' => $correct,
                'error_count' => $attempts->count(),
                'response_time_ms' => (int) ($best?->elapsed_ms ?? 180000),
            ]);
        }

        $usage->update(['resolved_at' => now()]);
        $winnerScore = $session->scores()->with('team')->whereIn('team_id', $eligibleTeamIds)
            ->orderByDesc('score')->orderBy('response_time_ms')->orderBy('id')->firstOrFail();
        $session->update(['status' => MiniGameStatus::Completed, 'completed_at' => now()]);
        $this->points->handle(
            $winnerScore->team,
            $session->gameRound->number === 1 ? 1000 : 300,
            'royal_secret_code_victory',
            "royal-secret-code-victory:{$session->id}",
            'mini_game_session',
            $session->id,
        );
        $this->events->record($game, 'mini_game.royal_secret_code_resolved', [
            'mini_game_session_id' => $session->id,
            'position' => $usage->position,
            'winner_team_id' => $winnerScore->team_id,
        ]);

        return ['complete' => true, 'position' => $usage->position];
    }

    /** @return array{complete: bool, position: int} */
    private function resolveMysteryImages(GameSession $game, MiniGameSession $session, GameContentUsage $usage): array
    {
        // A first-round inauguration shares 1000 points across all rounds; later rounds pay 100 per word.
        $count = max(1, (int) $session->question_count);
        $award = $session->gameRound->number === 1 ? intdiv(1000, $count) + ($usage->position === 1 ? 1000 % $count : 0) : self::CORRECT_POINTS;
        foreach ($session->scores()->with('team')->get() as $score) {
            $attempts = MysteryImageAttempt::query()
                ->where('mini_game_session_id', $session->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)
                ->where('team_id', $score->team_id)
                ->get();
            $found = $attempts->firstWhere('is_correct', true);
            $score->increment('error_count', $attempts->where('is_correct', false)->count());
            if (! $found) {
                continue;
            }
            $score->increment('correct_answers');
            $score->increment('score', $award);
            $score->increment('response_time_ms', (int) $found->elapsed_ms);
            $this->points->handle(
                $score->team,
                $award,
                'mystery_images_found',
                "mystery-images:{$session->id}:{$usage->id}:{$score->team_id}",
                'game_content_usage',
                $usage->id,
            );
        }

        $usage->update(['resolved_at' => now()]);
        $complete = $usage->position >= $session->question_count;
        if ($complete) {
            $session->update(['status' => MiniGameStatus::Completed, 'completed_at' => now()]);
        } else {
            $this->presentNext($game, $session->fresh());
        }
        $this->events->record($game, 'mini_game.mystery_images_round_resolved', [
            'mini_game_session_id' => $session->id,
            'position' => $usage->position,
            'complete' => $complete,
        ]);

        return ['complete' => $complete, 'position' => $usage->position];
    }

    /** @return array{complete: bool, position: int} */
    private function resolveRoyalReflex(GameSession $game, MiniGameSession $session, GameContentUsage $usage): array
    {
        $state = $session->runtime_state ?? [];
        $config = array_merge(self::REFLEX_DEFAULT_CONFIG, $state['config'] ?? []);
        $teamPoints = collect($state['team_points'] ?? [])->mapWithKeys(fn (mixed $points, string|int $id) => [(string) $id => (int) $points]);
        $presses = ReflexPress::query()
            ->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)
            ->with('participant:id,nickname')
            ->get();
        $valid = $presses->where('false_start', false)->sortBy([['reaction_ms', 'asc'], ['id', 'asc']])->values();
        $rankPoints = [1 => (int) $config['first_points'], 2 => (int) $config['second_points']];

        foreach ($valid as $index => $press) {
            $rank = $index + 1;
            $press->update(['rank' => $rank, 'points' => $rankPoints[$rank] ?? 0]);
        }
        foreach ($presses->where('false_start', true) as $press) {
            $press->update(['points' => -abs((int) $config['false_start_penalty'])]);
        }
        foreach ($presses as $press) {
            $teamPoints->put((string) $press->team_id, (int) $teamPoints->get((string) $press->team_id, 0) + (int) $press->points);
        }

        foreach ($session->scores()->get() as $score) {
            $teamPresses = $presses->where('team_id', $score->team_id);
            $best = $teamPresses->where('false_start', false)->min('reaction_ms');
            $score->update([
                'score' => max(0, self::REFLEX_SCORE_OFFSET + (int) $teamPoints->get((string) $score->team_id, 0)),
                'correct_answers' => (int) $score->correct_answers + $teamPresses->where('rank', 1)->count(),
                'error_count' => (int) $score->error_count + $teamPresses->where('false_start', true)->count(),
                'response_time_ms' => (int) $score->response_time_ms + (int) ($best ?? 0),
            ]);
        }

        $fastest = $valid->first();
        $state['team_points'] = $teamPoints->all();
        $state['history'][] = [
            'position' => $usage->position,
            'fastest_participant_id' => $fastest?->participant_id,
            'fastest_nickname' => $fastest?->participant?->nickname,
            'fastest_team_id' => $fastest?->team_id,
            'reaction_ms' => $fastest?->reaction_ms,
            'false_starts' => $presses->where('false_start', true)->count(),
        ];
        $state['current'] = null;
        $usage->update(['resolved_at' => now()]);

        $complete = false;
        $winnerTeamId = null;
        if ($usage->position >= $session->question_count) {
            $eligible = collect($state['eligible_team_ids'] ?? $session->scores()->pluck('team_id')->all())->map(fn (mixed $id) => (int) $id);
            $best = $eligible->map(fn (int $id) => (int) $teamPoints->get((string) $id, 0))->max();
            $leaders = $eligible->filter(fn (int $id) => (int) $teamPoints->get((string) $id, 0) === $best)->values();
            if ($leaders->count() === 1) {
                $complete = true;
                $winnerTeamId = $leaders->first();
            } else {
                // Sudden death: one extra round reserved to the tied teams until a single leader remains.
                $state['eligible_team_ids'] = $leaders->all();
                $state['tie_break'] = true;
                $session->increment('question_count');
            }
        }
        $session->update(['runtime_state' => $state]);

        if ($complete) {
            $winnerScore = $session->scores()->with('team')->where('team_id', $winnerTeamId)->firstOrFail();
            $session->update(['status' => MiniGameStatus::Completed, 'completed_at' => now()]);
            $this->points->handle(
                $winnerScore->team,
                $session->gameRound->number === 1 ? 1000 : 300,
                'royal_reflex_victory',
                "royal-reflex-victory:{$session->id}",
                'mini_game_session',
                $session->id,
            );
        } else {
            $this->presentNext($game, $session->fresh());
        }

        $this->events->record($game, 'mini_game.royal_reflex_round_resolved', [
            'mini_game_session_id' => $session->id,
            'position' => $usage->position,
            'fastest_participant_id' => $fastest?->participant_id,
            'false_starts' => $presses->where('false_start', true)->pluck('participant_id')->all(),
            'complete' => $complete,
        ]);

        return ['complete' => $complete, 'position' => $usage->position];
    }

    /** @return array{complete: bool, position: int} */
    private function resolveRoyalSequence(GameSession $game, MiniGameSession $session, GameContentUsage $usage): array
    {
        $state = $session->runtime_state ?? [];
        $current = $state['current'] ?? [];
        $eligible = collect($state['eligible_team_ids'] ?? [])->map(fn (mixed $id) => (int) $id);
        $answers = RoyalSequenceAnswer::query()->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)->get()->keyBy('team_id');
        $maxElapsed = (int) ($current['answer_seconds'] ?? 30) * 1000;
        $tieBreak = (bool) ($state['tie_break'] ?? false);
        $round = [];

        foreach ($session->scores()->whereIn('team_id', $eligible)->get() as $score) {
            $answer = $answers->get($score->team_id);
            $correct = (int) ($answer?->correct_count ?? 0);
            // A missing answer costs the whole answer window, so silence never beats a slow attempt.
            $elapsed = (int) ($answer?->elapsed_ms ?? $maxElapsed);
            $round[$score->team_id] = ['correct' => $correct, 'elapsed' => $elapsed];
            if (! $tieBreak) {
                $score->update([
                    'score' => (int) $score->score + $correct * RoyalSequence::POINTS_PER_ITEM,
                    'correct_answers' => (int) $score->correct_answers + $correct,
                    'tie_break_score' => (int) $score->tie_break_score + ($answer?->perfect ? 1 : 0),
                    'response_time_ms' => (int) $score->response_time_ms + $elapsed,
                ]);
            }
        }
        $usage->update(['resolved_at' => now()]);

        $winnerTeamId = null;
        $needsTieBreak = false;
        if ($tieBreak) {
            // Tie-break round: most exact positions, then the fastest answer.
            $best = collect($round)->sortBy([['correct', 'desc'], ['elapsed', 'asc']])->first();
            $leaders = collect($round)->filter(fn (array $entry) => $entry === $best)->keys();
            $leaders->count() === 1 ? $winnerTeamId = (int) $leaders->first() : $needsTieBreak = true;
        } elseif ($usage->position >= $session->question_count) {
            $scores = $session->scores()->whereIn('team_id', $eligible)->get();
            $leaders = $scores->filter(fn ($score) => [$score->correct_answers, $score->tie_break_score, -$score->response_time_ms]
                === $scores->map(fn ($entry) => [$entry->correct_answers, $entry->tie_break_score, -$entry->response_time_ms])->max())
                ->pluck('team_id');
            $leaders->count() === 1 ? $winnerTeamId = (int) $leaders->first() : $needsTieBreak = true;
        }

        $state['history'][] = ['position' => $usage->position, 'tie_break' => $tieBreak, 'results' => $round];
        if ($needsTieBreak) {
            $state['eligible_team_ids'] = $leaders->map(fn (mixed $id) => (int) $id)->values()->all();
            $state['tie_break'] = true;
            $session->increment('question_count');
        }
        $session->update(['runtime_state' => $state]);

        if ($winnerTeamId) {
            $winnerScore = $session->scores()->with('team')->where('team_id', $winnerTeamId)->firstOrFail();
            if ($tieBreak) {
                $winnerScore->increment('moves_count');
            }
            $session->update(['status' => MiniGameStatus::Completed, 'completed_at' => now()]);
            $this->points->handle(
                $winnerScore->team,
                $session->gameRound->number === 1 ? 1000 : 300,
                'royal_sequence_victory',
                "royal-sequence-victory:{$session->id}",
                'mini_game_session',
                $session->id,
            );
        } else {
            $this->presentNext($game, $session->fresh());
        }
        $this->events->record($game, 'mini_game.royal_sequence_round_resolved', [
            'mini_game_session_id' => $session->id,
            'position' => $usage->position,
            'tie_break' => $tieBreak,
            'complete' => (bool) $winnerTeamId,
        ]);

        return ['complete' => (bool) $winnerTeamId, 'position' => $usage->position];
    }

    /**
     * Opens a minefield cell for the active team, syncs the scoreboard and schedules the next turn.
     *
     * @return array<string, mixed> the revealed cell
     */
    public function openMinefieldCell(GameSession $game, MiniGameSession $session, int $index, ?string $nickname, bool $automatic): array
    {
        $state = $session->runtime_state ?? [];
        [$board, $revealed] = RoyalMinefield::open($state['board'], $index, $nickname, $automatic);
        $state['board'] = $board;
        $deadline = $board['finished']
            ? now()->addSeconds(RoyalMinefield::REVEAL_SECONDS)
            : now()->addSeconds($this->minefieldTurnSeconds($state));
        $state['turn_ends_at'] = $board['finished'] ? null : $deadline->format('Y-m-d\TH:i:s.vP');
        $session->update(['runtime_state' => $state]);

        $score = $session->scores()->where('team_id', $revealed['team_id'])->firstOrFail();
        $score->update([
            'score' => $board['kind'] === 'main' ? (int) $revealed['points_after'] : (int) $score->score,
            'correct_answers' => (int) $score->correct_answers + 1,
            'error_count' => (int) $score->error_count + ($revealed['type'] === 'bomb' ? 1 : 0),
        ]);
        $game->update(['phase_deadline_at' => $deadline]);
        $game->phases()->whereNull('completed_at')->latest('id')->first()?->update(['deadline_at' => $deadline]);
        $this->events->record($game, 'mini_game.royal_minefield_cell_opened', [
            'mini_game_session_id' => $session->id,
            'cell' => $index,
            'board' => $board['kind'],
        ] + $revealed);

        return $revealed;
    }

    /** @return array{complete: bool, position: int} */
    private function resolveRoyalMinefield(GameSession $game, MiniGameSession $session, GameContentUsage $usage): array
    {
        $state = $session->runtime_state ?? [];
        $board = $state['board'];
        if (! $board['finished']) {
            // The active team ran out of time: the server opens a random cell on its behalf.
            $hidden = RoyalMinefield::hiddenCells($board);
            $this->openMinefieldCell($game, $session, $hidden[random_int(0, count($hidden) - 1)], null, true);

            return ['complete' => false, 'position' => $usage->position];
        }

        $leaders = RoyalMinefield::leaders($board);
        if ($board['kind'] === 'main') {
            $state['main_points'] = $board['points'];
        }
        if ($board['kind'] === 'tiebreak') {
            // Each survived tie-break board ranks a team above those eliminated earlier.
            $session->scores()->whereIn('team_id', $leaders)->increment('tie_break_score');
        }
        if (count($leaders) > 1) {
            $state['board'] = RoyalMinefield::newBoard($leaders, $state['config']['values'] ?? RoyalMinefield::DEFAULT_VALUES, 'tiebreak');
            $deadline = now()->addSeconds($this->minefieldTurnSeconds($state));
            $state['turn_ends_at'] = $deadline->format('Y-m-d\TH:i:s.vP');
            $session->update(['runtime_state' => $state]);
            $game->update(['phase_deadline_at' => $deadline]);
            $game->phases()->whereNull('completed_at')->latest('id')->first()?->update(['deadline_at' => $deadline]);
            $this->events->record($game, 'mini_game.royal_minefield_tie_break', [
                'mini_game_session_id' => $session->id,
                'team_ids' => $leaders,
            ]);

            return ['complete' => false, 'position' => $usage->position];
        }

        $session->update(['runtime_state' => $state]);
        $usage->update(['resolved_at' => now()]);
        $winnerScore = $session->scores()->with('team')->where('team_id', $leaders[0])->firstOrFail();
        $session->update(['status' => MiniGameStatus::Completed, 'completed_at' => now()]);
        $this->points->handle(
            $winnerScore->team,
            $session->gameRound->number === 1 ? 1000 : 300,
            'royal_minefield_victory',
            "royal-minefield-victory:{$session->id}",
            'mini_game_session',
            $session->id,
        );
        $this->events->record($game, 'mini_game.royal_minefield_resolved', [
            'mini_game_session_id' => $session->id,
            'winner_team_id' => $leaders[0],
        ]);

        return ['complete' => true, 'position' => $usage->position];
    }

    private function minefieldTurnSeconds(array $state): int
    {
        return max(5, (int) data_get($state, 'config.turn_seconds', RoyalMinefield::DEFAULT_TURN_SECONDS));
    }


    /** @return array{found: int, placed: int, errors: int, elapsed: int} */
    public function parseWordPerformance(string $value): array
    {
        $parts = [];
        foreach (explode(';', $value) as $part) {
            [$key, $number] = array_pad(explode(':', $part, 2), 2, 0);
            $parts[$key] = (int) $number;
        }

        return [
            'found' => min(1, max(0, $parts['found'] ?? 0)),
            'placed' => max(0, $parts['placed'] ?? 0),
            'errors' => max(0, $parts['errors'] ?? 0),
            'elapsed' => max(0, $parts['elapsed'] ?? 0),
        ];
    }

    /** @return array<string, int> */
    public function parseMetricPayload(string $value): array
    {
        $metrics = [];
        foreach (explode(';', $value) as $part) {
            [$key, $number] = array_pad(explode(':', $part, 2), 2, 0);
            $metrics[$key] = max(0, (int) $number);
        }

        return $metrics;
    }

    private function rpsWinner(?string $first, ?string $second): int
    {
        if (! $first && ! $second) {
            return 0;
        }
        if (! $first) {
            return 2;
        }
        if (! $second) {
            return 1;
        }
        if ($first === $second) {
            return 0;
        }
        $wins = ['value:pierre' => 'value:ciseaux', 'value:feuille' => 'value:pierre', 'value:ciseaux' => 'value:feuille'];

        return ($wins[$first] ?? null) === $second ? 1 : 2;
    }

    private function royalDuelWinner(?string $first, ?string $second): int
    {
        if (! $first && ! $second) {
            return 0;
        }
        if (! $first) {
            return 2;
        }
        if (! $second) {
            return 1;
        }
        if ($first === $second) {
            return 0;
        }

        $wins = ['value:roi' => 'value:citoyen', 'value:citoyen' => 'value:esclave', 'value:esclave' => 'value:roi'];

        return ($wins[$first] ?? null) === $second ? 1 : 2;
    }
}
