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
use App\Models\TeamCardEffect;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class MiniGameEngine
{
    private const CORRECT_POINTS = 100;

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
        $questionCount = match ($auction->miniGameType->slug) {
            'visual_memory', 'extreme_wheel' => 1,
            'logic', 'royal_pyramid', 'royal_baccalaureate' => 3,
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
                if ($royalAdvantage) {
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
            TeamCardEffect::query()->where('game_session_id', $game->id)->whereIn('effect_key', ['multiplier_x5', 'diverted_points'])
                ->whereNull('consumed_at')->where('expires_after_round', '<=', $game->current_round)->update(['consumed_at' => now()]);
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
        $recentAcrossGames = GameContentUsage::query()->latest('id')->limit(120)->pluck('mini_game_content_id');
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
        $available = (clone $base)->whereNotIn('id', $recentAcrossGames)->get();
        if ($available->isEmpty()) {
            $available = $base->get();
        }
        if ($available->isEmpty()) {
            throw ValidationException::withMessages(['mini_game' => 'Aucun contenu inédit ne reste pour cette partie.']);
        }

        $content = $available->values()->get(random_int(0, $available->count() - 1));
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

        $deadline = match ($session->type()->value('slug')) {
            'royal_pyramid' => $session->started_at->copy()->addSeconds(180),
            'royal_baccalaureate' => now()->addSeconds(60),
            'extreme_wheel' => now()->addSeconds(180),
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

    private function canonical(array $answer): string
    {
        $value = trim((string) ($answer['value'] ?? ''));

        // Prefixing prevents PHP from coercing numeric answer keys ("7") to integers during vote counting.
        return 'value:'.mb_strtolower($value, 'UTF-8');
    }

    private function baccalaureateScore(Answer $answer, MiniGameContent $content): int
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

    private function plainWord(string $value): string
    {
        return mb_strtolower(Str::ascii(trim($value)), 'UTF-8');
    }
}
