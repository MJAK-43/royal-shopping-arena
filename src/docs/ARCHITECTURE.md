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

## Enchères et mini-jeux

Les mises sont stockées dans `bids` et ne sont jamais sérialisées dans l'état public. `AuctionResolver` verrouille la partie, choisit le gagnant, débite uniquement sa mise et conserve la preuve de départage. Le type de mini-jeu suivant est choisi avant l'avantage afin de garantir leur compatibilité.

`MiniGameEngine` sélectionne un contenu inédit, ouvre une échéance serveur puis agrège les réponses individuelles. Le score est attribué une seule fois à l'équipe, indépendamment du nombre de membres. `game_content_usage` possède une contrainte unique par partie et contenu ; le sélecteur exclut également le type joué à la manche précédente.

Les solutions sont masquées sur le modèle et les contrôleurs construisent des projections explicites. Le WebSocket signale seulement qu'un état a changé ; les données autorisées sont ensuite rechargées par HTTP.

## Distribution et liquidation

`StoreDistributionEngine` matérialise le lot dans `store_distribution_batches` et ses allocations avant toute décision. La contrainte unique sur `store_id` empêche une boutique d’appartenir à deux lots. La validation exige l’ensemble exact du lot, des destinataires actifs et une seule boutique immunisée.

`LiquidationSelectionEngine` applique les deux autorités successives et l’exception des deux dernières équipes. `LiquidationEngine` ouvre trois questions sans réutiliser les contenus consommés par l’inauguration ou un duel précédent. Les réponses restent individuelles et privées ; seul le score agrégé est projeté au navigateur.

La résolution transfère chaque boutique via `TransferStoreOwnership`, chaque point via `AdjustTeamPoints`, puis élimine le perdant. `VictoryEvaluator` centralise les deux conditions de victoire et l’attribution finale des boutiques neutres. Les tables `liquidation_matches`, `liquidation_questions` et `liquidation_answers` conservent la preuve complète du duel.

## Sécurité

- Validation des commandes par `FormRequest` et contrôle du rôle.
- Transactions SQL et verrouillage pessimiste sur les mutations critiques.
- Jeton invité aléatoire 256 bits, cookie HTTP-only/SameSite=Lax/Secure sous HTTPS, empreinte SHA-256 en base.
- Secrets Reverb absents du dépôt et injectés par l'environnement.

## Événements spéciaux

`SpecialEventEngine` est l’unique point d’entrée des deux événements. `surprise_events` matérialise le déclencheur unique (`destiny:5`, `destiny:3` ou `last_place_revenge`), son état, le bénéficiaire, la preuve de départage et la récompense. La contrainte unique par partie interdit tout redéclenchement concurrent.

Les choix confidentiels résident dans `surprise_votes`, avec une contrainte unique par équipe et événement. La projection Inertia n’expose jamais les cibles des autres équipes. Le dépouillement transforme l’événement en `ready_to_open` ; la machine à états refuse alors de quitter la phase avant l’ouverture par le capitaine autorisé.

Le tirage de récompense est effectué sous verrou dans la même transaction que son application. Les points réutilisent `AdjustTeamPoints`, les boutiques `TransferStoreOwnership` et les cartes les exemplaires physiques du stock de partie. `VictoryEvaluator` est exécuté après une boutique offerte. La Revanche du Dernier est résolue dans la phase Récompenses, avant toute ouverture de boutique, tandis que le Cadeau du Destin reste cantonné à la phase Surprise.

## Expérience premium

`useGameExperience` centralise les signaux sonores Web Audio, la préférence locale et les vibrations sans introduire de fichier audio lourd ni de service tiers. Les signaux ne sont initialisés qu’après une interaction utilisateur afin de respecter les politiques d’autoplay.

La Galerie Royale et le bilan final sont des projections explicites de `GamePlayController`. Les points adverses restent privés pendant la partie et deviennent publics uniquement après la victoire. Les animations sont exclusivement CSS, accélérées matériellement et désactivées par la préférence système de réduction des mouvements.

Le service worker met en cache le shell public et les actifs versionnés. Les requêtes métier, réponses Inertia et commandes mutantes restent toujours traitées par le serveur et ne sont jamais placées en cache.

## Cartes de pouvoir

`card_definitions` est le catalogue administratif. Au lancement, `CardCatalogSnapshot` copie prix et quantités dans `game_card_stocks`, puis crée chaque `card_instances` individuellement. L’unicité physique est ainsi garantie jusqu’à l’achat, au transfert et à la destruction.

`PowerShopEngine` matérialise les visites ordonnées et persiste les deux offres visibles. Il verrouille la partie, la visite et le stock avant le débit afin qu’un double clic ou deux achats concurrents ne dupliquent jamais une carte.

`CardActivationEngine` valide la fenêtre, le capitaine, les cibles et l’état de l’exemplaire. Les cartes hostiles créent une activation différée de dix secondes. Les réactions sont uniques par cible et consomment immédiatement leur contre-carte. `cards:resolve-expired` termine les activations abandonnées.

`CardEffectEngine` route vers des gestionnaires spécialisés pour les points, boutiques, statuts, inventaires, sélections et révélations. Les effets durables sont stockés dans `team_card_effects` puis consommés par le moteur concerné. Les contrôleurs ne contiennent aucune règle d’effet.
