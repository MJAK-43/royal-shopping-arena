<?php

namespace Database\Seeders;

use App\Models\AuctionAdvantage;
use App\Models\MiniGameContent;
use App\Models\MiniGameType;
use Illuminate\Database\Seeder;

class MiniGameCatalogSeeder extends Seeder
{
    private const QUESTION_IMAGES = [
        'visual_memory' => '/images/games/camera.webp',
        'fair_price' => '/images/games/sneaker.webp',
        'observation' => '/images/games/mall.webp',
        'image_puzzle' => '/images/games/mall.webp',
        'store_capture' => '/images/games/mall.webp',
    ];

    public function run(): void
    {
        $types = [
            ['general_knowledge', 'Culture générale', 'choice', 'choice-grid', 'both', 'Choisissez la bonne réponse avant la fin du chrono.', '/images/games/covers/general_knowledge.webp'],
            ['visual_memory', 'Mémoire Flash', 'choice', 'memory-pairs', 'both', 'Retournez deux cartes à la fois et retrouvez les 8 paires de photos. Le classement compare les paires trouvées, puis les erreurs et enfin le temps.', '/images/games/covers/visual_memory.webp'],
            ['fair_price', 'Le Juste Prix', 'number', 'price-slider', 'inauguration', 'Estimez le prix du produit avec le curseur. La valeur exacte rapporte les points.', '/images/games/covers/fair_price.webp'],
            ['reflex', 'Réflexes Royaux', 'choice', 'speed-tap', 'both', 'Attendez le signal puis touchez la cible correcte le plus vite possible.', '/images/games/covers/reflex.webp'],
            ['observation', 'Œil de Lynx', 'choice', 'photo-observation', 'both', 'Inspectez la photo et repérez le détail demandé.', '/images/games/covers/observation.webp'],
            ['logic', 'Logique Express', 'choice', 'logic-puzzle-mix', 'both', 'Résolvez 3 casse-têtes issus de 3 catégories différentes avant la fin du chronomètre. Les catégories et les défis changent à chaque partie.', '/images/games/covers/logic.webp'],
            ['royal_pyramid', 'Pyramide Royale', 'text', 'drag-pyramid', 'inauguration', 'Glissez les 10 objets dans les quatre étages de la pyramide. Trois niveaux partagent un seul chronomètre de 180 secondes.', '/images/games/covers/royal_pyramid.webp'],
            ['royal_baccalaureate', 'Baccalauréat Royal', 'text', 'word-columns', 'inauguration', 'Trouvez en 60 secondes un mot valide pour chacune des cinq catégories avec la lettre imposée. Trois manches par défaut, ou cinq en mode test.', '/images/games/covers/royal_baccalaureate.webp'],
            ['extreme_wheel', 'La Roue Extrême', 'number', 'extreme-wheel', 'inauguration', 'Tournez la roue trois fois. Les effets ×2 et ÷2 déclenchent une relance et se cumulent jusqu’à obtenir une valeur.', '/images/games/covers/extreme_wheel.webp'],
            ['rock_paper_scissors', 'Pierre, Feuille, Ciseaux', 'choice', 'secret-rps-duel', 'both', 'Deux capitaines choisissent secrètement leur symbole en 10 secondes. Les choix sont révélés ensemble et le premier à 3 victoires remporte le duel.', '/images/games/covers/rock_paper_scissors.webp'],
            ['royal_duel', 'Duel Royal', 'choice', 'secret-royal-card-duel', 'inauguration', 'Deux joueurs utilisent secrètement un Roi, trois Citoyens et un Esclave pendant cinq confrontations. Roi bat Citoyen, Citoyen bat Esclave et Esclave bat Roi.', '/images/games/covers/royal_duel.webp'],
            ['word_scramble', 'Lettres en Folie', 'text', 'letter-scramble', 'inauguration', 'Reconstituez trois mots en 45 secondes chacun. Après une erreur, seul le nombre de lettres bien placées est indiqué.', '/images/games/covers/word_scramble.webp'],
            ['count_words', 'Compte-Mots Royal', 'number', 'count-word-observation', 'inauguration', 'Comptez les occurrences exactes du mot doré dans trois paragraphes de difficulté croissante. Une seule réponse définitive est autorisée par manche.', '/images/games/covers/count_words.webp'],
            ['mystery_timer', 'Chrono Mystère', 'number', 'invisible-timer', 'inauguration', 'Après un compte à rebours commun, arrêtez le chronomètre invisible au plus près du temps cible. Le temps est mesuré côté serveur en millisecondes.', '/images/games/covers/mystery_timer.webp'],
            ['royal_puzzle', 'Puzzle Royal', 'text', 'royal-image-puzzle', 'inauguration', 'Observez une photographie réelle pendant 5 secondes, puis replacez ses 16 pièces avant la fin des 3 minutes.', '/images/games/puzzles/puzzle-01.webp'],
            ['click_royal', 'Click Royal', 'number', 'server-click-challenge', 'inauguration', 'Après un départ commun, réalisez le plus de clics valides possible en 30 secondes. Une égalité déclenche un duel de 10 secondes.', '/images/games/covers/click_royal.webp'],
            ['royal_number', 'Le Nombre Royal', 'number', 'secret-number-draw', 'inauguration', 'Choisissez secrètement un nombre entre 0 et 100. Le ou les joueurs les plus proches du tirage gagnent 1 point pendant trois manches, puis les premiers ex æquo se départagent.', '/images/games/covers/royal_number.webp'],
            ['royal_coin_flip', 'Pile ou Face Royal', 'choice', 'server-coin-duel', 'inauguration', 'Deux joueurs choisissent secrètement Pile ou Face pendant cinq lancers. Chaque bonne prédiction rapporte 1 point et une égalité finale déclenche une mort subite.', '/images/games/covers/royal_coin_flip.webp'],
            ['color_war', 'Guerre des Couleurs', 'number', 'live-team-color-war', 'both', 'Deux camps Rouge et Bleu disposent de 30 secondes pour conquérir la jauge adverse. Chaque clic compte et une égalité à 50/50 relance immédiatement le duel.', '/images/games/covers/color_war.webp'],
            ['royal_secret_code', 'Code Secret Royal', 'text', 'shared-image-mastermind', 'inauguration', 'Replacez cinq photographies dans l’ordre secret généré par le serveur. Les positions exactes sont verrouillées et les équipes disposent de 3 minutes.', '/images/games/covers/royal_secret_code.webp'],
            ['mystery_images', 'Images Mystères', 'text', 'four-images-one-word', 'inauguration', 'Quatre photographies partagent un point commun : trouvez le mot qui les relie avant la fin du chronomètre. Trois manches de difficulté croissante, une réponse correcte termine la manche pour toute l’équipe.', '/images/games/covers/mystery_images.webp'],
            ['royal_reflex', 'Réflexe Royal', 'number', 'surprise-reflex-button', 'inauguration', 'Le grand bouton reste gris pendant une durée imprévisible puis devient doré : cliquez immédiatement ! Le premier clic valide rapporte 100 points, le deuxième 50, et un clic trop tôt coûte 100 points à l’équipe.', '/images/games/covers/royal_reflex.webp'],
            ['royal_sequence', 'Séquence Royale', 'text', 'memory-sequence-replay', 'inauguration', 'Observez des couleurs ou des objets qui apparaissent un par un, puis reconstituez la séquence dans le même ordre. Trois manches de 5, 7 puis 10 éléments ; chaque élément à la bonne position rapporte 100 points.', '/images/games/covers/royal_sequence.webp'],
            ['royal_minefield', 'Champ Miné Royal', 'number', 'turn-based-minefield', 'inauguration', 'Chaque équipe choisit à tour de rôle une case cachée : des points de 50 à 500… ou une bombe qui efface tous ses points. La grille compte 4 cases par équipe et une bombe de moins que d’équipes (2 à 7 équipes).', '/images/games/covers/royal_minefield.webp'],
            ['ranking', 'Ordre Royal', 'choice', 'order-board', 'inauguration', 'Reconstituez le bon ordre du premier au dernier.', '/images/games/covers/ranking.webp'],
            ['mystery_word', 'Mot Mystère', 'text', 'word-reveal', 'inauguration', 'Retrouvez le mot caché grâce aux indices révélés.', '/images/games/covers/mystery_word.webp'],
            ['sequence', 'Suite Éclair', 'text', 'sequence-board', 'both', 'Trouvez l’élément qui complète la suite visuelle ou numérique.', '/images/games/covers/sequence.webp'],
            ['secret_codes', 'Coffre Secret', 'text', 'code-pad', 'both', 'Décodez les indices puis saisissez le code sur le pavé sécurisé.', '/images/games/covers/secret_codes.webp'],
            ['estimation', 'Estimation Extrême', 'number', 'range-slider', 'inauguration', 'Placez le curseur au plus proche de la valeur réelle.', '/images/games/covers/estimation.webp'],
            ['deduction', 'Enquête Royale', 'choice', 'clue-board', 'both', 'Croisez les cartes-indices pour identifier l’unique conclusion possible.', '/images/games/covers/deduction.webp'],
            ['memory_pairs', 'Paires Mystères', 'choice', 'memory-pairs', 'special', 'Retournez les cartes et reformez toutes les paires avec le moins de coups possible.', '/images/games/covers/memory_pairs.webp'],
            ['image_puzzle', 'Puzzle Photo', 'choice', 'image-puzzle', 'special', 'Recomposez une photographie réelle en replaçant ses fragments.', '/images/games/covers/image_puzzle.webp'],
            ['color_rush', 'Ruée des Couleurs', 'choice', 'color-rush', 'special', 'Touchez la couleur demandée sans vous laisser tromper par le texte.', '/images/games/covers/color_rush.webp'],
            ['click_race', 'Course au Clic', 'choice', 'target-rush', 'special', 'Capturez les cibles qui apparaissent avant vos adversaires.', '/images/games/covers/click_race.webp'],
            ['store_capture', 'Conquête des Boutiques', 'choice', 'map-capture', 'special', 'Contrôlez une carte du centre commercial et sécurisez les zones stratégiques.', '/images/games/covers/store_capture.webp'],
            ['cooperative_signal', 'Signal Coopératif', 'choice', 'team-signal', 'special', 'Chaque joueur détient une information différente : coordonnez-vous pour trouver le signal.', '/images/games/covers/cooperative_signal.webp'],
            ['interactive_auction', 'Enchère Interactive', 'number', 'live-auction', 'special', 'Gérez un budget limité et remportez les lots les plus rentables.', '/images/games/covers/interactive_auction.webp'],
            ['negotiation_market', 'Marché des Alliances', 'choice', 'negotiation', 'special', 'Échangez des ressources temporaires et négociez avant la fermeture du marché.', '/images/games/covers/negotiation_market.webp'],
            ['draw_mime', 'Dessine ou Mime', 'text', 'host-performance', 'special', 'Faites deviner le mot sans le prononcer ; l’organisateur valide la performance.', '/images/games/covers/draw_mime.webp'],
            ['wheel_fortune', 'Roue du Destin', 'choice', 'fortune-wheel', 'special', 'Faites tourner la roue et relevez le défi surprise indiqué.', '/images/games/covers/wheel_fortune.webp'],
        ];

        foreach ($types as [$slug, $name, $inputType, $mechanic, $scope, $instructions, $cover]) {
            MiniGameType::query()->updateOrCreate(['slug' => $slug], [
                'name' => $name, 'input_type' => $inputType, 'mechanic' => $mechanic,
                'gameplay_scope' => $scope, 'instructions' => $instructions,
                'cover_image' => $cover, 'active' => true,
            ]);
        }

        $products = ['baskets', 'appareil photo', 'fauteuil', 'écouteurs', 'sac', 'enceinte', 'console'];
        $prices = [95, 249, 180, 59, 135, 89, 499];
        $words = ['montre', 'sac', 'carte', 'couronne', 'vitrine', 'vendeur', 'remise'];
        $memoryPhotos = [
            '/images/games/camera.webp', '/images/games/chair.webp', '/images/games/headphones.webp', '/images/games/mall.webp',
            '/images/games/perfume.webp', '/images/games/sneaker.webp', '/images/games/sunglasses.webp', '/images/games/watch.webp',
            '/images/games/pyramid-apple.webp', '/images/games/pyramid-banana.webp', '/images/games/pyramid-bike.webp', '/images/games/pyramid-bus.webp',
            '/images/games/pyramid-car.webp', '/images/games/pyramid-crown.webp', '/images/games/pyramid-grapes.webp', '/images/games/pyramid-handbag.webp',
            '/images/games/pyramid-lamp.webp', '/images/games/pyramid-orange.webp', '/images/games/pyramid-phone.webp',
        ];
        $memoryDecks = collect(range(0, 9))->map(function (int $offset) use ($memoryPhotos) {
            $rotated = array_merge(array_slice($memoryPhotos, $offset), array_slice($memoryPhotos, 0, $offset));

            return array_slice($rotated, 0, 8);
        })->all();
        for ($i = 0; $i < 7; $i++) {
            $n = $i + 4;
            $this->content('visual_memory', "memory-{$n}", "Mémorisez : {$n} · ".($n + 3)." · {$n} · ".($n + 8).'. Quel nombre est répété ?', [(string) $n, (string) ($n + 3), (string) ($n + 8), (string) ($n + 1)], (string) $n, ['memory_images' => $memoryDecks[$i]]);
            $this->content('fair_price', "price-{$n}", "Estimez le prix affiché de ce produit ({$products[$i]}) : {$prices[$i]} €.", null, (string) $prices[$i]);
            $target = (string) (20 + $i * 2);
            $this->content('reflex', "reflex-{$n}", 'Touchez immédiatement le seul nombre pair.', [(string) (11 + $i * 2), (string) (15 + $i * 2), $target, (string) (19 + $i * 2)], $target);
            $this->content('observation', "observe-{$n}", 'Quel code est différent ?', ["A{$n}B", "A{$n}B", "A{$n}D", "A{$n}B"], "A{$n}D");
            $base = $i + 2;
            $logicAnswer = (string) ($base * 8);
            $this->content('logic', "logic-{$n}", "Quel nombre complète la suite : {$base}, ".($base * 2).', '.($base * 4).', … ?', [$logicAnswer, (string) ($base * 6), (string) ($base * 7), (string) ($base * 9)], $logicAnswer);
            $this->content('ranking', "rank-{$n}", 'Quel ordre numérique est croissant ?', ["{$n}, ".($n + 5).', '.($n + 12), ($n + 12).", {$n}, ".($n + 5), ($n + 5).", {$n}, ".($n + 12), "{$n}, ".($n + 12).', '.($n + 5)], "{$n}, ".($n + 5).', '.($n + 12));
            $this->content('mystery_word', "word-{$n}", 'Retrouvez ce mot du commerce : '.mb_strtoupper(mb_substr($words[$i], 0, 1)).str_repeat(' •', mb_strlen($words[$i]) - 1), null, $words[$i]);
            $step = $i + 2;
            $sequenceAnswer = (string) ($step * 3);
            $this->content('sequence', "sequence-{$n}", "Complétez : 0, {$step}, ".($step * 2).', …', null, $sequenceAnswer);
            $codeAnswer = (string) (($i + 7) * 4);
            $this->content('secret_codes', "code-{$n}", 'Le code est '.($i + 7).' multiplié par 4.', null, $codeAnswer);
            $estimateAnswer = (string) (($i + 2) * 60);
            $this->content('estimation', "estimate-{$n}", 'Combien de minutes dans '.($i + 2).' heure(s) ?', null, $estimateAnswer);
            $this->content('deduction', "deduce-{$n}", 'Le produit A coûte '.(20 + $i * 5).' € et coûte moins que le produit B. Lequel est le plus cher ?', ['B', 'A', 'Même prix', 'Impossible'], 'B');
        }

        foreach ([
            'memory_pairs' => ['Trouvez la carte jumelle de la couronne.', ['♕', '★', '◆', '●'], '♕'],
            'image_puzzle' => ['Quel fragment complète la photographie ?', ['Fragment A', 'Fragment B', 'Fragment C', 'Fragment D'], 'Fragment B'],
            'color_rush' => ['Touchez BLEU, quelle que soit la couleur du mot.', ['BLEU', 'ROUGE', 'VERT', 'OR'], 'BLEU'],
            'click_race' => ['Capturez la cible royale.', ['♕', '●', '■', '▲'], '♕'],
            'store_capture' => ['Quelle zone sécurise deux boutiques adjacentes ?', ['Centre', 'Nord', 'Sud', 'Entrée'], 'Centre'],
            'cooperative_signal' => ['Combinez les indices de votre équipe : OR + 2.', ['OR2', '2OR', 'OR', '22'], 'OR2'],
            'interactive_auction' => ['Quel montant engagez-vous sur le lot premium ?', null, '300'],
            'negotiation_market' => ['Quel accord protège les deux équipes ?', ['Échange équilibré', 'Tout garder', 'Abandon', 'Refus'], 'Échange équilibré'],
            'draw_mime' => ['Faites deviner : centre commercial.', null, 'centre commercial'],
            'wheel_fortune' => ['La roue indique Défi Or : choisissez la couronne.', ['♕', '●', '■', '▲'], '♕'],
        ] as $slug => [$prompt, $options, $correct]) {
            $this->content($slug, "{$slug}-demo", $prompt, $options, $correct);
        }

        foreach ([
            ['capital-france', 'Quelle est la capitale de la France ?', ['Paris', 'Lyon', 'Lille', 'Nice'], 'Paris'],
            ['planet-red', 'Quelle planète est surnommée la planète rouge ?', ['Mars', 'Vénus', 'Jupiter', 'Mercure'], 'Mars'],
            ['ocean-largest', 'Quel est le plus grand océan ?', ['Pacifique', 'Atlantique', 'Indien', 'Arctique'], 'Pacifique'],
            ['author-miserables', 'Qui a écrit Les Misérables ?', ['Victor Hugo', 'Émile Zola', 'Molière', 'Jules Verne'], 'Victor Hugo'],
            ['water-formula', "Quelle est la formule chimique de l'eau ?", ['H2O', 'CO2', 'O2', 'NaCl'], 'H2O'],
            ['continents', 'Combien compte-t-on généralement de continents ?', ['7', '5', '6', '8'], '7'],
            ['moon-earth', 'Quel est le satellite naturel de la Terre ?', ['La Lune', 'Titan', 'Europe', 'Phobos'], 'La Lune'],
            ['year-leap', 'Combien de jours compte une année bissextile ?', ['366', '365', '364', '367'], '366'],
            ['language-brazil', 'Quelle est la langue officielle du Brésil ?', ['Portugais', 'Espagnol', 'Français', 'Anglais'], 'Portugais'],
            ['triangle-sides', 'Combien de côtés possède un triangle ?', ['3', '4', '5', '6'], '3'],
        ] as [$key, $prompt, $options, $correct]) {
            $this->content('general_knowledge', $key, $prompt, $options, $correct);
        }

        $this->content('visual_memory', 'memory-colors-1', 'Dans la séquence OR — VIOLET — BLEU — OR, quelle couleur apparaît deux fois ?', ['Or', 'Violet', 'Bleu', 'Rouge'], 'Or', ['memory_images' => $memoryDecks[7]]);
        $this->content('visual_memory', 'memory-shapes-1', 'Dans la séquence ● ■ ▲ ■, quelle forme apparaît deux fois ?', ['Carré', 'Cercle', 'Triangle', 'Étoile'], 'Carré', ['memory_images' => $memoryDecks[8]]);
        $this->content('visual_memory', 'memory-words-1', 'Dans ROI — TOUR — REINE — ROI, quel mot apparaît deux fois ?', ['ROI', 'TOUR', 'REINE', 'COUR'], 'ROI', ['memory_images' => $memoryDecks[9]]);

        $this->content('fair_price', 'price-headphones', "Quel est le prix affiché d'un casque à 79 € ?", null, '79');
        $this->content('fair_price', 'price-lamp', "Quel est le prix affiché d'une lampe à 45 € ?", null, '45');
        $this->content('fair_price', 'price-watch', "Quel est le prix affiché d'une montre à 120 € ?", null, '120');

        $this->content('reflex', 'reflex-gold', 'Touchez la couleur royale demandée : OR.', ['OR', 'BLEU', 'VERT', 'ROUGE'], 'OR');
        $this->content('reflex', 'reflex-even', 'Touchez le seul nombre pair.', ['7', '9', '12', '15'], '12');
        $this->content('reflex', 'reflex-letter', 'Touchez la lettre M.', ['N', 'W', 'M', 'V'], 'M');

        $this->content('observation', 'observe-word', 'Quel mot est orthographié différemment ?', ['COURONNE', 'COURONNE', 'COURONE', 'COURONNE'], 'COURONE');
        $this->content('observation', 'observe-number', 'Quel nombre est différent ?', ['808', '808', '880', '808'], '880');
        $this->content('observation', 'observe-symbol', 'Quel symbole est unique ?', ['♛', '♛', '♕', '♛'], '♕');

        $this->content('logic', 'logic-sequence', 'Quel nombre complète 2, 4, 8, 16, … ?', ['32', '24', '18', '20'], '32');
        $this->content('logic', 'logic-intruder', "Quel élément n'est pas un fruit ?", ['Pomme', 'Poire', 'Carotte', 'Banane'], 'Carotte');
        $this->content('logic', 'logic-days', 'Si demain est mardi, quel jour sommes-nous ?', ['Lundi', 'Dimanche', 'Mercredi', 'Samedi'], 'Lundi');
        $this->seedLogicPuzzles();
        $this->seedRoyalPyramid();
        $this->seedRoyalBaccalaureate();
        $this->seedExtremeWheel();
        $this->seedRockPaperScissors();
        $this->seedRoyalDuel();
        $this->seedWordScrambles();
        $this->seedCountWords();
        $this->seedMysteryTimers();
        $this->seedRoyalPuzzles();
        $this->seedClickRoyal();
        $this->seedRoyalNumber();
        $this->seedRoyalCoinFlip();
        $this->seedColorWar();
        $this->seedRoyalSecretCode();
        $this->seedMysteryImages();
        $this->seedRoyalReflex();
        $this->seedRoyalSequence();
        $this->seedRoyalMinefield();

        $this->content('ranking', 'rank-sizes', 'Quel ordre va du plus petit au plus grand ?', ['Fourmi, chat, éléphant', 'Chat, fourmi, éléphant', 'Éléphant, chat, fourmi', 'Fourmi, éléphant, chat'], 'Fourmi, chat, éléphant');
        $this->content('ranking', 'rank-time', 'Quel ordre chronologique est correct ?', ['Matin, midi, soir', 'Soir, matin, midi', 'Midi, matin, soir', 'Matin, soir, midi'], 'Matin, midi, soir');
        $this->content('ranking', 'rank-numbers', 'Quel ordre est croissant ?', ['3, 12, 40', '12, 3, 40', '40, 12, 3', '3, 40, 12'], '3, 12, 40');

        $this->content('mystery_word', 'word-crown', 'Je se porte sur la tête des souverains. Qui suis-je ?', null, 'couronne');
        $this->content('mystery_word', 'word-store', "Je possède une vitrine et l'on y fait des achats. Qui suis-je ?", null, 'magasin');
        $this->content('mystery_word', 'word-king', 'Je règne sur un royaume. Qui suis-je ?', null, 'roi');

        $this->content('sequence', 'sequence-even', 'Complétez : 2, 4, 6, 8, …', null, '10');
        $this->content('sequence', 'sequence-five', 'Complétez : 5, 10, 15, 20, …', null, '25');
        $this->content('sequence', 'sequence-letters', 'Complétez : A, C, E, G, …', null, 'I');

        $this->content('secret_codes', 'code-shift', 'Si A=1, B=2 et C=3, que vaut CAB ?', null, '312');
        $this->content('secret_codes', 'code-reverse', 'Inversez le code 482.', null, '284');
        $this->content('secret_codes', 'code-sum', 'Le code est la somme de 14 et 9.', null, '23');

        $this->content('estimation', 'estimate-week', 'Combien de jours y a-t-il dans quatre semaines ?', null, '28');
        $this->content('estimation', 'estimate-dozen', 'Combien d’objets contiennent trois douzaines ?', null, '36');
        $this->content('estimation', 'estimate-hours', 'Combien d’heures y a-t-il dans deux jours ?', null, '48');

        $this->content('deduction', 'deduce-animal', 'Tous les chats sont des félins. Moka est un chat. Moka est donc…', ['Un félin', 'Un oiseau', 'Un poisson', 'Un reptile'], 'Un félin');
        $this->content('deduction', 'deduce-color', 'La boîte rouge est à gauche de la bleue. Laquelle est à droite ?', ['La bleue', 'La rouge', 'Aucune', 'Impossible'], 'La bleue');
        $this->content('deduction', 'deduce-age', 'Lina est plus âgée que Sam. Qui est le plus jeune ?', ['Sam', 'Lina', 'Même âge', 'Impossible'], 'Sam');

        foreach ([
            ['double_score', 'Multiplicateur ×2', 'Double les points gagnés pendant cette inauguration.', null, true],
            ['score_bonus', 'Bonus de score', 'Ajoute 200 points au score final de la manche.', null, true],
            ['extra_joker', 'Joker royal', 'Accorde un joker utilisable pendant le mini-jeu.', null, false],
            ['hint', 'Indice royal', 'Révèle un indice supplémentaire.', ['logic', 'mystery_word', 'deduction'], false],
            ['second_attempt', 'Seconde tentative', 'Autorise une seconde réponse sur une question.', ['fair_price', 'estimation', 'sequence'], false],
            ['penalty_shield', 'Bouclier de manche', 'Protège contre une pénalité du mini-jeu.', null, false],
        ] as [$key, $name, $description, $compatible, $active]) {
            AuctionAdvantage::query()->updateOrCreate(['key' => $key], [
                'name' => $name,
                'description' => $description,
                'compatible_game_types' => $compatible,
                'active' => $active,
            ]);
        }
    }

    private function content(string $typeSlug, string $key, string $prompt, ?array $options, string $correct, ?array $metadata = null): void
    {
        $type = MiniGameType::query()->where('slug', $typeSlug)->firstOrFail();
        MiniGameContent::query()->updateOrCreate(['content_key' => $key], [
            'mini_game_type_id' => $type->id,
            'prompt' => $prompt,
            'options' => $options,
            'correct_answer' => ['value' => $correct],
            // Question photos are fixed per game so that changing a catalog cover never alters a question.
            'metadata' => $metadata ?? (isset(self::QUESTION_IMAGES[$typeSlug]) ? ['image' => self::QUESTION_IMAGES[$typeSlug]] : null),
            'difficulty' => 1,
            'active' => true,
        ]);
    }

    private function seedLogicPuzzles(): void
    {
        $puzzles = [
            ['sequence-double', 'sequences', 'Suites logiques', 'Quel élément complète cette suite ?', ['32', '24', '30', '18'], '32', ['sequence' => ['2', '4', '8', '16', '?'], 'hint' => 'Chaque nombre est multiplié par 2.']],
            ['sequence-squares', 'sequences', 'Suites logiques', 'Quel nombre complète la suite des carrés ?', ['25', '20', '24', '36'], '25', ['sequence' => ['1', '4', '9', '16', '?'], 'hint' => '1², 2², 3², 4²…']],
            ['sequence-letters', 'sequences', 'Suites logiques', 'Quelle lettre vient ensuite ?', ['I', 'H', 'J', 'K'], 'I', ['sequence' => ['A', 'C', 'E', 'G', '?'], 'hint' => 'Une lettre sur deux.']],
            ['sequence-colors', 'sequences', 'Suites logiques', 'Quelle couleur complète le motif ?', ['OR', 'VIOLET', 'BLEU', 'ROUGE'], 'OR', ['sequence' => ['OR', 'VIOLET', 'OR', 'VIOLET', '?'], 'hint' => 'Deux couleurs alternent.']],

            ['intruder-shapes', 'intruder', "Trouvez l'intrus", 'Quelle forme ne respecte pas le motif ?', ['■', '●', '▲', '◆'], '■', ['symbols' => ['▲', '▲', '■', '▲'], 'hint' => 'Trois formes sont identiques.']],
            ['intruder-color', 'intruder', "Trouvez l'intrus", 'Quelle couleur est différente des autres ?', ['BLEU', 'OR', 'VERT', 'ROUGE'], 'BLEU', ['symbols' => ['OR', 'OR', 'BLEU', 'OR'], 'hint' => 'Une seule couleur apparaît une fois.']],
            ['intruder-number', 'intruder', "Trouvez l'intrus", "Quel nombre n'est pas pair ?", ['7', '2', '4', '8'], '7', ['symbols' => ['2', '4', '7', '8'], 'hint' => 'Trois nombres sont divisibles par 2.']],
            ['intruder-letter', 'intruder', "Trouvez l'intrus", "Quelle lettre n'est pas une voyelle ?", ['K', 'A', 'E', 'I'], 'K', ['symbols' => ['A', 'E', 'K', 'I'], 'hint' => 'Trois lettres sont des voyelles.']],

            ['grid-shapes', 'grids', 'Grilles logiques', 'Quel symbole remplace le point d’interrogation ?', ['■', '▲', '●', '◆'], '■', ['grid' => ['▲', '●', '■', '▲', '●', '?'], 'columns' => 3, 'hint' => 'Les deux lignes suivent le même ordre.']],
            ['grid-alternate', 'grids', 'Grilles logiques', 'Quelle forme complète la matrice ?', ['■', '●', '▲', '◆'], '■', ['grid' => ['●', '■', '●', '■', '●', '?'], 'columns' => 3, 'hint' => 'Chaque ligne alterne cercle et carré.']],
            ['grid-numbers', 'grids', 'Grilles logiques', 'Quel nombre manque dans la grille ?', ['6', '5', '7', '8'], '6', ['grid' => ['1', '2', '3', '2', '4', '?'], 'columns' => 3, 'hint' => 'La deuxième ligne vaut deux fois la première.']],
            ['grid-colors', 'grids', 'Grilles logiques', 'Quelle couleur complète la dernière case ?', ['BLEU', 'OR', 'VIOLET', 'VERT'], 'BLEU', ['grid' => ['OR', 'BLEU', 'OR', 'BLEU', 'OR', '?'], 'columns' => 3, 'hint' => 'Les couleurs alternent case après case.']],

            ['maze-crown', 'mazes', 'Chemins et labyrinthes', 'Quel chemin conduit à la couronne sans toucher les murs ?', ['→ → ↓ ↓ →', '↓ → → ↑ →', '→ ↓ ← ↓ →', '↓ ↓ → → ↑'], '→ → ↓ ↓ →', ['maze' => ['S..#', '##..', '...T'], 'hint' => 'S = départ, T = trésor, les cases sombres sont bloquées.']],
            ['maze-key', 'mazes', 'Chemins et labyrinthes', 'Quel trajet permet de rejoindre la clé ?', ['↓ ↓ → →', '→ → ↓ ↓', '↓ → ↑ →', '→ ↓ ← ↓'], '↓ ↓ → →', ['maze' => ['S#..', '.#..', '..T.'], 'hint' => 'Ne traversez jamais un mur.']],
            ['maze-gem', 'mazes', 'Chemins et labyrinthes', 'Choisissez le seul trajet valide vers le diamant.', ['→ ↓ ↓ → →', '↓ → → ↓ →', '→ → ↓ ← ↓', '↓ ↓ ← → →'], '→ ↓ ↓ → →', ['maze' => ['S.##', '#.##', '#..T'], 'hint' => 'Suivez les couloirs clairs.']],
            ['maze-tower', 'mazes', 'Chemins et labyrinthes', 'Quelle route atteint la tour ?', ['↓ → ↓ →', '→ ↓ → ↓', '↓ ↓ → ↑', '→ → ↓ ←'], '↓ → ↓ →', ['maze' => ['S#.', '..#', '#.T'], 'hint' => 'Une seule proposition évite toutes les cases bloquées.']],

            ['assembly-diamond', 'assembly', 'Pièces à assembler', 'Quelle figure obtient-on en réunissant ces deux triangles ?', ['◆', '●', '■', '★'], '◆', ['pieces' => ['◢', '◤'], 'target' => 'Assemblez les côtés les plus longs.', 'hint' => 'Deux triangles peuvent former un losange.']],
            ['assembly-square', 'assembly', 'Pièces à assembler', 'Quelle figure reconstitue ces quatre coins ?', ['■', '▲', '●', '◆'], '■', ['pieces' => ['◰', '◳', '◲', '◱'], 'target' => 'Réunissez les quatre angles droits.', 'hint' => 'Les quatre coins ferment une forme à quatre côtés.']],
            ['assembly-circle', 'assembly', 'Pièces à assembler', 'Quelle forme apparaît lorsque les deux demi-disques sont réunis ?', ['●', '◆', '▲', '■'], '●', ['pieces' => ['◐', '◑'], 'target' => 'Alignez les bords droits.', 'hint' => 'Les deux moitiés sont complémentaires.']],
            ['assembly-arrow', 'assembly', 'Pièces à assembler', 'Quel motif forment la pointe et la tige ?', ['Flèche', 'Couronne', 'Étoile', 'Clé'], 'Flèche', ['pieces' => ['▲', '▮'], 'target' => 'Placez la pointe au-dessus de la tige.', 'hint' => 'La figure indique une direction.']],

            ['deduction-chests', 'deduction_royal', 'Déduction royale', 'Un seul coffre dit vrai. Où se trouve la clé ?', ['Coffre B', 'Coffre A', 'Coffre C', 'Aucun'], 'Coffre B', ['clues' => ['Coffre A : « La clé est dans B. »', 'Coffre B : « La clé est dans A ou C. »', 'Coffre C : « La clé n’est pas dans B. »'], 'hint' => 'Une seule affirmation est vraie.']],
            ['deduction-crowns', 'deduction_royal', 'Déduction royale', 'Lina est devant Sam, Sam est devant Noor. Qui est au milieu ?', ['Sam', 'Lina', 'Noor', 'Impossible'], 'Sam', ['clues' => ['Lina > Sam', 'Sam > Noor'], 'hint' => 'Reconstituez la file de gauche à droite.']],
            ['deduction-doors', 'deduction_royal', 'Déduction royale', 'La porte rouge est à gauche de la bleue et la verte est à droite de la bleue. Quelle porte est au centre ?', ['Bleue', 'Rouge', 'Verte', 'Impossible'], 'Bleue', ['clues' => ['Rouge est à gauche de Bleue.', 'Verte est à droite de Bleue.'], 'hint' => 'Placez les trois portes sur une ligne.']],
            ['deduction-jewels', 'deduction_royal', 'Déduction royale', 'Le rubis vaut plus que l’émeraude, qui vaut plus que le saphir. Quel joyau vaut le moins ?', ['Saphir', 'Rubis', 'Émeraude', 'Même valeur'], 'Saphir', ['clues' => ['Rubis > Émeraude', 'Émeraude > Saphir'], 'hint' => 'Suivez les deux comparaisons.']],
        ];

        $keys = [];
        foreach ($puzzles as [$key, $category, $label, $prompt, $options, $correct, $visual]) {
            $contentKey = "logic-puzzle-{$key}";
            $keys[] = $contentKey;
            $this->content('logic', $contentKey, $prompt, $options, $correct, [
                'logic_category' => $category,
                'category_label' => $label,
                ...$visual,
            ]);
        }

        $logicType = MiniGameType::query()->where('slug', 'logic')->firstOrFail();
        MiniGameContent::query()->where('mini_game_type_id', $logicType->id)->whereNotIn('content_key', $keys)->update(['active' => false]);
    }

    private function seedRoyalPyramid(): void
    {
        $sets = [
            [
                'categories' => [
                    ['level' => 1, 'label' => 'Mode et accessoires', 'slots' => 4],
                    ['level' => 2, 'label' => 'Électronique', 'slots' => 3],
                    ['level' => 3, 'label' => 'Maison', 'slots' => 2],
                    ['level' => 4, 'label' => 'Beauté', 'slots' => 1],
                ],
                'items' => [
                    ['id' => 'a', 'name' => 'Basket', 'image' => '/images/games/sneaker.webp'],
                    ['id' => 'b', 'name' => 'Lunettes', 'image' => '/images/games/sunglasses.webp'],
                    ['id' => 'c', 'name' => 'Montre', 'image' => '/images/games/watch.webp'],
                    ['id' => 'd', 'name' => 'Sac', 'image' => '/images/games/pyramid-handbag.webp'],
                    ['id' => 'e', 'name' => 'Appareil photo', 'image' => '/images/games/camera.webp'],
                    ['id' => 'f', 'name' => 'Casque', 'image' => '/images/games/headphones.webp'],
                    ['id' => 'g', 'name' => 'Téléphone', 'image' => '/images/games/pyramid-phone.webp'],
                    ['id' => 'h', 'name' => 'Fauteuil', 'image' => '/images/games/chair.webp'],
                    ['id' => 'i', 'name' => 'Lampe', 'image' => '/images/games/pyramid-lamp.webp'],
                    ['id' => 'j', 'name' => 'Parfum', 'image' => '/images/games/perfume.webp'],
                ],
            ],
            [
                'categories' => [
                    ['level' => 1, 'label' => 'Fruits', 'slots' => 4],
                    ['level' => 2, 'label' => 'Véhicules', 'slots' => 3],
                    ['level' => 3, 'label' => 'Technologie', 'slots' => 2],
                    ['level' => 4, 'label' => 'Bijou royal', 'slots' => 1],
                ],
                'items' => [
                    ['id' => 'a', 'name' => 'Pomme', 'image' => '/images/games/pyramid-apple.webp'],
                    ['id' => 'b', 'name' => 'Banane', 'image' => '/images/games/pyramid-banana.webp'],
                    ['id' => 'c', 'name' => 'Orange', 'image' => '/images/games/pyramid-orange.webp'],
                    ['id' => 'd', 'name' => 'Raisin', 'image' => '/images/games/pyramid-grapes.webp'],
                    ['id' => 'e', 'name' => 'Voiture', 'image' => '/images/games/pyramid-car.webp'],
                    ['id' => 'f', 'name' => 'Autocar', 'image' => '/images/games/pyramid-bus.webp'],
                    ['id' => 'g', 'name' => 'Vélo', 'image' => '/images/games/pyramid-bike.webp'],
                    ['id' => 'h', 'name' => 'Appareil photo', 'image' => '/images/games/camera.webp'],
                    ['id' => 'i', 'name' => 'Téléphone', 'image' => '/images/games/pyramid-phone.webp'],
                    ['id' => 'j', 'name' => 'Bague royale', 'image' => '/images/games/pyramid-crown.webp'],
                ],
            ],
            [
                'categories' => [
                    ['level' => 1, 'label' => 'Objets portés', 'slots' => 4],
                    ['level' => 2, 'label' => 'Moyens de transport', 'slots' => 3],
                    ['level' => 3, 'label' => 'Fruits jaunes ou rouges', 'slots' => 2],
                    ['level' => 4, 'label' => 'Trésor précieux', 'slots' => 1],
                ],
                'items' => [
                    ['id' => 'a', 'name' => 'Basket', 'image' => '/images/games/sneaker.webp'],
                    ['id' => 'b', 'name' => 'Lunettes', 'image' => '/images/games/sunglasses.webp'],
                    ['id' => 'c', 'name' => 'Montre', 'image' => '/images/games/watch.webp'],
                    ['id' => 'd', 'name' => 'Sac', 'image' => '/images/games/pyramid-handbag.webp'],
                    ['id' => 'e', 'name' => 'Voiture', 'image' => '/images/games/pyramid-car.webp'],
                    ['id' => 'f', 'name' => 'Autocar', 'image' => '/images/games/pyramid-bus.webp'],
                    ['id' => 'g', 'name' => 'Vélo', 'image' => '/images/games/pyramid-bike.webp'],
                    ['id' => 'h', 'name' => 'Pomme', 'image' => '/images/games/pyramid-apple.webp'],
                    ['id' => 'i', 'name' => 'Banane', 'image' => '/images/games/pyramid-banana.webp'],
                    ['id' => 'j', 'name' => 'Bague royale', 'image' => '/images/games/pyramid-crown.webp'],
                ],
            ],
        ];
        $correct = 'a:1|b:1|c:1|d:1|e:2|f:2|g:2|h:3|i:3|j:4';
        foreach (range(1, 10) as $number) {
            $set = $sets[($number - 1) % count($sets)];
            $this->content(
                'royal_pyramid',
                "royal-pyramid-{$number}",
                'Placez chaque objet au bon étage de la pyramide.',
                null,
                $correct,
                [
                    'pyramid_categories' => $set['categories'],
                    'pyramid_items' => $set['items'],
                    'round_label' => "Configuration royale {$number}",
                ],
            );
        }
    }

    private function seedRoyalBaccalaureate(): void
    {
        $rounds = [
            'M' => [
                ["McDonald's", 'Mercedes', 'Microsoft', 'Michelin', 'Mattel', 'Monoprix', 'Maggi', 'Milka', 'Mango', 'Moulinex', 'Mastercard', 'Marvel'], ['Maroc', 'Marseille', 'Madrid', 'Monaco'], ['Mouton', 'Marmotte', 'Morse', 'Moustique'], ['Médecin', 'Menuisier', 'Mécanicien', 'Musicien'], ['Mangue', 'Melon', 'Mandarine', 'Mirabelle'],
            ],
            'B' => [
                ['BMW', 'Burberry', 'Bic', 'Boulanger', 'Bonduelle', 'Burger King', 'Bose', 'Balenciaga', 'Barbie', 'Bugatti', 'Benetton', 'Bjorg'], ['Belgique', 'Berlin', 'Bordeaux', 'Brésil'], ['Baleine', 'Bison', 'Blaireau', 'Boa'], ['Boulanger', 'Boucher', 'Bibliothécaire', 'Bijoutier'], ['Banane', 'Betterave', 'Brocoli', 'Brugnon'],
            ],
            'C' => [
                ['Chanel', 'Coca-Cola', 'Carrefour', 'Citroën', 'Canon', 'Cartier', 'Casio', 'Converse', 'Colgate', 'Chupa Chups', 'Céline', 'Clarins'], ['Canada', 'Cannes', 'Chili', 'Colmar'], ['Chat', 'Chien', 'Cheval', 'Crocodile'], ['Cuisinier', 'Coiffeur', 'Comptable', 'Chirurgien'], ['Cerise', 'Citron', 'Carotte', 'Chou'],
            ],
            'L' => [
                ['Lacoste', "L'Oréal", 'Lego', 'Louis Vuitton', 'Leclerc', "Levi's", 'Lindt', 'Lu', 'Lancôme', 'Lamborghini', 'Lenovo', 'Lidl'], ['Lille', 'Londres', 'Liban', 'Lisbonne'], ['Lion', 'Loup', 'Loutre', 'Lama'], ['Libraire', 'Livreur', 'Linguiste', 'Laborantin'], ['Litchi', 'Laitue', 'Lentille', 'Lime'],
            ],
            'S' => [
                ['Samsung', 'Sony', 'Sephora', 'Swatch', 'Starbucks', 'Skoda', 'Suzuki', 'Spotify', 'Seat', 'Shell', 'Supreme', 'Schweppes'], ['Suisse', 'Séoul', 'Sénégal', 'Strasbourg'], ['Singe', 'Serpent', 'Saumon', 'Souris'], ['Serrurier', 'Serveur', 'Styliste', 'Sculpteur'], ['Salade', 'Salsifis', 'Safran', 'Soja'],
            ],
            'R' => [
                ['Renault', 'Rolex', 'Ray-Ban', 'Red Bull', 'Reebok', 'Ricard', 'Rossignol', 'Roxy', 'Rolls-Royce', 'Ricoré', 'Revlon', 'Rowenta'], ['Rome', 'Rouen', 'Russie', 'Rabat'], ['Renard', 'Rhinocéros', 'Raie', 'Raton'], ['Réalisateur', 'Réceptionniste', 'Radiologue', 'Restaurateur'], ['Raisin', 'Radis', 'Rhubarbe', 'Roquette'],
            ],
            'A' => [
                ['Adidas', 'Apple', 'Amazon', 'Audi', 'Asus', 'Air France', 'Armani', 'Asics', 'Alfa Romeo', 'Activia', 'Auchan', 'Airbus'], ['Allemagne', 'Annecy', 'Algérie', 'Athènes'], ['Aigle', 'Âne', 'Antilope', 'Abeille'], ['Architecte', 'Avocat', 'Artiste', 'Agriculteur'], ['Abricot', 'Ananas', 'Artichaut', 'Avocat'],
            ],
            'P' => [
                ['Puma', 'Peugeot', 'Philips', 'Pepsi', 'Porsche', 'Prada', 'Panasonic', 'Paco Rabanne', 'Picard', 'Playmobil', 'Pampers', 'Perrier'], ['Paris', 'Portugal', 'Pérou', 'Poitiers'], ['Panda', 'Poule', 'Panthère', 'Pingouin'], ['Pompier', 'Pâtissier', 'Peintre', 'Pharmacien'], ['Pomme', 'Poire', 'Pêche', 'Poireau'],
            ],
            'D' => [
                ['Dior', 'Danone', 'Dyson', 'Decathlon', 'Disney', 'Dacia', 'Dell', 'Diesel', 'Dolce & Gabbana', 'Darty', "Domino's", 'Doritos'], ['Danemark', 'Dakar', 'Dijon', 'Dublin'], ['Dauphin', 'Dromadaire', 'Dindon', 'Dragon'], ['Dentiste', 'Décorateur', 'Développeur', 'Danseur'], ['Datte', 'Durian', 'Dolique', 'Doubeurre'],
            ],
            'T' => [
                ['Toyota', 'Tesla', 'Tefal', 'Twix', 'Tissot', 'Timberland', 'TotalEnergies', 'Toblerone', 'Tommy Hilfiger', 'TikTok', 'Tropicana', 'Toshiba'], ['Tunisie', 'Tokyo', 'Toulouse', 'Turin'], ['Tigre', 'Taupe', 'Tortue', 'Toucan'], ['Tailleur', 'Traducteur', 'Technicien', 'Tapissier'], ['Tomate', 'Topinambour', 'Tangerine', 'Taro'],
            ],
        ];
        $labels = ['Marque', 'Pays / Ville', 'Animal', 'Métier', 'Fruit / Légume'];

        foreach ($rounds as $letter => $wordLists) {
            $categories = [];
            foreach ($labels as $index => $label) {
                $categories[] = [
                    'key' => 'category_'.($index + 1),
                    'label' => $label,
                    'accepted_words' => $wordLists[$index],
                ];
            }
            $sampleAnswer = implode('|', array_map(fn (array $words) => $words[0], $wordLists));
            $this->content('royal_baccalaureate', 'royal-baccalaureate-'.mb_strtolower($letter), "Trouvez cinq mots commençant par la lettre {$letter}.", null, $sampleAnswer, [
                'letter' => $letter,
                'categories' => $categories,
            ]);
        }
    }

    private function seedExtremeWheel(): void
    {
        $segments = [100, -100, 200, -200, 300, -300, 500, -500, 1000, -1000, 0, '*2', '/2'];
        $themes = ['Or impérial', 'Rubis royal', 'Saphir nocturne', 'Émeraude', 'Violet couronne', 'Cuivre ancien', 'Givre royal', 'Néon palace', 'Velours rouge', 'Grand tournoi'];
        $keys = [];

        foreach ($themes as $index => $theme) {
            $number = $index + 1;
            $rotated = array_merge(array_slice($segments, $index), array_slice($segments, 0, $index));
            $key = "extreme-wheel-{$number}";
            $keys[] = $key;
            $this->content('extreme_wheel', $key, 'Effectuez trois tours et obtenez la valeur totale la plus élevée.', null, '0', [
                'segments' => $rotated,
                'turns' => 3,
                'theme' => $theme,
            ]);
        }

        $type = MiniGameType::query()->where('slug', 'extreme_wheel')->firstOrFail();
        MiniGameContent::query()->where('mini_game_type_id', $type->id)->whereNotIn('content_key', $keys)->update(['active' => false]);
    }

    private function seedRockPaperScissors(): void
    {
        $arenas = ['Salle du trône', 'Galerie d’or', 'Tour des duels', 'Jardin royal', 'Crypte violette', 'Place des couronnes', 'Salon rubis', 'Passage secret', 'Atrium impérial', 'Grande finale'];

        foreach (range(1, 30) as $number) {
            $arena = $arenas[($number - 1) % count($arenas)];
            $this->content('rock_paper_scissors', "rps-arena-{$number}", 'Choisissez secrètement Pierre, Feuille ou Ciseaux.', ['Pierre', 'Feuille', 'Ciseaux'], 'Pierre', [
                'arena' => $arena,
                'duel_variant' => (int) ceil($number / count($arenas)),
                'target_wins' => 3,
                'choice_seconds' => 10,
            ]);
        }
    }

    private function seedRoyalDuel(): void
    {
        $arenas = ['Salle du trône', 'Galerie d’or', 'Tour des duels', 'Atrium impérial', 'Place des couronnes', 'Salon rubis', 'Crypte violette', 'Jardin royal', 'Passage secret', 'Grande finale'];

        foreach ($arenas as $index => $arena) {
            $this->content('royal_duel', 'royal-duel-'.($index + 1), 'Choisissez secrètement une carte encore disponible.', ['Roi', 'Citoyen', 'Esclave'], 'Roi', [
                'arena' => $arena,
                'rounds' => 5,
                'choice_seconds' => 30,
                'deck' => ['Roi' => 1, 'Citoyen' => 3, 'Esclave' => 1],
            ]);
        }
    }

    private function seedWordScrambles(): void
    {
        $words = [
            ['ORANGE', 'Fruit'], ['BANANE', 'Fruit'], ['CERISE', 'Fruit'], ['ANANAS', 'Fruit'], ['PAPAYE', 'Fruit'],
            ['CANADA', 'Pays'], ['FRANCE', 'Pays'], ['JAPON', 'Pays'], ['MAROC', 'Pays'], ['SUISSE', 'Pays'],
            ['PANDA', 'Animal'], ['TIGRE', 'Animal'], ['DAUPHIN', 'Animal'], ['LAPIN', 'Animal'], ['ZEBRE', 'Animal'],
            ['CAMERA', 'Objet'], ['MONTRE', 'Objet'], ['VALISE', 'Objet'], ['LAMPE', 'Objet'], ['MIROIR', 'Objet'],
            ['AVOCAT', 'Métier'], ['POMPIER', 'Métier'], ['COIFFEUR', 'Métier'], ['DENTISTE', 'Métier'], ['CUISINIER', 'Métier'],
            ['TOYOTA', 'Marque'], ['ADIDAS', 'Marque'], ['SAMSUNG', 'Marque'], ['RENAULT', 'Marque'], ['CHANEL', 'Marque'],
        ];

        foreach ($words as $index => [$word, $category]) {
            $letters = mb_str_split($word);
            $shift = ($index % (count($letters) - 1)) + 1;
            $scrambled = array_merge(array_slice($letters, $shift), array_slice($letters, 0, $shift));
            if ($scrambled === $letters) {
                $scrambled = array_reverse($letters);
            }
            $number = $index + 1;
            $this->content('word_scramble', "word-scramble-{$number}", "Reconstituez ce mot de la catégorie {$category}.", null, $word, [
                'category' => mb_strtoupper($category),
                'letters' => $scrambled,
                'max_errors' => 5,
                'seconds' => 45,
                'pack' => intdiv($index, 3) + 1,
            ]);
        }
    }

    private function seedCountWords(): void
    {
        $packs = [
            ['roi', 'galerie centrale'], ['boutique', 'passage des lumières'], ['couronne', 'grand atrium'],
            ['trésor', 'jardin intérieur'], ['marché', 'place festive'], ['équipe', 'salon des défis'],
            ['cadeau', 'allée hivernale'], ['vitrine', 'promenade dorée'], ['client', 'hall des artisans'],
            ['palais', 'terrasse royale'],
        ];
        $lengths = [90, 135, 200];
        $seconds = [45, 60, 75];
        $difficulties = ['Facile', 'Moyen', 'Difficile'];

        foreach ($packs as $packIndex => [$word, $theme]) {
            foreach ([1, 2, 3] as $round) {
                $occurrences = 3 + (($packIndex + $round * 2) % 7);
                $paragraph = $this->observationParagraph($theme, $word, $lengths[$round - 1], $occurrences, $packIndex + $round);
                $this->content('count_words', 'count-words-'.($packIndex + 1)."-{$round}", "Combien de fois le mot « {$word} » apparaît-il dans ce texte ?", null, (string) $occurrences, [
                    'pack' => $packIndex + 1,
                    'round' => $round,
                    'difficulty' => $difficulties[$round - 1],
                    'seconds' => $seconds[$round - 1],
                    'search_word' => mb_strtoupper($word),
                    'paragraph' => $paragraph,
                    'word_count' => $lengths[$round - 1],
                ]);
            }
        }
    }

    private function seedMysteryTimers(): void
    {
        $targets = [18.50, 22.00, 27.30, 31.75, 36.00, 42.40, 47.00, 52.60, 58.25, 63.00, 67.80, 70.00, 74.50, 79.20, 83.00, 88.75, 94.00, 101.30, 108.00, 115.50];
        foreach ($targets as $index => $seconds) {
            $targetMs = (int) round($seconds * 1000);
            $this->content('mystery_timer', 'mystery-timer-'.($index + 1), 'Arrêtez le chronomètre invisible au plus près de l’objectif.', null, (string) $targetMs, [
                'target_ms' => $targetMs,
                'countdown_seconds' => 3,
                'safety_seconds' => 30,
                'variant' => $index + 1,
            ]);
        }
    }

    private function seedRoyalPuzzles(): void
    {
        $titles = [
            'La galerie de verre', 'L’atrium royal', 'La promenade lumineuse', 'Le palais commercial',
            'Les balcons dorés', 'La grande galerie', 'Le cœur du centre', 'Le marché aux lumières',
            'La fête d’hiver', 'Le palais de Jaipur', 'Le marché vu du ciel', 'Le lac des montagnes',
            'Les montgolfières royales', 'Le miroir alpin', 'Le lac turquoise', 'Les sommets enneigés',
        ];

        foreach ($titles as $index => $title) {
            $pieces = range(0, 15);
            $shift = (($index * 5) + 3) % 15 + 1;
            $order = array_merge(array_slice($pieces, $shift), array_slice($pieces, 0, $shift));
            if ($index % 2 === 1) {
                $order = array_merge(array_slice($order, 8), array_slice($order, 0, 8));
            }

            $number = $index + 1;
            $this->content('royal_puzzle', "royal-puzzle-{$number}", "Reconstituez : {$title}.", null, 'completed', [
                'image' => '/images/games/puzzles/puzzle-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT).'.webp',
                'title' => $title,
                'grid' => 4,
                'initial_order' => $order,
                'preview_seconds' => 5,
                'countdown_seconds' => 3,
                'seconds' => 180,
            ]);
        }
    }

    private function seedClickRoyal(): void
    {
        $this->content('click_royal', 'click-royal-main', 'Cliquez le plus de fois possible en 30 secondes.', null, '0', [
            'round' => 1,
            'seconds' => 30,
            'countdown_seconds' => 3,
            'tie_break' => false,
        ]);
        $this->content('click_royal', 'click-royal-tie-break', 'Duel de départage : cliquez le plus de fois possible en 10 secondes.', null, '0', [
            'round' => 2,
            'seconds' => 10,
            'countdown_seconds' => 3,
            'tie_break' => true,
        ]);
    }

    private function seedRoyalNumber(): void
    {
        $targets = [7, 42, 88, 19, 63, 3, 74, 51, 96, 28, 11, 67, 35, 82, 0, 100, 46, 23, 91, 58, 14, 79, 32, 69, 5, 54, 86, 39, 72, 17];

        foreach ($targets as $index => $target) {
            $this->content('royal_number', 'royal-number-'.($index + 1), 'Choisissez secrètement un nombre entre 0 et 100.', null, (string) $target, [
                'min' => 0,
                'max' => 100,
                'choice_seconds' => 30,
                'variant' => $index + 1,
            ]);
        }
    }

    private function seedRoyalCoinFlip(): void
    {
        foreach (range(1, 30) as $number) {
            $result = $number % 2 === 1 ? 'Pile' : 'Face';
            $this->content('royal_coin_flip', "royal-coin-flip-{$number}", 'Choisissez secrètement Pile ou Face.', ['Pile', 'Face'], $result, [
                'choice_seconds' => 15,
                'variant' => $number,
            ]);
        }
    }

    private function seedColorWar(): void
    {
        foreach (range(1, 10) as $number) {
            $this->content('color_war', "color-war-{$number}", 'Cliquez pour conquérir la jauge adverse pendant 30 secondes.', null, '0', [
                'duration_seconds' => 30,
                'countdown_seconds' => 3,
                'percent_per_net_click' => 0.5,
                'arena' => $number,
            ]);
        }
    }

    private function seedRoyalSecretCode(): void
    {
        $images = [
            ['camera', '/images/games/camera.webp', 'Appareil photo'],
            ['chair', '/images/games/chair.webp', 'Fauteuil'],
            ['headphones', '/images/games/headphones.webp', 'Casque'],
            ['perfume', '/images/games/perfume.webp', 'Parfum'],
            ['sneaker', '/images/games/sneaker.webp', 'Basket'],
            ['sunglasses', '/images/games/sunglasses.webp', 'Lunettes'],
            ['watch', '/images/games/watch.webp', 'Montre'],
            ['apple', '/images/games/pyramid-apple.webp', 'Pomme'],
            ['car', '/images/games/pyramid-car.webp', 'Voiture'],
            ['crown', '/images/games/pyramid-crown.webp', 'Couronne'],
        ];

        foreach (range(0, 19) as $index) {
            $pool = array_merge(array_slice($images, $index % count($images)), array_slice($images, 0, $index % count($images)));
            $selected = array_slice($pool, 0, 5);
            $shift = ($index * 2 + 1) % 5;
            $secret = array_merge(array_slice($selected, $shift), array_slice($selected, 0, $shift));
            if ($index % 2 === 1) {
                $secret = array_reverse($secret);
            }
            $this->content('royal_secret_code', 'royal-secret-code-'.($index + 1), 'Retrouvez l’ordre secret des cinq images.', null, implode('|', array_column($secret, 0)), [
                'images' => array_map(fn (array $image) => ['id' => $image[0], 'src' => $image[1], 'label' => $image[2]], $selected),
                'seconds' => 180,
                'countdown_seconds' => 3,
                'variant' => $index + 1,
            ]);
        }
    }

    private function seedMysteryImages(): void
    {
        $rounds = [1 => 45, 2 => 60, 3 => 75];
        $puzzles = [
            ['FEU', 1, 'object', ['mi-a35994750e', 'mi-47b1870924', 'mi-ca78a3930f', 'mi-ce21363e07']],
            ['EAU', 1, 'object', ['mi-ab349410e0', 'mi-ccb8005fad', 'mi-e8920b3614', 'mi-3e6fecf9e6']],
            ['ROUE', 1, 'object', ['mi-71f3ddc53c', 'mi-bc94864207', 'mi-0725e973f9', 'mi-4f9c981fcb']],
            ['PONT', 1, 'object', ['mi-ea1ae22635', 'mi-d3f298d463', 'mi-833be66f15', 'mi-defc52114a']],
            ['TEMPS', 2, 'common_word', ['mi-ec795a9414', 'mi-628e4e7f7c', 'mi-ea0dc4b3d5', 'mi-9f91dd545b']],
            ['VOYAGE', 2, 'association', ['mi-d6bcfd58f5', 'mi-a1422bb2c0', 'mi-81702d6f94', 'mi-dbc1170a92']],
            ['MUSIQUE', 2, 'association', ['mi-9f5622048f', 'mi-112d4d75bf', 'mi-3a02eac965', 'mi-af2a5fa8d4']],
            ['HIVER', 2, 'association', ['mi-6366ee3268', 'mi-8c740748e7', 'mi-bfa15d2515', 'mi-e131f6ed6b']],
            ['VICTOIRE', 3, 'concept', ['mi-e637e0019e', 'mi-558539b495', 'mi-74638cf7f6', 'mi-8be01a3d38']],
            ['LIBERTE', 3, 'concept', ['mi-81cbf172bb', 'mi-19daf94378', 'mi-dd18b17701', 'mi-2bde285c63']],
            ['ENERGIE', 3, 'concept', ['mi-6b83b16c1a', 'mi-3465a64b74', 'mi-f621efeeca', 'mi-e35b242239']],
            ['LUMIERE', 3, 'concept', ['mi-5328dc229a', 'mi-2f4c09c09b', 'mi-690cb78203', 'mi-b5feb4a84b']],
            ['COURAGE', 3, 'concept', ['mi-531a715612', 'mi-d8eed57523', 'mi-f2f753bb58', 'mi-2be875be8e']],
        ];

        foreach ($puzzles as $index => [$word, $round, $category, $images]) {
            // Image paths and alt texts are deliberately neutral: they are sent to every browser.
            $this->content('mystery_images', 'mystery-images-'.($index + 1), 'Quel mot relie ces 4 images ?', null, $word, [
                'images' => array_map(fn (string $code, int $position) => [
                    'src' => "/images/games/mystery/{$code}.webp",
                    'alt' => 'Image mystère '.($position + 1),
                ], $images, array_keys($images)),
                'length' => mb_strlen($word),
                'round' => $round,
                'difficulty' => [1 => 'Facile', 2 => 'Moyenne', 3 => 'Difficile'][$round],
                'category' => $category,
                'seconds' => $rounds[$round],
            ]);
        }
    }

    private function seedRoyalReflex(): void
    {
        foreach (range(1, 15) as $number) {
            $this->content('royal_reflex', "royal-reflex-{$number}", 'Attendez le signal doré… puis cliquez !', null, '0', [
                'min_delay_ms' => 2000,
                'max_delay_ms' => 6000,
                'arena' => $number,
            ]);
        }
    }

    private function seedRoyalSequence(): void
    {
        // The secret sequence is drawn by the server for each round; contents only select the difficulty.
        $labels = [1 => 'Facile · 5 couleurs', 2 => 'Moyenne · 7 objets', 3 => 'Difficile · 10 éléments'];
        foreach ([1, 2, 3] as $round) {
            foreach (range(1, 5) as $variant) {
                $this->content('royal_sequence', "royal-sequence-{$round}-{$variant}", 'Observez la séquence, puis reproduisez-la dans l’ordre !', null, '0', [
                    'round' => $round,
                    'difficulty' => $labels[$round],
                    'variant' => $variant,
                ]);
            }
        }
    }

    private function seedRoyalMinefield(): void
    {
        // Bombs and values are placed by the server at launch; each content is one arena.
        foreach (range(1, 10) as $number) {
            $this->content('royal_minefield', "royal-minefield-{$number}", 'Choisissez une case. Gagnez des points ou perdez tout !', null, '0', [
                'arena' => $number,
            ]);
        }
    }

    private function observationParagraph(string $theme, string $word, int $length, int $occurrences, int $offset): string
    {
        $source = "Dans le {$theme}, les visiteurs avancent calmement entre les espaces décorés. Une lumière douce accompagne le parcours tandis que les animateurs présentent les nouveautés avec précision. Chacun observe les détails, compare les couleurs et écoute les explications avant de poursuivre sa promenade. Plus loin, une musique discrète crée une ambiance chaleureuse et invite les familles à prendre leur temps. Les artisans préparent leurs démonstrations, rangent soigneusement le matériel et accueillent les curieux avec le sourire. Au centre, un panneau raconte une histoire surprenante que beaucoup relisent attentivement. La journée continue dans une atmosphère joyeuse, organisée et pleine de découvertes.";
        $tokens = preg_split('/\s+/u', trim($source)) ?: [];
        $tokens = array_values(array_filter($tokens, fn (string $token) => mb_strtolower(trim($token, '.,;:!?«»'), 'UTF-8') !== mb_strtolower($word, 'UTF-8')));
        $result = [];
        for ($index = 0; $index < $length; $index++) {
            $result[] = trim($tokens[($index + $offset * 7) % count($tokens)], '.,;:!?«»');
        }
        for ($index = 1; $index <= $occurrences; $index++) {
            $position = min($length - 1, (int) floor($index * $length / ($occurrences + 1)));
            $result[$position] = $word;
        }

        return collect(array_chunk($result, 18))->map(fn (array $chunk) => ucfirst(implode(' ', $chunk)).'.')->implode(' ');
    }
}
