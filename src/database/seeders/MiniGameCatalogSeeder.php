<?php

namespace Database\Seeders;

use App\Models\AuctionAdvantage;
use App\Models\MiniGameContent;
use App\Models\MiniGameType;
use Illuminate\Database\Seeder;

class MiniGameCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['slug' => 'general_knowledge', 'name' => 'Culture générale', 'input_type' => 'choice', 'instructions' => 'Choisissez la bonne réponse.'],
            ['slug' => 'visual_memory', 'name' => 'Mémoire visuelle', 'input_type' => 'choice', 'instructions' => 'Mémorisez les éléments puis répondez.'],
            ['slug' => 'fair_price', 'name' => 'Le Juste Prix', 'input_type' => 'number', 'instructions' => 'Estimez le prix au plus juste.'],
            ['slug' => 'reflex', 'name' => 'Réflexes', 'input_type' => 'choice', 'instructions' => 'Répondez rapidement au signal correct.'],
            ['slug' => 'observation', 'name' => 'Observation', 'input_type' => 'choice', 'instructions' => 'Repérez le détail exact.'],
            ['slug' => 'logic', 'name' => 'Logique', 'input_type' => 'choice', 'instructions' => 'Déduisez la solution.'],
            ['slug' => 'ranking', 'name' => 'Classement', 'input_type' => 'choice', 'instructions' => 'Choisissez le bon ordre.'],
            ['slug' => 'mystery_word', 'name' => 'Mot mystère', 'input_type' => 'text', 'instructions' => 'Retrouvez le mot à partir des indices.'],
            ['slug' => 'sequence', 'name' => 'Suite logique', 'input_type' => 'text', 'instructions' => 'Complétez la suite.'],
            ['slug' => 'secret_codes', 'name' => 'Codes secrets', 'input_type' => 'text', 'instructions' => 'Décodez le message.'],
            ['slug' => 'estimation', 'name' => 'Estimation', 'input_type' => 'number', 'instructions' => 'Donnez la valeur exacte ou la plus proche.'],
            ['slug' => 'deduction', 'name' => 'Déduction', 'input_type' => 'choice', 'instructions' => 'Croisez les indices pour conclure.'],
        ];

        foreach ($types as $type) {
            MiniGameType::query()->updateOrCreate(['slug' => $type['slug']], $type + ['active' => true]);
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

        $this->content('visual_memory', 'memory-colors-1', 'Dans la séquence OR — VIOLET — BLEU — OR, quelle couleur apparaît deux fois ?', ['Or', 'Violet', 'Bleu', 'Rouge'], 'Or');
        $this->content('visual_memory', 'memory-shapes-1', 'Dans la séquence ● ■ ▲ ■, quelle forme apparaît deux fois ?', ['Carré', 'Cercle', 'Triangle', 'Étoile'], 'Carré');
        $this->content('visual_memory', 'memory-words-1', 'Dans ROI — TOUR — REINE — ROI, quel mot apparaît deux fois ?', ['ROI', 'TOUR', 'REINE', 'COUR'], 'ROI');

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

    private function content(string $typeSlug, string $key, string $prompt, ?array $options, string $correct): void
    {
        $type = MiniGameType::query()->where('slug', $typeSlug)->firstOrFail();
        MiniGameContent::query()->updateOrCreate(['content_key' => $key], [
            'mini_game_type_id' => $type->id,
            'prompt' => $prompt,
            'options' => $options,
            'correct_answer' => ['value' => $correct],
            'metadata' => null,
            'difficulty' => 1,
            'active' => true,
        ]);
    }
}
