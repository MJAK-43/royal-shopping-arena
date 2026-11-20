# Architecture

## Direction

L'application reste un monolithe Laravel modulaire. Vue/Inertia affiche l'état et envoie des commandes HTTP ; seul le serveur valide et modifie la partie. Reverb diffuse ensuite un état public minimal aux clients.

## Agrégat de partie

`game_sessions` porte l'état courant, le numéro de manche, la version et l'échéance. Les tables `game_rounds` et `game_phases` conservent l'historique temporel complet. Une mutation :

1. verrouille la partie ou la ressource concernée ;
2. vérifie statut, version et autorisation ;
3. détecte une répétition par clé d'idempotence ;
4. applique les écritures dans une transaction ;
5. ajoute un événement ordonné ;
6. diffuse le nouvel état après validation.

La séquence des treize phases est centralisée dans `GamePhasePlan`. L'expiration produit la même commande d'avance qu'une transition organisateur, avec une clé `timer:{game}:{version}`.

## Invariants Phase 2

- Le solde d'une équipe ne devient jamais négatif ; chaque variation crée une `point_transactions`.
- Un magasin ne possède qu'un `owner_team_id` et chaque changement crée une ligne `store_ownership_history`.
- Une commande rejouée avec la même clé n'applique pas deux fois ses effets.
- Une commande fondée sur une ancienne `state_version` reçoit un conflit HTTP 409.
- Seul l'organisateur de la partie ou un administrateur contrôle le cycle de vie.
- Les joueurs ne changent pas directement de phase.

## Temps réel

`GameStateChanged` publie uniquement le code, le statut, la phase, la manche, la version et l'échéance sur `games.{code}`. Aucune donnée secrète ou personnelle n'est diffusée. Echo recharge les données autorisées via Inertia ; un polling de dix secondes assure le repli. Les futures données secrètes utiliseront des canaux privés distincts.

## Sécurité

- Validation des commandes par `FormRequest` et contrôle du rôle.
- Transactions SQL et verrouillage pessimiste sur les mutations critiques.
- Jeton invité aléatoire 256 bits, cookie HTTP-only/SameSite=Lax/Secure sous HTTPS, empreinte SHA-256 en base.
- Secrets Reverb absents du dépôt et injectés par l'environnement.
