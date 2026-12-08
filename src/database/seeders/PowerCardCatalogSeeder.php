<?php

namespace Database\Seeders;

use App\Models\CardDefinition;
use Illuminate\Database\Seeder;

class PowerCardCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $cards = [
            ['multiplier_x5', 'Multiplicateur ×5', "Multiplie par cinq les points gagnés durant l'inauguration.", 1800, 1, 'team_effect', ['inauguration'], 'none', false, false],
            ['devils_pact', 'Pacte avec le Diable', 'Immunise pour la liquidation et récupère les boutiques de deux adversaires.', 3500, 1, 'store_transfer', ['first_liquidation_selection'], 'two_teams', true, false],
            ['guardian_angel', 'Ange Gardien', "Sauve une équipe de l'élimination sans empêcher le transfert de ses biens.", 900, 1, 'team_effect', ['resolution'], 'team', false, false],
            ['double_heist', 'Double Braquage', 'Prend une boutique à chacune de deux équipes différentes.', 1600, 1, 'store_transfer', ['any'], 'two_stores', true, false],
            ['kings_right', 'Le Droit du Roi', "Impose l'attribution d'une boutique au détenteur.", 800, 1, 'team_effect', ['store_distribution'], 'none', false, false],
            ['total_robbery', 'Braquage Total', "Prend tous les points d'une équipe.", 2200, 1, 'point_transfer', ['any'], 'team', true, false],
            ['half_and_half', 'Moitié-Moitié', "Prend la moitié des points d'une équipe.", 1100, 1, 'point_transfer', ['any'], 'team', true, false],
            ['royal_advantage', 'Avantage Royal', 'Donne un avantage pendant une inauguration ou une liquidation.', 700, 1, 'team_effect', ['inauguration', 'liquidation'], 'none', false, false],
            ['diverted_points', 'Points Détournés', 'Transforme les prochains points gagnés en transfert depuis une cible.', 1200, 1, 'team_effect', ['inauguration'], 'team', true, false],
            ['rock_paper_scissors', 'Pierre-Feuille-Ciseaux', 'Remplace une liquidation subie par un duel au meilleur des trois.', 650, 1, 'team_effect', ['liquidation'], 'none', false, false],
            ['royal_exchange', 'Échange Royal', "Échange tous ses points avec ceux d'une autre équipe.", 1300, 1, 'point_transfer', ['any'], 'team', true, false],
            ['return_to_sender', "Retour à l'Envoyeur", "Renvoie à l'attaquant un vol de points ou de boutiques.", 1500, 1, 'counter', ['reaction'], 'team', false, true],
            ['veto_right', 'Droit de Veto', 'Refuse une première désignation et impose un autre choix.', 950, 1, 'selection', ['opponent_selection'], 'none', false, false],
            ['royal_spy', 'Espion Royal', "Révèle l'inventaire et les points d'une équipe.", 300, 1, 'reveal', ['any'], 'team', false, false],
            ['royal_reversal', 'Renversement Royal', 'Remplace la première équipe désignée pour la liquidation.', 1300, 1, 'selection', ['opponent_selection'], 'team', true, false],
            ['black_friday', 'Black Friday', 'Réduit de moitié le prochain achat à la boutique.', 450, 1, 'team_effect', ['any'], 'none', false, false],
            ['black_market', 'Marché Noir', "Vole au hasard une carte inutilisée d'un adversaire.", 1700, 1, 'inventory', ['any'], 'team', true, false],
            ['second_chance', 'Seconde Chance', 'Rejoue une liquidation perdue, le nouveau résultat devenant définitif.', 850, 1, 'team_effect', ['resolution'], 'none', false, false],
            ['royal_tax', 'Taxe Royale', 'Transfère 100 points de chaque équipe adverse solvable.', 800, 1, 'point_transfer', ['any'], 'all_opponents', true, false],
            ['poisoned_gift', 'Cadeau Empoisonné', 'Propose une boutique avec un handicap que la cible peut refuser.', 1000, 1, 'store_transfer', ['any'], 'team_store', true, false],
            ['coup_detat', "Coup d'État", "Prend le contrôle de la distribution d'une autre équipe.", 2500, 1, 'selection', ['store_distribution'], 'none', true, false],
            ['royal_shield', 'Bouclier Royal', 'Annule une carte hostile visant directement sa propre équipe.', 1100, 2, 'counter', ['reaction'], 'team', false, true],
            ['royal_intervention', 'Intervention Royale', 'Annule une carte hostile visant une autre équipe.', 1400, 2, 'counter', ['reaction'], 'team', false, true],
            // The cards of the Players mode only (no copy in the conquest of the mall: its deck is unchanged).
            ['royal_treasure', 'Trésor Royal', 'Votre équipe reçoit 300 points.', 700, 0, 'point_transfer', ['any'], 'none', false, false],
            ['royal_curse', 'Malédiction Royale', "Fait perdre 300 points à une équipe adverse.", 900, 0, 'point_transfer', ['any'], 'team', true, false],
            ['multiplier_x2', 'Multiplicateur ×2', "Double les points que vos joueurs gagnent pendant l'inauguration.", 900, 0, 'team_effect', ['inauguration'], 'none', false, false],
            ['red_card', 'Carton Rouge', "Les points du meilleur joueur d'une équipe adverse ne comptent pas pour cette inauguration.", 1000, 0, 'team_effect', ['inauguration'], 'team', true, false],
        ];

        foreach ($cards as [$key, $name, $description, $price, $stock, $handler, $windows, $targetMode, $hostile, $counter]) {
            CardDefinition::query()->updateOrCreate(['key' => $key], [
                'name' => $name,
                'description' => $description,
                'base_price' => $price,
                'default_stock' => $stock,
                'effect_handler' => $handler,
                'activation_windows' => $windows,
                'target_mode' => $targetMode,
                'hostile' => $hostile,
                'counter_card' => $counter,
                'active' => true,
            ]);
        }
    }
}
