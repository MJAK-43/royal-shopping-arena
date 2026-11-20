# État du projet

## Phase actuelle

Phase 1 — Fondations, terminée localement le 20 novembre 2026.

## Livré

- Laravel 13.43 / PHP 8.3, Vue 3, TypeScript strict, Inertia et Tailwind.
- Authentification organisateur avec inscription publique désactivée.
- Commande sécurisée `php artisan admin:create` pour créer un administrateur.
- Création transactionnelle d'une partie et de ses équipes.
- Code de partie aléatoire unique à six chiffres.
- Entrée joueur sans compte, choix d'équipe et premier capitaine automatique.
- Cookie HTTP-only de reconnexion ; seul son SHA-256 est conservé en base.
- Lobby mobile avec équipes, présence, état prêt, QR code et rafraîchissement serveur.
- Page d'accueil et console organisateur au style royal violet/or/bleu nuit.

## Vérifications

- 33 tests PHP réussis, 99 assertions.
- Build Vite de production réussi.
- Audit npm production : 0 vulnérabilité connue.
- Audit serveur OVH en lecture seule effectué ; aucun changement de production.

## Limites connues

- La diffusion WebSocket Reverb et Redis commence en Phase 2 ; le lobby Phase 1 utilise un polling de trois secondes.
- La QA visuelle automatisée n'a pas pu démarrer à cause du runtime navigateur local indisponible.
- Le domaine Plesk `christmas.inovixora.com` n'existe pas encore. Aucun déploiement n'a été effectué.

## Prochaine étape

Phase 2 : machine à états, invariants de tour, journal d'événements, commandes idempotentes, Reverb/Echo, Redis isolé et tests de concurrence.
