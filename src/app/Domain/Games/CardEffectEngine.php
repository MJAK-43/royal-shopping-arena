<?php

namespace App\Domain\Games;

use App\Domain\Games\CardEffects\CardEffect;
use App\Domain\Games\CardEffects\InventoryCardEffect;
use App\Domain\Games\CardEffects\PointCardEffect;
use App\Domain\Games\CardEffects\RevealCardEffect;
use App\Domain\Games\CardEffects\SelectionCardEffect;
use App\Domain\Games\CardEffects\StoreCardEffect;
use App\Domain\Games\CardEffects\TeamStatusCardEffect;
use App\Models\CardActivation;

final class CardEffectEngine
{
    public function apply(CardActivation $activation, array $blockedTeamIds = [], array $reflectedTeamIds = []): array
    {
        $handler = $activation->instance()->with('stock.definition')->firstOrFail()->stock->definition->effect_handler;
        $effect = match ($handler) {
            'point_transfer' => app(PointCardEffect::class),
            'store_transfer' => app(StoreCardEffect::class),
            'team_effect' => app(TeamStatusCardEffect::class),
            'inventory' => app(InventoryCardEffect::class),
            'selection' => app(SelectionCardEffect::class),
            'reveal' => app(RevealCardEffect::class),
            default => throw new \LogicException("Gestionnaire de carte inconnu : {$handler}"),
        };

        /** @var CardEffect $effect */
        return $effect->apply($activation, $blockedTeamIds, $reflectedTeamIds);
    }
}
