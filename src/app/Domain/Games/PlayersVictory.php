<?php

namespace App\Domain\Games;

use App\Enums\GameStatus;
use App\Enums\TeamStatus;
use App\Models\GameSession;
use App\Models\Team;
use Illuminate\Support\Collection;

/**
 * The end of a Players game: once the last inauguration round is played, the team with the most points wins. Teams
 * tied at the top play one more decisive round (and again, as long as they stay tied).
 */
final class PlayersVictory
{
    public function __construct(private readonly GameEventRecorder $events) {}

    /** The last round is over. */
    public function isOver(GameSession $game): bool
    {
        $limit = (int) $game->settings?->round_limit;

        return $limit > 0 && (int) $game->current_round >= $limit;
    }

    /**
     * The teams with the most points (one when the game has a winner).
     *
     * @return Collection<int, Team>
     */
    public function leaders(GameSession $game): Collection
    {
        $active = $game->teams()->where('status', TeamStatus::Active->value)->orderBy('id')->get();
        $best = (int) $active->max('points');

        return $active->filter(fn (Team $team) => (int) $team->points === $best)->values();
    }

    /** At the end of the last round's liquidation: the leader wins, unless several teams share the lead. */
    public function evaluate(GameSession $game): ?Team
    {
        if ($game->status === GameStatus::Completed) {
            return $game->winner;
        }
        if (! $this->isOver($game) || $game->rounds()->where('number', $game->current_round)->value('is_final')) {
            return null;
        }
        $leaders = $this->leaders($game);
        if ($leaders->count() !== 1) {
            return null;
        }

        return $this->crown($game, $leaders->first());
    }

    public function crown(GameSession $game, Team $winner): Team
    {
        $game->update([
            'status' => GameStatus::Completed,
            'winner_team_id' => $winner->id,
            'completed_at' => now(),
            'phase_deadline_at' => null,
        ]);
        $this->events->record($game, 'game.won', ['winner_team_id' => $winner->id, 'mode' => 'players']);

        return $winner;
    }
}
