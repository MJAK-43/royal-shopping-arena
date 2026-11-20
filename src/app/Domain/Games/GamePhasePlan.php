<?php

namespace App\Domain\Games;

use App\Enums\GamePhaseType;

final class GamePhasePlan
{
    /** @return list<GamePhaseType> */
    public static function all(): array
    {
        return [
            GamePhaseType::Auction,
            GamePhaseType::AdvantageReveal,
            GamePhaseType::Inauguration,
            GamePhaseType::Ranking,
            GamePhaseType::Rewards,
            GamePhaseType::PowerShop,
            GamePhaseType::StoreDistribution,
            GamePhaseType::FirstLiquidationSelection,
            GamePhaseType::OpponentSelection,
            GamePhaseType::Liquidation,
            GamePhaseType::Resolution,
            GamePhaseType::VictoryCheck,
            GamePhaseType::SurpriseEvent,
        ];
    }

    public static function first(): GamePhaseType
    {
        return self::all()[0];
    }

    public static function position(GamePhaseType $phase): int
    {
        foreach (self::all() as $index => $candidate) {
            if ($candidate === $phase) {
                return $index + 1;
            }
        }

        throw new \LogicException("Phase inconnue : {$phase->value}");
    }

    public static function next(GamePhaseType $phase): ?GamePhaseType
    {
        return self::all()[self::position($phase)] ?? null;
    }
}
