<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { prefersReducedMotion } from '@/lib/effects';

/**
 * A number that counts up or down to its new value instead of jumping, and lets a "+300" / "−200" bubble float
 * up from it. Under a second, and nothing moves when the device asks for reduced motion.
 */
const props = withDefaults(defineProps<{ value: number | null | undefined; duration?: number; bubble?: boolean }>(), {
    duration: 900,
    bubble: true,
});

const shown = ref(props.value ?? 0);
const bubbles = ref<{ id: number; delta: number }[]>([]);
let frame = 0;
let nextBubble = 0;

watch(
    () => props.value,
    (value, previous) => {
        if (value === null || value === undefined) return;
        cancelAnimationFrame(frame);
        const from = shown.value;
        const delta = value - (previous ?? value);
        if (props.bubble && delta !== 0 && previous !== null && previous !== undefined) {
            const id = ++nextBubble;
            bubbles.value.push({ id, delta });
            window.setTimeout(() => (bubbles.value = bubbles.value.filter((item) => item.id !== id)), 1800);
        }
        if (prefersReducedMotion() || from === value) {
            shown.value = value;
            return;
        }
        const start = performance.now();
        const step = (time: number) => {
            const progress = Math.min(1, (time - start) / props.duration);
            const eased = 1 - (1 - progress) ** 3;
            shown.value = Math.round(from + (value - from) * eased);
            if (progress < 1) frame = requestAnimationFrame(step);
        };
        frame = requestAnimationFrame(step);
    },
);
onBeforeUnmount(() => cancelAnimationFrame(frame));

const format = (delta: number) => `${delta > 0 ? '+' : '−'}${Math.abs(delta)}`;
</script>

<template>
    <span class="animated-number">
        <span class="tabular-nums">{{ value === null || value === undefined ? '—' : shown }}</span>
        <span
            v-for="item in bubbles"
            :key="item.id"
            class="animated-number__bubble"
            :class="item.delta > 0 ? 'animated-number__bubble--gain' : 'animated-number__bubble--loss'"
            aria-hidden="true"
            >{{ format(item.delta) }}</span
        >
    </span>
</template>

<style scoped>
.animated-number {
    position: relative;
    display: inline-block;
}
.animated-number__bubble {
    position: absolute;
    bottom: 100%;
    left: 50%;
    z-index: 5;
    white-space: nowrap;
    font-size: 0.9em;
    font-weight: 900;
    pointer-events: none;
    animation: number-bubble 1.8s ease-out forwards;
}
.animated-number__bubble--gain {
    color: #6ee7b7;
    text-shadow: 0 0 12px rgba(16, 185, 129, 0.8);
}
.animated-number__bubble--loss {
    color: #fda4af;
    text-shadow: 0 0 12px rgba(244, 63, 94, 0.8);
}
@keyframes number-bubble {
    0% {
        opacity: 0;
        transform: translate(-50%, 6px) scale(0.7);
    }
    15% {
        opacity: 1;
        transform: translate(-50%, -4px) scale(1.15);
    }
    100% {
        opacity: 0;
        transform: translate(-50%, -38px) scale(1);
    }
}
@media (prefers-reduced-motion: reduce) {
    .animated-number__bubble {
        animation: number-bubble-still 1.8s linear forwards;
    }
    @keyframes number-bubble-still {
        0%,
        80% {
            opacity: 1;
            transform: translate(-50%, -6px);
        }
        100% {
            opacity: 0;
            transform: translate(-50%, -6px);
        }
    }
}
</style>
