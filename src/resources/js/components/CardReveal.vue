<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import CardSignature from '@/components/CardSignature.vue';
import { prefersReducedMotion } from '@/lib/effects';

/**
 * A power card being played: its back flies in from the team that plays it, then it turns over to show its face
 * (its name and its signature animation), in about 1.2 s. With reduced motion, the face is shown at once.
 */
withDefaults(defineProps<{ cardKey?: string | null; name: string; color?: string | null; size?: 'md' | 'lg' }>(), {
    cardKey: null,
    color: null,
    size: 'lg',
});

/** The signature plays once the card has turned over. */
const showArt = ref(false);
let timer = 0;
onMounted(() => (timer = window.setTimeout(() => (showArt.value = true), prefersReducedMotion() ? 0 : 1000)));
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div class="reveal" :class="`reveal--${size}`" :style="{ '--team': color ?? '#a78bfa' }">
        <div class="reveal__card">
            <div class="reveal__face reveal__face--back" aria-hidden="true">
                <span class="reveal__crown">♛</span>
            </div>
            <div class="reveal__face reveal__face--front">
                <span class="reveal__shine" aria-hidden="true" />
                <CardSignature v-if="showArt" :card-key="cardKey" size="md" class="reveal__art" />
                <span v-else class="reveal__art-placeholder" />
                <strong class="reveal__name">{{ name }}</strong>
            </div>
        </div>
    </div>
</template>

<style scoped>
.reveal {
    perspective: 900px;
    animation: reveal-fly 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.reveal__card {
    position: relative;
    width: 9.5rem;
    height: 13rem;
    transform-style: preserve-3d;
    animation: reveal-flip 0.7s cubic-bezier(0.34, 1.3, 0.64, 1) 0.5s both;
}
.reveal--md .reveal__card {
    width: 7rem;
    height: 9.6rem;
}
.reveal__face {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.6rem;
    overflow: hidden;
    border-radius: 1.2rem;
    backface-visibility: hidden;
}
.reveal__face--back {
    border: 3px solid #fbbf24;
    background:
        repeating-linear-gradient(45deg, rgba(251, 191, 36, 0.14) 0 8px, transparent 8px 16px),
        linear-gradient(160deg, color-mix(in srgb, var(--team) 70%, #2a1241), #1b0b2e);
}
.reveal__crown {
    color: #fde68a;
    font-size: 3.5rem;
    text-shadow: 0 0 20px rgba(251, 191, 36, 0.8);
}
.reveal__face--front {
    transform: rotateY(180deg);
    border: 3px solid #fde68a;
    background: linear-gradient(170deg, #3b1a5c, #1b0b2e);
    box-shadow:
        0 0 40px rgba(251, 191, 36, 0.5),
        inset 0 0 30px rgba(251, 191, 36, 0.15);
    padding: 0.8rem;
}
.reveal__name {
    color: #fde68a;
    font-size: 1rem;
    font-weight: 900;
    line-height: 1.15;
    text-align: center;
}
.reveal--md .reveal__name {
    font-size: 0.8rem;
}
.reveal__art-placeholder {
    width: 6rem;
    height: 6rem;
    border-radius: 1.25rem;
    background: radial-gradient(circle at 50% 40%, #fde68a, #f59e0b 70%);
}
.reveal--md .reveal__art,
.reveal--md .reveal__art-placeholder {
    transform: scale(0.75);
}
.reveal__shine {
    position: absolute;
    inset: -50%;
    background: linear-gradient(115deg, transparent 40%, rgba(255, 255, 255, 0.35) 50%, transparent 60%);
    animation: reveal-shine 1.2s ease-out 1.1s both;
}
@keyframes reveal-fly {
    from {
        opacity: 0;
        transform: translateX(-45vw) rotate(-25deg) scale(0.4);
    }
}
@keyframes reveal-flip {
    from {
        transform: rotateY(0);
    }
    to {
        transform: rotateY(180deg);
    }
}
@keyframes reveal-shine {
    from {
        transform: translateX(-60%);
    }
    to {
        transform: translateX(60%);
    }
}
@media (prefers-reduced-motion: reduce) {
    .reveal {
        animation: none;
    }
    .reveal__card {
        animation: none;
        transform: rotateY(180deg);
    }
    .reveal__shine {
        animation: none;
        display: none;
    }
}
</style>
