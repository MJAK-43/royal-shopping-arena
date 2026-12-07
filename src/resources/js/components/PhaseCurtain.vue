<script setup lang="ts">
/**
 * The curtain between two phases on the main screen: two panels close over the screen for a moment with the
 * name of what comes next ("Manche 2 · Enchères"), a beam of light sweeps across it, then they open again. Two
 * seconds, and it never blocks a click.
 */
defineProps<{ title: string | null; subtitle?: string | null }>();
</script>

<template>
    <Teleport to="body">
        <Transition name="curtain">
            <div v-if="title" class="curtain" role="status" aria-live="polite">
                <span class="curtain__panel curtain__panel--left" aria-hidden="true" />
                <span class="curtain__panel curtain__panel--right" aria-hidden="true" />
                <span class="curtain__sweep" aria-hidden="true" />
                <div class="curtain__text">
                    <p class="text-sm font-black uppercase tracking-[0.4em] text-amber-200 sm:text-lg">{{ title }}</p>
                    <h2 v-if="subtitle" class="royal-title royal-gold-text mt-2 text-5xl font-black sm:text-8xl">{{ subtitle }}</h2>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.curtain {
    position: fixed;
    inset: 0;
    z-index: 70;
    display: grid;
    place-items: center;
    overflow: hidden;
    pointer-events: none;
    text-align: center;
}
.curtain__panel {
    position: absolute;
    top: 0;
    bottom: 0;
    width: 51%;
    background: repeating-linear-gradient(90deg, rgba(0, 0, 0, 0.18) 0 18px, transparent 18px 46px), linear-gradient(180deg, #5b1030, #2a0718);
    box-shadow: inset 0 -10px 30px rgba(0, 0, 0, 0.5);
    animation: curtain-close 2s cubic-bezier(0.65, 0, 0.35, 1) forwards;
}
.curtain__panel--left {
    left: 0;
    border-right: 4px solid #fbbf24;
    --from: -100%;
}
.curtain__panel--right {
    right: 0;
    border-left: 4px solid #fbbf24;
    --from: 100%;
}
.curtain__sweep {
    position: absolute;
    top: -20%;
    bottom: -20%;
    left: 0;
    z-index: 2;
    width: 22%;
    background: linear-gradient(90deg, transparent, rgba(255, 244, 200, 0.55), transparent);
    filter: blur(6px);
    transform: translateX(-120%) skewX(-18deg);
    animation: curtain-sweep 2s cubic-bezier(0.45, 0, 0.55, 1) forwards;
    mix-blend-mode: screen;
}
@keyframes curtain-sweep {
    0%,
    30% {
        transform: translateX(-120%) skewX(-18deg);
        opacity: 0;
    }
    35% {
        opacity: 1;
    }
    70% {
        transform: translateX(560%) skewX(-18deg);
        opacity: 1;
    }
    100% {
        transform: translateX(560%) skewX(-18deg);
        opacity: 0;
    }
}
.curtain__text {
    position: relative;
    padding: 0 1rem;
    animation: curtain-text 2s ease forwards;
}
@keyframes curtain-close {
    0% {
        transform: translateX(var(--from));
    }
    25%,
    72% {
        transform: translateX(0);
    }
    100% {
        transform: translateX(var(--from));
    }
}
@keyframes curtain-text {
    0%,
    18% {
        opacity: 0;
        transform: scale(0.8);
    }
    32%,
    70% {
        opacity: 1;
        transform: scale(1);
    }
    85%,
    100% {
        opacity: 0;
        transform: scale(1.08);
    }
}
@media (prefers-reduced-motion: reduce) {
    .curtain__panel {
        display: none;
    }
    .curtain {
        background: rgba(9, 3, 15, 0.85);
    }
    .curtain__sweep {
        display: none;
    }
    .curtain__text {
        animation: none;
    }
}
</style>
