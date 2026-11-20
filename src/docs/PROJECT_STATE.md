# État du projet

## Phase actuelle

Phase 2 — Moteur de jeu, terminée localement le 20 novembre 2026.

## Livré

- Fondations Phase 1 : authentification organisateur, parties, équipes, joueurs invités, reconnexion et lobby premium.
- Machine à états serveur couvrant les treize phases d'un tour et le passage automatique au tour suivant.
- Démarrage, pause, reprise, annulation et avance contrôlés par l'organisateur ou un administrateur.
- Expiration automatique des phases via `games:advance-expired` et le planificateur Laravel.
- Verrouillage transactionnel, version d'état, commandes idempotentes et journal d'événements ordonné.
- Grand livre atomique des points avec interdiction d'un solde négatif.
- Magasins neutres créés au lancement, propriétaire unique et historique atomique des transferts.
- Laravel Reverb / Echo avec événement public limité à l'état non secret et polling de secours.
- Affichage du tour, de la phase, du chronomètre et des commandes organisateur dans le lobby.

## Vérifications

- Migrations SQLite complètes et routes/planificateur validés.
- Suite PHP complète : 41 tests réussis, 166 assertions.
- Vérification TypeScript et build Vite de production réussis.
- Audit npm de production : 0 vulnérabilité connue.
- Aucun changement effectué sur le serveur de production.

## Limites connues

- Les comportements propres aux enchères et aux mini-jeux commencent en Phase 3 ; la Phase 2 fournit leurs états et transitions.
- Redis, Reverb, le worker et `schedule:work` doivent encore être provisionnés comme services isolés lors du déploiement.
- La QA visuelle automatisée reste indisponible à cause du runtime navigateur local.
- Le domaine Plesk `christmas.inovixora.com` n'existe pas encore.

## Prochaine étape

Phase 3 : enchères secrètes, saut automatique de la première enchère sans solde, quiz de capital initial, catalogue de mini-jeux, contenus déterministes et règles anti-répétition.
