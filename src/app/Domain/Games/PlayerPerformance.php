<?php

namespace App\Domain\Games;

use App\Models\Answer;
use App\Models\GameContentUsage;
use App\Models\MemoryGameAttempt;
use App\Models\MiniGameSession;
use App\Models\MysteryImageAttempt;
use App\Models\ReflexPress;
use Illuminate\Support\Collection;

/**
 * How well each player did in an inauguration game, for the Players mode: one list of numbers per player, compared
 * from the first to the last (the bigger the better; times and errors are counted as negative numbers).
 * A player who did not play is left out, and is not ranked.
 */
final class PlayerPerformance
{
    public function __construct(private readonly MiniGameEngine $engine) {}

    /**
     * @param  list<int>  $participantIds
     * @return array<int, list<int|float>>  The performance of each player who played, by participant id.
     */
    public function measure(MiniGameSession $session, array $participantIds): array
    {
        $slug = (string) $session->type()->value('slug');
        $usages = $session->usages()->with('content')->orderBy('position')->get();
        $answers = Answer::query()->where('mini_game_session_id', $session->id)->whereIn('participant_id', $participantIds)->get()
            ->groupBy('participant_id');

        $performances = match ($slug) {
            'visual_memory' => MemoryGameAttempt::query()->where('mini_game_session_id', $session->id)->whereIn('participant_id', $participantIds)->get()
                ->mapWithKeys(fn (MemoryGameAttempt $attempt) => [$attempt->participant_id => [
                    (int) $attempt->matched_pairs,
                    -(int) $attempt->error_count,
                    -(int) ($attempt->duration_ms ?? max(1, (int) $attempt->started_at->diffInMilliseconds(now()))),
                ]])->all(),
            'mystery_images' => MysteryImageAttempt::query()->where('mini_game_session_id', $session->id)->whereIn('participant_id', $participantIds)->get()
                ->groupBy('participant_id')->map(fn (Collection $attempts) => [
                    $attempts->where('is_correct', true)->count(),
                    -$attempts->where('is_correct', false)->count(),
                    -(int) $attempts->where('is_correct', true)->sum('elapsed_ms'),
                ])->all(),
            'royal_reflex' => ReflexPress::query()->where('mini_game_session_id', $session->id)->whereIn('participant_id', $participantIds)->get()
                ->groupBy('participant_id')->map(fn (Collection $presses) => [
                    (int) $presses->sum('points'),
                    -$presses->where('false_start', true)->count(),
                    -(int) $presses->where('false_start', false)->sum('reaction_ms'),
                ])->all(),
            'royal_number' => $this->royalNumber($session, $participantIds),
            default => $answers->map(fn (Collection $own) => $this->fromAnswers($slug, $own, $usages))->filter()->all(),
        };

        return collect($performances)->map(fn (array $values) => array_values($values))->all();
    }

    /**
     * @param  Collection<int, Answer>  $answers
     * @param  Collection<int, GameContentUsage>  $usages
     * @return list<int|float>|null
     */
    private function fromAnswers(string $slug, Collection $answers, Collection $usages): ?array
    {
        if ($answers->isEmpty()) {
            return null;
        }
        $usageOf = fn (Answer $answer) => $usages->firstWhere('mini_game_content_id', $answer->mini_game_content_id);
        $elapsed = function (Answer $answer) use ($usageOf): int {
            $usage = $usageOf($answer);

            return $usage?->presented_at ? max(0, (int) $usage->presented_at->diffInMilliseconds($answer->submitted_at)) : 0;
        };
        $value = fn (Answer $answer) => (string) data_get($answer->answer, 'value', '');

        return match ($slug) {
            'count_words' => (function () use ($answers, $usageOf, $elapsed) {
                $points = $answers->sum(function (Answer $answer) use ($usageOf, $elapsed) {
                    $usage = $usageOf($answer);
                    $difference = abs((int) data_get($answer->answer, 'value', 0) - (int) data_get($usage?->content?->correct_answer, 'value', 0));
                    $limitMs = ((int) data_get($usage?->content?->metadata, 'seconds', 45)) * 1000;
                    $base = match ($difference) {
                        0 => 100, 1 => 70, 2 => 40, 3 => 20, default => 0
                    };

                    return $base + ($difference === 0 ? max(0, min(50, (int) round(50 * (1 - $elapsed($answer) / max(1, $limitMs))))) : 0);
                });

                return [$points, -$answers->sum($elapsed)];
            })(),
            'mystery_timer' => [-$answers->sum(function (Answer $answer) use ($usageOf) {
                $usage = $usageOf($answer);
                $target = (int) data_get($usage?->content?->metadata, 'target_ms', data_get($usage?->content?->correct_answer, 'value', 0));

                return abs(max(0, (int) data_get($answer->answer, 'value', 0)) - $target);
            })],
            'royal_puzzle' => (function () use ($answers, $value) {
                $best = $answers->map(fn (Answer $answer) => $this->engine->parseMetricPayload($value($answer)))
                    ->map(fn (array $metric) => [
                        (int) ($metric['complete'] ?? 0),
                        (int) ($metric['correct'] ?? 0),
                        -(int) ($metric['elapsed'] ?? 180000),
                        -(int) ($metric['moves'] ?? 500),
                    ])->sort(fn (array $left, array $right) => $right <=> $left)->first();

                return $best;
            })(),
            'click_royal' => (function () use ($answers, $usageOf, $value) {
                $clicks = fn (int $position) => (int) ($answers->filter(fn (Answer $answer) => $usageOf($answer)?->position === $position)
                    ->map(fn (Answer $answer) => $this->engine->parseMetricPayload($value($answer))['clicks'] ?? 0)->max() ?? 0);

                return [$clicks(1), $clicks(2)];
            })(),
            'word_scramble' => (function () use ($answers, $value) {
                $words = $answers->map(fn (Answer $answer) => $this->engine->parseWordPerformance($value($answer)));

                return [$words->sum('found'), $words->sum('placed'), -$words->sum('errors'), -$words->sum('elapsed')];
            })(),
            'royal_baccalaureate' => [
                $answers->sum(fn (Answer $answer) => $usageOf($answer)?->content ? $this->engine->baccalaureateScore($answer, $usageOf($answer)->content) : 0),
                -$answers->sum($elapsed),
            ],
            // The Royal pyramid: whole levels right first, then every object put on its right floor, then speed.
            'royal_pyramid' => (function () use ($answers, $usageOf, $value, $elapsed) {
                $levels = 0;
                $placed = 0;
                foreach ($answers as $answer) {
                    $correct = $this->placements((string) data_get($usageOf($answer)?->content?->correct_answer, 'value', ''));
                    $given = $this->placements($value($answer));
                    $right = collect($correct)->filter(fn (string $floor, string $item) => ($given[$item] ?? null) === $floor)->count();
                    $placed += $right;
                    $levels += $correct !== [] && $right === count($correct) ? 1 : 0;
                }

                return [$levels, $placed, -$answers->sum($elapsed)];
            })(),
            'extreme_wheel' => [(int) round($answers->sum(fn (Answer $answer) => (float) data_get($answer->answer, 'value', 0))), -$answers->sum($elapsed)],
            // Questions with one right answer (general knowledge, logic, suites, investigation, pyramid).
            default => (function () use ($answers, $usageOf, $elapsed) {
                $right = $answers->filter(function (Answer $answer) use ($usageOf) {
                    $content = $usageOf($answer)?->content;

                    return $content && $content->correct_answer !== null
                        && hash_equals($this->engine->canonical((array) $content->correct_answer), $this->engine->canonical((array) $answer->answer));
                });

                return [$right->count(), -$right->sum($elapsed)];
            })(),
        };
    }

    /**
     * The placements of a pyramid answer, "item:floor|item:floor", by item.
     *
     * @return array<string, string>
     */
    private function placements(string $value): array
    {
        return collect(explode('|', $value))->filter()->mapWithKeys(function (string $placement) {
            [$item, $floor] = array_pad(explode(':', $placement, 2), 2, '');

            return [trim($item) => trim($floor)];
        })->all();
    }

    /**
     * The Royal number counts the draws each player came closest to, and its sudden death crowns one of them.
     *
     * @param  list<int>  $participantIds
     * @return array<int, list<int>>
     */
    private function royalNumber(MiniGameSession $session, array $participantIds): array
    {
        $state = $session->runtime_state ?? [];
        $scores = collect($state['participant_scores'] ?? []);
        $winner = (int) ($state['winner_participant_id'] ?? 0);
        $played = Answer::query()->where('mini_game_session_id', $session->id)->whereIn('participant_id', $participantIds)
            ->distinct()->pluck('participant_id')->map(fn ($id) => (int) $id);

        return $played->mapWithKeys(fn (int $id) => [$id => [$id === $winner ? 1 : 0, (int) $scores->get((string) $id, 0)]])->all();
    }
}
