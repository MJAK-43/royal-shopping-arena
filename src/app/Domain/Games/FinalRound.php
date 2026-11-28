<?php

namespace App\Domain\Games;

use App\Enums\GameStatus;
use App\Enums\TeamStatus;
use App\Models\AuctionResult;
use App\Models\GameRound;
use App\Models\GameSession;
use App\Models\Team;

/**
 * The final: when only two teams are left after eliminations, the next round is one decisive game (no auction, shop
 * or liquidation) and its winner wins the ROYAL SHOPPING ARENA. A tie is settled by another final game.
 */
final class FinalRound
{
    public function __construct(
        private readonly MiniGameSelector $miniGames,
        private readonly TransferStoreOwnership $stores,
        private readonly GameEventRecorder $events,
    ) {}

    /** Two teams left out of more: the next round is the final. */
    public function shouldStart(GameSession $game): bool
    {
        return $game->teams()->where('status', TeamStatus::Active->value)->count() === 2
            && $game->teams()->where('status', TeamStatus::Eliminated->value)->exists();
    }

    public function isFinal(GameSession $game): bool
    {
        return (bool) $game->rounds()->where('number', $game->current_round)->value('is_final');
    }

    /** Marks the round as the final and draws its game, in place of the auction. */
    public function prepare(GameSession $game, GameRound $round): void
    {
        $round->update(['is_final' => true]);
        AuctionResult::query()->create([
            'game_session_id' => $game->id,
            'game_round_id' => $round->id,
            'mini_game_type_id' => $this->miniGames->choose($game->fresh('settings'), $round->number)->id,
            'highest_amount' => 0,
            'resolved_at' => now(),
        ]);
        $this->events->record($game, 'final.started', [
            'round' => $round->number,
            'team_ids' => $game->teams()->where('status', TeamStatus::Active->value)->pluck('id')->all(),
        ]);
    }

    /** The final's winner takes every store and wins the game; the other finalist is eliminated. */
    public function crown(GameSession $game, Team $winner): void
    {
        foreach ($game->stores()->where(fn ($query) => $query->whereNull('owner_team_id')->orWhere('owner_team_id', '!=', $winner->id))->get() as $store) {
            $this->stores->handle($store, $winner, 'final_victory', "final:{$game->id}:store:{$store->id}");
        }
        $game->teams()->where('status', TeamStatus::Active->value)->whereKeyNot($winner->id)->update(['status' => TeamStatus::Eliminated->value]);
        $game->update([
            'status' => GameStatus::Completed,
            'winner_team_id' => $winner->id,
            'completed_at' => now(),
            'phase_deadline_at' => null,
        ]);
        $this->events->record($game, 'game.won', ['winner_team_id' => $winner->id, 'final' => true]);
    }
}
