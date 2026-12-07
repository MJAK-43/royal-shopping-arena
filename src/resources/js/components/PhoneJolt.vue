<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import LottieFx from '@/components/LottieFx.vue';
import { prefersReducedMotion } from '@/lib/effects';
import type { LottieName } from '@/lib/lottie';
import { shake } from '@/lib/motion';

export type JoltKind = 'hurt' | 'gain' | 'target' | 'shield';
export type Jolt = { id: number; kind: JoltKind };

/**
 * What a player feels on their phone when something happens to their team: the screen shakes with a red edge when it
 * loses points or stores, glows gold with twinkles when it wins some, pulses red when a card targets it, and flashes
 * blue with breaking glass when its shield blocks an attack. The vibrations are played by the page; this draws the
 * rest. It covers the screen without catching any touch.
 */
const props = defineProps<{ jolt: Jolt | null; shakeTarget?: string }>();

const shown = ref<Jolt | null>(null);
const effects: Record<JoltKind, LottieName | null> = { hurt: null, gain: 'sparkles', target: null, shield: 'shatter' };
let timer = 0;
let last: { kind: JoltKind; at: number } | null = null;

watch(
    () => props.jolt?.id,
    () => {
        const jolt = props.jolt;
        if (!jolt) return;
        // The same feeling twice in a row (points and stores lost together) plays once.
        if (last && last.kind === jolt.kind && Date.now() - last.at < 900) return;
        last = { kind: jolt.kind, at: Date.now() };
        shown.value = jolt;
        if (jolt.kind === 'hurt' || jolt.kind === 'shield')
            shake(document.querySelector(props.shakeTarget ?? 'main'), jolt.kind === 'hurt' ? 12 : 7, 0.5);
        clearTimeout(timer);
        timer = window.setTimeout(() => (shown.value = null), jolt.kind === 'target' ? 2400 : 1400);
    },
);
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <Teleport to="body">
        <div v-if="shown" :key="shown.id" class="jolt" :class="[`jolt--${shown.kind}`, { 'jolt--still': prefersReducedMotion() }]" aria-hidden="true">
            <LottieFx v-if="effects[shown.kind]" :name="effects[shown.kind]!" class="jolt__effect" />
        </div>
    </Teleport>
</template>

<style scoped>
.jolt {
    position: fixed;
    inset: 0;
    z-index: 64;
    pointer-events: none;
    animation: jolt-fade 1.4s ease-out forwards;
}
.jolt--hurt {
    box-shadow: inset 0 0 90px 30px rgba(244, 63, 94, 0.75);
}
.jolt--gain {
    box-shadow: inset 0 0 90px 24px rgba(251, 191, 36, 0.6);
}
.jolt--shield {
    box-shadow: inset 0 0 90px 30px rgba(125, 211, 252, 0.7);
}
.jolt--target {
    box-shadow: inset 0 0 70px 20px rgba(244, 63, 94, 0.7);
    animation: jolt-pulse 0.8s ease-in-out 3;
}
.jolt__effect {
    position: absolute;
    top: 30%;
    left: 50%;
    width: min(90vw, 420px);
    height: min(90vw, 420px);
    transform: translate(-50%, -50%);
}
@keyframes jolt-fade {
    0% {
        opacity: 0;
    }
    12% {
        opacity: 1;
    }
    100% {
        opacity: 0;
    }
}
@keyframes jolt-pulse {
    0%,
    100% {
        opacity: 0;
    }
    50% {
        opacity: 1;
    }
}
.jolt--still {
    animation: none;
    opacity: 0.6;
}
</style>
