<?php

namespace App\Domain\Games;

use App\Enums\CardInstanceStatus;
use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\ShopVisitStatus;
use App\Events\GameStateChanged;
use App\Models\AuctionResult;
use App\Models\CardInstance;
use App\Models\GameSession;
use App\Models\Participant;
use App\Models\ShopVisit;
use App\Models\TeamCardEffect;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class PowerShopEngine
{
    private const CARD_WINDOW_SECONDS = 15;

    public function __construct(
        private readonly AdjustTeamPoints $points,
        private readonly GameEventRecorder $events,
    ) {}

    public function start(GameSession $game): void
    {
        $round = $game->rounds()->where('number', $game->current_round)->firstOrFail();
        if (ShopVisit::query()->where('game_round_id', $round->id)->exists()) {
            return;
        }
        $ranking = $round->miniGameSession()->firstOrFail()->scores()->orderByDesc('score')->orderBy('id')->get();
        $eligibleCount = $round->number % 2 === 0 && $game->teams()->where('status', 'active')->count() > 2 ? 2 : 1;
        $visitors = $ranking->take($eligibleCount)->pluck('team_id');
        // Shop pass advantage: the auction winner visits the shop too, after the teams that earned it.
        $auction = AuctionResult::query()->where('game_round_id', $round->id)->with('advantage:id,key')->first();
        if ($auction?->winner_team_id && $auction->advantage?->key === 'shop_pass' && ! $visitors->contains($auction->winner_team_id)
            && $game->teams()->whereKey($auction->winner_team_id)->where('status', 'active')->exists()) {
            $visitors->push($auction->winner_team_id);
        }
        foreach ($visitors->values() as $index => $teamId) {
            ShopVisit::query()->create([
                'game_session_id' => $game->id,
                'game_round_id' => $round->id,
                'team_id' => $teamId,
                'selection_order' => $index + 1,
                'status' => $index === 0 ? ShopVisitStatus::Open : ShopVisitStatus::Waiting,
            ]);
        }
        $this->prepareOpenVisit($game, $round->id);
    }

    public function purchase(GameSession $game, Participant $actor, ?int $instanceId, bool $mystery, string $idempotencyKey): ShopVisit
    {
        $visit = DB::transaction(function () use ($game, $actor, $instanceId, $mystery, $idempotencyKey) {
            $game = GameSession::query()->with('settings')->lockForUpdate()->findOrFail($game->id);
            if ($event = $this->events->find($game, $idempotencyKey)) {
                if ($event->event_type !== 'shop.purchase') {
                    throw new ConflictHttpException("Cette clé d'idempotence appartient à une autre commande.");
                }

                return ShopVisit::query()->findOrFail($event->payload['visit_id']);
            }
            $visit = $this->authorizedVisit($game, $actor);
            if ($actor->team->cards()->where('status', CardInstanceStatus::Owned->value)->count() >= $game->settings->card_inventory_limit) {
                throw ValidationException::withMessages(['card' => "L'inventaire de l'équipe est plein."]);
            }

            $available = $this->available($game)->lockForUpdate()->get();
            if ($mystery) {
                if ($available->count() <= 2) {
                    throw ValidationException::withMessages(['card' => "La Boîte Mystère n'est plus disponible."]);
                }
                $candidates = $available->whereNotIn('id', $visit->visible_card_instance_ids ?? [])->values();
                $instance = $candidates->get(random_int(0, $candidates->count() - 1));
                $price = (int) $game->settings->mystery_box_price;
            } else {
                if (! $instanceId || ! in_array($instanceId, $visit->visible_card_instance_ids ?? [], true)) {
                    throw ValidationException::withMessages(['card' => "Cette carte n'est pas proposée pendant cette visite."]);
                }
                $instance = $available->firstWhere('id', $instanceId);
                if (! $instance) {
                    throw ValidationException::withMessages(['card' => "Cette carte vient d'être achetée."]);
                }
                $price = (int) $instance->stock->price;
            }

            $discount = TeamCardEffect::query()->where('game_session_id', $game->id)->where('team_id', $actor->team_id)
                ->where('effect_key', 'black_friday')->whereNull('consumed_at')->lockForUpdate()->first();
            if ($discount) {
                $price = intdiv($price, 2);
            }
            if ($actor->team->points < $price) {
                throw ValidationException::withMessages(['card' => 'Le solde de points est insuffisant.']);
            }
            $this->points->handle($actor->team, -$price, 'power_shop_purchase', "shop-purchase:{$visit->id}", 'card_instance', $instance->id);
            $instance->update(['owner_team_id' => $actor->team_id, 'status' => CardInstanceStatus::Owned, 'acquired_at' => now()]);
            $discount?->update(['consumed_at' => now()]);
            $visit->update([
                'status' => ShopVisitStatus::Purchased,
                'purchased_card_instance_id' => $instance->id,
                'mystery_purchase' => $mystery,
                'completed_at' => now(),
            ]);
            $game->increment('state_version');
            $this->events->record($game, 'shop.purchase', [
                'visit_id' => $visit->id,
                'card_instance_id' => $instance->id,
                'team_id' => $actor->team_id,
                'price' => $price,
                'mystery' => $mystery,
            ], $idempotencyKey, $actor);
            $this->openNext($game, $visit->game_round_id);

            return $visit->fresh();
        });
        GameStateChanged::dispatch($game->fresh());

        return $visit;
    }

    public function skip(GameSession $game, Participant $actor, string $idempotencyKey): ShopVisit
    {
        $visit = DB::transaction(function () use ($game, $actor, $idempotencyKey) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($event = $this->events->find($game, $idempotencyKey)) {
                return ShopVisit::query()->findOrFail($event->payload['visit_id']);
            }
            $visit = $this->authorizedVisit($game, $actor);
            $visit->update(['status' => ShopVisitStatus::Skipped, 'completed_at' => now()]);
            $game->increment('state_version');
            $this->events->record($game, 'shop.skipped', ['visit_id' => $visit->id, 'team_id' => $actor->team_id], $idempotencyKey, $actor);
            $this->openNext($game, $visit->game_round_id);

            return $visit->fresh();
        });
        GameStateChanged::dispatch($game->fresh());

        return $visit;
    }

    /** @return array<int, int> */
    public function closePendingVisits(GameSession $game, int $roundId): array
    {
        $visits = ShopVisit::query()
            ->where('game_session_id', $game->id)
            ->where('game_round_id', $roundId)
            ->whereIn('status', [ShopVisitStatus::Waiting->value, ShopVisitStatus::Open->value])
            ->lockForUpdate()
            ->get();

        foreach ($visits as $visit) {
            $visit->update([
                'status' => ShopVisitStatus::Skipped,
                'completed_at' => now(),
            ]);
        }

        if ($visits->isNotEmpty()) {
            $game->update(['phase_deadline_at' => now()]);
        }

        return $visits->modelKeys();
    }

    private function authorizedVisit(GameSession $game, Participant $actor): ShopVisit
    {
        if ($game->status !== GameStatus::InProgress || $game->current_phase !== GamePhaseType::PowerShop || ! $actor->is_captain) {
            throw ValidationException::withMessages(['card' => 'Vous ne pouvez pas agir dans la boutique.']);
        }
        $round = $game->rounds()->where('number', $game->current_round)->firstOrFail();

        return ShopVisit::query()->where('game_round_id', $round->id)->where('team_id', $actor->team_id)
            ->where('status', ShopVisitStatus::Open->value)->lockForUpdate()->firstOrFail();
    }

    private function available(GameSession $game)
    {
        return CardInstance::query()->where('game_session_id', $game->id)->where('status', CardInstanceStatus::Available->value)
            ->whereHas('stock', fn ($query) => $query->where('active', true))->with('stock.definition');
    }

    private function openNext(GameSession $game, int $roundId): void
    {
        $next = ShopVisit::query()->where('game_round_id', $roundId)->where('status', ShopVisitStatus::Waiting->value)->orderBy('selection_order')->first();
        if ($next) {
            $next->update(['status' => ShopVisitStatus::Open]);
            $this->prepareOpenVisit($game, $roundId);
        } else {
            $game->update(['phase_deadline_at' => now()->addSeconds($this->cardWindowSeconds($game))]);
        }
    }

    /**
     * Seconds the shop stays open after the last visit: long enough for a player to use a card that only works
     * in the shop (a card just bought included), none when no person holds such a card.
     */
    private function cardWindowSeconds(GameSession $game): int
    {
        $humanTeamIds = $game->participants()->where('is_captain', true)->where('is_bot', false)->pluck('team_id');
        $holdsShopCard = CardInstance::query()->where('game_session_id', $game->id)->whereIn('owner_team_id', $humanTeamIds)
            ->where('status', CardInstanceStatus::Owned->value)
            ->with('stock.definition:id,activation_windows,counter_card')->get()
            ->contains(fn (CardInstance $card) => ! $card->stock->definition->counter_card
                && in_array(GamePhaseType::PowerShop->value, $card->stock->definition->activation_windows, true));

        return $holdsShopCard ? self::CARD_WINDOW_SECONDS : 0;
    }

    private function prepareOpenVisit(GameSession $game, int $roundId): void
    {
        $visit = ShopVisit::query()->where('game_round_id', $roundId)->where('status', ShopVisitStatus::Open->value)->first();
        if (! $visit || $visit->visible_card_instance_ids) {
            return;
        }
        $available = $this->available($game)->get();
        if ($available->isEmpty()) {
            $visit->update(['status' => ShopVisitStatus::Skipped, 'completed_at' => now(), 'visible_card_instance_ids' => []]);
            $this->openNext($game, $roundId);

            return;
        }
        $ids = $available->shuffle()->take(2)->pluck('id')->all();
        $visit->update(['visible_card_instance_ids' => $ids]);
    }
}
