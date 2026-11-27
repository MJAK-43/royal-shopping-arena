<?php

/*
 * "Enquête Royale" bank: [key, question, options (correct answer first), correct answer].
 * Options are shuffled when seeded.
 */

return [
    ['deduce-animal', 'Tous les chats sont des félins. Moka est un chat. Moka est donc…', ['Un félin', 'Un oiseau', 'Un poisson', 'Un reptile'], 'Un félin'],
    ['deduce-color', 'La boîte rouge est à gauche de la bleue. Laquelle est à droite ?', ['La bleue', 'La rouge', 'Aucune', 'Impossible'], 'La bleue'],
    ['deduce-age', 'Lina est plus âgée que Sam. Qui est le plus jeune ?', ['Sam', 'Lina', 'Même âge', 'Impossible'], 'Sam'],
    ['deduce-race', 'Ana arrive avant Bilal, et Bilal avant Chloé. Qui arrive en dernier ?', ['Chloé', 'Ana', 'Bilal', 'Impossible à dire'], 'Chloé'],
    ['deduce-height', 'Tom est plus grand que Léo, Léo est plus grand que Max. Qui est le plus petit ?', ['Max', 'Tom', 'Léo', 'Ils ont la même taille'], 'Max'],
    ['deduce-thief-shoes', 'Le voleur portait des bottes. Seul le jardinier en porte. Qui est le voleur ?', ['Le jardinier', 'Le cuisinier', 'Le majordome', 'La comtesse'], 'Le jardinier'],
    ['deduce-alibi', 'Le vol a eu lieu à 22 h. Paul dînait avec 10 témoins à 22 h. Paul est-il suspect ?', ['Non, il a un alibi', 'Oui, forcément', 'Oui, car il dînait', 'Impossible à dire'], 'Non, il a un alibi'],
    ['deduce-liar', 'Zoé ment toujours. Elle dit : « Il pleut. » Que peut-on en conclure ?', ['Il ne pleut pas', 'Il pleut', 'Il neige', 'Rien du tout'], 'Il ne pleut pas'],
    ['deduce-boxes', 'La clé n’est ni dans la boîte A, ni dans la boîte C. Il y a trois boîtes. Où est la clé ?', ['Dans la boîte B', 'Dans la boîte A', 'Dans la boîte C', 'Nulle part'], 'Dans la boîte B'],
    ['deduce-pets', 'Léa et Noé ont chacun un animal : un chat ou un chien. Léa n’a pas le chat. Qui a le chat ?', ['Noé', 'Léa', 'Personne', 'Les deux'], 'Noé'],
    ['deduce-weekday', 'Avant-hier, nous étions vendredi. Quel jour sommes-nous ?', ['Dimanche', 'Samedi', 'Lundi', 'Jeudi'], 'Dimanche'],
    ['deduce-weekday-2', 'Dans trois jours, nous serons lundi. Quel jour sommes-nous ?', ['Vendredi', 'Samedi', 'Jeudi', 'Mardi'], 'Vendredi'],
    ['deduce-family', 'Le père de Julie a trois filles : Anna, Emma et… ?', ['Julie', 'Laura', 'Sophie', 'Impossible à dire'], 'Julie'],
    ['deduce-price', 'Le sac coûte plus cher que la montre, la montre plus cher que le livre. Lequel est le moins cher ?', ['Le livre', 'Le sac', 'La montre', 'Même prix'], 'Le livre'],
    ['deduce-footprints', 'Des traces de pas mènent dans la neige jusqu’à la porte, mais aucune n’en repart. Où est la personne ?', ['À l’intérieur', 'Dans le jardin', 'Partie en voiture', 'Sur le toit'], 'À l’intérieur'],
    ['deduce-candles', 'Une bougie fond en 1 heure. Combien de temps mettent 3 bougies allumées en même temps ?', ['1 heure', '3 heures', '20 minutes', '2 heures'], '1 heure'],
    ['deduce-umbrella', 'Tous ceux qui ont un parapluie sont secs. Max est mouillé. Que peut-on dire ?', ['Max n’a pas de parapluie', 'Max a un parapluie', 'Il ne pleut pas', 'Rien du tout'], 'Max n’a pas de parapluie'],
    ['deduce-seats', 'Trois amis sont assis en ligne. Nina n’est pas au bord. Où est Nina ?', ['Au milieu', 'À gauche', 'À droite', 'Debout'], 'Au milieu'],
    ['deduce-coins', 'J’ai deux pièces qui font 3 €. L’une n’est pas une pièce de 1 €. Quelles sont-elles ?', ['Une de 2 € et une de 1 €', 'Deux de 1,50 €', 'Trois de 1 €', 'Une de 2 € seulement'], 'Une de 2 € et une de 1 €'],
    ['deduce-floors', 'Ali habite au-dessus d’Inès, Inès au-dessus de Yanis. Qui habite le plus haut ?', ['Ali', 'Inès', 'Yanis', 'Impossible à dire'], 'Ali'],
    ['deduce-colors-shirts', 'Rouge, vert, bleu : Sami ne porte ni rouge ni bleu. Quelle couleur porte Sami ?', ['Vert', 'Rouge', 'Bleu', 'Aucune'], 'Vert'],
    ['deduce-truth-door', 'Un garde dit toujours la vérité. Il affirme que la porte gauche mène au trésor. Où est le trésor ?', ['Derrière la porte gauche', 'Derrière la porte droite', 'Nulle part', 'Derrière les deux'], 'Derrière la porte gauche'],
    ['deduce-month', 'Quel mois compte 28 jours ?', ['Tous les mois', 'Février seulement', 'Aucun', 'Juin'], 'Tous les mois'],
    ['deduce-race-overtake', 'Dans une course, vous dépassez le deuxième. À quelle place êtes-vous ?', ['Deuxième', 'Premier', 'Troisième', 'Dernier'], 'Deuxième'],
    ['deduce-sheep', 'Un berger a 15 moutons. Tous sauf 8 s’enfuient. Combien en reste-t-il ?', ['8', '7', '15', '0'], '8'],
    ['deduce-clock', 'Il est 15 h. Quelle heure sera-t-il dans 10 heures ?', ['1 h', '23 h', '5 h', '25 h'], '1 h'],
    ['deduce-code', 'Un code à 3 chiffres contient 1, 2 et 3. Il est croissant. Quel est le code ?', ['123', '321', '213', '132'], '123'],
    ['deduce-twins', 'Deux sœurs sont nées le même jour, de la même mère, mais ne sont pas jumelles. Comment ?', ['Ce sont des triplées', 'C’est impossible', 'Elles sont cousines', 'L’une est adoptée'], 'Ce sont des triplées'],
    ['deduce-heavier', 'Qu’est-ce qui est le plus lourd : un kilo de plumes ou un kilo de plomb ?', ['Ils pèsent pareil', 'Le plomb', 'Les plumes', 'Impossible à dire'], 'Ils pèsent pareil'],
    ['deduce-suspects', 'Le coupable est gaucher et porte des lunettes. Léo est droitier. Inès est gauchère sans lunettes. Hugo est gaucher à lunettes. Qui est coupable ?', ['Hugo', 'Léo', 'Inès', 'Personne'], 'Hugo'],
];
