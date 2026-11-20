<?php

namespace App\Domain\Games;

use App\Enums\MiniGameStatus;
use App\Models\Answer;
use App\Models\AuctionResult;
use App\Models\GameContentUsage;
use App\Models\GameRound;
use App\Models\GameSession;
use App\Models\MiniGameContent;
use App\Models\MiniGameSession;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class MiniGameEngine
{
    private const CORRECT_POINTS = 100;

    public function __construct(
        private readonly AdjustTeamPoints $points,
        private readonly GameEventRecorder $events,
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

        $auction = AuctionResult::query()->where('game_round_id', $round->id)->firstOrFail();
        $availableCount = MiniGameContent::query()
            ->where('mini_game_type_id', $auction->mini_game_type_id)
            ->where('active', true)
            ->whereNotIn('id', GameContentUsage::query()->where('game_session_id', $game->id)->select('mini_game_content_id'))
            ->count();
        $questionCount = $round->number === 1 ? 10 : min(3, $availableCount);
        if ($availableCount < $questionCount || $questionCount === 0) {
            throw ValidationException::withMessages(['mini_game' => 'La banque de contenus inédits est insuffisante pour cette manche.']);
        }

        $session = MiniGameSession::query()->create([
            'game_session_id' => $game->id,
            'game_round_id' => $round->id,
            'mini_game_type_id' => $auction->mini_game_type_id,
            'status' => MiniGameStatus::Active,
            'question_count' => $questionCount,
            'started_at' => now(),
        ]);

        $game->teams()->whereHas('participants')->where('status', 'active')->each(
            fn ($team) => $session->scores()->create(['team_id' => $team->id]),
        );

        $this->presentNext($game, $session);
        $this->events->record($game, 'mini_game.started', [
            'mini_game_session_id' => $session->id,
            'type' => $session->type()->value('slug'),
            'question_count' => $questionCount,
        ]);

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
        $correct = $this->canonical($usage->content->correct_answer);
        $auction = AuctionResult::query()->where('game_round_id', $session->game_round_id)->with('advantage')->firstOrFail();

        foreach ($session->scores()->with('team')->lockForUpdate()->get() as $score) {
            $answers = Answer::query()
                ->where('mini_game_session_id', $session->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)
                ->where('team_id', $score->team_id)
                ->with('participant')
                ->get();
            $selected = $this->teamAnswer($answers);
            if ($selected !== null && hash_equals($correct, $selected)) {
                $award = self::CORRECT_POINTS;
                if ($auction->winner_team_id === $score->team_id && $auction->advantage?->key === 'double_score') {
                    $award *= 2;
                }
                $score->increment('score', $award);
                $score->increment('correct_answers');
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

        $usage->update(['resolved_at' => now()]);
        $complete = $session->current_position >= $session->question_count;

        if ($complete) {
            if ($auction->winner_team_id && $auction->advantage?->key === 'score_bonus') {
                $bonusScore = $session->scores()->where('team_id', $auction->winner_team_id)->first();
                if ($bonusScore) {
                    $bonusScore->increment('score', 200);
                    $this->points->handle(
                        $bonusScore->team,
                        200,
                        'auction_score_bonus',
                        "auction-score-bonus:{$session->id}",
                        'auction_result',
                        $auction->id,
                    );
                }
            }
            $session->update(['status' => MiniGameStatus::Completed, 'completed_at' => now()]);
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
        $available = MiniGameContent::query()
            ->where('mini_game_type_id', $session->mini_game_type_id)
            ->where('active', true)
            ->whereNotIn('id', GameContentUsage::query()->where('game_session_id', $game->id)->select('mini_game_content_id'))
            ->get();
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

        $deadline = now()->addSeconds($game->settings->phase_duration_seconds);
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

    private function canonical(array $answer): string
    {
        $value = trim((string) ($answer['value'] ?? ''));

        // Prefixing prevents PHP from coercing numeric answer keys ("7") to integers during vote counting.
        return 'value:'.mb_strtolower($value, 'UTF-8');
    }
}
