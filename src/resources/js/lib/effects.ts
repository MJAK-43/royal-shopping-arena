import confetti from 'canvas-confetti';

/** Celebration effects; nothing plays when the device asks for reduced motion. */
const reducedMotion = () => typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

const GOLD = ['#fde68a', '#fbbf24', '#f59e0b', '#ffffff', '#a78bfa', '#f472b6'];

/** A short burst of confetti: a mini-game, a duel or an auction won. */
export const confettiBurst = (strength: 'small' | 'large' = 'small', colors: string[] = GOLD) => {
    if (reducedMotion()) return;
    const count = strength === 'large' ? 220 : 110;
    void confetti({ particleCount: count, spread: 80, startVelocity: 45, origin: { y: 0.65 }, colors, zIndex: 80 });
    if (strength === 'large') {
        void confetti({ particleCount: 80, angle: 60, spread: 60, origin: { x: 0, y: 0.75 }, colors, zIndex: 80 });
        void confetti({ particleCount: 80, angle: 120, spread: 60, origin: { x: 1, y: 0.75 }, colors, zIndex: 80 });
    }
};

/** Fireworks for a few seconds: the game is won. */
export const fireworks = (seconds = 6, colors: string[] = GOLD) => {
    if (reducedMotion()) return;
    const end = Date.now() + seconds * 1000;
    const timer = setInterval(() => {
        if (Date.now() > end) {
            clearInterval(timer);
            return;
        }
        void confetti({
            particleCount: 60,
            startVelocity: 32,
            spread: 360,
            ticks: 70,
            gravity: 0.9,
            colors,
            zIndex: 80,
            origin: { x: 0.15 + Math.random() * 0.7, y: 0.15 + Math.random() * 0.35 },
        });
    }, 380);
};

/** Whether the device asks for reduced motion: the animations then show their final state at once. */
export const prefersReducedMotion = reducedMotion;
