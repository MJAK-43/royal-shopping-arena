<?php

namespace App\Domain\Games;

use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\LiquidationStatus;
use App\Enums\TeamStatus;
use App\Events\GameStateChanged;
use App\Models\GameContentUsage;
use App\Models\GameSession;
use App\Models\LiquidationAnswer;
use App\Models\LiquidationMatch;
use App\Models\LiquidationQuestion;
use App\Models\MiniGameContent;
use App\Models\MiniGameType;
use App\Models\Participant;
use App\Models\PlayerRoundScore;
use App\Models\Team;
use App\Models\TeamCardEffect;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class LiquidationEngine
{
    public function __construct(
        private readonly TransferStoreOwnership $stores,
        private readonly AdjustTeamPoints $points,
        private readonly VictoryEvaluator $victory,
        private readonly GameEventRecorder $events,
        private readonly PlayersVictory $playersVictory,
    ) {}

    public function start(GameSession $game): LiquidationQuestion
    {
        $match = $this->currentMatch($game);
        if ($match->status !== LiquidationStatus::InProgress || ! $match->first_team_id || ! $match->second_team_id) {
            throw ValidationException::withMessages(['liquidation' => "Le duel n'est pas prêt."]);
        }
        if ($existing = $match->questions()->whereNull('resolved_at')->latest('position')->first()) {
            return $existing;
        }

        if ($match->duel_mode === 'rps' && ! $match->mini_game_type_id) {
            $match->update([
                'mini_game_type_id' => MiniGameType::query()->where('slug', 'rock_paper_scissors')->value('id'),
                'question_count' => max(5, (int) $match->question_count),
            ]);
            $match->refresh();
        }

        if (! $match->mini_game_type_id && $match->duel_mode !== 'rps') {
            $inaugurationTypeId = $game->miniGameSessions()->latest('id')->value('mini_game_type_id');
            // Never the same duel game as the previous liquidation, nor as the inauguration just played.
            $previousDuelTypeId = LiquidationMatch::query()->where('game_session_id', $game->id)->whereKeyNot($match->id)
                ->whereNotNull('mini_game_type_id')->latest('id')->value('mini_game_type_id');
            $liquidationGames = MiniGameType::query()
                ->where('active', true)
                ->whereIn('gameplay_scope', ['liquidation', 'both'])
                ->whereNotIn('id', array_filter([$inaugurationTypeId, $previousDuelTypeId]))
                ->whereHas('contents', fn ($query) => $query->where('active', true), '>=', 3)
                ->get();
            // Prefer the games selected for this game; any duel game remains available as a fallback.
            $selectedTypeIds = $game->settings?->mini_game_type_ids;
            $eligible = $selectedTypeIds
                ? $liquidationGames->whereIn('id', $selectedTypeIds)->values()->whenEmpty(fn () => $liquidationGames)
                : $liquidationGames;
            if ($eligible->isEmpty()) {
                throw ValidationException::withMessages(['liquidation' => 'Aucune épreuve de liquidation compatible n’est disponible.']);
            }
            // Every duel game of the organiser's cycle is played before one comes back, across their games.
            $eligible = app(GameCycle::class)->liquidation($game, $eligible, $match->id);
            $match->update(['mini_game_type_id' => $eligible->values()->get(random_int(0, $eligible->count() - 1))->id]);
            $match->refresh();
        }
        if ($match->type()->value('slug') === 'rock_paper_scissors') {
            $match->update(['duel_mode' => 'rps', 'question_count' => max(5, (int) $match->question_count)]);
            $match->refresh();
        }
        if ($match->type()->value('slug') === 'color_war') {
            $state = $match->runtime_state ?? [];
            $state['assignments'] = ['red' => [$match->first_team_id], 'blue' => [$match->second_team_id]];
            $state['history'] = $state['history'] ?? [];
            $state['current'] = ['red_clicks' => 0, 'blue_clicks' => 0, 'team_clicks' => [], 'participant_clicks' => []];
            $match->update(['duel_mode' => 'color_war', 'question_count' => 1, 'runtime_state' => $state]);
            $match->refresh();
        }

        return $this->presentNext($game, $match);
    }

    /** @return array{answer: LiquidationAnswer, all_answered: bool, state_version: int} */
    public function submitAnswer(GameSession $game, Participant $participant, string|int|float $value, string $idempotencyKey): array
    {
        [$result, $freshGame] = DB::transaction(function () use ($game, $participant, $value, $idempotencyKey) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($event = $this->events->find($game, $idempotencyKey)) {
                if ($event->event_type !== 'liquidation.answer_submitted') {
                    throw new ConflictHttpException("Cette clé d'idempotence appartient à une autre commande.");
                }
                $answer = LiquidationAnswer::query()->findOrFail($event->payload['answer_id']);

                return [['answer' => $answer, 'all_answered' => false, 'state_version' => (int) $game->state_version], $game];
            }
            if ($game->status !== GameStatus::InProgress || $game->current_phase !== GamePhaseType::Liquidation) {
                throw ValidationException::withMessages(['answer' => "Aucun duel n'est ouvert."]);
            }
            $match = $this->currentMatch($game, true);
            if ($match->first_participant_id && ! in_array($participant->id, [$match->first_participant_id, $match->second_participant_id], true)) {
                throw ValidationException::withMessages(['answer' => 'Seuls les deux joueurs désignés jouent ce duel.']);
            }
            if (! in_array($participant->team_id, [$match->first_team_id, $match->second_team_id], true)) {
                throw ValidationException::withMessages(['answer' => 'Votre équipe ne participe pas à ce duel.']);
            }
            if ($match->duel_mode === 'rps' && ! $participant->is_captain && ! $match->first_participant_id) {
                throw ValidationException::withMessages(['answer' => 'Seuls les deux capitaines participent à ce duel.']);
            }
            $question = $match->questions()->whereNull('resolved_at')->with('content')->latest('position')->firstOrFail();
            if ($question->deadline_at->isPast()) {
                throw ValidationException::withMessages(['answer' => 'Le délai de réponse est dépassé.']);
            }
            if ($existing = $question->answers()->where('participant_id', $participant->id)->first()) {
                return [['answer' => $existing, 'all_answered' => $this->allAnswered($game, $match, $question), 'state_version' => (int) $game->state_version], $game];
            }
            $answer = ['value' => trim((string) $value)];
            if ($question->content->options && ! in_array($answer['value'], $question->content->options, true)) {
                throw ValidationException::withMessages(['answer' => 'Cette réponse ne fait pas partie des choix proposés.']);
            }
            if ($answer['value'] === '' || mb_strlen($answer['value']) > 200) {
                throw ValidationException::withMessages(['answer' => 'La réponse est obligatoire et limitée à 200 caractères.']);
            }
            $record = $question->answers()->create([
                'game_session_id' => $game->id,
                'liquidation_match_id' => $match->id,
                'team_id' => $participant->team_id,
                'participant_id' => $participant->id,
                'answer' => $answer,
                'submitted_at' => now(),
            ]);
            $game->increment('state_version');
            $this->events->record($game, 'liquidation.answer_submitted', [
                'answer_id' => $record->id,
                'match_id' => $match->id,
                'position' => $question->position,
                'team_id' => $participant->team_id,
            ], $idempotencyKey, $participant);

            return [['answer' => $record, 'all_answered' => $this->allAnswered($game, $match, $question), 'state_version' => (int) $game->state_version], $game->fresh()];
        });
        GameStateChanged::dispatch($freshGame);

        return $result;
    }

    /** @return array{complete: bool, position: int} */
    public function resolveCurrentQuestion(GameSession $game): array
    {
        $match = $this->currentMatch($game, true);
        if ($match->status === LiquidationStatus::Resolved) {
            return ['complete' => true, 'position' => $match->current_position];
        }
        $question = $match->questions()->whereNull('resolved_at')->with('content')->latest('position')->lockForUpdate()->firstOrFail();
        if ($match->duel_mode === 'color_war') {
            return $this->resolveColorWar($game, $match, $question);
        }
        if ($match->duel_mode === 'rps') {
            $first = $this->teamAnswer($question->answers()->where('team_id', $match->first_team_id)->with('participant')->get());
            $second = $this->teamAnswer($question->answers()->where('team_id', $match->second_team_id)->with('participant')->get());
            $winner = $this->rpsWinner($first, $second);
            if ($winner === 1) {
                $match->increment('first_score');
            }
            if ($winner === 2) {
                $match->increment('second_score');
            }
            if ($winner === 0) {
                $match->increment('question_count');
            }
        } else {
            $correct = $this->canonical($question->content->correct_answer);
            foreach ([$match->first_team_id => ['first_score', 'first_response_time_ms'], $match->second_team_id => ['second_score', 'second_response_time_ms']] as $teamId => [$column, $timeColumn]) {
                $answers = $question->answers()->where('team_id', $teamId)->with('participant')->get();
                $selected = $this->teamAnswer($answers);
                if ($selected === $correct) {
                    $match->increment($column);
                }
                if ($selected !== null) {
                    $match->increment($timeColumn, $this->teamResponseTime($answers, $selected, $question->opened_at));
                }
            }
        }
        $question->update(['resolved_at' => now()]);
        $match->update(['current_position' => $question->position]);
        $match->refresh();
        $complete = $match->duel_mode === 'rps'
            ? max($match->first_score, $match->second_score) >= 3
            : $question->position >= $match->question_count;
        if (! $complete) {
            $this->presentNext($game, $match->fresh());
        } else {
            $match->refresh();
            $winnerId = $match->first_score > $match->second_score ? $match->first_team_id : $match->second_team_id;
            $tieBreak = null;
            if ($match->first_score === $match->second_score) {
                if ($match->first_response_time_ms !== $match->second_response_time_ms) {
                    $winnerId = $match->first_response_time_ms < $match->second_response_time_ms ? $match->first_team_id : $match->second_team_id;
                    $tieBreak = ['method' => 'response_time', 'first_response_time_ms' => $match->first_response_time_ms, 'second_response_time_ms' => $match->second_response_time_ms];
                } else {
                    $candidateIds = [$match->first_team_id, $match->second_team_id];
                    sort($candidateIds);
                    $nonce = random_bytes(16);
                    $index = unpack('N', substr($nonce, 0, 4))[1] % 2;
                    $winnerId = $candidateIds[$index];
                    $tieBreak = ['method' => 'verifiable_random', 'candidate_team_ids' => $candidateIds, 'nonce' => bin2hex($nonce), 'selected_index' => $index];
                }
            }
            $loserId = $winnerId === $match->first_team_id ? $match->second_team_id : $match->first_team_id;
            $match->update([
                'winner_team_id' => $winnerId,
                'loser_team_id' => $loserId,
                'tie_break' => $tieBreak,
                'status' => LiquidationStatus::Resolved,
                'resolved_at' => now(),
            ]);
        }
        $this->events->record($game, 'liquidation.question_resolved', ['match_id' => $match->id, 'position' => $question->position, 'complete' => $complete]);

        return ['complete' => $complete, 'position' => $question->position];
    }

    public function transferAssets(GameSession $game): LiquidationMatch
    {
        $match = $this->currentMatch($game, true);
        if ($match->assets_transferred_at) {
            return $match;
        }
        if ($match->status !== LiquidationStatus::Resolved || ! $match->winner_team_id || ! $match->loser_team_id) {
            throw ValidationException::withMessages(['liquidation' => "Le duel n'est pas résolu."]);
        }
        $winner = $game->teams()->findOrFail($match->winner_team_id);
        $loser = $game->teams()->lockForUpdate()->findOrFail($match->loser_team_id);
        if ($match->first_participant_id) {
            return $this->transferPlayerPoints($game, $match, $winner, $loser);
        }
        $bankruptcy = (bool) $game->settings?->isBankruptcyMode();
        $guardian = TeamCardEffect::query()->where('game_session_id', $game->id)->where('team_id', $loser->id)
            ->where('effect_key', 'guardian_angel')->whereNull('consumed_at')->lockForUpdate()->first();
        $stores = $loser->stores()->lockForUpdate()->get();
        foreach ($stores as $store) {
            $this->stores->handle($store, $winner, 'liquidation_transfer', "liquidation:{$match->id}:store:{$store->id}");
        }
        // In bankruptcy mode nobody is eliminated, so the Guardian Angel saves the loser's points instead.
        $amount = $bankruptcy && $guardian ? 0 : (int) $loser->points;
        if ($amount > 0) {
            $this->points->handle($loser, -$amount, 'liquidation_loss', "liquidation:{$match->id}:points:loss", 'liquidation_match', $match->id);
            $this->points->handle($winner, $amount, 'liquidation_gain', "liquidation:{$match->id}:points:gain", 'liquidation_match', $match->id);
        }
        $guardian?->update(['consumed_at' => now()]);
        $loser->update(['status' => $bankruptcy || $guardian ? TeamStatus::Active : TeamStatus::Eliminated, 'is_immune' => false]);
        $match->update(['assets_transferred_at' => now()]);
        $this->events->record($game, 'liquidation.assets_transferred', [
            'match_id' => $match->id,
            'winner_team_id' => $winner->id,
            'loser_team_id' => $loser->id,
            'points' => $amount,
            'stores' => $stores->count(),
            'outcome' => $bankruptcy ? 'bankrupt' : ($guardian ? 'saved' : 'eliminated'),
            'guardian_angel' => (bool) $guardian,
        ]);
        if ($bankruptcy || ! $guardian) {
            $this->victory->evaluate($game);
        }

        return $match->fresh();
    }

    /**
     * Players mode: nobody leaves; the winner's team takes the points the losing player brought to their team in the
     * round's inauguration. After the last round, the team with the most points wins.
     */
    private function transferPlayerPoints(GameSession $game, LiquidationMatch $match, Team $winner, Team $loser): LiquidationMatch
    {
        $loserParticipantId = $match->loser_team_id === $match->first_team_id ? $match->first_participant_id : $match->second_participant_id;
        $winnerParticipantId = $loserParticipantId === $match->first_participant_id ? $match->second_participant_id : $match->first_participant_id;
        $score = PlayerRoundScore::query()->where('game_round_id', $match->game_round_id)->where('participant_id', $loserParticipantId)->lockForUpdate()->first();
        $amount = min(max(0, (int) ($score?->points ?? 0) - (int) ($score?->transferred ?? 0)), (int) $loser->points);
        if ($amount > 0) {
            $this->points->handle($loser, -$amount, 'liquidation_loss', "liquidation:{$match->id}:points:loss", 'liquidation_match', $match->id);
            $this->points->handle($winner, $amount, 'liquidation_gain', "liquidation:{$match->id}:points:gain", 'liquidation_match', $match->id);
            $score->increment('transferred', $amount);
        }
        $match->update(['assets_transferred_at' => now()]);
        $this->events->record($game, 'liquidation.assets_transferred', [
            'match_id' => $match->id,
            'winner_team_id' => $winner->id,
            'loser_team_id' => $loser->id,
            'winner_participant_id' => $winnerParticipantId,
            'loser_participant_id' => $loserParticipantId,
            'points' => $amount,
            'stores' => 0,
            'outcome' => 'player',
        ]);
        $this->playersVictory->evaluate($game);

        return $match->fresh();
    }

    private function presentNext(GameSession $game, LiquidationMatch $match): LiquidationQuestion
    {
        $used = GameContentUsage::query()->where('game_session_id', $game->id)->pluck('mini_game_content_id')
            ->merge(LiquidationQuestion::query()->where('game_session_id', $game->id)->pluck('mini_game_content_id'));
        $available = MiniGameContent::query()->where('active', true)
            ->when($match->mini_game_type_id, fn ($query) => $query->where('mini_game_type_id', $match->mini_game_type_id))
            ->whereNotIn('id', $used)
            ->withMax('usages', 'id')
            ->withMax('liquidationQuestions', 'id')
            ->get();
        if ($available->isEmpty()) {
            throw ValidationException::withMessages(['liquidation' => 'La banque de questions inédites est épuisée.']);
        }
        $leastRecent = $available->min(fn (MiniGameContent $candidate) => max(
            (int) ($candidate->usages_max_id ?? 0),
            (int) ($candidate->liquidation_questions_max_id ?? 0),
        ));
        $rotationPool = $available->filter(fn (MiniGameContent $candidate) => max(
            (int) ($candidate->usages_max_id ?? 0),
            (int) ($candidate->liquidation_questions_max_id ?? 0),
        ) === $leastRecent)->values();
        $content = $rotationPool->get(random_int(0, $rotationPool->count() - 1));
        $deadline = now()->addSeconds(match ($match->duel_mode) {
            'rps' => 10,
            'color_war' => 33,
            default => $game->settings->question_duration_seconds,
        });
        $question = $match->questions()->create([
            'game_session_id' => $game->id,
            'mini_game_content_id' => $content->id,
            'position' => $match->current_position + 1,
            'opened_at' => now(),
            'deadline_at' => $deadline,
            'override_prompt' => $match->duel_mode === 'rps' ? 'Pierre, feuille ou ciseaux ?' : null,
            'override_options' => $match->duel_mode === 'rps' ? ['Pierre', 'Feuille', 'Ciseaux'] : null,
        ]);
        $game->update(['phase_deadline_at' => $deadline]);
        $game->phases()->whereNull('completed_at')->latest('id')->firstOrFail()->update(['deadline_at' => $deadline]);
        if ($match->duel_mode === 'color_war') {
            $state = $match->runtime_state ?? [];
            $state['current'] = ['red_clicks' => 0, 'blue_clicks' => 0, 'team_clicks' => [], 'participant_clicks' => []];
            $match->update(['runtime_state' => $state]);
        }

        return $question;
    }

    /** @return array{complete: bool, position: int} */
    private function resolveColorWar(GameSession $game, LiquidationMatch $match, LiquidationQuestion $question): array
    {
        $state = $match->runtime_state ?? [];
        $red = (int) data_get($state, 'current.red_clicks', 0);
        $blue = (int) data_get($state, 'current.blue_clicks', 0);
        $question->update(['resolved_at' => now()]);
        $match->update([
            'current_position' => $question->position,
            'first_score' => $red,
            'second_score' => $blue,
        ]);
        $state['history'][] = [
            'position' => $question->position,
            'red_clicks' => $red,
            'blue_clicks' => $blue,
            'winner' => $red === $blue ? null : ($red > $blue ? 'red' : 'blue'),
        ];
        $match->update(['runtime_state' => $state]);

        if ($red === $blue) {
            $match->increment('question_count');
            $this->presentNext($game, $match->fresh());
            $this->events->record($game, 'liquidation.color_war_tied', ['match_id' => $match->id, 'position' => $question->position]);

            return ['complete' => false, 'position' => $question->position];
        }

        $winnerId = $red > $blue ? $match->first_team_id : $match->second_team_id;
        $loserId = $winnerId === $match->first_team_id ? $match->second_team_id : $match->first_team_id;
        $match->update([
            'winner_team_id' => $winnerId,
            'loser_team_id' => $loserId,
            'status' => LiquidationStatus::Resolved,
            'resolved_at' => now(),
        ]);
        $this->events->record($game, 'liquidation.color_war_resolved', [
            'match_id' => $match->id,
            'position' => $question->position,
            'red_clicks' => $red,
            'blue_clicks' => $blue,
            'winner_team_id' => $winnerId,
        ]);

        return ['complete' => true, 'position' => $question->position];
    }

    private function currentMatch(GameSession $game, bool $lock = false): LiquidationMatch
    {
        $round = $game->rounds()->where('number', $game->current_round)->firstOrFail();
        $query = LiquidationMatch::query()->where('game_round_id', $round->id);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    private function allAnswered(GameSession $game, LiquidationMatch $match, LiquidationQuestion $question): bool
    {
        // Players mode: only the two designated players play.
        if ($match->first_participant_id) {
            return $question->answers()->whereIn('participant_id', [$match->first_participant_id, $match->second_participant_id])
                ->distinct()->count('participant_id') >= 2;
        }
        $expected = $match->duel_mode === 'rps'
            ? $game->participants()->whereIn('team_id', [$match->first_team_id, $match->second_team_id])->where('is_captain', true)->count()
            : $game->participants()->whereIn('team_id', [$match->first_team_id, $match->second_team_id])->count();

        return $expected > 0 && $question->answers()->distinct()->count('participant_id') >= $expected;
    }

    private function teamAnswer(Collection $answers): ?string
    {
        if ($answers->isEmpty()) {
            return null;
        }
        $canonical = $answers->mapWithKeys(fn (LiquidationAnswer $answer) => [$answer->id => $this->canonical($answer->answer)]);
        $counts = array_count_values($canonical->values()->all());
        $maximum = max($counts);
        $leaders = array_keys(array_filter($counts, fn (int $count) => $count === $maximum));
        if (count($leaders) === 1) {
            return $leaders[0];
        }
        $captain = $answers->first(fn (LiquidationAnswer $answer) => $answer->participant?->is_captain);
        $captainAnswer = $captain ? $canonical->get($captain->id) : null;

        return $captainAnswer && in_array($captainAnswer, $leaders, true) ? $captainAnswer : null;
    }

    private function canonical(array $answer): string
    {
        return 'value:'.mb_strtolower(trim((string) ($answer['value'] ?? '')), 'UTF-8');
    }

    private function teamResponseTime(Collection $answers, string $selected, mixed $openedAt): int
    {
        $times = $answers->filter(fn (LiquidationAnswer $answer) => $this->canonical($answer->answer) === $selected)
            ->map(fn (LiquidationAnswer $answer) => max(0, (int) $openedAt->diffInMilliseconds($answer->submitted_at)))
            ->sort()->values();
        if ($times->isEmpty()) {
            return 0;
        }
        $middle = intdiv($times->count(), 2);

        return $times->count() % 2 === 1 ? (int) $times->get($middle) : (int) round(($times->get($middle - 1) + $times->get($middle)) / 2);
    }

    public function beginRematch(GameSession $game, TeamCardEffect $effect): GameSession
    {
        $match = $this->currentMatch($game, true);
        if ($match->rematch_count > 0 || $match->loser_team_id !== $effect->team_id) {
            throw ValidationException::withMessages(['card' => "La Seconde Chance n'est pas applicable."]);
        }
        $resolutionPhase = $game->phases()->whereNull('completed_at')->latest('id')->firstOrFail();
        $resolutionPhase->delete();
        $liquidationPhase = $game->phases()->where('phase', GamePhaseType::Liquidation->value)->latest('id')->firstOrFail();
        $liquidationPhase->update(['completed_at' => null]);
        $match->update([
            'status' => LiquidationStatus::InProgress,
            'first_score' => 0,
            'second_score' => 0,
            'first_response_time_ms' => 0,
            'second_response_time_ms' => 0,
            'question_count' => $match->question_count + 3,
            'winner_team_id' => null,
            'loser_team_id' => null,
            'tie_break' => null,
            'resolved_at' => null,
            'rematch_count' => 1,
        ]);
        $effect->update(['consumed_at' => now()]);
        $game->update(['current_phase' => GamePhaseType::Liquidation, 'state_version' => $game->state_version + 1]);
        $this->presentNext($game, $match->fresh());

        return $game->fresh();
    }

    private function rpsWinner(?string $first, ?string $second): int
    {
        // A captain who plays no symbol loses the round, as in the inauguration duel; otherwise an absent
        // player would make the duel loop until the bank of arenas runs out and the game is stuck.
        if ((! $first && ! $second) || $first === $second) {
            return 0;
        }
        if (! $first || ! $second) {
            return $first ? 1 : 2;
        }
        $wins = ['value:pierre' => 'value:ciseaux', 'value:feuille' => 'value:pierre', 'value:ciseaux' => 'value:feuille'];

        return ($wins[$first] ?? null) === $second ? 1 : 2;
    }
}
