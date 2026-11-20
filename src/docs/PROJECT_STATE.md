# État du projet

## Phase actuelle

Phase 5 — Cartes de pouvoir, terminée localement le 20 novembre 2026.

## Livré

- Phases 1 à 4 : fondations, moteur, enchères, mini-jeux, distribution et liquidation.
- Catalogue déterministe de 23 types et 25 exemplaires physiques, dont deux Boucliers Royaux et deux Interventions Royales.
- Prix, activation et stock administrables ; chaque partie reçoit un instantané immuable au lancement.
- Boutique ordonnée : premier du classement, puis deuxième une manche sur deux lorsqu’au moins trois équipes restent.
- Deux cartes visibles, Boîte Mystère excluant les cartes affichées, achat facultatif et inventaire configurable.
- Achats, débits, transferts, utilisations et réactions transactionnels et idempotents.
- Moteur d’effets extensible séparé des contrôleurs : points, boutiques, statuts, inventaire, sélection et révélation.
- Fenêtre de réaction de dix secondes pour les pouvoirs hostiles ; protection par cible et contre-cartes non contrables.
- Intégration aux inaugurations, distributions et liquidations : multiplicateur, avantage, points détournés, Droit du Roi, Ange Gardien, duel Pierre-Feuille-Ciseaux et Seconde Chance.
- Interface mobile de boutique, inventaire, activation, ciblage, espionnage et contre-pouvoirs.
- Résolution automatique des fenêtres expirées par le planificateur.

## Vérifications

- Migration Phase 5 réversible sur SQLite.
- Suite PHP complète, TypeScript strict et build Vite de production validés.
- Aucun changement effectué sur le serveur de production.

## Hypothèses documentées

- Avantage Royal ajoute 100 points à la prochaine bonne réponse d’inauguration ou un point au duel courant.
- Cadeau Empoisonné réduit de 100 points la prochaine bonne réponse de la cible si elle accepte la boutique.
- Pierre-Feuille-Ciseaux utilise trois choix collectifs ; une égalité finale conserve le départage sécurisé du duel.
- Les multiplicateurs compatibles se cumulent multiplicativement.
- Les changements administratifs du catalogue ne modifient jamais une partie déjà lancée.

## Limites connues

- Les événements Cadeau du Destin, Revanche du Dernier et récompenses surprises relèvent de la Phase 6.
- Les illustrations finales, animations spécialisées et sons relèvent de la Phase 7.
- La QA visuelle automatisée reste indisponible à cause du runtime navigateur local.

## Prochaine étape

Phase 6 : événements à cinq et trois équipes, votes secrets, cadeaux, Revanche du Dernier et ordre fixe des événements simultanés.
