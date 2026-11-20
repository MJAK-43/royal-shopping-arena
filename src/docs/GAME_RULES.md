# Règles fonctionnelles de référence

## But

Une équipe gagne dès qu'elle possède tous les magasins. Si elle devient la seule équipe active, les magasins neutres restants lui sont attribués avant la victoire.

## Équipes et joueurs

- Mode individuel : un joueur par équipe.
- Mode équipe : réponses collectives agrégées, égalité départagée par le capitaine.
- Les décisions stratégiques appartiennent au capitaine.
- Le nombre de joueurs ne multiplie pas les points d'une équipe.

## Tour

Enchères secrètes → révélation de l'avantage → inauguration → classement → récompenses → boutique → distribution → première désignation → choix de l'adversaire → liquidation → résolution → victoire → surprise éventuelle.

Chaque transition est contrôlée par la machine à états serveur. Une expiration produit une commande automatique, idempotente et traçable. Après la surprise éventuelle, une nouvelle manche recommence aux enchères.

## Invariants

- Les équipes commencent à zéro point ; la première enchère est sautée si aucune mise positive n'est possible.
- Un contenu de mini-jeu n'est jamais réutilisé dans une partie et deux types identiques ne se suivent pas.
- Le dernier lot de magasins vaut `min(X, magasins neutres restants)`.
- Un magasin du lot courant est immunisé, sans rendre la partie interminable.
- Une carte ou un magasin n'a jamais plusieurs propriétaires.
- Chaque mutation de points est historisée.
- Les achats, transferts, cartes et liquidations sont atomiques.

## Décisions Phase 3

- Une réponse individuelle est définitive dès son enregistrement pour la question courante.
- La réponse majoritaire devient celle de l'équipe. En cas d'égalité, la réponse du capitaine gagne si elle fait partie des réponses à égalité ; sans réponse du capitaine, l'équipe ne marque pas.
- Une bonne réponse vaut 100 points par équipe pendant le quiz initial, quel que soit le nombre de joueurs.
- Les types de mini-jeux suivants utilisent trois questions par défaut jusqu'à l'ajout de leur configuration administrative.
- Seuls les avantages dont le moteur est effectif sont actifs dans le tirage.

Le prompt maître joint reste la source complète pour le catalogue des cartes et les événements.

## Décisions Phase 4

- Le gagnant de l’inauguration répartit exactement le lot courant entre les équipes actives ; il peut attribuer plusieurs boutiques à la même équipe.
- Il choisit une seule boutique du lot comme boutique immunisée. Son bénéficiaire est protégé pendant la manche.
- Tant qu’au moins trois équipes sont actives, une équipe immunisée ne peut être choisie à aucune des deux étapes de sélection.
- Avec seulement deux équipes actives, l’immunité ne bloque plus le duel final.
- Le bénéficiaire de la boutique immunisée choisit l’équipe qui part en liquidation. Le capitaine de l’équipe désignée choisit ensuite une autre équipe active et non immunisée à affronter.
- Chaque question d’inauguration et de liquidation possède un chronomètre configurable par l’organisateur.
- Le Duel Éclair comporte trois questions inédites. Chaque bonne réponse collective vaut un point de duel ; la majorité et le capitaine suivent les règles des mini-jeux.
- Une égalité après trois questions est départagée par un nonce aléatoire conservé avec la liste ordonnée des candidats et l’index choisi.
- Le perdant est éliminé ; son solde et toutes ses boutiques sont transférés au gagnant dans la même résolution transactionnelle.
- Une équipe seule active reçoit toutes les boutiques neutres avant que la partie soit marquée terminée.

## Décisions Phase 5

- Le catalogue initial contient 23 types et 25 exemplaires. Seuls Bouclier Royal et Intervention Royale possèdent deux exemplaires chacun.
- Les définitions administratives sont copiées dans un stock propre à la partie au lancement ; prix et quantités ne changent plus ensuite.
- Une équipe effectue au plus un achat par visite et conserve au maximum trois cartes par défaut.
- Une manche impaire ouvre la boutique au premier. Une manche paire l’ouvre successivement aux deux premiers si plus de deux équipes sont actives.
- La Boîte Mystère exclut les deux exemplaires visibles et disparaît lorsqu’il ne reste que deux cartes disponibles.
- Un pouvoir hostile prépare ses effets et ouvre dix secondes de réaction. Chaque contre-carte protège une cible précise et ne peut pas être contrée.
- Avantage Royal vaut 100 points supplémentaires sur la prochaine bonne réponse ou un point de duel immédiat.
- Cadeau Empoisonné applique un malus de 100 points à la prochaine bonne réponse si la boutique proposée est acceptée.
- Pierre-Feuille-Ciseaux utilise trois choix d’équipe agrégés par majorité. Une égalité finale suit le départage sécurisé existant.
- Seconde Chance ajoute un duel complet de trois questions ; ce second résultat est définitif.
- Ange Gardien laisse le transfert des biens s’exécuter mais maintient le perdant parmi les équipes actives.
- Les multiplicateurs compatibles se cumulent multiplicativement.

## Décisions Phase 6

- Le Cadeau du Destin se déclenche au maximum une fois lorsque le nombre d’équipes actives atteint exactement cinq, puis une fois lorsqu’il atteint exactement trois.
- Chaque capitaine actif dispose d’un vote secret et définitif ; le vote pour sa propre équipe est autorisé. Seuls le nombre de votes reçus et le propre choix du votant sont projetés.
- L’équipe ayant le plus de voix reçoit le cadeau. Toute égalité est résolue avec un nonce, la liste ordonnée des candidats et l’index sélectionné.
- À expiration, les votes reçus sont dépouillés. Sans aucun vote, toutes les équipes actives sont placées dans le départage afin que la partie ne reste jamais bloquée.
- Seul le capitaine bénéficiaire ouvre la boîte. Tant qu’elle reste fermée, la phase surprise ne peut pas se terminer.
- Le tirage exclut les cartes épuisées, les boutiques déjà attribuées et une pénalité de points lorsque le solde est nul. Une pénalité est plafonnée au solde et n’élimine jamais l’équipe.
- La Revanche du Dernier survient une fois, lors d’une inauguration tirée secrètement à partir de la deuxième. Le dernier reçoit gratuitement une carte disponible, sans immunité.
- Une égalité à la dernière place suit le même départage sécurisé. Un inventaire plein ou un stock épuisé produit une résolution sans carte plutôt qu’une duplication.
