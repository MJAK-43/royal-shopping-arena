<script setup lang="ts">
import { computed } from 'vue';
import { landscapeOf } from '@/lib/landscapes';

/**
 * The landscape behind the game: its decor at the bottom of the screen and its particles (snow, fireflies,
 * embers…). Light by design: CSS animations of transform and opacity only, fewer particles on phones, none when
 * the device asks for reduced motion. `contained` draws it inside its parent (demo cards) instead of the screen.
 */
const props = withDefaults(defineProps<{ landscape: string | null | undefined; contained?: boolean }>(), { contained: false });

const scene = computed(() => landscapeOf(props.landscape));
/** A stable pseudo-random value in [0, 1) for each particle, so that the scene does not jump on every render. */
const seeded = (index: number, salt: number) => {
    const value = Math.sin(index * 12.9898 + salt * 78.233) * 43758.5453;
    return value - Math.floor(value);
};
const particles = computed(() =>
    Array.from({ length: 28 }, (_, index) => ({
        left: `${(seeded(index, 1) * 100).toFixed(2)}%`,
        top: `${(seeded(index, 2) * 100).toFixed(2)}%`,
        size: `${(3 + seeded(index, 3) * 6).toFixed(1)}px`,
        duration: `${(7 + seeded(index, 4) * 9).toFixed(1)}s`,
        delay: `-${(seeded(index, 5) * 12).toFixed(1)}s`,
        drift: `${((seeded(index, 6) - 0.5) * 80).toFixed(0)}px`,
    })),
);
</script>

<template>
    <div
        class="landscape"
        :class="[`landscape--${scene.key}`, `landscape--${scene.particles}`, { 'landscape--contained': contained }]"
        :style="{ background: scene.background, '--accent': scene.accent }"
        aria-hidden="true"
    >
        <div v-if="scene.key === 'ice'" class="landscape__aurora" />
        <div v-if="scene.key === 'desert'" class="landscape__sun" />
        <div v-if="scene.key === 'christmas'" class="landscape__lights">
            <i v-for="index in 18" :key="index" :style="{ animationDelay: `${(index % 6) * 0.35}s` }" />
        </div>
        <svg class="landscape__decor" viewBox="0 0 1200 220" preserveAspectRatio="none">
            <g v-if="scene.decor === 'arches'" fill="currentColor">
                <path
                    v-for="index in 6"
                    :key="index"
                    :d="`M${(index - 1) * 200 + 20} 220 V120 Q${(index - 1) * 200 + 100} 30 ${(index - 1) * 200 + 180} 120 V220 Z`"
                    opacity="0.55"
                />
                <rect x="0" y="200" width="1200" height="20" />
            </g>
            <g v-else-if="scene.decor === 'stalls'" fill="currentColor">
                <path
                    v-for="index in 7"
                    :key="index"
                    :d="`M${(index - 1) * 175 + 10} 220 V140 L${(index - 1) * 175 + 85} 80 L${(index - 1) * 175 + 160} 140 V220 Z`"
                    opacity="0.6"
                />
            </g>
            <g v-else-if="scene.decor === 'trees'" fill="currentColor">
                <path
                    v-for="index in 10"
                    :key="index"
                    :d="`M${(index - 1) * 125 + 60} ${40 + (index % 3) * 25} L${(index - 1) * 125 + 130} 220 H${(index - 1) * 125 - 10} Z`"
                    opacity="0.55"
                />
            </g>
            <g v-else-if="scene.decor === 'grid'" stroke="currentColor" fill="none" opacity="0.6">
                <line v-for="index in 13" :key="`v${index}`" :x1="600 + (index - 7) * 40" y1="60" :x2="600 + (index - 7) * 220" y2="220" />
                <line v-for="index in 6" :key="`h${index}`" x1="0" :y1="60 + index * index * 4.4" x2="1200" :y2="60 + index * index * 4.4" />
            </g>
            <g v-else-if="scene.decor === 'dunes'" fill="currentColor">
                <path d="M0 220 V150 Q200 90 420 150 T860 140 T1200 160 V220 Z" opacity="0.45" />
                <path d="M0 220 V180 Q260 130 540 185 T1200 175 V220 Z" opacity="0.7" />
            </g>
            <g v-else-if="scene.decor === 'peaks'" fill="currentColor">
                <path d="M0 220 L140 80 L260 170 L420 40 L600 180 L760 70 L930 170 L1060 90 L1200 160 V220 Z" opacity="0.55" />
                <path d="M0 220 L200 150 L380 200 L560 130 L800 210 L1000 140 L1200 200 V220 Z" opacity="0.8" />
            </g>
            <g v-else fill="currentColor">
                <path d="M0 220 V170 L160 120 L260 160 L430 60 L520 60 L700 170 L880 130 L1060 170 L1200 140 V220 Z" opacity="0.75" />
                <ellipse cx="475" cy="62" rx="60" ry="10" class="landscape__lava" />
            </g>
        </svg>
        <span
            v-for="(particle, index) in particles"
            :key="index"
            class="landscape__particle"
            :style="{
                left: particle.left,
                top: particle.top,
                width: particle.size,
                height: particle.size,
                animationDuration: particle.duration,
                animationDelay: particle.delay,
                '--drift': particle.drift,
            }"
        />
    </div>
</template>

<style scoped>
.landscape {
    position: fixed;
    inset: 0;
    z-index: 0;
    overflow: hidden;
    pointer-events: none;
    transition: background 1.2s ease;
}
.landscape--contained {
    position: absolute;
    border-radius: inherit;
}
.landscape__decor {
    position: absolute;
    bottom: 0;
    left: 0;
    width: 100%;
    height: 24vh;
    max-height: 220px;
    color: color-mix(in srgb, var(--accent) 18%, #000);
}
.landscape--contained .landscape__decor {
    height: 40%;
}
.landscape__particle {
    position: absolute;
    border-radius: 50%;
    background: var(--accent);
    opacity: 0;
    will-change: transform, opacity;
}
/* Rising: gold dust, sparks and embers. */
.landscape--dust .landscape__particle,
.landscape--spark .landscape__particle,
.landscape--ember .landscape__particle {
    animation: landscape-rise linear infinite;
    box-shadow: 0 0 8px var(--accent);
}
.landscape--spark .landscape__particle {
    border-radius: 1px;
}
/* Falling: snow and frost. */
.landscape--snow .landscape__particle,
.landscape--flake .landscape__particle {
    background: #fff;
    animation: landscape-fall linear infinite;
}
/* Wandering: fireflies. */
.landscape--firefly .landscape__particle {
    animation: landscape-wander ease-in-out infinite alternate;
    box-shadow: 0 0 12px 3px var(--accent);
}
/* Blowing: sand. */
.landscape--sand .landscape__particle {
    border-radius: 1px;
    animation: landscape-blow linear infinite;
}
.landscape__aurora {
    position: absolute;
    inset: -20% -10% 40%;
    background: linear-gradient(100deg, transparent 10%, rgba(45, 212, 191, 0.28) 30%, rgba(129, 140, 248, 0.25) 50%, transparent 70%);
    filter: blur(40px);
    animation: landscape-aurora 14s ease-in-out infinite alternate;
}
.landscape__sun {
    position: absolute;
    bottom: 12vh;
    left: 50%;
    width: 34vh;
    height: 34vh;
    border-radius: 50%;
    transform: translateX(-50%);
    background: radial-gradient(circle, #fed7aa, #fb923c 55%, transparent 70%);
    opacity: 0.55;
}
.landscape__lights {
    position: absolute;
    top: 0;
    left: 0;
    display: flex;
    width: 100%;
    justify-content: space-around;
}
.landscape__lights i {
    width: 10px;
    height: 14px;
    margin-top: 8px;
    border-radius: 50% 50% 45% 45%;
    background: #fde047;
    box-shadow: 0 0 12px #fde047;
    animation: landscape-twinkle 2.1s ease-in-out infinite;
}
.landscape__lights i:nth-child(3n) {
    background: #f87171;
    box-shadow: 0 0 12px #f87171;
}
.landscape__lights i:nth-child(3n + 1) {
    background: #4ade80;
    box-shadow: 0 0 12px #4ade80;
}
.landscape__lava {
    fill: #f97316;
    animation: landscape-twinkle 3s ease-in-out infinite;
}
@keyframes landscape-rise {
    0% {
        opacity: 0;
        transform: translate(0, 30vh);
    }
    20%,
    70% {
        opacity: 0.7;
    }
    100% {
        opacity: 0;
        transform: translate(var(--drift), -40vh);
    }
}
@keyframes landscape-fall {
    0% {
        opacity: 0;
        transform: translate(0, -40vh);
    }
    15%,
    85% {
        opacity: 0.75;
    }
    100% {
        opacity: 0;
        transform: translate(var(--drift), 40vh);
    }
}
@keyframes landscape-wander {
    0% {
        opacity: 0.1;
        transform: translate(0, 0);
    }
    50% {
        opacity: 0.9;
    }
    100% {
        opacity: 0.2;
        transform: translate(var(--drift), -30px);
    }
}
@keyframes landscape-blow {
    0% {
        opacity: 0;
        transform: translate(-30vw, 0);
    }
    20%,
    80% {
        opacity: 0.6;
    }
    100% {
        opacity: 0;
        transform: translate(30vw, var(--drift));
    }
}
@keyframes landscape-aurora {
    from {
        transform: translateX(-8%) skewX(-8deg);
        opacity: 0.6;
    }
    to {
        transform: translateX(8%) skewX(8deg);
        opacity: 1;
    }
}
@keyframes landscape-twinkle {
    0%,
    100% {
        opacity: 0.45;
    }
    50% {
        opacity: 1;
    }
}
/* Phones: half the particles. */
@media (max-width: 640px) {
    .landscape__particle:nth-child(2n) {
        display: none;
    }
}
@media (prefers-reduced-motion: reduce) {
    .landscape__particle,
    .landscape__aurora,
    .landscape__lights i,
    .landscape__lava {
        animation: none;
    }
    .landscape__particle {
        display: none;
    }
}
</style>
