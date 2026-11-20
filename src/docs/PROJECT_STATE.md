# État du projet

## Phase actuelle

Phase 3 — Mini-jeux et enchères, terminée localement le 20 novembre 2026.

## Livré

- Fondations et moteur de jeu des Phases 1 et 2.
- Enchères secrètes réservées au capitaine, modifiables avant clôture et bornées par le solde.
- Résolution atomique : seul le gagnant paie ; une égalité utilise un nonce sécurisé conservé dans l'historique.
- Première enchère affichée puis automatiquement passée sans dotation artificielle lorsque tous les soldes sont nuls.
- Deux avantages actifs et réellement appliqués : multiplicateur ×2 et bonus final de 200 points.
- Catalogue déterministe de 12 types et 43 contenus, sans API externe ou payante.
- Première inauguration de dix questions, à 100 points par bonne réponse d'équipe.
- Réponse collective par majorité ; le capitaine départage une égalité.
- Sélection sans répétition de contenu et sans répétition consécutive du type de mini-jeu.
- Clôture automatique d'une question lorsque tous les joueurs ont répondu, ou à expiration du chronomètre.
- Arène mobile connectée : enchère, révélation, questions, progression, classement et console organisateur.
- Données secrètes filtrées côté serveur : montants adverses, réponses et solutions ne sont jamais envoyés aux autres joueurs.

## Vérifications

- Migrations et catalogue rejouables sur SQLite.
- Suite PHP complète : 48 tests réussis, 287 assertions.
- TypeScript strict et build Vite de production réussis.
- Aucun changement effectué sur le serveur de production.

## Hypothèses documentées

- Si un vote d'équipe est à égalité et que le capitaine n'a pas répondu, l'équipe ne marque pas sur cette question.
- Les mini-jeux hors quiz utilisent trois questions par manche tant qu'une configuration d'administration n'est pas disponible.
- Les avantages non encore implémentés sont catalogués mais inactifs ; ils ne peuvent donc pas être attribués.

## Limites connues

- Les formats mémoire, réflexe et observation utilisent encore le composant de question commun ; leurs animations spécialisées relèvent de la Phase 7.
- La distribution des magasins, les immunités et les liquidations commencent en Phase 4.
- Redis, Reverb et `schedule:work` restent à provisionner comme services isolés au déploiement.
- La QA visuelle automatisée reste indisponible à cause du runtime navigateur local.

## Prochaine étape

Phase 4 : lots de magasins, distribution par le vainqueur, immunité temporaire, sélection des équipes, duels, transfert intégral des biens et éliminations.
