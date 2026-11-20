<?php

namespace App\Domain\Games\CardEffects;

use App\Models\CardActivation;

interface CardEffect
{
    public function apply(CardActivation $activation, array $blockedTeamIds = [], array $reflectedTeamIds = []): array;
}
