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
        // Players mode: the team whose players brought the most points in the round opens the liquidation.
        $playersMode = $game->settings()->value('game_mode') === 'players';
        $batch = $playersMode ? null : StoreDistributionBatch::query()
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

    public function selectFirst(GameSession $game, Participant $actor, int $teamId, string $idempotencyKey, int|string|null $participantId = null): LiquidationMatch
    {
        return $this->select($game, $actor, $teamId, $idempotencyKey, true, $participantId === null ? null : (int) $participantId);
    }

    public function selectOpponent(GameSession $game, Participant $actor, int $teamId, string $idempotencyKey, int|string|null $participantId = null): LiquidationMatch
    {
        return $this->select($game, $actor, $teamId, $idempotencyKey, false, $participantId === null ? null : (int) $participantId);
    }

    /**
     * Players mode: the players who may be designated. First, any player of another team than the one that opens the
     * liquidation; then, any player of another team than the designated player's.
     *
     * @return \Illuminate\Support\Collection<int, Participant>
     */
    public function eligiblePlayers(GameSession $game, LiquidationMatch $match, bool $first)
    {
        $excludedTeamId = $first ? $match->selector_team_id : $match->first_team_id;

        return Participant::query()->where('game_session_id', $game->id)->whereNotNull('team_id')->where('team_id', '!=', $excludedTeamId)
            ->whereHas('team', fn ($query) => $query->where('status', TeamStatus::Active->value))
            ->orderBy('team_id')->orderBy('id')->get();
    }

    /** Who designates now: the captain of the team that opens the liquidation, then the player it designated. */
    public function canChoose(LiquidationMatch $match, ?Participant $actor, bool $first): bool
    {
        if (! $actor) {
            return false;
        }

        return $first
            ? $actor->is_captain && $actor->team_id === $match->selector_team_id
            : $actor->id === $match->first_participant_id;
    }

    /**
     * Players mode: when the time is up and nobody was designated, a player is drawn at random, so that a player who
     * left the game never blocks it.
     */
    public function drawIfMissing(GameSession $game, LiquidationMatch $match, bool $first): void
    {
        if ($first ? $match->first_participant_id : $match->second_participant_id) {
            return;
        }
        $candidates = $this->eligiblePlayers($game, $match, $first);
        if ($candidates->isEmpty()) {
            return;
        }
        $player = $candidates->get(random_int(0, $candidates->count() - 1));
        $match->update($first
            ? ['first_participant_id' => $player->id, 'first_team_id' => $player->team_id, 'status' => LiquidationStatus::SelectingOpponent]
            : ['second_participant_id' => $player->id, 'second_team_id' => $player->team_id, 'status' => LiquidationStatus::InProgress, 'started_at' => now()]);
        $this->events->record($game, $first ? 'liquidation.first_team_selected' : 'liquidation.opponent_selected', [
            'match_id' => $match->id,
            'team_id' => $player->team_id,
            'participant_id' => $player->id,
            'drawn' => true,
        ]);
    }

    private function select(GameSession $game, Participant $actor, int $teamId, string $idempotencyKey, bool $first, ?int $participantId = null): LiquidationMatch
    {
        $match = DB::transaction(function () use ($game, $actor, $teamId, $idempotencyKey, $first, $participantId) {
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
            if ($game->settings()->value('game_mode') === 'players') {
                if (! $this->canChoose($match, $actor, $first)) {
                    throw ValidationException::withMessages(['participant_id' => $first
                        ? 'Seul le capitaine de l’équipe en tête peut désigner un joueur.'
                        : 'Seul le joueur désigné choisit son adversaire.']);
                }
                $player = $this->eligiblePlayers($game, $match, $first)->firstWhere('id', (int) $participantId);
                if (! $player) {
                    throw ValidationException::withMessages(['participant_id' => 'Ce joueur ne peut pas être désigné.']);
                }
                $match->update($first
                    ? ['first_participant_id' => $player->id, 'first_team_id' => $player->team_id, 'status' => LiquidationStatus::SelectingOpponent]
                    : ['second_participant_id' => $player->id, 'second_team_id' => $player->team_id, 'status' => LiquidationStatus::InProgress, 'started_at' => now()]);
                $game->increment('state_version');
                $game->update(['phase_deadline_at' => now()]);
                $this->events->record($game, $expectedEvent, [
                    'match_id' => $match->id,
                    'team_id' => $player->team_id,
                    'participant_id' => $player->id,
                ], $idempotencyKey, $actor);

                return $match->fresh();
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
