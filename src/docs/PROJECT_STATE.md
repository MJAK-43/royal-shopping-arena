# État du projet

## Phase actuelle

Phase 4 — Distribution et liquidation, terminée localement le 20 novembre 2026.

## Livré

- Fondations, moteur de jeu, enchères et mini-jeux des phases 1 à 3.
- Classement d’inauguration résolu côté serveur ; les égalités conservent un nonce de départage vérifiable.
- Lot exact de boutiques : `min(boutiques_par_inauguration, boutiques_neutres_restantes)`.
- Répartition libre par le capitaine vainqueur vers toute équipe active, avec historique de chaque transfert.
- Une boutique immunisée par lot et immunité temporaire de son bénéficiaire.
- Double sélection : le vainqueur désigne la première équipe, puis son capitaine choisit l’adversaire.
- Immunité ignorée lorsqu’il ne reste que deux équipes actives, afin de garantir une fin de partie.
- Duel Éclair en trois questions inédites, vote majoritaire et départage par le capitaine.
- Égalité finale du duel départagée par un nonce sécurisé et auditable.
- Élimination atomique : tous les points et toutes les boutiques du perdant passent au gagnant.
- Victoire immédiate quand une équipe possède toutes les boutiques ou reste seule active ; les boutiques neutres lui sont alors attribuées.
- Arène mobile pour la répartition, les sélections, le duel, la résolution et l’écran de victoire.
- Commandes critiques transactionnelles, versionnées, idempotentes et journalisées.

## Vérifications

- Migration Phase 4 réversible et catalogue rejouable sur SQLite.
- Suite PHP complète, TypeScript strict et build Vite de production validés.
- Aucun changement effectué sur le serveur de production.

## Hypothèses documentées

- Le vainqueur de l’inauguration ne peut pas se désigner lui-même comme première équipe du duel.
- Le Duel Éclair utilise trois questions inédites de la banque existante.
- Si le duel reste à égalité après trois questions, un tirage sécurisé et auditable désigne le gagnant.

## Limites connues

- Les cartes de protection, achats et récompenses relèvent de la Phase 5 et ne modifient pas encore une liquidation.
- Les animations spécialisées des mini-jeux relèvent de la Phase 7.
- Redis, Reverb et `schedule:work` restent à provisionner comme services isolés au déploiement.
- La QA visuelle automatisée reste indisponible à cause du runtime navigateur local.

## Prochaine étape

Phase 5 : récompenses, boutique des pouvoirs, inventaires, achats atomiques et cartes de protection jouées avant la liquidation.
