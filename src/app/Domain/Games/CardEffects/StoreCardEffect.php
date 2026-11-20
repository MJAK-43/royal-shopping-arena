<?php

namespace App\Domain\Games\CardEffects;

use App\Domain\Games\TransferStoreOwnership;
use App\Models\CardActivation;
use App\Models\Store;
use App\Models\Team;
use App\Models\TeamCardEffect;

final class StoreCardEffect implements CardEffect
{
    public function __construct(private readonly TransferStoreOwnership $stores) {}

    public function apply(CardActivation $activation, array $blockedTeamIds = [], array $reflectedTeamIds = []): array
    {
        $activation->loadMissing('instance.stock.definition', 'sourceTeam');
        $key = $activation->instance->stock->definition->key;
        $source = $activation->sourceTeam;
        $count = 0;
        if ($key === 'devils_pact') {
            foreach (Team::query()->whereIn('id', $activation->target_team_ids ?? [])->get() as $target) {
                if (in_array($target->id, $blockedTeamIds, true)) {
                    continue;
                }
                $from = in_array($target->id, $reflectedTeamIds, true) ? $source : $target;
                $to = in_array($target->id, $reflectedTeamIds, true) ? $target : $source;
                foreach ($from->stores()->get() as $store) {
                    $this->stores->handle($store, $to, 'card_devils_pact', "card:{$activation->id}:target:{$target->id}:store:{$store->id}");
                    $count++;
                }
            }
            $source->update(['is_immune' => true]);
        } elseif ($key === 'poisoned_gift') {
            $targetId = $activation->target_team_ids[0];
            if (! in_array($targetId, $blockedTeamIds, true)) {
                $store = Store::query()->where('game_session_id', $activation->game_session_id)->whereKey($activation->target_store_ids[0])->firstOrFail();
                $target = Team::query()->findOrFail($targetId);
                $this->stores->handle($store, $target, 'card_poisoned_gift', "card:{$activation->id}:store:{$store->id}");
                TeamCardEffect::query()->create([
                    'game_session_id' => $activation->game_session_id, 'team_id' => $targetId, 'card_activation_id' => $activation->id,
                    'effect_key' => 'poisoned_gift_handicap', 'payload' => ['points_penalty' => 100], 'expires_after_round' => $activation->gameRound?->number,
                ]);
                $count = 1;
            }
        } else {
            foreach (Store::query()->where('game_session_id', $activation->game_session_id)->whereIn('id', $activation->target_store_ids ?? [])->get() as $store) {
                if (! $store->owner_team_id || in_array($store->owner_team_id, $blockedTeamIds, true)) {
                    continue;
                }
                if (in_array($store->owner_team_id, $reflectedTeamIds, true)) {
                    $reflectedTarget = $store->owner;
                    $sourceStore = $source->stores()->whereNotIn('id', $activation->target_store_ids ?? [])->first();
                    if (! $sourceStore) {
                        continue;
                    }
                    $this->stores->handle($sourceStore, $reflectedTarget, "card_{$key}_reflected", "card:{$activation->id}:reflected:{$reflectedTarget->id}");
                } else {
                    $this->stores->handle($store, $source, "card_{$key}", "card:{$activation->id}:store:{$store->id}");
                }
                $count++;
            }
        }

        return ['stores_transferred' => $count];
    }
}
