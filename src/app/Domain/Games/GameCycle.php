<?php

namespace App\Domain\Games;

use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\MiniGameSession;
use App\Models\MiniGameType;
use Illuminate\Support\Collection;

/**
 * Makes an organiser go through every game before playing one again, across all their games (restarts included).
 *
 * The current cycle is made of the games played since the last time every possible game had been played; the next
 * game is drawn among the possible games not yet in it. Inauguration and liquidation games have their own cycle.
 */
final class GameCycle
{
    private const HISTORY_LIMIT = 300;

    /**
     * Keeps, among the candidates, those not yet played in the current inauguration cycle (all of them when none is left).
     *
     * @template T of \App\Models\MiniGameType
     *
     * @param  Collection<int, T>  $candidates
     * @return Collection<int, T>
     */
    public function inauguration(GameSession $game, Collection $candidates): Collection
    {
        $history = MiniGameSession::query()
            ->whereIn('game_session_id', GameSession::query()->where('organizer_id', $game->organizer_id)->select('id'))
            ->latest('id')->limit(self::HISTORY_LIMIT)->pluck('mini_game_type_id');

        return $this->unplayed($candidates, $history);
    }

    /**
     * Same for liquidation duels.
     *
     * @template T of \App\Models\MiniGameType
     *
     * @param  Collection<int, T>  $candidates
     * @return Collection<int, T>
     */
    public function liquidation(GameSession $game, Collection $candidates, ?int $exceptMatchId = null): Collection
    {
        $history = LiquidationMatch::query()
            ->whereIn('game_session_id', GameSession::query()->where('organizer_id', $game->organizer_id)->select('id'))
            ->when($exceptMatchId, fn ($query) => $query->whereKeyNot($exceptMatchId))
            ->whereNotNull('mini_game_type_id')
            ->latest('id')->limit(self::HISTORY_LIMIT)->pluck('mini_game_type_id');

        return $this->unplayed($candidates, $history);
    }

    /**
     * @param  Collection<int, MiniGameType>  $candidates
     * @param  Collection<int, int|string>  $historyNewestFirst
     */
    private function unplayed(Collection $candidates, Collection $historyNewestFirst): Collection
    {
        $candidateIds = $candidates->pluck('id')->map(fn ($id) => (int) $id)->all();
        $played = [];
        foreach ($historyNewestFirst as $typeId) {
            $typeId = (int) $typeId;
            // The game that completed the previous cycle belongs to that cycle: the current one starts after it.
            if (array_diff($candidateIds, [...$played, $typeId]) === []) {
                break;
            }
            $played[] = $typeId;
        }
        $unplayed = $candidates->reject(fn ($type) => in_array((int) $type->id, $played, true))->values();

        return $unplayed->isEmpty() ? $candidates->values() : $unplayed;
    }
}
