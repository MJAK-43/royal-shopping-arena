<?php

namespace App\Domain\Games;

use App\Enums\TeamStatus;
use App\Models\AuctionResult;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\Participant;
use App\Models\PlayerRoundScore;
use App\Models\Team;
use App\Models\TeamCardEffect;
use Illuminate\Support\Collection;

/**
 * The ranking of an inauguration in the Players mode: every player is ranked on their own (300, 200, 100 points,
 * then 50 for every other player who played, nothing for one who did not), and their points go to their team.
 *
 * The cards on the round's points apply here: Multiplier ×2 and ×5 multiply a team's players' points, the Red card
 * cancels the points of the best player of the team it targets, the Royal advantage adds 100 points, and Diverted
 * points take the team's points from another team. The Royal bonus of the auction raises them by half.
 * The team whose players brought the most points wins the round and opens the liquidation.
 */
final class PlayerRanking
{
    public const ROYAL_ADVANTAGE_POINTS = 100;

    public function __construct(
        private readonly PlayerPerformance $performance,
        private readonly AdjustTeamPoints $points,
        private readonly GameEventRecorder $events,
    ) {}

    /**
     * Ranks the players and gives the teams their points (in a decisive round, it only ranks the contenders).
     *
     * @return array{winner_team_id: int, tie_break: array<string, mixed>|null}
     */
    public function resolve(GameSession $game, MiniGameSession $session, ?AuctionResult $auction): array
    {
        $round = $session->gameRound()->firstOrFail();
        $contenders = $round->contender_team_ids ? array_map('intval', $round->contender_team_ids) : null;
        $teams = Team::query()->where('game_session_id', $game->id)->where('status', TeamStatus::Active->value)
            ->when($contenders, fn ($query) => $query->whereIn('id', $contenders))
            ->whereIn('id', $session->scores()->pluck('team_id'))->orderBy('id')->get();
        $players = Participant::query()->where('game_session_id', $game->id)->whereIn('team_id', $teams->pluck('id'))->orderBy('id')->get();

        // Each player's rank: equal performances share a rank, and the next rank comes after all of them.
        $measured = collect($this->performance->measure($session, $players->pluck('id')->all()));
        $ordered = $measured->sort(fn (array $left, array $right) => $right <=> $left);
        $positions = [];
        $previous = null;
        $index = 0;
        foreach ($ordered as $participantId => $values) {
            $index++;
            $positions[$participantId] = $previous !== null && $values === $previous[1] ? $previous[0] : $index;
            $previous = [$positions[$participantId], $values];
        }

        $effects = TeamCardEffect::query()->where('game_session_id', $game->id)->whereNull('consumed_at')
            ->whereIn('effect_key', ['multiplier_x2', 'multiplier_x5', 'red_card', 'royal_advantage', 'diverted_points'])
            ->where(fn ($query) => $query->whereNull('expires_after_round')->orWhere('expires_after_round', '>=', $round->number))
            ->get();
        $royalBonus = $auction?->advantage?->key === 'royal_bonus' ? $auction->winner_team_id : null;

        $points = $players->mapWithKeys(function (Participant $player) use ($positions, $royalBonus, $effects) {
            $position = $positions[$player->id] ?? null;
            $amount = $position === null ? 0 : (PlayersMode::RANKING_POINTS[$position - 1] ?? PlayersMode::PARTICIPATION_POINTS);
            if ($royalBonus === $player->team_id) {
                $amount = (int) round($amount * InaugurationRankingResolver::ROYAL_BONUS_RATE);
            }
            $multiplier = $effects->where('team_id', $player->team_id)->sum(fn (TeamCardEffect $effect) => match ($effect->effect_key) {
                'multiplier_x2' => 1, 'multiplier_x5' => 4, default => 0,
            });

            return [$player->id => $amount * (1 + $multiplier)];
        });

        // The Red card: the best player of the targeted team brings nothing this round.
        $cancelled = [];
        foreach ($effects->where('effect_key', 'red_card') as $effect) {
            $targetId = (int) ($effect->payload['target_team_ids'][0] ?? 0);
            $best = $players->where('team_id', $targetId)->reject(fn (Participant $player) => in_array($player->id, $cancelled, true))
                ->sortByDesc(fn (Participant $player) => $points[$player->id] ?? 0)->first();
            if ($best && ($points[$best->id] ?? 0) > 0) {
                $cancelled[] = $best->id;
                $points[$best->id] = 0;
            }
        }

        if (! $contenders) {
            foreach ($players as $player) {
                PlayerRoundScore::query()->updateOrCreate(
                    ['game_round_id' => $round->id, 'participant_id' => $player->id],
                    [
                        'game_session_id' => $game->id,
                        'mini_game_session_id' => $session->id,
                        'team_id' => $player->team_id,
                        'position' => $positions[$player->id] ?? null,
                        'points' => (int) $points[$player->id],
                        'cancelled' => in_array($player->id, $cancelled, true),
                    ],
                );
            }
        }

        $totals = $teams->mapWithKeys(fn (Team $team) => [$team->id => (int) $players->where('team_id', $team->id)->sum(fn (Participant $player) => $points[$player->id])]);
        $bonuses = $teams->mapWithKeys(fn (Team $team) => [$team->id => self::ROYAL_ADVANTAGE_POINTS * $effects->where('team_id', $team->id)->where('effect_key', 'royal_advantage')->count()]);
        [$winnerId, $tieBreak] = $this->leader($teams, $totals->map(fn (int $total, int $teamId) => $total + $bonuses[$teamId]), $auction);

        if (! $contenders) {
            foreach ($teams as $team) {
                $this->award($game, $session, $team, $totals[$team->id], $bonuses[$team->id], $effects);
            }
            if ($auction?->advantage?->key === 'tie_crown' && ($crowned = $teams->firstWhere('id', $auction->winner_team_id))) {
                $this->points->handle($crowned, InaugurationRankingResolver::TIE_CROWN_POINTS, 'auction_advantage', "advantage-tie-crown:{$session->id}", 'auction_result', $auction->id);
            }
            if ($auction?->advantage?->key === 'bid_insurance' && $auction->winner_team_id !== $winnerId && $auction->highest_amount > 0
                && ($insured = $teams->firstWhere('id', $auction->winner_team_id))) {
                $this->points->handle($insured, (int) $auction->highest_amount, 'auction_advantage', "advantage-refund:{$session->id}", 'auction_result', $auction->id);
            }
            TeamCardEffect::query()->whereIn('id', $effects->pluck('id'))->update(['consumed_at' => now()]);
        }

        $this->events->record($game, 'players.ranked', [
            'mini_game_session_id' => $session->id,
            'winner_team_id' => $winnerId,
            'team_points' => $totals->all(),
            'cancelled_participant_ids' => $cancelled,
            'decisive' => (bool) $contenders,
        ]);

        return ['winner_team_id' => $winnerId, 'tie_break' => $tieBreak];
    }

    /**
     * The team with the most points; a tie goes to the holder of the Tie crown, or else to a verifiable draw (in a
     * decisive round, a tie is kept as such and the round is played again).
     *
     * @param  Collection<int, Team>  $teams
     * @param  Collection<int, int>  $totals
     * @return array{0: int, 1: array<string, mixed>|null}
     */
    private function leader(Collection $teams, Collection $totals, ?AuctionResult $auction): array
    {
        $best = $totals->max();
        $leaders = $totals->filter(fn (int $total) => $total === $best)->keys()->sort()->values();
        if ($leaders->count() === 1) {
            return [(int) $leaders->first(), null];
        }
        if ($auction?->advantage?->key === 'tie_crown' && $leaders->contains($auction->winner_team_id)) {
            return [(int) $auction->winner_team_id, ['candidate_team_ids' => $leaders->all(), 'advantage' => 'tie_crown']];
        }
        $nonce = random_bytes(16);
        $index = unpack('N', substr($nonce, 0, 4))[1] % $leaders->count();

        return [(int) $leaders->get($index), ['candidate_team_ids' => $leaders->all(), 'nonce' => bin2hex($nonce), 'selected_index' => $index]];
    }

    /** The team receives its players' points, taken from another team when it played Diverted points. */
    private function award(GameSession $game, MiniGameSession $session, Team $team, int $total, int $bonus, Collection $effects): void
    {
        $diverted = $effects->where('team_id', $team->id)->firstWhere('effect_key', 'diverted_points');
        $source = $diverted ? Team::query()->where('game_session_id', $game->id)->find($diverted->payload['target_team_ids'][0] ?? 0) : null;
        if ($source && $total > 0) {
            $taken = min($total, (int) $source->fresh()->points);
            if ($taken > 0) {
                $this->points->handle($source, -$taken, 'players_diverted_points', "players:{$session->id}:{$team->id}:diverted-out", 'mini_game_session', $session->id);
                $this->points->handle($team, $taken, 'players_diverted_points', "players:{$session->id}:{$team->id}:diverted-in", 'mini_game_session', $session->id);
            }
        } elseif ($total > 0) {
            $this->points->handle($team, $total, 'player_round_points', "players:{$session->id}:{$team->id}", 'mini_game_session', $session->id);
        }
        if ($bonus > 0) {
            $this->points->handle($team, $bonus, 'card_royal_advantage', "players:{$session->id}:{$team->id}:advantage", 'mini_game_session', $session->id);
        }
    }
}
