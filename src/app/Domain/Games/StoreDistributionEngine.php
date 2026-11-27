<?php

namespace App\Domain\Games;

use App\Enums\DistributionStatus;
use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\TeamStatus;
use App\Events\GameStateChanged;
use App\Models\GameRound;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\Participant;
use App\Models\StoreDistributionBatch;
use App\Models\Team;
use App\Models\TeamCardEffect;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StoreDistributionEngine
{
    public function __construct(
        private readonly TransferStoreOwnership $transfers,
        private readonly VictoryEvaluator $victory,
        private readonly GameEventRecorder $events,
    ) {}

    public function start(GameSession $game): StoreDistributionBatch
    {
        $round = GameRound::query()->where('game_session_id', $game->id)->where('number', $game->current_round)->firstOrFail();
        if ($existing = StoreDistributionBatch::query()->where('game_round_id', $round->id)->first()) {
            return $existing;
        }
        $miniGame = MiniGameSession::query()->where('game_round_id', $round->id)->firstOrFail();
        if (! $miniGame->winner_team_id) {
            throw ValidationException::withMessages(['distribution' => "Le vainqueur de l'inauguration n'est pas déterminé."]);
        }
        $stores = $game->stores()->whereNull('owner_team_id')->orderBy('id')->limit($game->settings->stores_per_inauguration)->get();
        $batch = StoreDistributionBatch::query()->create([
            'game_session_id' => $game->id,
            'game_round_id' => $round->id,
            'winner_team_id' => $miniGame->winner_team_id,
            'store_count' => $stores->count(),
            'status' => $stores->isEmpty() ? DistributionStatus::Completed : DistributionStatus::Pending,
            'completed_at' => $stores->isEmpty() ? now() : null,
        ]);
        foreach ($stores as $store) {
            $batch->allocations()->create(['store_id' => $store->id]);
        }
        $this->events->record($game, 'distribution.started', ['batch_id' => $batch->id, 'store_count' => $stores->count()]);

        return $batch;
    }

    public function submit(GameSession $game, Participant $actor, array $allocations, int $immuneStoreId, string $idempotencyKey): StoreDistributionBatch
    {
        $result = DB::transaction(function () use ($game, $actor, $allocations, $immuneStoreId, $idempotencyKey) {
            $game = GameSession::query()->with('settings')->lockForUpdate()->findOrFail($game->id);
            $round = $game->rounds()->where('number', $game->current_round)->firstOrFail();
            $batch = StoreDistributionBatch::query()->where('game_round_id', $round->id)->lockForUpdate()->firstOrFail();
            if ($batch->status === DistributionStatus::Completed) {
                return $batch;
            }
            if ($game->status !== GameStatus::InProgress || $game->current_phase !== GamePhaseType::StoreDistribution) {
                throw ValidationException::withMessages(['distribution' => "La répartition n'est pas ouverte."]);
            }
            if (! $actor->is_captain || $actor->team_id !== $batch->winner_team_id) {
                throw ValidationException::withMessages(['distribution' => 'Seul le capitaine vainqueur peut répartir les boutiques.']);
            }

            $expectedIds = $batch->allocations()->orderBy('store_id')->pluck('store_id')->all();
            $provided = collect($allocations)->mapWithKeys(fn ($item) => [(int) $item['store_id'] => (int) $item['team_id']]);
            $providedIds = $provided->keys()->sort()->values()->all();
            sort($expectedIds);
            if ($providedIds !== $expectedIds || ! in_array($immuneStoreId, $expectedIds, true)) {
                throw ValidationException::withMessages(['allocations' => 'Chaque boutique du lot doit être attribuée une seule fois, avec une boutique immunisée.']);
            }
            // One store per team, the winner included; a lot larger than the teams in play is spread as evenly as possible.
            $activeTeamCount = Team::query()->where('game_session_id', $game->id)->where('status', TeamStatus::Active->value)->count();
            $perTeam = max(1, (int) ceil(count($expectedIds) / max(1, $activeTeamCount)));
            if ($provided->countBy()->max() > $perTeam) {
                throw ValidationException::withMessages(['allocations' => $perTeam === 1
                    ? 'Une seule boutique par équipe : gardez-en une au plus et donnez chacune des autres à une équipe différente.'
                    : "{$perTeam} boutiques au plus par équipe."]);
            }
            $obligations = TeamCardEffect::query()->where('game_session_id', $game->id)->where('effect_key', 'kings_right')
                ->whereNull('consumed_at')->where('expires_after_round', '>=', $game->current_round)->lockForUpdate()->get();
            foreach ($obligations as $obligation) {
                if (! $provided->contains((int) $obligation->team_id)) {
                    throw ValidationException::withMessages(['allocations' => "Le Droit du Roi impose une boutique à l'équipe détentrice."]);
                }
                $obligation->update(['consumed_at' => now()]);
            }
            $teams = Team::query()->where('game_session_id', $game->id)->where('status', TeamStatus::Active->value)->whereIn('id', $provided->values())->get()->keyBy('id');
            if ($teams->count() !== $provided->values()->unique()->count()) {
                throw ValidationException::withMessages(['allocations' => 'Une équipe destinataire est invalide ou éliminée.']);
            }

            foreach ($batch->allocations()->with('store')->get() as $allocation) {
                $team = $teams->get($provided->get($allocation->store_id));
                $this->transfers->handle($allocation->store, $team, 'inauguration_distribution', "distribution:{$batch->id}:{$allocation->store_id}", $actor);
                $allocation->update(['recipient_team_id' => $team->id]);
                if ($allocation->store_id === $immuneStoreId) {
                    $allocation->store()->update(['immune_until_round' => $game->current_round]);
                    $team->update(['is_immune' => true]);
                }
            }
            $batch->update(['status' => DistributionStatus::Completed, 'immune_store_id' => $immuneStoreId, 'completed_at' => now()]);
            $game->increment('state_version');
            $game->update(['phase_deadline_at' => now()]);
            $this->events->record($game, 'distribution.completed', [
                'batch_id' => $batch->id,
                'immune_store_id' => $immuneStoreId,
                'allocations' => $provided->all(),
            ], $idempotencyKey, $actor);
            $this->victory->evaluate($game);

            return $batch->fresh();
        });
        GameStateChanged::dispatch($game->fresh());

        return $result;
    }
}
