<?php

namespace App\Enums;

enum GamePhaseType: string
{
    case Auction = 'auction';
    case AdvantageReveal = 'advantage_reveal';
    case Inauguration = 'inauguration';
    case Ranking = 'ranking';
    case Rewards = 'rewards';
    case PowerShop = 'power_shop';
    case StoreDistribution = 'store_distribution';
    case FirstLiquidationSelection = 'first_liquidation_selection';
    case OpponentSelection = 'opponent_selection';
    case Liquidation = 'liquidation';
    case Resolution = 'resolution';
    case VictoryCheck = 'victory_check';
    case SurpriseEvent = 'surprise_event';

    public function label(): string
    {
        return match ($this) {
            self::Auction => 'Enchères',
            self::AdvantageReveal => 'Révélation des avantages',
            self::Inauguration => 'Inauguration',
            self::Ranking => 'Classement',
            self::Rewards => 'Récompenses',
            self::PowerShop => 'Boutique des pouvoirs',
            self::StoreDistribution => 'Distribution des magasins',
            self::FirstLiquidationSelection => 'Choix de la première liquidation',
            self::OpponentSelection => "Choix de l'adversaire",
            self::Liquidation => 'Liquidation',
            self::Resolution => 'Résolution',
            self::VictoryCheck => 'Vérification de victoire',
            self::SurpriseEvent => 'Événement surprise',
        };
    }
}
