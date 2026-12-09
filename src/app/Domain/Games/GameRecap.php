<?php

namespace App\Domain\Games;

use App\Models\Answer;
use App\Models\CardActivation;
use App\Models\GameSession;
use App\Models\MemoryGameAttempt;
use App\Models\MiniGameSession;
use App\Models\PlayerRoundScore;
use App\Models\PointTransaction;
use Illuminate\Support\Collection;

/**
 * The summary of a finished game, a souvenir to share: the best player, the card played the most, the biggest
 * comeback and every team with its players' photos.
 */
final class GameRecap
{
    /** @return array<string, mixed> */
    public function build(GameSession $game): array
    {
        $teams = $game->teams()->with(['participants' => fn ($query) => $query->orderByDesc('is_captain')->orderBy('nickname')])
            ->withCount('stores')->orderBy('id')->get();
        $names = $teams->mapWithKeys(fn ($team) => [$team->id => $team->participants->pluck('nickname')->join(' & ') ?: $team->name]);

        return [
            'best_player' => $this->bestPlayer($game),
            'top_card' => $this->topCard($game),
            'comeback' => $this->comeback($game, $teams, $names),
            'teams' => $teams->map(fn ($team) => [
                'id' => $team->id,
                'name' => $team->name,
                'display_name' => $names[$team->id],
                'color' => $team->color,
                'status' => $team->status->value,
                'points' => $team->points,
                'stores_count' => $team->stores_count,
                'is_winner' => $team->id === $game->winner_team_id,
                'players' => $team->participants->map(fn ($player) => [
                    'id' => $player->id,
                    'nickname' => $player->nickname,
                    'avatar' => $player->avatar,
                    'is_captain' => (bool) $player->is_captain,
                    'is_bot' => (bool) $player->is_bot,
                ])->values(),
            ])->values(),
            'games_played' => MiniGameSession::query()->where('game_session_id', $game->id)->whereNotNull('winner_team_id')->count(),
            'cards_played' => CardActivation::query()->where('game_session_id', $game->id)->count(),
        ];
    }

    /**
     * The player who helped their team win the most games (a game counts when they answered or played in it),
     * then who played the most power cards.
     *
     * @return array<string, mixed>|null
     */
    private function bestPlayer(GameSession $game): ?array
    {
        if ($game->settings?->isPlayersMode()) {
            return $this->bestScorer($game);
        }
        $won = MiniGameSession::query()->where('game_session_id', $game->id)->whereNotNull('winner_team_id')->pluck('winner_team_id', 'id');
        $played = Answer::query()->where('game_session_id', $game->id)->get(['mini_game_session_id', 'participant_id', 'team_id'])
            ->map(fn ($answer) => [$answer->mini_game_session_id, $answer->participant_id, $answer->team_id])
            ->merge(MemoryGameAttempt::query()->whereIn('mini_game_session_id', $won->keys())->with('participant:id,team_id')->get()
                ->map(fn ($attempt) => [$attempt->mini_game_session_id, $attempt->participant_id, $attempt->participant?->team_id]))
            ->unique(fn ($row) => "{$row[0]}:{$row[1]}");
        $wins = $played->filter(fn ($row) => isset($won[$row[0]]) && $won[$row[0]] === $row[2])->countBy(fn ($row) => $row[1]);
        $cards = CardActivation::query()->where('game_session_id', $game->id)->get(['participant_id'])->countBy('participant_id');
        $candidates = $game->participants()->with('team:id,name,color')->get()
            ->map(fn ($player) => ['player' => $player, 'wins' => (int) ($wins[$player->id] ?? 0), 'cards' => (int) ($cards[$player->id] ?? 0)])
            ->filter(fn ($row) => $row['wins'] + $row['cards'] > 0)
            ->sort(fn ($left, $right) => [$right['wins'], $right['cards'], $left['player']->id] <=> [$left['wins'], $left['cards'], $right['player']->id]);
        $best = $candidates->first();
        if (! $best) {
            return null;
        }

        return [
            'id' => $best['player']->id,
            'nickname' => $best['player']->nickname,
            'avatar' => $best['player']->avatar,
            'team' => $best['player']->team?->only(['id', 'name', 'color']),
            'wins' => $best['wins'],
            'cards' => $best['cards'],
        ];
    }

    /**
     * The Players mode: the player who kept the most points for their team (the points they scored in the
     * inaugurations, less those a lost duel took away), then the one who was first most often.
     *
     * @return array<string, mixed>|null
     */
    private function bestScorer(GameSession $game): ?array
    {
        $best = PlayerRoundScore::query()->where('game_session_id', $game->id)->with('participant.team:id,name,color')->get()
            ->groupBy('participant_id')
            ->map(fn (Collection $scores) => [
                'player' => $scores->first()->participant,
                'points' => (int) $scores->sum(fn (PlayerRoundScore $score) => $score->points - $score->transferred),
                'wins' => $scores->where('position', 1)->count(),
            ])
            ->filter(fn (array $row) => $row['player'] && $row['points'] > 0)
            ->sort(fn (array $left, array $right) => [$right['points'], $right['wins'], $left['player']->id] <=> [$left['points'], $left['wins'], $right['player']->id])
            ->first();
        if (! $best) {
            return null;
        }

        return [
            'id' => $best['player']->id,
            'nickname' => $best['player']->nickname,
            'avatar' => $best['player']->avatar,
            'team' => $best['player']->team?->only(['id', 'name', 'color']),
            'wins' => $best['wins'],
            'cards' => 0,
            'points' => $best['points'],
        ];
    }

    /** @return array<string, mixed>|null */
    private function topCard(GameSession $game): ?array
    {
        $counts = CardActivation::query()->where('game_session_id', $game->id)->with('instance.stock.definition:id,key,name')->get()
            ->map(fn ($activation) => $activation->instance?->stock?->definition)->filter()
            ->groupBy('id')->map(fn (Collection $plays) => ['definition' => $plays->first(), 'count' => $plays->count()])
            ->sortByDesc('count');
        $top = $counts->first();

        return $top ? ['key' => $top['definition']->key, 'name' => $top['definition']->name, 'count' => $top['count']] : null;
    }

    /**
     * The team that climbed back the most: from its lowest balance of the game to its final points.
     *
     * @return array<string, mixed>|null
     */
    private function comeback(GameSession $game, Collection $teams, Collection $names): ?array
    {
        $lowest = PointTransaction::query()->where('game_session_id', $game->id)
            ->selectRaw('team_id, MIN(balance_after) as lowest')->groupBy('team_id')->pluck('lowest', 'team_id');
        $best = $teams->map(fn ($team) => [
            'team' => $team,
            'from' => min((int) ($lowest[$team->id] ?? $team->points), (int) $team->points),
            'to' => (int) $team->points,
        ])->map(fn ($row) => $row + ['rise' => $row['to'] - $row['from']])
            ->filter(fn ($row) => $row['rise'] > 0)->sortByDesc('rise')->first();

        return $best ? [
            'team' => ['id' => $best['team']->id, 'name' => $best['team']->name, 'display_name' => $names[$best['team']->id], 'color' => $best['team']->color],
            'from' => $best['from'],
            'to' => $best['to'],
            'rise' => $best['rise'],
        ] : null;
    }
}
