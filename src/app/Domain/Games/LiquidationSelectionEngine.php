<?php

namespace App\Domain\Games;

use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\LiquidationStatus;
use App\Enums\TeamStatus;
use App\Events\GameStateChanged;
use App\Models\GameRound;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\MiniGameSession;
use App\Models\Participant;
use App\Models\StoreDistributionBatch;
use App\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class LiquidationSelectionEngine
{
    public function __construct(private readonly GameEventRecorder $events) {}

    public function start(GameSession $game): LiquidationMatch
    {
        $round = GameRound::query()->where('game_session_id', $game->id)->where('number', $game->current_round)->firstOrFail();
        if ($existing = LiquidationMatch::query()->where('game_round_id', $round->id)->first()) {
            return $existing;
        }
        $batch = StoreDistributionBatch::query()
            ->where('game_round_id', $round->id)
            ->whereNotNull('immune_store_id')
            ->first();
        $selectorId = $batch?->allocations()
            ->where('store_id', $batch->immune_store_id)
            ->value('recipient_team_id');

        // Compatibilite avec les parties plus anciennes qui n'ont pas encore de lot distribue.
        $selectorId ??= MiniGameSession::query()->where('game_round_id', $round->id)->value('winner_team_id');
        if (! $selectorId) {
            throw ValidationException::withMessages(['liquidation' => "L'equipe chargee d'ouvrir la liquidation est introuvable."]);
        }

        return LiquidationMatch::query()->create([
            'game_session_id' => $game->id,
            'game_round_id' => $round->id,
            'selector_team_id' => $selectorId,
            'status' => LiquidationStatus::SelectingFirst,
        ]);
    }

    public function selectFirst(GameSession $game, Participant $actor, int $teamId, string $idempotencyKey): LiquidationMatch
    {
        return $this->select($game, $actor, $teamId, $idempotencyKey, true);
    }

    public function selectOpponent(GameSession $game, Participant $actor, int $teamId, string $idempotencyKey): LiquidationMatch
    {
        return $this->select($game, $actor, $teamId, $idempotencyKey, false);
    }

    private function select(GameSession $game, Participant $actor, int $teamId, string $idempotencyKey, bool $first): LiquidationMatch
    {
        $match = DB::transaction(function () use ($game, $actor, $teamId, $idempotencyKey, $first) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            $round = $game->rounds()->where('number', $game->current_round)->firstOrFail();
            $match = LiquidationMatch::query()->where('game_round_id', $round->id)->lockForUpdate()->firstOrFail();
            $expectedEvent = $first ? 'liquidation.first_team_selected' : 'liquidation.opponent_selected';
            if ($event = $this->events->find($game, $idempotencyKey)) {
                if ($event->event_type !== $expectedEvent) {
                    throw new ConflictHttpException("Cette clé d'idempotence appartient à une autre commande.");
                }

                return $match;
            }
            $phase = $first ? GamePhaseType::FirstLiquidationSelection : GamePhaseType::OpponentSelection;
            $status = $first ? LiquidationStatus::SelectingFirst : LiquidationStatus::SelectingOpponent;
            if ($game->status !== GameStatus::InProgress || $game->current_phase !== $phase || $match->status !== $status) {
                throw ValidationException::withMessages(['team_id' => "Cette sélection n'est pas ouverte."]);
            }
            $chooserId = $first ? $match->selector_team_id : $match->first_team_id;
            if (! $actor->is_captain || $actor->team_id !== $chooserId) {
                throw ValidationException::withMessages(['team_id' => 'Seul le capitaine désigné peut choisir.']);
            }
            $target = Team::query()->where('game_session_id', $game->id)->where('status', TeamStatus::Active->value)->find($teamId);
            $excludedId = $first ? $match->selector_team_id : $match->first_team_id;
            if (! $target || $target->id === $excludedId) {
                throw ValidationException::withMessages(['team_id' => 'Cette équipe ne peut pas être sélectionnée.']);
            }
            $activeCount = $game->teams()->where('status', TeamStatus::Active->value)->count();
            if ($activeCount > 2 && $target->is_immune) {
                throw ValidationException::withMessages(['team_id' => 'Cette équipe est immunisée pour la manche.']);
            }

            $match->update($first
                ? ['first_team_id' => $target->id, 'status' => LiquidationStatus::SelectingOpponent]
                : ['second_team_id' => $target->id, 'status' => LiquidationStatus::InProgress, 'started_at' => now()]);
            $game->increment('state_version');
            $game->update(['phase_deadline_at' => now()]);
            $this->events->record($game, $expectedEvent, [
                'match_id' => $match->id,
                'team_id' => $target->id,
            ], $idempotencyKey, $actor);

            return $match->fresh();
        });
        GameStateChanged::dispatch($game->fresh());

        return $match;
    }
}
