import type { Sfx } from '@/lib/sfx';

/** The signature animation of each power card on the main screen, and the sound that goes with it. */
export type Signature =
    | 'grab'
    | 'swap'
    | 'heist'
    | 'pact'
    | 'gift'
    | 'dome'
    | 'halo'
    | 'boomerang'
    | 'scan'
    | 'tag'
    | 'cloak'
    | 'multiply'
    | 'crown'
    | 'veto'
    | 'reversal'
    | 'rps'
    | 'rewind'
    | 'magic';

export const SIGNATURES: Record<Signature, { name: string; sfx: Sfx }> = {
    grab: { name: 'Une main rafle les pièces', sfx: 'coins' },
    swap: { name: 'Les trésors s’échangent', sfx: 'flip' },
    heist: { name: 'Un grappin emporte la boutique', sfx: 'hit' },
    pact: { name: 'Le contrat s’enflamme', sfx: 'fall' },
    gift: { name: 'Le cadeau fume', sfx: 'pop' },
    dome: { name: 'Un dôme protège', sfx: 'shield' },
    halo: { name: 'Une auréole descend', sfx: 'reveal' },
    boomerang: { name: 'Le boomerang revient', sfx: 'whoosh' },
    scan: { name: 'Un faisceau scanne', sfx: 'reveal' },
    tag: { name: 'L’étiquette est barrée', sfx: 'pop' },
    cloak: { name: 'La carte disparaît dans l’ombre', sfx: 'whoosh' },
    multiply: { name: 'Le multiplicateur explose', sfx: 'coins' },
    crown: { name: 'La couronne se pose', sfx: 'reveal' },
    veto: { name: 'Le tampon VETO', sfx: 'hit' },
    reversal: { name: 'Tout se retourne', sfx: 'flip' },
    rps: { name: 'Pierre, feuille, ciseaux', sfx: 'pop' },
    rewind: { name: 'Le temps rembobine', sfx: 'whoosh' },
    magic: { name: 'Une étincelle magique', sfx: 'reveal' },
};

const CARDS: Record<string, Signature> = {
    multiplier_x5: 'multiply',
    devils_pact: 'pact',
    guardian_angel: 'halo',
    double_heist: 'heist',
    kings_right: 'crown',
    total_robbery: 'grab',
    half_and_half: 'grab',
    royal_advantage: 'crown',
    diverted_points: 'grab',
    rock_paper_scissors: 'rps',
    royal_exchange: 'swap',
    return_to_sender: 'boomerang',
    veto_right: 'veto',
    royal_spy: 'scan',
    royal_reversal: 'reversal',
    black_friday: 'tag',
    black_market: 'cloak',
    second_chance: 'rewind',
    royal_tax: 'grab',
    poisoned_gift: 'gift',
    coup_detat: 'crown',
    royal_shield: 'dome',
    royal_intervention: 'dome',
    // The cards of the Players mode.
    royal_treasure: 'crown',
    royal_curse: 'pact',
    multiplier_x2: 'multiply',
    red_card: 'veto',
};

export const signatureOf = (cardKey: string | null | undefined): Signature => (cardKey && CARDS[cardKey]) || 'magic';

/** Every card with its signature, for the admin demo page. */
export const CARD_SIGNATURES = Object.entries(CARDS);
