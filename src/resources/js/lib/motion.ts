import { gsap } from 'gsap';
import { prefersReducedMotion } from '@/lib/effects';

/**
 * Camera effects for the cinematics, with GSAP: a shake, a zoom punch, sparks, a shockwave, a rising number.
 * Nothing moves when the device asks for reduced motion. The elements given must not carry a CSS transform of their
 * own (GSAP writes the inline transform): animate a wrapper instead.
 */
export { gsap };

const random = (min: number, max: number) => min + Math.random() * (max - min);

/** The camera shakes: strong at first, then calmer. */
export const shake = (target: Element | null | undefined, strength = 14, duration = 0.55) => {
    if (!target || prefersReducedMotion()) return;
    const steps = 7;
    const timeline = gsap.timeline({ onComplete: () => gsap.set(target, { clearProps: 'x,y,rotation' }) });
    for (let index = 0; index < steps; index++) {
        const power = strength * (1 - index / steps);
        timeline.to(target, {
            x: random(-power, power),
            y: random(-power, power) * 0.7,
            rotation: random(-power, power) / 10,
            duration: duration / (steps + 1),
            ease: 'power1.inOut',
        });
    }
    timeline.to(target, { x: 0, y: 0, rotation: 0, duration: duration / (steps + 1), ease: 'power2.out' });
};

/** A zoom punch: the camera jumps closer, then settles. */
export const punch = (target: Element | null | undefined, scale = 1.07, duration = 0.6) => {
    if (!target || prefersReducedMotion()) return;
    gsap.fromTo(target, { scale }, { scale: 1, duration, ease: 'elastic.out(1, 0.45)', clearProps: 'scale' });
};

type SparkOptions = { x?: number; y?: number; colors?: string[]; count?: number; distance?: number; size?: number; gravity?: number };

/** Sparks from a point of a container (in % of its size), flying out, falling a little and fading. */
export const sparks = (container: HTMLElement | null | undefined, options: SparkOptions = {}) => {
    if (!container || prefersReducedMotion()) return;
    const { x = 50, y = 50, colors = ['#fde68a', '#fbbf24', '#ffffff'], count = 36, distance = 260, size = 10, gravity = 120 } = options;
    const layer = document.createElement('div');
    layer.className = 'fx-sparks';
    layer.setAttribute('aria-hidden', 'true');
    Object.assign(layer.style, { position: 'absolute', inset: '0', pointerEvents: 'none', overflow: 'visible', zIndex: '5' });
    container.appendChild(layer);
    for (let index = 0; index < count; index++) {
        const spark = document.createElement('span');
        const length = random(size * 0.6, size * 1.4);
        Object.assign(spark.style, {
            position: 'absolute',
            left: `${x}%`,
            top: `${y}%`,
            width: `${length}px`,
            height: `${length * random(0.35, 1)}px`,
            borderRadius: '999px',
            background: colors[index % colors.length],
            boxShadow: `0 0 ${length}px ${colors[index % colors.length]}`,
        });
        layer.appendChild(spark);
        const angle = random(0, Math.PI * 2);
        const reach = random(distance * 0.35, distance);
        gsap.fromTo(
            spark,
            { x: 0, y: 0, scale: random(0.8, 1.4), opacity: 1, rotation: (angle * 180) / Math.PI },
            {
                x: Math.cos(angle) * reach,
                y: Math.sin(angle) * reach + gravity * random(0.5, 1),
                scale: 0.2,
                opacity: 0,
                duration: random(0.7, 1.3),
                ease: 'power3.out',
            },
        );
    }
    window.setTimeout(() => layer.remove(), 1500);
};

/** A ring of light that grows from a point of a container (in %) and fades. */
export const shockwave = (container: HTMLElement | null | undefined, options: { x?: number; y?: number; color?: string; size?: number } = {}) => {
    if (!container || prefersReducedMotion()) return;
    const { x = 50, y = 50, color = '#fde68a', size = 900 } = options;
    const ring = document.createElement('span');
    ring.setAttribute('aria-hidden', 'true');
    Object.assign(ring.style, {
        position: 'absolute',
        left: `${x}%`,
        top: `${y}%`,
        width: '40px',
        height: '40px',
        margin: '-20px 0 0 -20px',
        borderRadius: '50%',
        border: `6px solid ${color}`,
        boxShadow: `0 0 40px ${color}, inset 0 0 30px ${color}`,
        pointerEvents: 'none',
        zIndex: '4',
    });
    container.appendChild(ring);
    gsap.fromTo(
        ring,
        { scale: 0.2, opacity: 1 },
        { scale: size / 40, opacity: 0, borderWidth: 1, duration: 0.9, ease: 'power2.out', onComplete: () => ring.remove() },
    );
};

/** A flash of colour over a container. */
export const flash = (container: HTMLElement | null | undefined, color = '#ffffff', strength = 0.85, duration = 0.45) => {
    if (!container || prefersReducedMotion()) return;
    const veil = document.createElement('span');
    veil.setAttribute('aria-hidden', 'true');
    Object.assign(veil.style, { position: 'absolute', inset: '0', background: color, pointerEvents: 'none', zIndex: '6' });
    container.appendChild(veil);
    gsap.fromTo(veil, { opacity: strength }, { opacity: 0, duration, ease: 'power2.out', onComplete: () => veil.remove() });
};

/** A number that rolls from one value to another in an element. */
export const countUp = (
    target: HTMLElement | null | undefined,
    from: number,
    to: number,
    duration = 1.2,
    format = (value: number) => value.toLocaleString('fr-FR'),
) => {
    if (!target) return;
    if (prefersReducedMotion()) {
        target.textContent = format(to);
        return;
    }
    const state = { value: from };
    gsap.to(state, { value: to, duration, ease: 'power2.out', onUpdate: () => (target.textContent = format(Math.round(state.value))) });
};

/** Elements that land one after the other, with a bounce. */
export const landIn = (targets: gsap.TweenTarget, options: { from?: gsap.TweenVars; stagger?: number; delay?: number } = {}) => {
    if (prefersReducedMotion()) return;
    gsap.from(targets, {
        y: 80,
        scale: 0.6,
        opacity: 0,
        duration: 0.7,
        ease: 'back.out(2)',
        stagger: options.stagger ?? 0.12,
        delay: options.delay ?? 0,
        ...options.from,
    });
};
