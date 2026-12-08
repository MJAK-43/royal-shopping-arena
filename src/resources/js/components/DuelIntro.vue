<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import GameCharacter from '@/components/GameCharacter.vue';
import LottieFx from '@/components/LottieFx.vue';
import { prefersReducedMotion } from '@/lib/effects';
import { gsap, landIn, punch, shake, shockwave, sparks } from '@/lib/motion';

export type DuelSide = { name: string; color: string; avatar?: string | null; points?: number; stores?: number };

/**
 * The start of a liquidation duel on the main screen, so that the whole room sees who fights: the two halves of the
 * screen slide in with the teams' colours, the characters land face to face, "VS" slams with a flash, then the duel
 * and its stakes appear (what each team has, and what the loser loses). About five seconds; a click closes it.
 * `beat` fires for the sounds: 'land' then 'slam'.
 */
const props = withDefaults(
    defineProps<{
        first: DuelSide;
        second: DuelSide;
        title?: string | null;
        subtitle?: string | null;
        bankruptcy?: boolean;
        // Players mode: the stakes are the loser's points of the round, and both players stay in their team.
        playersMode?: boolean;
        characterStyle?: string;
        duration?: number;
    }>(),
    { title: null, subtitle: null, bankruptcy: false, playersMode: false, characterStyle: 'expressive', duration: 5200 },
);
const emit = defineEmits<{ beat: [name: 'land' | 'slam']; close: [] }>();

const step = ref(0);
const root = ref<HTMLElement | null>(null);
const firstBody = ref<HTMLElement | null>(null);
const secondBody = ref<HTMLElement | null>(null);
const bodies = () => [firstBody.value, secondBody.value].filter((body): body is HTMLElement => body !== null);
const banner = ref<HTMLElement | null>(null);
const timers: number[] = [];
const at = (ms: number, action: () => void) => timers.push(window.setTimeout(action, ms));
onMounted(() => {
    if (prefersReducedMotion()) {
        step.value = 3;
        at(props.duration, () => emit('close'));
        return;
    }
    at(450, () => {
        step.value = 1;
        emit('beat', 'land');
        // The characters land heavily: squashed, then back on their feet.
        gsap.fromTo(bodies(), { scaleY: 0.72, scaleX: 1.2 }, { scaleY: 1, scaleX: 1, duration: 0.6, ease: 'elastic.out(1, 0.4)', delay: 0.25 });
    });
    at(1100, () => {
        step.value = 2;
        emit('beat', 'slam');
        shake(root.value, 26, 0.7);
        punch(root.value, 1.08);
        shockwave(root.value, { color: '#fde68a', size: 1400 });
        sparks(root.value, { colors: [props.first.color, '#ffffff', '#fde68a'], count: 30, distance: 420, x: 49 });
        sparks(root.value, { colors: [props.second.color, '#ffffff', '#fde68a'], count: 30, distance: 420, x: 51 });
    });
    at(1700, async () => {
        step.value = 3;
        await nextTick();
        if (banner.value) landIn(banner.value.children, { stagger: 0.14 });
    });
    at(props.duration, () => emit('close'));
});
onBeforeUnmount(() => {
    timers.forEach((timer) => clearTimeout(timer));
    gsap.killTweensOf(bodies());
});

const stake = (side: DuelSide) =>
    [
        side.points !== undefined ? `${side.points.toLocaleString('fr-FR')} pts${props.playersMode ? ' dans la manche' : ''}` : null,
        side.stores !== undefined ? `${side.stores} boutique${side.stores > 1 ? 's' : ''}` : null,
    ]
        .filter(Boolean)
        .join(' · ');
</script>

<template>
    <Teleport to="body">
        <div
            ref="root"
            class="intro"
            :class="`intro--step-${step}`"
            :style="{ '--first': first.color, '--second': second.color }"
            role="dialog"
            aria-modal="true"
            :aria-label="`Liquidation : ${first.name} contre ${second.name}`"
            @click="emit('close')"
        >
            <div class="intro__half intro__half--first" aria-hidden="true" />
            <div class="intro__half intro__half--second" aria-hidden="true" />
            <span class="intro__flash" aria-hidden="true" />
            <span class="intro__bolt" aria-hidden="true" />
            <LottieFx v-if="step >= 2" name="impact" class="intro__impact" />

            <p class="intro__kicker">Liquidation</p>

            <div class="intro__fighter intro__fighter--first">
                <div ref="firstBody" class="intro__body">
                    <GameCharacter
                        :avatar="first.avatar"
                        :color="first.color"
                        mood="attack"
                        :mood-key="step"
                        :character-style="characterStyle"
                        size="lg"
                    />
                </div>
                <strong class="intro__name" :style="{ color: first.color }">{{ first.name }}</strong>
                <small v-if="stake(first)" class="intro__stake">{{ stake(first) }}</small>
            </div>
            <span class="intro__versus" aria-hidden="true">VS</span>
            <div class="intro__fighter intro__fighter--second">
                <div ref="secondBody" class="intro__body">
                    <GameCharacter
                        :avatar="second.avatar"
                        :color="second.color"
                        mood="attack"
                        :mood-key="step"
                        :character-style="characterStyle"
                        size="lg"
                        flip
                    />
                </div>
                <strong class="intro__name" :style="{ color: second.color }">{{ second.name }}</strong>
                <small v-if="stake(second)" class="intro__stake">{{ stake(second) }}</small>
            </div>

            <div v-if="step >= 3" ref="banner" class="intro__banner">
                <h2 class="royal-title royal-gold-text text-4xl font-black sm:text-6xl">{{ title ?? 'Le duel commence' }}</h2>
                <p v-if="subtitle" class="mt-2 text-lg font-bold text-violet-100/80 sm:text-xl">{{ subtitle }}</p>
                <p
                    class="mx-auto mt-3 w-fit rounded-full px-5 py-2 text-base font-black sm:text-lg"
                    :class="bankruptcy ? 'bg-amber-400/20 text-amber-100' : 'bg-rose-500/25 text-rose-100'"
                >
                    {{
                        playersMode
                            ? 'Le gagnant prend les points que le perdant a marqués dans la manche'
                            : bankruptcy
                              ? 'Le perdant donne tout au vainqueur, mais reste en jeu'
                              : 'Le perdant donne tout au vainqueur et quitte la partie'
                    }}
                </p>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.intro {
    position: fixed;
    inset: 0;
    z-index: 71;
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: center;
    overflow: hidden;
    padding: 0 4vw;
    background: #07020d;
    color: white;
    text-align: center;
    animation: intro-in 0.3s ease-out;
}
.intro__half {
    position: absolute;
    top: 0;
    bottom: 0;
    width: 58%;
}
.intro__half--first {
    left: 0;
    clip-path: polygon(0 0, 100% 0, 86% 100%, 0 100%);
    background: radial-gradient(
        circle at 30% 50%,
        color-mix(in srgb, var(--first) 60%, transparent),
        color-mix(in srgb, var(--first) 14%, #07020d) 70%
    );
    animation: intro-left 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.intro__half--second {
    right: 0;
    clip-path: polygon(14% 0, 100% 0, 100% 100%, 0 100%);
    background: radial-gradient(
        circle at 70% 50%,
        color-mix(in srgb, var(--second) 60%, transparent),
        color-mix(in srgb, var(--second) 14%, #07020d) 70%
    );
    animation: intro-right 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.intro__flash {
    position: absolute;
    inset: 0;
    background: white;
    opacity: 0;
    pointer-events: none;
}
.intro--step-2 .intro__flash {
    animation: intro-flash 0.45s ease-out;
}
/* The lightning between the two halves. */
.intro__bolt {
    position: absolute;
    top: -5%;
    bottom: -5%;
    left: 50%;
    width: 6px;
    background: linear-gradient(#fff, #fde68a, #fff);
    box-shadow:
        0 0 30px 8px rgba(253, 230, 138, 0.8),
        0 0 80px 20px rgba(251, 191, 36, 0.4);
    opacity: 0;
    transform: translateX(-50%) skewX(-8deg) scaleY(0);
}
.intro--step-2 .intro__bolt,
.intro--step-3 .intro__bolt {
    opacity: 1;
    transform: translateX(-50%) skewX(-8deg) scaleY(1);
    transition:
        transform 0.25s ease-out,
        opacity 0.25s;
}
.intro__kicker {
    position: absolute;
    top: 6vh;
    right: 0;
    left: 0;
    z-index: 2;
    color: #fde68a;
    font-size: clamp(1rem, 2.2vw, 1.8rem);
    font-weight: 900;
    letter-spacing: 0.5em;
    text-transform: uppercase;
    animation: intro-down 0.6s 0.2s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.intro__fighter {
    position: relative;
    z-index: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.5rem;
    opacity: 0;
    transition:
        transform 0.5s cubic-bezier(0.34, 1.56, 0.64, 1),
        opacity 0.3s;
}
.intro__fighter--first {
    transform: translateX(-60%);
}
.intro__fighter--second {
    transform: translateX(60%);
}
.intro--step-1 .intro__fighter,
.intro--step-2 .intro__fighter,
.intro--step-3 .intro__fighter {
    opacity: 1;
    transform: none;
}
.intro--step-2 .intro__fighter--first {
    transform: translateX(8%);
}
.intro--step-2 .intro__fighter--second {
    transform: translateX(-8%);
}
.intro--step-3 .intro__fighter {
    transform: translateY(-12%);
}
.intro__fighter :deep(.character) {
    transform: scale(1.6);
    transform-origin: bottom center;
    margin-top: 3rem;
}
.intro__name {
    margin-top: 1.2rem;
    font-size: clamp(1.4rem, 3vw, 2.6rem);
    font-weight: 900;
    text-shadow: 0 2px 20px rgba(0, 0, 0, 0.6);
}
.intro__stake {
    border-radius: 999px;
    background: rgba(0, 0, 0, 0.35);
    padding: 0.2rem 0.9rem;
    font-size: clamp(0.9rem, 1.6vw, 1.2rem);
    font-weight: 800;
    color: rgba(255, 255, 255, 0.85);
}
.intro__versus {
    position: relative;
    z-index: 2;
    color: #fde68a;
    font-size: clamp(3.5rem, 11vw, 10rem);
    font-weight: 900;
    font-style: italic;
    text-shadow: 0 0 50px rgba(251, 191, 36, 0.9);
    opacity: 0;
    transform: scale(3) rotate(-12deg);
}
.intro--step-2 .intro__versus,
.intro--step-3 .intro__versus {
    opacity: 1;
    transform: scale(1) rotate(-6deg);
    transition:
        transform 0.35s cubic-bezier(0.34, 1.56, 0.64, 1),
        opacity 0.15s;
}
/* The impact behind "VS", drawn with Lottie. */
.intro__impact {
    position: absolute;
    top: 50%;
    left: 50%;
    z-index: 1;
    width: min(90vmin, 900px);
    height: min(90vmin, 900px);
    transform: translate(-50%, -50%);
}
.intro__body {
    transform-origin: bottom center;
}
.intro__banner {
    position: absolute;
    right: 0;
    bottom: 6vh;
    left: 0;
    z-index: 3;
    padding: 0 1rem;
    animation: intro-up 0.6s cubic-bezier(0.22, 1, 0.36, 1) both;
}
@keyframes intro-in {
    from {
        opacity: 0;
    }
}
@keyframes intro-left {
    from {
        transform: translateX(-100%);
    }
}
@keyframes intro-right {
    from {
        transform: translateX(100%);
    }
}
@keyframes intro-flash {
    from {
        opacity: 0.9;
    }
    to {
        opacity: 0;
    }
}
@keyframes intro-down {
    from {
        opacity: 0;
        transform: translateY(-30px);
    }
}
@keyframes intro-up {
    from {
        opacity: 0;
        transform: translateY(40px);
    }
}
@media (prefers-reduced-motion: reduce) {
    .intro,
    .intro__half,
    .intro__kicker,
    .intro__banner,
    .intro--step-2 .intro__flash {
        animation: none !important;
    }
    .intro__fighter,
    .intro__versus,
    .intro__bolt {
        transition: none !important;
    }
}
</style>
