# Architecture

## Direction

L'application est un monolithe Laravel modulaire. Les règles métier restent côté serveur ; Vue/Inertia affiche l'état et émet des commandes. Cette structure évite des microservices prématurés tout en gardant les domaines séparables.

## Modules prévus

- `Domain/Games` : cycle de vie d'une partie, codes, commandes et machine à états.
- `Domain/Teams` : équipes, membres, capitaines, points et statuts.
- `Domain/MiniGames` : sélection anti-répétition, réponses et scores.
- `Domain/Stores` : magasins, attribution, propriété et immunités.
- `Domain/Cards` : catalogue, instances et stratégies d'effets.
- `Domain/Liquidations` : duels, transferts et éliminations.
- `Domain/Events` : surprises et ordre de résolution.

Les contrôleurs restent fins. Les opérations d'écriture passent par des actions métier transactionnelles. Les changements futurs de phase seront des commandes idempotentes avec verrouillage pessimiste des agrégats concernés.

## Modèle Phase 1

- `users` : administrateurs et organisateurs authentifiés.
- `game_sessions` : identité, code unique, organisateur et statut.
- `game_settings` : configuration figée lors du futur lancement.
- `teams` : identité visuelle, points, statut et immunité.
- `participants` : joueur invité, équipe, capitaine, prêt, présence et empreinte de reconnexion.

Les tables des manches, magasins, transactions de points, cartes et événements seront ajoutées avec leurs domaines, pas avant leur utilisation.

## Sécurité

- Inscription publique organisateur désactivée.
- Validation serveur par `FormRequest`.
- Limitation de débit sur l'entrée joueur et les actions de présence.
- Jeton de reconnexion aléatoire 256 bits, cookie HTTP-only/SameSite=Lax/Secure sous HTTPS, empreinte SHA-256 en base.
- Capacité, phase et appartenance d'équipe revalidées sous transaction.
- Aucun secret versionné.

## Temps réel

Le polling Phase 1 est une implémentation fonctionnelle temporaire du lobby. En Phase 2, Reverb diffusera des événements privés autorisés par partie et Redis portera les files/cache. Les commandes continueront à passer par HTTP afin que le serveur reste autoritaire.
