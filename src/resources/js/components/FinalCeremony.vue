<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import LottieFx from '@/components/LottieFx.vue';
import TeamAvatar from '@/components/TeamAvatar.vue';
import { prefersReducedMotion } from '@/lib/effects';
import { countUp, gsap, shake, shockwave, sparks } from '@/lib/motion';

export type PodiumTeam = { id: number; name: string; color: string; avatar?: string | null; points?: number | null; stores_count?: number };

/**
 * The end of the game on the main screen: the screen darkens, a 3-2-1 countdown, then the podium rises step by step
 * (third, second, then the winner with a bounce), the points roll up, the crown falls onto the winner with a
 * shockwave, and fireworks light up the back. `count` fires on each number (for the tick), `podium` when it appears
 * (fanfare, confetti in the winner's colours), `crown` when the crown lands. A click, or fourteen seconds, closes it;
 * the full results stay on the page below.
 */
const props = defineProps<{ podium: PodiumTeam[] }>();
const emit = defineEmits<{ count: [value: number]; podium: []; crown: []; close: [] }>();

const root = ref<HTMLElement | null>(null);
const stage = ref<HTMLElement | null>(null);
const crowned = ref(false);

const count = ref<number | null>(3);
const timers: number[] = [];
/** Second, first, third, as on a real podium. */
const steps = computed(() =>
    [props.podium[1], props.podium[0], props.podium[2]]
        .map((team, index) => (team ? { team, place: [2, 1, 3][index] } : null))
        .filter((step): step is { team: PodiumTeam; place: number } => step !== null),
);

/** The podium rises step by step, the points roll up, then the crown falls onto the winner. */
const animatePodium = () => {
    const box = stage.value;
    if (!box) return;
    const order = ['3', '2', '1'];
    const timeline = gsap.timeline();
    order.forEach((place, index) => {
        const step = box.querySelector<HTMLElement>(`[data-place="${place}"]`);
        if (!step) return;
        timeline.from(
            step,
            { y: 260, opacity: 0, duration: place === '1' ? 0.9 : 0.7, ease: place === '1' ? 'back.out(1.8)' : 'power3.out' },
            index === 0 ? 0 : '-=0.25',
        );
        const points = step.querySelector<HTMLElement>('[data-points]');
        if (points)
            timeline.call(
                () => countUp(points, 0, Number(points.dataset.points), 1.1, (value) => `${value.toLocaleString('fr-FR')} pts`),
                [],
                '<0.2',
            );
    });
    const crown = box.querySelector<HTMLElement>('[data-crown]');
    if (crown) {
        timeline.fromTo(
            crown,
            { y: -window.innerHeight * 0.6, rotation: -200, scale: 2.4, opacity: 0 },
            { y: 0, rotation: 0, scale: 1, opacity: 1, duration: 0.85, ease: 'bounce.out' },
            '+=0.15',
        );
        timeline.call(
            () => {
                crowned.value = true;
                emit('crown');
                const rect = crown.getBoundingClientRect();
                const x = ((rect.left + rect.width / 2) / window.innerWidth) * 100;
                const y = ((rect.top + rect.height / 2) / window.innerHeight) * 100;
                shockwave(root.value, { x, y, color: '#fde68a', size: 1300 });
                sparks(root.value, { x, y, colors: [props.podium[0]?.color ?? '#fbbf24', '#fde68a', '#ffffff'], count: 60, distance: 420 });
                shake(root.value, 12, 0.5);
            },
            [],
            '-=0.55',
        );
    }
};

const showPodium = async () => {
    count.value = null;
    emit('podium');
    timers.push(window.setTimeout(() => emit('close'), 14000));
    if (prefersReducedMotion()) {
        crowned.value = true;
        return;
    }
    await nextTick();
    animatePodium();
};
onMounted(() => {
    if (prefersReducedMotion()) {
        showPodium();
        return;
    }
    emit('count', 3);
    timers.push(
        window.setTimeout(() => {
            count.value = 2;
            emit('count', 2);
        }, 1000),
        window.setTimeout(() => {
            count.value = 1;
            emit('count', 1);
        }, 2000),
        window.setTimeout(showPodium, 3000),
    );
});
onBeforeUnmount(() => {
    timers.forEach((timer) => clearTimeout(timer));
    if (stage.value) gsap.killTweensOf(stage.value.querySelectorAll('*'));
});
</script>

<template>
    <Teleport to="body">
        <div ref="root" class="ceremony" role="dialog" aria-modal="true" aria-label="Podium final" @click="emit('close')">
            <span v-if="count === null" class="ceremony__beams" aria-hidden="true" />
            <LottieFx v-if="crowned" name="fireworks" loop class="ceremony__fireworks" />
            <p v-if="count !== null" :key="count" class="ceremony__count royal-title" aria-live="assertive">{{ count }}</p>
            <div v-else ref="stage" class="ceremony__podium">
                <p class="text-sm font-black uppercase tracking-[0.4em] text-amber-200 sm:text-lg">Victoire royale</p>
                <div class="mt-6 flex items-end justify-center gap-3 sm:gap-6">
                    <div
                        v-for="step in steps"
                        :key="step.team.id"
                        class="ceremony__step relative flex w-28 flex-col items-center sm:w-44"
                        :data-place="step.place"
                    >
                        <LottieFx v-if="step.place === 1 && crowned" name="sparkles" loop class="ceremony__sparkles" />
                        <span v-if="step.place === 1" data-crown class="ceremony__crown text-5xl sm:text-7xl" aria-hidden="true"
                            ><span :class="{ 'ceremony__crown-sway': crowned }">👑</span></span
                        >
                        <TeamAvatar :avatar="step.team.avatar" :color="step.team.color" size="lg" />
                        <strong class="mt-2 max-w-full truncate text-lg sm:text-2xl" :style="{ color: step.team.color }">{{ step.team.name }}</strong>
                        <small
                            v-if="step.team.points !== undefined && step.team.points !== null"
                            class="text-violet-100/60"
                            :data-points="step.team.points"
                            >{{ step.team.points.toLocaleString('fr-FR') }} pts</small
                        >
                        <div
                            class="mt-2 grid w-full place-items-start justify-center rounded-t-2xl pt-3 text-4xl font-black text-[#2a1241]"
                            :class="
                                step.place === 1
                                    ? 'h-40 bg-amber-300 sm:h-56'
                                    : step.place === 2
                                      ? 'h-28 bg-slate-200 sm:h-40'
                                      : 'h-20 bg-orange-300 sm:h-28'
                            "
                        >
                            {{ step.place }}
                        </div>
                    </div>
                </div>
                <p class="mt-6 text-sm text-violet-100/50">Touchez l’écran pour voir le récapitulatif</p>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.ceremony {
    position: fixed;
    inset: 0;
    z-index: 75;
    display: grid;
    place-items: center;
    overflow: hidden;
    padding: 1rem;
    background: radial-gradient(circle at 50% 60%, rgba(46, 16, 101, 0.97), rgba(5, 2, 10, 0.99) 70%);
    color: white;
    text-align: center;
    animation: ceremony-dark 0.6s ease-out;
}
.ceremony__count {
    font-size: clamp(8rem, 30vw, 18rem);
    font-weight: 900;
    color: #fde68a;
    text-shadow: 0 0 60px rgba(251, 191, 36, 0.7);
    animation: ceremony-count 1s ease-out forwards;
}
.ceremony__podium {
    position: relative;
    z-index: 2;
}
.ceremony__crown {
    display: inline-block;
}
.ceremony__crown-sway {
    display: inline-block;
    animation: ceremony-crown 1.6s ease-in-out infinite alternate;
}
/* Light beams turning slowly behind the podium. */
.ceremony__beams {
    position: absolute;
    top: 50%;
    left: 50%;
    width: 160vmax;
    height: 160vmax;
    background: repeating-conic-gradient(from 0deg, rgba(253, 230, 138, 0.13) 0deg 8deg, transparent 8deg 24deg);
    mask-image: radial-gradient(circle, black 10%, transparent 60%);
    transform: translate(-50%, -50%);
    animation: ceremony-beams 30s linear infinite;
    pointer-events: none;
}
.ceremony__fireworks {
    position: absolute;
    inset: 0 0 30%;
    z-index: 1;
    opacity: 0.9;
}
.ceremony__sparkles {
    position: absolute;
    top: -30%;
    left: 50%;
    width: 22rem;
    height: 22rem;
    transform: translateX(-50%);
    z-index: 0;
}
@keyframes ceremony-beams {
    to {
        transform: translate(-50%, -50%) rotate(360deg);
    }
}
@keyframes ceremony-dark {
    from {
        opacity: 0;
    }
}
@keyframes ceremony-count {
    0% {
        opacity: 0;
        transform: scale(2.2);
    }
    30% {
        opacity: 1;
        transform: scale(1);
    }
    100% {
        opacity: 0.2;
        transform: scale(0.85);
    }
}
@keyframes ceremony-crown {
    to {
        transform: translateY(-8px) rotate(-6deg);
    }
}
@media (prefers-reduced-motion: reduce) {
    .ceremony,
    .ceremony__beams,
    .ceremony__crown-sway {
        animation: none;
    }
}
</style>
