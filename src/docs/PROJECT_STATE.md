# État du projet

## Phase actuelle

Phase 6 — Événements spéciaux, terminée localement le 20 novembre 2026.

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
- Cadeau du Destin déclenché une seule fois aux seuils de cinq et trois équipes actives, avec vote secret par capitaine et auto-vote autorisé.
- Départage aléatoire prouvable, ouverture obligatoire par le capitaine bénéficiaire et récompenses limitées aux ressources réellement disponibles.
- Récompenses du Destin : pénalité de points plafonnée au solde, carte disponible ou boutique neutre, sans élimination automatique.
- Revanche du Dernier planifiée secrètement à partir de la deuxième inauguration et attribution gratuite d’une carte disponible au dernier du classement.
- Ordre de résolution figé dans la machine à états : classement, récompenses, boutique, distribution, liquidation, victoire puis surprise.
- Interface mobile dédiée au vote, à l’attente du bénéficiaire, à l’ouverture et à la révélation de la récompense.

## Vérifications

- Migration Phase 6 réversible sur SQLite (montée, rollback et remontée validés).
- Suite PHP complète de 65 tests, TypeScript strict et build Vite de production validés.
- Aucun changement effectué sur le serveur de production.

## Hypothèses documentées

- Avantage Royal ajoute 100 points à la prochaine bonne réponse d’inauguration ou un point au duel courant.
- Cadeau Empoisonné réduit de 100 points la prochaine bonne réponse de la cible si elle accepte la boutique.
- Pierre-Feuille-Ciseaux utilise trois choix collectifs ; une égalité finale conserve le départage sécurisé du duel.
- Les multiplicateurs compatibles se cumulent multiplicativement.
- Les changements administratifs du catalogue ne modifient jamais une partie déjà lancée.
- La Revanche du Dernier est tirée entre la manche 2 et la dernière manche théorique de distribution ; le numéro reste absent des projections joueur.
- Si aucun vote du Destin n’est reçu avant expiration, toutes les équipes actives participent au départage sécurisé.
- Une récompense indisponible est exclue du tirage ; si toutes le sont, l’événement se résout sans récompense.

## Limites connues

- Les illustrations finales, animations spécialisées et sons relèvent de la Phase 7.
- La QA visuelle automatisée reste indisponible à cause du runtime navigateur local.

## Prochaine étape

Phase 7 : direction artistique finale, animations premium, sons, accessibilité visuelle et QA navigateur multi-écran.
