<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import CardReveal from '@/components/CardReveal.vue';
import GameCharacter, { type CharacterMood } from '@/components/GameCharacter.vue';
import LottieFx from '@/components/LottieFx.vue';
import TransferEffect, { type TransferKind } from '@/components/TransferEffect.vue';
import { prefersReducedMotion } from '@/lib/effects';
import { flash, gsap, punch, shake, shockwave, sparks } from '@/lib/motion';

type Side = { name: string; color?: string | null; avatar?: string | null };
export type PowerTransfer = { kind: TransferKind; from: Side; to: Side; amount?: string | null };

/**
 * A power card played, on the whole main screen so that the room sees it, in the style of the liquidation duel:
 * the screen splits between the team that plays (left) and the teams it targets (right), the card flies to the
 * centre and turns over in 3D, the targets wait for their reaction window, then the effect lands (the target is hit,
 * with an impact and a camera shake, or the attack shatters on its shield) and what moves between the teams travels
 * along the arc with its amount. Clicking closes it. The component stays mounted from the card played to its effect:
 * only `status` changes. `beat` fires for the sounds: 'hit', 'blocked' or 'effect'.
 */
const props = withDefaults(
    defineProps<{
        source: Side;
        targets?: Side[];
        cardKey?: string | null;
        cardName: string;
        description?: string | null;
        hostile?: boolean;
        status: 'pending_reaction' | 'resolved';
        failed?: boolean;
        result?: string | null;
        transfer?: PowerTransfer | null;
        seconds?: number;
        reactionSeconds?: number;
        characterStyle?: string;
    }>(),
    {
        targets: () => [],
        cardKey: null,
        description: null,
        hostile: false,
        failed: false,
        result: null,
        transfer: null,
        seconds: 0,
        reactionSeconds: 10,
        characterStyle: 'expressive',
    },
);
const emit = defineEmits<{ beat: [name: 'hit' | 'blocked' | 'effect']; close: [] }>();

const pending = computed(() => props.status === 'pending_reaction');
const blocked = computed(() => props.transfer?.kind === 'shield');
const hit = computed(() => !pending.value && props.hostile && !props.failed && !blocked.value);
const sourceMood = computed<CharacterMood>(() => (pending.value ? 'attack' : props.failed || blocked.value ? 'sad' : 'happy'));
const targetMood = computed<CharacterMood>(() => {
    if (pending.value) return 'think';
    if (blocked.value) return 'shield';
    return props.hostile && !props.failed ? 'hit' : 'idle';
});
const rightColor = computed(() => props.targets[0]?.color ?? '#f59e0b');

const root = ref<HTMLElement | null>(null);
const card = ref<HTMLElement | null>(null);
/** The illustrated effect over the targets once the card resolves. */
const burst = ref<'impact' | 'shatter' | 'sparkles' | null>(null);
onMounted(() => {
    // The card flies in and turns over.
    if (card.value && !prefersReducedMotion())
        gsap.from(card.value, { rotationY: 180, scale: 0.2, y: -200, opacity: 0, duration: 0.9, ease: 'back.out(1.6)', transformPerspective: 900 });
});
let lateResolve = 0;
onBeforeUnmount(() => {
    gsap.killTweensOf(card.value);
    clearTimeout(lateResolve);
});
const resolve = () => {
    const x = props.targets.length ? 78 : 50;
    if (blocked.value) {
        burst.value = 'shatter';
        flash(root.value, '#bae6fd', 0.5);
        shake(root.value, 10, 0.4);
        emit('beat', 'blocked');
    } else if (hit.value) {
        burst.value = 'impact';
        shake(root.value, 22, 0.6);
        punch(root.value, 1.05);
        shockwave(root.value, { x, y: 45, color: rightColor.value });
        sparks(root.value, { x, y: 45, colors: [rightColor.value, '#ffffff', '#fb7185'], count: 40, distance: 320 });
        emit('beat', 'hit');
    } else {
        burst.value = 'sparkles';
        sparks(root.value, { x: props.targets.length ? x : 22, y: 45, colors: ['#fde68a', '#ffffff', props.source.color ?? '#a78bfa'], count: 30 });
        emit('beat', 'effect');
    }
};
watch(
    () => props.status,
    (status, previous) => {
        if (status === 'resolved' && previous === 'pending_reaction') resolve();
    },
);
onMounted(() => {
    // A card that resolves at once (no reaction window) shows its effect after the card has landed.
    if (props.status === 'resolved') lateResolve = window.setTimeout(resolve, 900);
});
const shownTargets = computed(() => props.targets.slice(0, 3));
</script>

<template>
    <Teleport to="body">
        <div
            ref="root"
            class="power"
            :class="{ 'power--resolved': !pending, 'power--hit': hit, 'power--failed': failed }"
            :style="{ '--left': source.color ?? '#a78bfa', '--right': rightColor }"
            role="alertdialog"
            aria-live="assertive"
            :aria-label="`Carte pouvoir : ${cardName}, jouée par ${source.name}`"
            @click="emit('close')"
        >
            <div class="power__half power__half--left" aria-hidden="true" />
            <div class="power__half power__half--right" aria-hidden="true" />
            <span class="power__rays" aria-hidden="true" />
            <span class="power__flash" aria-hidden="true" />

            <header class="power__top">
                <p class="power__kicker">Carte pouvoir</p>
                <ol class="power__steps" aria-label="Étapes">
                    <li class="power__step power__step--done">Jouée</li>
                    <li v-if="hostile" class="power__step" :class="pending ? 'power__step--now' : 'power__step--done'">Réaction</li>
                    <li class="power__step" :class="{ 'power__step--now': !pending }">Effet</li>
                </ol>
            </header>

            <div class="power__fighter power__fighter--left">
                <GameCharacter
                    :avatar="source.avatar"
                    :color="source.color ?? undefined"
                    :mood="sourceMood"
                    :mood-key="pending ? 0 : 1"
                    :character-style="characterStyle"
                    size="lg"
                />
                <strong class="power__name" :style="{ color: source.color ?? undefined }">{{ source.name }}</strong>
                <small class="power__role">joue la carte</small>
            </div>

            <div ref="card" class="power__card-flight">
                <div class="power__card">
                    <CardReveal :card-key="cardKey" :name="cardName" :color="source.color" />
                </div>
            </div>
            <LottieFx v-if="burst" :name="burst" class="power__burst" :class="{ 'power__burst--self': !shownTargets.length }" />

            <div class="power__fighter power__fighter--right">
                <template v-if="shownTargets.length">
                    <div class="power__targets" :class="`power__targets--${shownTargets.length}`">
                        <div v-for="target in shownTargets" :key="target.name" class="power__target">
                            <span
                                v-if="pending && hostile"
                                class="power__sight"
                                :style="{ '--ring': target.color ?? '#fb7185' }"
                                aria-hidden="true"
                            />
                            <GameCharacter
                                :avatar="target.avatar"
                                :color="target.color ?? undefined"
                                :mood="targetMood"
                                :mood-key="pending ? 0 : 1"
                                :character-style="characterStyle"
                                :size="shownTargets.length > 1 ? 'md' : 'lg'"
                                flip
                            />
                            <strong class="power__name power__name--target">{{ target.name }}</strong>
                        </div>
                    </div>
                    <small class="power__role">{{
                        hostile ? (pending ? 'est visée' : blocked ? 'se protège' : 'subit l’effet') : 'est concernée'
                    }}</small>
                </template>
                <template v-else>
                    <span class="power__self" aria-hidden="true">✨</span>
                    <small class="power__role">Effet pour son équipe</small>
                </template>
            </div>

            <footer class="power__bottom" @click.stop>
                <p v-if="description" class="power__description">{{ description }}</p>
                <div v-if="pending && hostile" class="power__reaction">
                    <p class="text-xl font-black text-amber-100 sm:text-2xl">
                        {{ seconds > 0 ? `Réaction possible : ${seconds} s` : 'Application de l’effet…' }}
                    </p>
                    <div class="mt-3 h-2.5 overflow-hidden rounded-full bg-white/10">
                        <div
                            class="h-full rounded-full bg-gradient-to-r from-rose-400 to-amber-300 transition-[width] duration-1000 ease-linear"
                            :style="{ width: `${Math.min(100, (seconds / Math.max(1, reactionSeconds)) * 100)}%` }"
                        />
                    </div>
                </div>
                <TransferEffect
                    v-if="!pending && transfer"
                    class="power__transfer"
                    :from="transfer.from"
                    :to="transfer.to"
                    :kind="transfer.kind"
                    :amount="transfer.amount"
                />
                <p v-if="!pending && result" class="power__result" :class="failed ? 'power__result--failed' : 'power__result--ok'">
                    <span aria-hidden="true">{{ failed ? '✖' : '✔' }}</span> {{ result }}
                </p>
            </footer>
        </div>
    </Teleport>
</template>

<style scoped>
.power {
    position: fixed;
    inset: 0;
    z-index: 70;
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    grid-template-rows: auto 1fr auto;
    align-items: center;
    overflow: hidden;
    padding: 3vh 4vw;
    background: #07020d;
    color: white;
    text-align: center;
    animation: power-in 0.3s ease-out;
}
.power__half {
    position: absolute;
    top: 0;
    bottom: 0;
    width: 58%;
    transition: filter 0.8s;
}
.power__half--left {
    left: 0;
    clip-path: polygon(0 0, 100% 0, 86% 100%, 0 100%);
    background: radial-gradient(
        circle at 30% 45%,
        color-mix(in srgb, var(--left) 58%, transparent),
        color-mix(in srgb, var(--left) 12%, #07020d) 70%
    );
    animation: power-left 0.6s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.power__half--right {
    right: 0;
    clip-path: polygon(14% 0, 100% 0, 100% 100%, 0 100%);
    background: radial-gradient(
        circle at 70% 45%,
        color-mix(in srgb, var(--right) 58%, transparent),
        color-mix(in srgb, var(--right) 12%, #07020d) 70%
    );
    animation: power-right 0.6s cubic-bezier(0.22, 1, 0.36, 1) both;
}
/* The card failed: its team's side fades; the target was hit: its side darkens. */
.power--failed .power__half--left,
.power--hit .power__half--right {
    filter: grayscale(0.7) brightness(0.6);
}
.power__rays {
    position: absolute;
    top: 50%;
    left: 50%;
    width: 120vmax;
    height: 120vmax;
    background: repeating-conic-gradient(from 0deg, rgba(253, 230, 138, 0.09) 0deg 8deg, transparent 8deg 20deg);
    transform: translate(-50%, -50%);
    animation: power-spin 14s linear infinite;
    pointer-events: none;
}
.power__flash {
    position: absolute;
    inset: 0;
    background: white;
    opacity: 0;
    pointer-events: none;
}
.power--resolved .power__flash {
    animation: power-flash 0.5s ease-out;
}
.power__top {
    position: relative;
    z-index: 2;
    grid-column: 1 / -1;
}
.power__kicker {
    color: #fde68a;
    font-size: clamp(1rem, 2vw, 1.6rem);
    font-weight: 900;
    letter-spacing: 0.45em;
    text-transform: uppercase;
    animation: power-down 0.6s 0.15s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.power__steps {
    display: flex;
    width: fit-content;
    margin: 0.8rem auto 0;
    gap: 0.5rem;
    font-size: clamp(0.7rem, 1.2vw, 0.95rem);
    font-weight: 900;
    letter-spacing: 0.15em;
    text-transform: uppercase;
}
.power__step {
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.08);
    padding: 0.3rem 0.9rem;
    color: rgba(255, 255, 255, 0.4);
}
.power__step--done {
    background: rgba(52, 211, 153, 0.2);
    color: #a7f3d0;
}
.power__step--now {
    background: rgba(251, 191, 36, 0.25);
    color: #fde68a;
    animation: power-pulse 1.3s ease-in-out infinite;
}
.power__fighter {
    position: relative;
    z-index: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.4rem;
    min-width: 0;
}
.power__fighter--left {
    animation: power-from-left 0.7s 0.2s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
.power__fighter--right {
    animation: power-from-right 0.7s 0.35s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
.power__fighter :deep(.character--lg) {
    transform: scale(1.35);
    transform-origin: bottom center;
    margin-top: 2.5rem;
}
.power__name {
    margin-top: 0.8rem;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: clamp(1.2rem, 2.6vw, 2.2rem);
    font-weight: 900;
    text-shadow: 0 2px 18px rgba(0, 0, 0, 0.6);
}
.power__name--target {
    font-size: clamp(1rem, 2vw, 1.7rem);
}
.power__role {
    border-radius: 999px;
    background: rgba(0, 0, 0, 0.35);
    padding: 0.2rem 0.9rem;
    font-size: clamp(0.85rem, 1.4vw, 1.1rem);
    font-weight: 800;
    color: rgba(255, 255, 255, 0.8);
}
.power__targets {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 1.5rem;
}
.power__target {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
}
.power--hit .power__target {
    animation: power-recoil 0.6s 0.15s ease-out;
}
/* The red sight that turns around a targeted team while it can still react. */
.power__sight {
    position: absolute;
    top: 0.5rem;
    left: 50%;
    z-index: 2;
    width: 9rem;
    height: 9rem;
    border: 3px dashed var(--ring);
    border-radius: 50%;
    box-shadow: 0 0 30px color-mix(in srgb, var(--ring) 60%, transparent);
    transform: translateX(-50%);
    animation: power-sight 4s linear infinite;
    pointer-events: none;
}
.power__self {
    display: grid;
    width: 9rem;
    height: 9rem;
    place-items: center;
    border: 3px dashed rgba(253, 230, 138, 0.5);
    border-radius: 50%;
    font-size: 4rem;
    animation: power-pulse 1.6s ease-in-out infinite;
}
.power__card-flight {
    position: relative;
    z-index: 2;
}
/* The illustrated effect over the targets (or over the team, for a card for itself). */
.power__burst {
    position: absolute;
    top: 45%;
    left: 78%;
    z-index: 4;
    width: min(70vmin, 700px);
    height: min(70vmin, 700px);
    transform: translate(-50%, -50%);
}
.power__burst--self {
    left: 22%;
}
.power__card {
    position: relative;
    z-index: 2;
    transform: scale(1.35);
    padding: 0 3vw;
}
.power__bottom {
    position: relative;
    z-index: 3;
    grid-column: 1 / -1;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 1rem;
    cursor: default;
}
.power__description {
    max-width: 46rem;
    font-size: clamp(1rem, 1.8vw, 1.4rem);
    font-weight: 700;
    color: rgba(237, 233, 254, 0.85);
}
.power__reaction {
    width: min(32rem, 100%);
}
.power__transfer {
    width: min(48rem, 100%);
}
.power__result {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    border-radius: 1.2rem;
    padding: 0.7rem 1.6rem;
    font-size: clamp(1.3rem, 2.6vw, 2.2rem);
    font-weight: 900;
    animation: power-pop 0.5s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
.power__result--ok {
    background: rgba(52, 211, 153, 0.2);
    color: #d1fae5;
}
.power__result--failed {
    background: rgba(244, 63, 94, 0.22);
    color: #ffe4e6;
}
@keyframes power-in {
    from {
        opacity: 0;
    }
}
@keyframes power-left {
    from {
        transform: translateX(-100%);
    }
}
@keyframes power-right {
    from {
        transform: translateX(100%);
    }
}
@keyframes power-from-left {
    from {
        opacity: 0;
        transform: translateX(-40%);
    }
}
@keyframes power-from-right {
    from {
        opacity: 0;
        transform: translateX(40%);
    }
}
@keyframes power-down {
    from {
        opacity: 0;
        transform: translateY(-30px);
    }
}
@keyframes power-spin {
    to {
        transform: translate(-50%, -50%) rotate(360deg);
    }
}
@keyframes power-flash {
    from {
        opacity: 0.8;
    }
    to {
        opacity: 0;
    }
}
@keyframes power-recoil {
    30% {
        transform: translateX(14%) rotate(6deg);
    }
}
@keyframes power-sight {
    to {
        transform: translateX(-50%) rotate(360deg);
    }
}
@keyframes power-pulse {
    50% {
        opacity: 0.6;
        transform: scale(1.04);
    }
}
@keyframes power-pop {
    from {
        opacity: 0;
        transform: scale(0.5);
    }
}
@media (max-width: 720px) {
    .power {
        grid-template-columns: 1fr;
        grid-template-rows: auto;
        align-content: center;
        gap: 1rem;
        overflow-y: auto;
    }
    .power__card {
        transform: none;
    }
    .power__fighter :deep(.character--lg) {
        transform: none;
        margin-top: 0;
    }
}
@media (prefers-reduced-motion: reduce) {
    .power,
    .power__half,
    .power__rays,
    .power__flash,
    .power__kicker,
    .power__fighter,
    .power__target,
    .power__sight,
    .power__self,
    .power__step--now,
    .power__result {
        animation: none !important;
    }
}
</style>
