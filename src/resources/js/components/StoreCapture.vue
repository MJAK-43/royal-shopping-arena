<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import GameCharacter from '@/components/GameCharacter.vue';
import LottieFx from '@/components/LottieFx.vue';
import { prefersReducedMotion } from '@/lib/effects';
import { gsap, punch, sparks } from '@/lib/motion';

type Side = { name: string; color: string; avatar?: string | null };
export type StoreGain = { team: Side; from: Side | null; stores: string[]; total?: number | null };
export type StoreCaptureEvent = { id: number; gains: StoreGain[]; target?: number | null };

/**
 * Stores change hands, on the whole main screen so that the room sees it, in the style of the liquidation duel.
 * - One team takes stores from another: the screen splits, the signs leave the loser (grey, left) and arc to the
 *   winner (right), who cheers with "+2 boutiques".
 * - A distribution: every team that receives stores stands in its colour, and the signs drop onto it one by one.
 * In bankruptcy mode, each team's progress towards the store target fills ("4 / 5 boutiques").
 * When the signs arrive, sparks and twinkles burst on the teams that receive them (`arrive` fires, for the cash
 * register). About four seconds; a click closes it; `done` fires at the end so that the next capture can play.
 */
const props = withDefaults(defineProps<{ capture: StoreCaptureEvent; characterStyle?: string }>(), { characterStyle: 'expressive' });
const emit = defineEmits<{ arrive: []; done: [] }>();

const root = ref<HTMLElement | null>(null);
const arrived = ref(false);
const timers: number[] = [];
onMounted(() => {
    timers.push(window.setTimeout(() => emit('done'), prefersReducedMotion() ? 3000 : 4300));
    if (prefersReducedMotion()) return;
    // The progress bars fill from what the teams had before.
    root.value?.querySelectorAll<HTMLElement>('[data-from]').forEach((bar) => {
        gsap.from(bar, { width: `${bar.dataset.from}%`, duration: 1.1, delay: 1.5, ease: 'power2.out' });
    });
    timers.push(
        window.setTimeout(
            () => {
                arrived.value = true;
                emit('arrive');
                const columns = stolen.value ? [78] : gains.value.map((_, index) => ((index + 0.5) / gains.value.length) * 100);
                columns.forEach((x, index) =>
                    sparks(root.value, {
                        x,
                        y: 48,
                        colors: [gains.value[stolen.value ? 0 : index].team.color, '#fde68a', '#ffffff'],
                        count: 28,
                        distance: 220,
                    }),
                );
                punch(root.value, 1.03);
            },
            stolen.value ? 1500 : 1300,
        ),
    );
});
onBeforeUnmount(() => timers.forEach((timer) => clearTimeout(timer)));

const gains = computed(() => props.capture.gains.slice(0, 4));
/** A single team taking stores from another: the duel layout. */
const stolen = computed(() => (gains.value.length === 1 && gains.value[0].from ? gains.value[0] : null));
const count = (gain: StoreGain) => `+${gain.stores.length} boutique${gain.stores.length > 1 ? 's' : ''}`;
const progress = (gain: StoreGain) =>
    props.capture.target && gain.total !== undefined && gain.total !== null ? Math.min(100, (gain.total / props.capture.target) * 100) : null;
/** Where the progress bar starts: what the team had before these stores. */
const progressBefore = (gain: StoreGain) =>
    props.capture.target && gain.total ? Math.max(0, Math.min(100, ((gain.total - gain.stores.length) / props.capture.target) * 100)) : 0;
const title = computed(() => (stolen.value ? 'Boutiques conquises' : gains.value.length > 1 ? 'Distribution des boutiques' : 'Nouvelles boutiques'));
</script>

<template>
    <Teleport to="body">
        <div
            ref="root"
            class="capture"
            :class="{ 'capture--stolen': stolen }"
            :style="{ '--win': stolen?.team.color ?? gains[0]?.team.color ?? '#f59e0b', '--lose': stolen?.from?.color ?? '#64748b' }"
            role="status"
            aria-live="polite"
            @click="emit('done')"
        >
            <template v-if="stolen">
                <div class="capture__half capture__half--lose" aria-hidden="true" />
                <div class="capture__half capture__half--win" aria-hidden="true" />
            </template>
            <span v-else class="capture__spot" aria-hidden="true" />

            <LottieFx v-if="arrived" name="sparkles" class="capture__twinkle" :class="{ 'capture__twinkle--win': stolen }" />
            <p class="capture__kicker">{{ title }}</p>

            <!-- One team takes stores from another. -->
            <div v-if="stolen" class="capture__duel">
                <div class="capture__side capture__side--lose">
                    <GameCharacter :avatar="stolen.from!.avatar" :color="stolen.from!.color" mood="sad" :character-style="characterStyle" size="lg" />
                    <strong class="capture__name">{{ stolen.from!.name }}</strong>
                    <small class="capture__tag capture__tag--lose">−{{ stolen.stores.length }}</small>
                </div>
                <div class="capture__lane" aria-hidden="true">
                    <svg class="capture__path" viewBox="0 0 100 40" preserveAspectRatio="none"><path d="M2 34 Q50 -6 98 34" /></svg>
                    <span
                        v-for="(name, index) in stolen.stores.slice(0, 6)"
                        :key="index"
                        class="capture__fly-x"
                        :style="{ animationDelay: `${0.5 + index * 0.28}s` }"
                    >
                        <span class="capture__fly-y" :style="{ animationDelay: `${0.5 + index * 0.28}s` }"
                            ><b>🏬</b><i>{{ name }}</i></span
                        >
                    </span>
                </div>
                <div class="capture__side capture__side--win">
                    <span class="capture__gain">{{ count(stolen) }}</span>
                    <GameCharacter
                        :avatar="stolen.team.avatar"
                        :color="stolen.team.color"
                        mood="happy"
                        :character-style="characterStyle"
                        size="lg"
                        flip
                    />
                    <strong class="capture__name" :style="{ color: stolen.team.color }">{{ stolen.team.name }}</strong>
                    <div v-if="progress(stolen) !== null" class="capture__progress">
                        <span :data-from="progressBefore(stolen)" :style="{ width: `${progress(stolen)}%`, background: stolen.team.color }" />
                        <small>{{ stolen.total }} / {{ capture.target }} boutiques</small>
                    </div>
                </div>
            </div>

            <!-- New stores: every team that receives some, side by side. -->
            <div v-else class="capture__row" :class="`capture__row--${gains.length}`">
                <div v-for="(gain, column) in gains" :key="gain.team.name" class="capture__team" :style="{ '--team': gain.team.color }">
                    <div class="capture__signs" aria-hidden="true">
                        <span
                            v-for="(name, index) in gain.stores.slice(0, 4)"
                            :key="index"
                            class="capture__sign"
                            :style="{
                                animationDelay: `${0.4 + column * 0.25 + index * 0.3}s`,
                                '--slot': index - (Math.min(4, gain.stores.length) - 1) / 2,
                            }"
                            ><b>🏬</b><i>{{ name }}</i></span
                        >
                    </div>
                    <span class="capture__glow">
                        <GameCharacter :avatar="gain.team.avatar" :color="gain.team.color" mood="cheer" :character-style="characterStyle" size="lg" />
                    </span>
                    <strong class="capture__name" :style="{ color: gain.team.color }">{{ gain.team.name }}</strong>
                    <span class="capture__gain" :style="{ animationDelay: `${1.2 + column * 0.25}s` }">{{ count(gain) }}</span>
                    <div v-if="progress(gain) !== null" class="capture__progress">
                        <span :data-from="progressBefore(gain)" :style="{ width: `${progress(gain)}%`, background: gain.team.color }" />
                        <small>{{ gain.total }} / {{ capture.target }} boutiques</small>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.capture__twinkle {
    position: absolute;
    top: 50%;
    left: 50%;
    z-index: 1;
    width: min(80vmin, 760px);
    height: min(80vmin, 760px);
    transform: translate(-50%, -50%);
}
.capture__twinkle--win {
    left: 78%;
    width: min(60vmin, 560px);
    height: min(60vmin, 560px);
}
.capture {
    position: fixed;
    inset: 0;
    z-index: 66;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 3vh;
    overflow: hidden;
    padding: 4vh 4vw;
    background: #08030f;
    color: white;
    text-align: center;
    animation: capture-life 4.3s ease both;
}
.capture__spot {
    position: absolute;
    inset: 0;
    background:
        radial-gradient(ellipse at 50% 110%, color-mix(in srgb, var(--win) 45%, transparent), transparent 60%),
        radial-gradient(circle at 50% 30%, rgba(253, 230, 138, 0.12), transparent 50%);
    pointer-events: none;
}
.capture__half {
    position: absolute;
    top: 0;
    bottom: 0;
    width: 58%;
}
.capture__half--lose {
    left: 0;
    clip-path: polygon(0 0, 100% 0, 86% 100%, 0 100%);
    background: radial-gradient(circle at 30% 50%, color-mix(in srgb, var(--lose) 40%, transparent), color-mix(in srgb, var(--lose) 8%, #08030f) 70%);
    filter: grayscale(0.8) brightness(0.6);
    animation: capture-left 0.6s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.capture__half--win {
    right: 0;
    clip-path: polygon(14% 0, 100% 0, 100% 100%, 0 100%);
    background: radial-gradient(circle at 70% 50%, color-mix(in srgb, var(--win) 58%, transparent), color-mix(in srgb, var(--win) 12%, #08030f) 70%);
    animation: capture-right 0.6s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.capture__kicker {
    position: relative;
    z-index: 2;
    color: #fde68a;
    font-size: clamp(1.1rem, 2.4vw, 2rem);
    font-weight: 900;
    letter-spacing: 0.4em;
    text-transform: uppercase;
    animation: capture-down 0.6s 0.15s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.capture__name {
    position: relative;
    z-index: 1;
    margin-top: 0.8rem;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: clamp(1.2rem, 2.6vw, 2.2rem);
    font-weight: 900;
    text-shadow: 0 2px 18px rgba(0, 0, 0, 0.6);
}
.capture__gain {
    position: relative;
    z-index: 1;
    border-radius: 999px;
    background: color-mix(in srgb, var(--team, var(--win)) 40%, #10071c);
    box-shadow: 0 0 30px color-mix(in srgb, var(--team, var(--win)) 70%, transparent);
    padding: 0.3rem 1.2rem;
    font-size: clamp(1.2rem, 2.6vw, 2.2rem);
    font-weight: 900;
    animation: capture-pop 0.5s cubic-bezier(0.34, 1.56, 0.64, 1) 1.6s both;
}
.capture__progress {
    position: relative;
    width: min(14rem, 90%);
    margin-top: 0.6rem;
    overflow: hidden;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.12);
    padding: 0.35rem 0;
}
.capture__progress span {
    position: absolute;
    inset: 0 auto 0 0;
    border-radius: 999px;
    opacity: 0.75;
    animation: capture-fill 1s cubic-bezier(0.22, 1, 0.36, 1) 1.8s both;
}
.capture__progress small {
    position: relative;
    font-size: 0.85rem;
    font-weight: 900;
}
/* A team takes stores from another. */
.capture__duel {
    position: relative;
    z-index: 1;
    display: grid;
    width: 100%;
    grid-template-columns: 1fr minmax(8rem, 1.2fr) 1fr;
    align-items: center;
}
.capture__side {
    display: flex;
    min-width: 0;
    flex-direction: column;
    align-items: center;
    gap: 0.4rem;
}
.capture__side :deep(.character),
.capture__team :deep(.character) {
    transform: scale(1.35);
    transform-origin: bottom center;
    margin-top: 2rem;
}
.capture__side--lose {
    opacity: 0.8;
    filter: grayscale(0.5);
    animation: capture-from-left 0.7s 0.2s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
.capture__side--win {
    animation: capture-from-right 0.7s 0.3s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
.capture__tag--lose {
    border-radius: 999px;
    background: rgba(244, 63, 94, 0.25);
    padding: 0.2rem 0.9rem;
    font-size: 1.2rem;
    font-weight: 900;
    color: #fecdd3;
}
.capture__lane {
    position: relative;
    height: 9rem;
}
.capture__path {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    overflow: visible;
}
.capture__path path {
    fill: none;
    stroke: rgba(253, 230, 138, 0.45);
    stroke-dasharray: 3 3;
    stroke-width: 0.8;
    vector-effect: non-scaling-stroke;
}
.capture__fly-x {
    position: absolute;
    bottom: 0;
    left: 0;
    width: 100%;
    animation: capture-fly-x 1.2s cubic-bezier(0.45, 0, 0.55, 1) both;
}
.capture__fly-y,
.capture__sign {
    display: inline-flex;
    width: 5.6rem;
    flex-direction: column;
    align-items: center;
    border-radius: 0.9rem;
    background: color-mix(in srgb, var(--team, var(--win)) 35%, #1b0b2e);
    box-shadow:
        0 6px 18px rgba(0, 0, 0, 0.45),
        0 0 18px color-mix(in srgb, var(--team, var(--win)) 50%, transparent);
    padding: 0.35rem;
}
.capture__fly-y {
    position: absolute;
    bottom: 0;
    left: 0;
    transform: translateX(-50%);
    animation: capture-fly-y 1.2s ease-in-out both;
}
.capture__fly-y b,
.capture__sign b {
    font-size: 2rem;
    line-height: 1.1;
}
.capture__fly-y i,
.capture__sign i {
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 0.7rem;
    font-style: normal;
    font-weight: 800;
}
/* A distribution: the teams side by side, their new signs dropping onto them. */
.capture__row {
    position: relative;
    z-index: 1;
    display: grid;
    width: 100%;
    max-width: 80rem;
    grid-template-columns: repeat(var(--columns, 1), minmax(0, 1fr));
    gap: 2vw;
}
.capture__row--2 {
    --columns: 2;
}
.capture__row--3 {
    --columns: 3;
}
.capture__row--4 {
    --columns: 4;
}
.capture__team {
    display: flex;
    min-width: 0;
    flex-direction: column;
    align-items: center;
    gap: 0.4rem;
    animation: capture-rise 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) 0.2s both;
}
.capture__signs {
    position: relative;
    width: 100%;
    height: 5.6rem;
}
.capture__sign {
    position: absolute;
    top: 0;
    left: 50%;
    transform: translateX(calc(-50% + var(--slot) * 4.2rem)) rotate(calc(var(--slot) * 6deg));
    animation: capture-drop 0.8s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
.capture__glow {
    border-radius: 2rem;
    animation: capture-glow 0.8s ease-out 1.3s both;
}
@keyframes capture-life {
    0% {
        opacity: 0;
    }
    7%,
    92% {
        opacity: 1;
    }
    100% {
        opacity: 0;
    }
}
@keyframes capture-left {
    from {
        transform: translateX(-100%);
    }
}
@keyframes capture-right {
    from {
        transform: translateX(100%);
    }
}
@keyframes capture-down {
    from {
        opacity: 0;
        transform: translateY(-30px);
    }
}
@keyframes capture-from-left {
    from {
        opacity: 0;
        transform: translateX(-40%);
    }
}
@keyframes capture-from-right {
    from {
        opacity: 0;
        transform: translateX(40%);
    }
}
@keyframes capture-rise {
    from {
        opacity: 0;
        transform: translateY(30%);
    }
}
@keyframes capture-pop {
    from {
        opacity: 0;
        transform: scale(0.4);
    }
}
@keyframes capture-fill {
    from {
        width: 0;
    }
}
@keyframes capture-fly-x {
    0% {
        opacity: 0;
        transform: translateX(0);
    }
    12%,
    88% {
        opacity: 1;
    }
    100% {
        opacity: 0;
        transform: translateX(100%);
    }
}
@keyframes capture-fly-y {
    0%,
    100% {
        transform: translate(-50%, 0) rotate(0);
    }
    50% {
        transform: translate(-50%, -7rem) rotate(12deg) scale(1.15);
    }
}
@keyframes capture-drop {
    from {
        opacity: 0;
        transform: translate(calc(-50% + var(--slot) * 4.2rem), -40vh) rotate(-20deg);
    }
}
@keyframes capture-glow {
    0% {
        box-shadow: 0 0 0 0 var(--team);
    }
    50% {
        box-shadow: 0 0 60px 20px var(--team);
    }
    100% {
        box-shadow: 0 0 0 0 transparent;
    }
}
@media (max-width: 720px) {
    .capture__duel {
        grid-template-columns: 1fr;
        gap: 1rem;
    }
    .capture__lane {
        display: none;
    }
    .capture__row {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .capture__side :deep(.character),
    .capture__team :deep(.character) {
        transform: none;
        margin-top: 0;
    }
}
@media (prefers-reduced-motion: reduce) {
    .capture,
    .capture__half,
    .capture__kicker,
    .capture__side,
    .capture__team,
    .capture__gain,
    .capture__progress span,
    .capture__fly-x,
    .capture__fly-y,
    .capture__sign,
    .capture__glow {
        animation: none !important;
    }
    .capture__fly-x {
        display: none;
    }
}
</style>
