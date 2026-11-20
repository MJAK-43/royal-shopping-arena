<?php

namespace App\Domain\Games\CardEffects;

use App\Enums\CardInstanceStatus;
use App\Models\CardActivation;
use App\Models\CardInstance;
use Illuminate\Validation\ValidationException;

final class InventoryCardEffect implements CardEffect
{
    public function apply(CardActivation $activation, array $blockedTeamIds = [], array $reflectedTeamIds = []): array
    {
        $targetId = $activation->target_team_ids[0] ?? null;
        if (! $targetId || in_array($targetId, $blockedTeamIds, true)) {
            return ['stolen_card_id' => null];
        }
        $cards = CardInstance::query()->where('game_session_id', $activation->game_session_id)->where('owner_team_id', $targetId)
            ->where('status', CardInstanceStatus::Owned->value)->lockForUpdate()->get();
        if ($cards->isEmpty()) {
            throw ValidationException::withMessages(['card' => "L'équipe ciblée ne possède aucune carte inutilisée."]);
        }
        $card = $cards->values()->get(random_int(0, $cards->count() - 1));
        $card->update(['owner_team_id' => $activation->source_team_id, 'acquired_at' => now()]);

        return ['stolen_card_id' => $card->id];
    }
}
