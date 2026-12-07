import { Howl, Howler } from 'howler';

/**
 * The recorded sound effects of public/sounds (gong, impact, crowd, cash register, fanfare…), played with Howler.
 * A sample plays only once loaded: until then, or if it fails, `playSample` returns false and the caller plays the
 * sound synthesised in the browser instead, so a sound is never missing.
 */
export type Sample = 'gong' | 'boom' | 'crowd' | 'cash' | 'coins' | 'fanfare' | 'shatter' | 'swoosh' | 'drumroll' | 'firework';

export const SAMPLES: Sample[] = ['gong', 'boom', 'crowd', 'cash', 'coins', 'fanfare', 'shatter', 'swoosh', 'drumroll', 'firework'];

/** Each file is normalised loud; this brings it to the level of the rest of the game. */
const BASE_VOLUME: Record<Sample, number> = {
    gong: 0.55,
    boom: 0.6,
    crowd: 0.45,
    cash: 0.5,
    coins: 0.4,
    fanfare: 0.55,
    shatter: 0.5,
    swoosh: 0.35,
    drumroll: 0.45,
    firework: 0.45,
};

const howls = new Map<Sample, Howl>();
const failed = new Set<Sample>();

const load = (name: Sample) => {
    let howl = howls.get(name);
    if (!howl) {
        howl = new Howl({ src: [`/sounds/${name}.mp3`], preload: true, onloaderror: () => failed.add(name) });
        howls.set(name, howl);
    }
    return howl;
};

/** Starts loading samples, so that they are ready when the cinematics need them. */
export const preloadSamples = (names: Sample[] = SAMPLES) => {
    if (typeof window === 'undefined') return;
    names.forEach(load);
};

/** Plays a sample at `level` (1 = its normal level); false when it is not ready, and the caller plays a fallback. */
export const playSample = (name: Sample, level = 1) => {
    if (typeof window === 'undefined' || failed.has(name)) return false;
    const howl = load(name);
    if (howl.state() !== 'loaded') return false;
    const id = howl.play();
    howl.volume(Math.min(1, BASE_VOLUME[name] * level), id);
    return true;
};

/** Silences every sample being played (the sound is switched off). */
export const stopSamples = () => {
    if (typeof window !== 'undefined') Howler.stop();
};
