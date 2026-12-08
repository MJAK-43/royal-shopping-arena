<?php

namespace App\Domain\Games\CardEffects;

use App\Domain\Games\AdjustTeamPoints;
use App\Domain\Games\PlayersMode;
use App\Models\CardActivation;
use App\Models\Team;

final class PointCardEffect implements CardEffect
{
    public function __construct(private readonly AdjustTeamPoints $points) {}

    public function apply(CardActivation $activation, array $blockedTeamIds = [], array $reflectedTeamIds = []): array
    {
        $activation->loadMissing('instance.stock.definition', 'sourceTeam');
        $key = $activation->instance->stock->definition->key;
        $source = $activation->sourceTeam;
        if ($key === 'royal_treasure') {
            $this->points->handle($source, PlayersMode::TREASURE_POINTS, 'card_royal_treasure', "card:{$activation->id}:treasure");

            return ['points_gained' => PlayersMode::TREASURE_POINTS];
        }
        $targets = Team::query()->where('game_session_id', $activation->game_session_id)
            ->whereIn('id', $activation->target_team_ids ?? [])->lockForUpdate()->get();
        if ($key === 'royal_tax') {
            $targets = Team::query()->where('game_session_id', $activation->game_session_id)->where('status', 'active')
                ->whereKeyNot($source->id)->where('points', '>=', 100)->lockForUpdate()->get();
        }
        $transferred = 0;
        foreach ($targets as $target) {
            if (in_array($target->id, $blockedTeamIds, true)) {
                continue;
            }
            if ($key !== 'royal_exchange' && in_array($target->id, $reflectedTeamIds, true)) {
                $target = $source;
                $recipient = Team::query()->findOrFail($activation->target_team_ids[0]);
            } else {
                $recipient = $source;
            }
            $amount = match ($key) {
                'total_robbery' => (int) $target->points,
                'half_and_half' => intdiv((int) $target->points, 2),
                'royal_tax' => min(100, (int) $target->points),
                default => 0,
            };
            if ($key === 'royal_curse') {
                // The points are lost, nobody receives them (the cursed team is the attacker when the curse is returned).
                $cursed = in_array($target->id, $reflectedTeamIds, true) ? $source : $target;
                $lost = min(PlayersMode::CURSE_POINTS, (int) $cursed->fresh()->points);
                if ($lost > 0) {
                    $this->points->handle($cursed, -$lost, 'card_royal_curse', "card:{$activation->id}:curse:{$cursed->id}");
                }

                return ['points_lost' => $lost, 'cursed_team_id' => $cursed->id];
            }
            if ($key === 'royal_exchange') {
                $sourcePoints = (int) $source->fresh()->points;
                $targetPoints = (int) $target->fresh()->points;
                if ($sourcePoints > 0) {
                    $this->points->handle($source, -$sourcePoints, 'card_royal_exchange', "card:{$activation->id}:exchange:source:out");
                }
                if ($targetPoints > 0) {
                    $this->points->handle($target, -$targetPoints, 'card_royal_exchange', "card:{$activation->id}:exchange:target:out");
                }
                if ($targetPoints > 0) {
                    $this->points->handle($source, $targetPoints, 'card_royal_exchange', "card:{$activation->id}:exchange:source:in");
                }
                if ($sourcePoints > 0) {
                    $this->points->handle($target, $sourcePoints, 'card_royal_exchange', "card:{$activation->id}:exchange:target:in");
                }

                return ['exchanged' => [$sourcePoints, $targetPoints]];
            }
            if ($amount > 0) {
                $this->points->handle($target, -$amount, "card_{$key}", "card:{$activation->id}:team:{$target->id}:out");
                $this->points->handle($recipient, $amount, "card_{$key}", "card:{$activation->id}:team:{$target->id}:in");
                $transferred += $amount;
            }
        }

        return ['points_transferred' => $transferred];
    }
}
