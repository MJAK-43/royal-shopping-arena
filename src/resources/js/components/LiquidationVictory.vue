<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import GameCharacter, { type CharacterMood } from '@/components/GameCharacter.vue';
import LottieFx from '@/components/LottieFx.vue';
import { prefersReducedMotion } from '@/lib/effects';
import { countUp, landIn, punch, shake, shockwave, sparks } from '@/lib/motion';

type Side = { name: string; color: string; avatar?: string | null };
export type LiquidationOutcome = 'eliminated' | 'bankrupt' | 'saved' | 'player';

/**
 * The end of a liquidation duel on the main screen, in four beats (about five seconds, a click closes it):
 * the two teams face off, they clash (impact, sparks, camera shake), the loser falls (eliminated, bankrupt or saved by
 * an angel) while the winner rises, then the loser's coins and stores stream to the winner while its amounts roll up,
 * and the verdict appears under fireworks.
 * `beat` fires at each beat for the sounds: 'clash', 'loot', 'verdict'.
 */
const props = withDefaults(
    defineProps<{
        winner: Side;
        loser: Side;
        points?: number;
        stores?: number;
        outcome?: LiquidationOutcome;
        characterStyle?: string;
    }>(),
    { points: 0, stores: 0, outcome: 'eliminated', characterStyle: 'expressive' },
);
const emit = defineEmits<{ beat: [name: 'clash' | 'loot' | 'verdict']; close: [] }>();

const step = ref(0);
const root = ref<HTMLElement | null>(null);
const pointsGain = ref<HTMLElement | null>(null);
const verdictBox = ref<HTMLElement | null>(null);
const timers: number[] = [];
const at = (ms: number, action: () => void) => timers.push(window.setTimeout(action, ms));
onMounted(() => {
    if (prefersReducedMotion()) {
        step.value = 4;
        emit('beat', 'verdict');
        at(6000, () => emit('close'));
        return;
    }
    at(700, () => {
        step.value = 1;
        emit('beat', 'clash');
        shake(root.value, 24, 0.7);
        punch(root.value, 1.06);
        shockwave(root.value, { color: '#ffffff', size: 1200 });
        sparks(root.value, { colors: [props.winner.color, props.loser.color, '#ffffff', '#fde68a'], count: 50, distance: 460 });
    });
    at(1500, () => {
        step.value = 2;
        if (props.outcome === 'eliminated') shake(root.value, 10, 0.5);
    });
    at(2300, async () => {
        step.value = 3;
        emit('beat', 'loot');
        await nextTick();
        countUp(pointsGain.value, 0, props.points, 1.4, (value) => `+${value.toLocaleString('fr-FR')} pts`);
    });
    at(4100, async () => {
        step.value = 4;
        emit('beat', 'verdict');
        await nextTick();
        if (verdictBox.value) landIn(verdictBox.value.children, { stagger: 0.15 });
        sparks(root.value, { x: 25, y: 40, colors: [props.winner.color, '#fde68a', '#ffffff'], count: 40, distance: 300 });
    });
    at(8000, () => emit('close'));
});
onBeforeUnmount(() => timers.forEach((timer) => clearTimeout(timer)));

const loserMood = computed<CharacterMood>(() => {
    if (step.value < 2) return 'attack';
    return { eliminated: 'eliminated', bankrupt: 'sad', saved: 'shield', player: 'sad' }[props.outcome] as CharacterMood;
});
const verdict = computed(
    () =>
        ({
            eliminated: `${props.loser.name} est éliminée`,
            bankrupt: `${props.loser.name} fait faillite et reste en jeu`,
            saved: `${props.loser.name} est sauvée par l’Ange Gardien`,
            // Players mode: both players stay in their team; the loser's points of the round change sides.
            player: `${props.loser.name} perd ses points de la manche`,
        })[props.outcome],
);
const loot = computed(() => [
    ...Array.from({ length: Math.min(6, Math.max(props.points > 0 ? 3 : 0, Math.ceil(props.points / 200))) }, () => '🪙'),
    ...Array.from({ length: Math.min(5, props.stores) }, () => '🏬'),
]);
</script>

<template>
    <Teleport to="body">
        <div
            ref="root"
            class="duel"
            :class="`duel--step-${step}`"
            :style="{ '--win': winner.color, '--lose': loser.color }"
            role="dialog"
            aria-modal="true"
            :aria-label="`${winner.name} remporte la liquidation. ${verdict}.`"
            @click="emit('close')"
        >
            <div class="duel__half duel__half--win" aria-hidden="true" />
            <div class="duel__half duel__half--lose" aria-hidden="true" />
            <span class="duel__flash" aria-hidden="true" />
            <LottieFx v-if="step >= 1 && step < 3" name="impact" class="duel__impact" />
            <LottieFx v-if="step >= 4" name="fireworks" loop class="duel__fireworks" />

            <div class="duel__fighter duel__fighter--win">
                <GameCharacter
                    :avatar="winner.avatar"
                    :color="winner.color"
                    :mood="step >= 2 ? 'happy' : 'attack'"
                    :mood-key="step >= 2 ? 2 : 0"
                    :character-style="characterStyle"
                    size="lg"
                />
                <strong class="duel__name" :style="{ color: winner.color }">{{ winner.name }}</strong>
                <span v-if="step >= 3 && points > 0" ref="pointsGain" class="duel__gain">+{{ points }} pts</span>
                <span v-if="step >= 3 && stores > 0" class="duel__gain duel__gain--stores" :style="{ animationDelay: '0.3s' }"
                    >+{{ stores }} boutique{{ stores > 1 ? 's' : '' }}</span
                >
            </div>
            <span class="duel__versus" aria-hidden="true">VS</span>
            <div class="duel__fighter duel__fighter--lose">
                <GameCharacter
                    :avatar="loser.avatar"
                    :color="loser.color"
                    :mood="loserMood"
                    :mood-key="step >= 2 ? 2 : 0"
                    :character-style="characterStyle"
                    size="lg"
                    flip
                />
                <strong class="duel__name">{{ loser.name }}</strong>
            </div>

            <div v-if="step === 3" class="duel__loot" aria-hidden="true">
                <span v-for="(item, index) in loot" :key="index" class="duel__loot-x" :style="{ animationDelay: `${index * 0.16}s` }">
                    <span class="duel__loot-y" :style="{ animationDelay: `${index * 0.16}s` }">{{ item }}</span>
                </span>
            </div>

            <div v-if="step >= 4" ref="verdictBox" class="duel__verdict">
                <p class="text-sm font-black uppercase tracking-[0.4em] text-amber-200 sm:text-base">Liquidation</p>
                <h2 class="royal-title royal-gold-text mt-1 text-4xl font-black sm:text-7xl">{{ winner.name }} l’emporte</h2>
                <p
                    class="mx-auto mt-3 w-fit rounded-full px-5 py-2 text-lg font-black sm:text-2xl"
                    :class="
                        outcome === 'eliminated'
                            ? 'bg-rose-500/25 text-rose-100'
                            : outcome === 'saved'
                              ? 'bg-sky-400/20 text-sky-100'
                              : 'bg-amber-400/20 text-amber-100'
                    "
                >
                    {{ verdict }}
                </p>
                <p class="mt-3 text-sm text-violet-100/60">
                    <template v-if="outcome === 'player'">{{ points }} points passent à l’équipe de {{ winner.name }}</template>
                    <template v-else>{{ points }} points et {{ stores }} boutique{{ stores > 1 ? 's' : '' }} passent à {{ winner.name }}</template>
                </p>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.duel__impact {
    position: absolute;
    top: 50%;
    left: 50%;
    z-index: 2;
    width: min(85vmin, 850px);
    height: min(85vmin, 850px);
    transform: translate(-50%, -50%);
}
.duel__fireworks {
    position: absolute;
    inset: 0 0 25%;
    z-index: 0;
    opacity: 0.85;
}
.duel {
    position: fixed;
    inset: 0;
    z-index: 72;
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: center;
    overflow: hidden;
    padding: 0 4vw;
    background: #07020d;
    color: white;
    text-align: center;
    animation: duel-in 0.4s ease-out;
}
.duel__half {
    position: absolute;
    top: 0;
    bottom: 0;
    width: 58%;
    transition: filter 0.8s;
}
.duel__half--win {
    left: 0;
    clip-path: polygon(0 0, 100% 0, 86% 100%, 0 100%);
    background: radial-gradient(circle at 30% 50%, color-mix(in srgb, var(--win) 55%, transparent), color-mix(in srgb, var(--win) 12%, #07020d) 70%);
    animation: duel-left 0.7s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.duel__half--lose {
    right: 0;
    clip-path: polygon(14% 0, 100% 0, 100% 100%, 0 100%);
    background: radial-gradient(
        circle at 70% 50%,
        color-mix(in srgb, var(--lose) 55%, transparent),
        color-mix(in srgb, var(--lose) 12%, #07020d) 70%
    );
    animation: duel-right 0.7s cubic-bezier(0.22, 1, 0.36, 1) both;
}
/* The loser's side loses its colour. */
.duel--step-2 .duel__half--lose,
.duel--step-3 .duel__half--lose,
.duel--step-4 .duel__half--lose {
    filter: grayscale(1) brightness(0.55);
}
.duel__flash {
    position: absolute;
    inset: 0;
    background: white;
    opacity: 0;
    pointer-events: none;
}
.duel--step-1 .duel__flash {
    animation: duel-flash 0.5s ease-out;
}
.duel__fighter {
    position: relative;
    z-index: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.6rem;
    transition: transform 0.6s cubic-bezier(0.22, 1, 0.36, 1);
}
.duel__fighter :deep(.character) {
    transform: scale(1.5);
    transform-origin: bottom center;
    margin-top: 3rem;
}
.duel--step-1 .duel__fighter--win {
    transform: translateX(14%);
}
.duel--step-1 .duel__fighter--lose {
    transform: translateX(-14%);
}
.duel--step-2 .duel__fighter--win,
.duel--step-3 .duel__fighter--win,
.duel--step-4 .duel__fighter--win {
    transform: translateY(-4%) scale(1.08);
}
.duel--step-2 .duel__fighter--lose,
.duel--step-3 .duel__fighter--lose,
.duel--step-4 .duel__fighter--lose {
    transform: translateY(4%) scale(0.9);
    opacity: 0.85;
}
.duel__name {
    position: relative;
    z-index: 1;
    margin-top: 1rem;
    font-size: clamp(1.2rem, 2.6vw, 2.2rem);
    font-weight: 900;
}
.duel--step-2 .duel__fighter--lose .duel__name,
.duel--step-3 .duel__fighter--lose .duel__name,
.duel--step-4 .duel__fighter--lose .duel__name {
    margin-top: 4.5rem;
    color: rgba(255, 255, 255, 0.6);
}
.duel__versus {
    position: relative;
    z-index: 1;
    color: #fde68a;
    font-size: clamp(3rem, 9vw, 8rem);
    font-weight: 900;
    font-style: italic;
    text-shadow: 0 0 40px rgba(251, 191, 36, 0.8);
    transition:
        opacity 0.4s,
        transform 0.4s;
}
.duel--step-1 .duel__versus {
    transform: scale(1.4) rotate(-6deg);
}
.duel--step-3 .duel__versus,
.duel--step-4 .duel__versus {
    opacity: 0;
    transform: scale(0.5);
}
.duel__gain {
    border-radius: 999px;
    background: color-mix(in srgb, var(--win) 40%, #10071c);
    box-shadow: 0 0 24px color-mix(in srgb, var(--win) 70%, transparent);
    padding: 0.2rem 1rem;
    font-size: clamp(1rem, 2vw, 1.6rem);
    font-weight: 900;
    animation: duel-pop 0.5s cubic-bezier(0.34, 1.56, 0.64, 1) both;
    animation-delay: 1s;
}
/* The loot: from the loser (right) to the winner (left), in arcs. */
.duel__loot {
    position: absolute;
    top: 45%;
    right: 22%;
    left: 22%;
    z-index: 2;
    height: 0;
}
.duel__loot-x {
    position: absolute;
    right: 0;
    width: 100%;
    animation: duel-loot-x 1.1s cubic-bezier(0.45, 0, 0.55, 1) both;
}
.duel__loot-y {
    position: absolute;
    right: 0;
    display: inline-block;
    font-size: clamp(2rem, 4vw, 3.4rem);
    filter: drop-shadow(0 0 10px rgba(251, 191, 36, 0.8));
    animation: duel-loot-y 1.1s ease-in-out both;
}
.duel__verdict {
    position: absolute;
    right: 0;
    bottom: 7vh;
    left: 0;
    z-index: 3;
    padding: 0 1rem;
    animation: duel-verdict 0.6s cubic-bezier(0.22, 1, 0.36, 1) both;
}
@keyframes duel-in {
    from {
        opacity: 0;
    }
}
@keyframes duel-left {
    from {
        transform: translateX(-100%);
    }
}
@keyframes duel-right {
    from {
        transform: translateX(100%);
    }
}
@keyframes duel-flash {
    0% {
        opacity: 0.85;
    }
    100% {
        opacity: 0;
    }
}
@keyframes duel-pop {
    from {
        opacity: 0;
        transform: scale(0.4);
    }
}
@keyframes duel-loot-x {
    0% {
        opacity: 0;
        transform: translateX(0);
    }
    15%,
    85% {
        opacity: 1;
    }
    100% {
        opacity: 0;
        transform: translateX(-100%);
    }
}
@keyframes duel-loot-y {
    0%,
    100% {
        transform: translateY(0) rotate(0);
    }
    50% {
        transform: translateY(-14vh) rotate(-20deg) scale(1.2);
    }
}
@keyframes duel-verdict {
    from {
        opacity: 0;
        transform: translateY(40px);
    }
}
@media (prefers-reduced-motion: reduce) {
    .duel,
    .duel__half,
    .duel__flash,
    .duel__gain,
    .duel__verdict {
        animation: none !important;
    }
    .duel__fighter,
    .duel__versus {
        transition: none;
    }
}
</style>
