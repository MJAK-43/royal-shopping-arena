<?php

namespace App\Domain\Games;

use App\Enums\GameStatus;
use App\Enums\TeamStatus;
use App\Models\GameSession;
use App\Models\Team;

final class VictoryEvaluator
{
    public function __construct(
        private readonly TransferStoreOwnership $stores,
        private readonly GameEventRecorder $events,
    ) {}

    public function evaluate(GameSession $game): ?Team
    {
        if ($game->status === GameStatus::Completed) {
            return $game->winner;
        }

        $active = $game->teams()->where('status', TeamStatus::Active->value)->withCount('stores')->get();
        $winner = $active->count() === 1 ? $active->first() : null;
        // Bankruptcy mode: the first team to reach the store target wins (the most stores, then points, if two do).
        $target = $game->settings?->isBankruptcyMode() ? (int) $game->settings->stores_to_win : 0;
        if (! $winner && $target > 0) {
            $winner = $active->filter(fn (Team $team) => $team->stores_count >= $target)
                ->sortByDesc(fn (Team $team) => [$team->stores_count, $team->points])->first();
        }
        if (! $winner && $game->stores()->whereNull('owner_team_id')->doesntExist()) {
            $ownerIds = $game->stores()->distinct()->pluck('owner_team_id')->filter();
            $winner = $ownerIds->count() === 1 ? $active->firstWhere('id', $ownerIds->first()) : null;
        }
        if (! $winner) {
            return null;
        }

        foreach ($game->stores()->whereNull('owner_team_id')->lockForUpdate()->get() as $store) {
            $this->stores->handle($store, $winner, 'victory_neutral_assignment', "victory:{$game->id}:store:{$store->id}");
        }
        $game->update([
            'status' => GameStatus::Completed,
            'winner_team_id' => $winner->id,
            'completed_at' => now(),
            'phase_deadline_at' => null,
        ]);
        $this->events->record($game, 'game.won', ['winner_team_id' => $winner->id]);

        return $winner;
    }
}
