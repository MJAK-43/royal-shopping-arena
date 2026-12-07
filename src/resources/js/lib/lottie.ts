/** The Lottie animations of public/animations, fetched once and shared by every player. */
export type LottieName = 'impact' | 'fireworks' | 'sparkles' | 'shatter';

const cache = new Map<LottieName, Promise<unknown>>();

export const loadLottie = (name: LottieName) => {
    if (!cache.has(name)) {
        const request = fetch(`/animations/${name}.json`).then((response) => (response.ok ? response.json() : Promise.reject(new Error(name))));
        request.catch(() => cache.delete(name));
        cache.set(name, request);
    }
    return cache.get(name)!;
};

/** Loads the player and every animation ahead, so that the first one plays on time (the main screen). */
export const preloadLottie = () => {
    if (typeof window === 'undefined') return;
    void import('lottie-web/build/player/lottie_light').catch(() => undefined);
    (['impact', 'fireworks', 'sparkles', 'shatter'] as LottieName[]).forEach((name) => void loadLottie(name).catch(() => undefined));
};
