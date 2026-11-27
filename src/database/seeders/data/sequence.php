<?php

/*
 * "Suite Éclair" bank: [key, difficulty (1 easy, 2 medium, 3 hard), prompt, answer].
 * A game plays 5 rounds: 2 easy, 2 medium, then 1 hard, with numbers or letters.
 */

return [
    // Facile
    ['sequence-even', 1, 'Complétez : 2, 4, 6, 8, …', '10'],
    ['sequence-five', 1, 'Complétez : 5, 10, 15, 20, …', '25'],
    ['sequence-letters', 1, 'Complétez : A, C, E, G, …', 'I'],
    ['sequence-easy-ten', 1, 'Complétez : 10, 20, 30, 40, …', '50'],
    ['sequence-easy-down', 1, 'Complétez : 20, 18, 16, 14, …', '12'],
    ['sequence-easy-alphabet', 1, 'Complétez : A, B, C, D, …', 'E'],
    ['sequence-easy-three', 1, 'Complétez : 3, 6, 9, 12, …', '15'],
    ['sequence-easy-vowels', 1, 'Complétez : A, E, I, O, …', 'U'],
    ['sequence-easy-odd', 1, 'Complétez : 1, 3, 5, 7, …', '9'],
    ['sequence-easy-letters-back', 1, 'Complétez : Z, Y, X, W, …', 'V'],
    ['sequence-easy-hundred', 1, 'Complétez : 100, 200, 300, 400, …', '500'],
    ['sequence-easy-skip', 1, 'Complétez : B, D, F, H, …', 'J'],

    // Moyen
    ['sequence-medium-double', 2, 'Complétez : 3, 6, 12, 24, …', '48'],
    ['sequence-medium-squares', 2, 'Complétez : 1, 4, 9, 16, …', '25'],
    ['sequence-medium-plus-growing', 2, 'Complétez : 1, 2, 4, 7, 11, …', '16'],
    ['sequence-medium-letters-three', 2, 'Complétez : A, D, G, J, …', 'M'],
    ['sequence-medium-alternate', 2, 'Complétez : 1, 10, 2, 20, 3, …', '30'],
    ['sequence-medium-minus', 2, 'Complétez : 100, 90, 81, 73, …', '66'],
    ['sequence-medium-letter-pairs', 2, 'Complétez : AZ, BY, CX, …', 'DW'],
    ['sequence-medium-triple', 2, 'Complétez : 2, 6, 18, 54, …', '162'],
    ['sequence-medium-half', 2, 'Complétez : 64, 32, 16, 8, …', '4'],
    ['sequence-medium-letters-skip', 2, 'Complétez : C, F, I, L, …', 'O'],

    // Difficile
    ['sequence-hard-fibonacci', 3, 'Complétez : 1, 1, 2, 3, 5, 8, …', '13'],
    ['sequence-hard-primes', 3, 'Complétez : 2, 3, 5, 7, 11, …', '13'],
    ['sequence-hard-cubes', 3, 'Complétez : 1, 8, 27, 64, …', '125'],
    ['sequence-hard-letters-growing', 3, 'Complétez : A, B, D, G, K, …', 'P'],
    ['sequence-hard-mixed', 3, 'Complétez : 2, 5, 11, 23, …', '47'],
    ['sequence-hard-days', 3, 'Complétez : L, M, M, J, V, …', 'S'],
    ['sequence-hard-months', 3, 'Complétez : J, F, M, A, M, …', 'J'],
    ['sequence-hard-factorial', 3, 'Complétez : 1, 2, 6, 24, …', '120'],
];
