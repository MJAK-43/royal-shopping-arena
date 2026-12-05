/**
 * The landscapes the game takes place in, one per round (chosen by the organiser): a background, a decor drawn in
 * CSS and SVG, moving particles and an ambient sound (see ambience.ts). Everything is original and generated:
 * no image or sound file to download.
 */

export type LandscapeKey = 'palace' | 'christmas' | 'garden' | 'neon' | 'desert' | 'ice' | 'volcano';
export type ParticleKind = 'dust' | 'snow' | 'firefly' | 'spark' | 'sand' | 'flake' | 'ember';

export type Landscape = {
    key: LandscapeKey;
    name: string;
    description: string;
    /** The page background. */
    background: string;
    /** The colour of the decor and the particles. */
    accent: string;
    particles: ParticleKind;
    /** The decor drawn at the bottom of the screen. */
    decor: 'arches' | 'stalls' | 'trees' | 'grid' | 'dunes' | 'peaks' | 'craters';
};

export const LANDSCAPES: Record<LandscapeKey, Landscape> = {
    palace: {
        key: 'palace',
        name: 'Palais royal',
        description: 'Velours violet, arches dorées et poussière d’or qui s’élève.',
        background:
            'radial-gradient(circle at 8% 4%, rgba(126, 34, 206, 0.32), transparent 28rem), radial-gradient(circle at 90% 80%, rgba(217, 119, 6, 0.18), transparent 30rem), linear-gradient(145deg, #10031d 0%, #1c0a33 52%, #090d26 100%)',
        accent: '#fbbf24',
        particles: 'dust',
        decor: 'arches',
    },
    christmas: {
        key: 'christmas',
        name: 'Marché de Noël',
        description: 'Nuit d’hiver, guirlandes, chalets et neige qui tombe.',
        background:
            'radial-gradient(circle at 20% 0%, rgba(220, 38, 38, 0.28), transparent 26rem), radial-gradient(circle at 85% 90%, rgba(22, 163, 74, 0.24), transparent 30rem), linear-gradient(160deg, #1a0710 0%, #14122b 55%, #06150f 100%)',
        accent: '#fecaca',
        particles: 'snow',
        decor: 'stalls',
    },
    garden: {
        key: 'garden',
        name: 'Jardin enchanté',
        description: 'Sous-bois au crépuscule et lucioles qui dansent.',
        background:
            'radial-gradient(circle at 75% 10%, rgba(52, 211, 153, 0.22), transparent 26rem), radial-gradient(circle at 10% 85%, rgba(132, 204, 22, 0.16), transparent 28rem), linear-gradient(150deg, #04140f 0%, #0b2418 55%, #081a1f 100%)',
        accent: '#bef264',
        particles: 'firefly',
        decor: 'trees',
    },
    neon: {
        key: 'neon',
        name: 'Cité néon',
        description: 'Grille lumineuse, néons cyan et magenta.',
        background:
            'radial-gradient(circle at 15% 15%, rgba(236, 72, 153, 0.28), transparent 26rem), radial-gradient(circle at 85% 70%, rgba(34, 211, 238, 0.24), transparent 28rem), linear-gradient(160deg, #0b0221 0%, #120838 55%, #020617 100%)',
        accent: '#22d3ee',
        particles: 'spark',
        decor: 'grid',
    },
    desert: {
        key: 'desert',
        name: 'Oasis dorée',
        description: 'Coucher de soleil sur les dunes, sable qui vole.',
        background:
            'radial-gradient(circle at 50% 78%, rgba(251, 146, 60, 0.45), transparent 22rem), radial-gradient(circle at 10% 10%, rgba(168, 85, 247, 0.2), transparent 26rem), linear-gradient(180deg, #1e0b2e 0%, #5b1f2b 50%, #8a3b12 100%)',
        accent: '#fdba74',
        particles: 'sand',
        decor: 'dunes',
    },
    ice: {
        key: 'ice',
        name: 'Royaume de glace',
        description: 'Aurores boréales, montagnes gelées et flocons lents.',
        background:
            'radial-gradient(ellipse at 30% 0%, rgba(45, 212, 191, 0.3), transparent 30rem), radial-gradient(ellipse at 80% 10%, rgba(129, 140, 248, 0.26), transparent 26rem), linear-gradient(180deg, #031525 0%, #0b2340 55%, #10263b 100%)',
        accent: '#a5f3fc',
        particles: 'flake',
        decor: 'peaks',
    },
    volcano: {
        key: 'volcano',
        name: 'Forge volcanique',
        description: 'Roche noire, lueur de lave et braises qui montent.',
        background:
            'radial-gradient(circle at 50% 100%, rgba(239, 68, 68, 0.42), transparent 26rem), radial-gradient(circle at 90% 10%, rgba(251, 146, 60, 0.16), transparent 24rem), linear-gradient(180deg, #0c0505 0%, #1c0a0a 55%, #2a0b05 100%)',
        accent: '#fb923c',
        particles: 'ember',
        decor: 'craters',
    },
};

export const landscapeOf = (key: string | null | undefined): Landscape => LANDSCAPES[(key ?? 'palace') as LandscapeKey] ?? LANDSCAPES.palace;
