<?php

namespace App\Domain\Games\CardEffects;

use App\Enums\CardInstanceStatus;
use App\Models\CardActivation;
use App\Models\CardInstance;
use App\Models\Team;

final class RevealCardEffect implements CardEffect
{
    public function apply(CardActivation $activation, array $blockedTeamIds = [], array $reflectedTeamIds = []): array
    {
        $target = Team::query()->findOrFail($activation->target_team_ids[0]);
        $cards = CardInstance::query()->where('owner_team_id', $target->id)->where('status', CardInstanceStatus::Owned->value)
            ->with('stock.definition:id,key,name')->get()->map(fn ($card) => ['id' => $card->id, 'name' => $card->stock->definition->name])->all();

        return ['revealed_team_id' => $target->id, 'points' => $target->points, 'cards' => $cards];
    }
}
