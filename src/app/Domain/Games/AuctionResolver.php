<?php

namespace App\Domain\Games;

use App\Enums\CardInstanceStatus;
use App\Models\AuctionAdvantage;
use App\Models\AuctionResult;
use App\Models\CardInstance;
use App\Models\GameRound;
use App\Models\GameSession;
use App\Models\Team;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class AuctionResolver
{
    /** Free card advantage: points given instead when no card can be given. */
    public const FREE_CARD_FALLBACK_POINTS = 150;

    public function __construct(
        private readonly AdjustTeamPoints $points,
        private readonly GameEventRecorder $events,
        private readonly MiniGameSelector $miniGames,
    ) {}

    public function resolve(GameSession $game): AuctionResult
    {
        $round = GameRound::query()
            ->where('game_session_id', $game->id)
            ->where('number', $game->current_round)
            ->firstOrFail();

        if ($existing = AuctionResult::query()->where('game_round_id', $round->id)->first()) {
            return $existing;
        }

        $miniGameType = $this->miniGames->choose($game, $round->number);
        $bids = $game->bids()->where('game_round_id', $round->id)->lockForUpdate()->get();
        $highestAmount = (int) $bids->max('amount');
        $winningBid = null;
        $tieBreak = null;

        if ($highestAmount > 0) {
            $leaders = $bids->where('amount', $highestAmount)->sortBy('team_id')->values();
            [$winningBid, $tieBreak] = $this->verifiableChoice($leaders);
        }

        $advantage = null;
        if ($winningBid) {
            $eligible = AuctionAdvantage::query()->where('active', true)->get()
                ->filter(fn (AuctionAdvantage $item) => $item->compatible_game_types === null
                    || in_array($miniGameType->slug, $item->compatible_game_types, true))
                ->values();
            if ($eligible->isNotEmpty()) {
                $advantage = $eligible->get(random_int(0, $eligible->count() - 1));
            } else {
                throw ValidationException::withMessages(['auction' => 'Aucun avantage compatible n’est disponible.']);
            }

            $this->points->handle(
                $winningBid->team,
                -$winningBid->amount,
                'auction_winning_bid',
                "auction-payment:{$round->id}",
                'bid',
                $winningBid->id,
            );
        }

        $bids->each->update(['locked_at' => now()]);
        $result = AuctionResult::query()->create([
            'game_session_id' => $game->id,
            'game_round_id' => $round->id,
            'winning_bid_id' => $winningBid?->id,
            'winner_team_id' => $winningBid?->team_id,
            'auction_advantage_id' => $advantage?->id,
            'mini_game_type_id' => $miniGameType->id,
            'highest_amount' => $highestAmount,
            'tie_break' => $tieBreak,
            'resolved_at' => now(),
        ]);

        if ($advantage?->key === 'free_card') {
            $this->giveFreeCard($game, $winningBid->team, $result);
        }

        $this->events->record($game, 'auction.resolved', [
            'round' => $round->number,
            'winner_team_id' => $winningBid?->team_id,
            'amount' => $highestAmount,
            'advantage' => $advantage?->key,
            'mini_game_type' => $miniGameType->slug,
            'tie_break' => $tieBreak,
        ]);

        return $result;
    }

    /** Free card advantage: a power card drawn from the stock, or points when the inventory is full or the stock empty. */
    private function giveFreeCard(GameSession $game, Team $team, AuctionResult $result): void
    {
        $limit = (int) ($game->settings()->value('card_inventory_limit') ?? 3);
        $owned = CardInstance::query()->where('game_session_id', $game->id)->where('owner_team_id', $team->id)
            ->where('status', CardInstanceStatus::Owned->value)->count();
        $cards = CardInstance::query()->where('game_session_id', $game->id)->where('status', CardInstanceStatus::Available->value)
            ->whereHas('stock', fn ($query) => $query->where('active', true))->lockForUpdate()->get();
        if ($owned >= $limit || $cards->isEmpty()) {
            $this->points->handle($team, self::FREE_CARD_FALLBACK_POINTS, 'auction_advantage', "advantage-free-card:{$result->id}", 'auction_result', $result->id);

            return;
        }
        $card = $cards->get(random_int(0, $cards->count() - 1));
        $card->update(['owner_team_id' => $team->id, 'status' => CardInstanceStatus::Owned, 'acquired_at' => now()]);
        $this->events->record($game, 'auction.free_card', ['team_id' => $team->id, 'card_instance_id' => $card->id]);
    }

    /** @return array{0: mixed, 1: array<string, mixed>|null} */
    private function verifiableChoice(Collection $leaders): array
    {
        if ($leaders->count() === 1) {
            return [$leaders->first(), null];
        }

        $nonce = random_bytes(16);
        $number = unpack('N', substr($nonce, 0, 4))[1];
        $index = $number % $leaders->count();

        return [$leaders->get($index), [
            'candidate_team_ids' => $leaders->pluck('team_id')->all(),
            'nonce' => bin2hex($nonce),
            'selected_index' => $index,
        ]];
    }
}
