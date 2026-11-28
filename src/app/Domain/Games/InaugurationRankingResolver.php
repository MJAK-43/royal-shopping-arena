<?php

namespace App\Domain\Games;

use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\MiniGameTeamScore;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class InaugurationRankingResolver
{
    /** Ranking points of an inauguration game, 1st to 3rd; every other team that played gets the last value. */
    public const RANKING_POINTS = [300, 200, 100];

    public const PARTICIPATION_POINTS = 50;

    public function __construct(
        private readonly GameEventRecorder $events,
        private readonly AdjustTeamPoints $points,
    ) {}

    /**
     * Gives every team of the game its ranking points: the winner first, then the others in the game's own order,
     * so that all the teams that play earn points, whatever the game.
     *
     * @param  Collection<int, MiniGameTeamScore>  $ordered
     */
    private function awardRankingPoints(MiniGameSession $session, $ordered, int $winnerTeamId): void
    {
        $ranking = $ordered->sortBy(fn ($score) => $score->team_id === $winnerTeamId ? 0 : 1, SORT_REGULAR, false)->values();
        foreach ($ranking as $position => $score) {
            $team = $score->team()->first();
            if (! $team || $team->status->value !== 'active') {
                continue;
            }
            $this->points->handle(
                $team,
                self::RANKING_POINTS[$position] ?? self::PARTICIPATION_POINTS,
                'mini_game_ranking',
                "ranking-points:{$session->id}:{$score->team_id}",
                'mini_game_session',
                $session->id,
            );
        }
    }

    public function resolve(GameSession $game): MiniGameSession
    {
        $session = MiniGameSession::query()
            ->where('game_session_id', $game->id)
            ->whereHas('gameRound', fn ($query) => $query->where('number', $game->current_round))
            ->lockForUpdate()
            ->firstOrFail();
        if ($session->winner_team_id) {
            return $session;
        }

        $slug = $session->type()->value('slug');
        // Mystery Images shares Memory Flash's order: words found, then fewest errors, then shortest time.
        $isMemory = in_array($slug, ['visual_memory', 'mystery_images'], true);
        $isWordScramble = $slug === 'word_scramble';
        $isCountWords = $slug === 'count_words';
        $isMysteryTimer = $slug === 'mystery_timer';
        $isRoyalPuzzle = $slug === 'royal_puzzle';
        $isClickRoyal = $slug === 'click_royal';
        if (in_array($slug, ['royal_sequence', 'royal_minefield'], true)) {
            return $this->resolveByEngineWinner($game, $session, $slug);
        }
        $scores = $session->scores()
            ->when($isMemory, fn ($query) => $query
                ->orderByDesc('correct_answers')->orderBy('error_count')->orderBy('response_time_ms'))
            ->when($isWordScramble, fn ($query) => $query
                ->orderByDesc('correct_answers')->orderByDesc('score')->orderBy('error_count')->orderBy('response_time_ms'))
            ->when($isCountWords, fn ($query) => $query
                ->orderByDesc('correct_answers')->orderByDesc('score')->orderBy('error_count')->orderBy('response_time_ms'))
            ->when($isMysteryTimer, fn ($query) => $query
                ->orderBy('error_count')->orderBy('response_time_ms'))
            ->when($isRoyalPuzzle, fn ($query) => $query
                ->orderByDesc('correct_answers')->orderBy('error_count')->orderBy('response_time_ms')->orderBy('moves_count'))
            ->when($isClickRoyal, fn ($query) => $query
                ->orderByDesc('score')->orderByDesc('tie_break_score'))
            ->when(! $isMemory && ! $isWordScramble && ! $isCountWords && ! $isMysteryTimer && ! $isRoyalPuzzle && ! $isClickRoyal, fn ($query) => $query
                ->orderByDesc('score')->orderBy('response_time_ms'))
            ->orderBy('team_id')->get();
        if ($scores->isEmpty()) {
            throw ValidationException::withMessages(['ranking' => 'Le classement ne contient aucune équipe.']);
        }
        $leaders = ($isMemory || $isWordScramble || $isCountWords || $isRoyalPuzzle)
            ? $scores->where('correct_answers', $scores->max('correct_answers'))->values()
            : ($isMysteryTimer
                ? $scores->where('error_count', $scores->min('error_count'))->values()
                : $scores->where('score', $scores->max('score'))->values());
        if ($isWordScramble || $isCountWords || $isClickRoyal) {
            $leaders = $leaders->where('score', $leaders->max('score'))->values();
        }
        if ($isMemory || $isWordScramble || $isCountWords || $isRoyalPuzzle) {
            $leaders = $leaders->where('error_count', $leaders->min('error_count'))->values();
        }
        if ($isRoyalPuzzle) {
            $leaders = $leaders->where('response_time_ms', $leaders->min('response_time_ms'))->values();
            $leaders = $leaders->where('moves_count', $leaders->min('moves_count'))->values();
        } elseif ($isClickRoyal) {
            $leaders = $leaders->where('tie_break_score', $leaders->max('tie_break_score'))->values();
        } elseif (! $isMysteryTimer) {
            $leaders = $leaders->where('response_time_ms', $leaders->min('response_time_ms'))->values();
        }
        $tieBreak = null;
        $winner = $leaders->first();
        if ($leaders->count() > 1) {
            $nonce = random_bytes(16);
            $index = unpack('N', substr($nonce, 0, 4))[1] % $leaders->count();
            $winner = $leaders->get($index);
            $tieBreak = [
                'candidate_team_ids' => $leaders->pluck('team_id')->all(),
                'nonce' => bin2hex($nonce),
                'selected_index' => $index,
            ];
        }

        $session->update(['winner_team_id' => $winner->team_id, 'winner_tie_break' => $tieBreak]);
        $this->awardRankingPoints($session, $scores, $winner->team_id);
        $this->events->record($game, 'ranking.resolved', [
            'mini_game_session_id' => $session->id,
            'winner_team_id' => $winner->team_id,
            'score' => $winner->score,
            'response_time_ms' => $winner->response_time_ms,
            'tie_break' => $tieBreak,
        ]);

        return $session->fresh();
    }

    /** These games settle ties with extra rounds, so the official order never needs a random draw. */
    private function resolveByEngineWinner(GameSession $game, MiniGameSession $session, string $slug): MiniGameSession
    {
        $winner = $session->scores()
            ->when($slug === 'royal_sequence', fn ($query) => $query
                ->orderByDesc('correct_answers')->orderByDesc('tie_break_score')->orderBy('response_time_ms')->orderByDesc('moves_count'))
            ->when($slug === 'royal_minefield', fn ($query) => $query->orderByDesc('score')->orderByDesc('tie_break_score'))
            ->orderBy('team_id')->firstOrFail();
        $session->update(['winner_team_id' => $winner->team_id, 'winner_tie_break' => null]);
        $this->awardRankingPoints($session, $session->scores()
            ->when($slug === 'royal_sequence', fn ($query) => $query
                ->orderByDesc('correct_answers')->orderByDesc('tie_break_score')->orderBy('response_time_ms')->orderByDesc('moves_count'))
            ->when($slug === 'royal_minefield', fn ($query) => $query->orderByDesc('score')->orderByDesc('tie_break_score'))
            ->orderBy('team_id')->get(), $winner->team_id);
        $this->events->record($game, 'ranking.resolved', [
            'mini_game_session_id' => $session->id,
            'winner_team_id' => $winner->team_id,
            'score' => $winner->score,
            'response_time_ms' => $winner->response_time_ms,
            'tie_break' => null,
        ]);

        return $session->fresh();
    }
}
