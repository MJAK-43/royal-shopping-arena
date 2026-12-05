<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import TeamAvatar from '@/components/TeamAvatar.vue';
import { prefersReducedMotion } from '@/lib/effects';

export type PodiumTeam = { id: number; name: string; color: string; avatar?: string | null; points?: number | null; stores_count?: number };

/**
 * The end of the game on the main screen: the screen darkens, a 3-2-1 countdown, then the podium rises with the
 * teams' photos. `count` fires on each number (for the tick), `podium` when it appears (fanfare, confetti in the
 * winner's colours). A click, or twelve seconds, closes it; the full results stay on the page below.
 */
const props = defineProps<{ podium: PodiumTeam[] }>();
const emit = defineEmits<{ count: [value: number]; podium: []; close: [] }>();

const count = ref<number | null>(3);
const timers: number[] = [];
/** Second, first, third, as on a real podium. */
const steps = computed(() =>
    [props.podium[1], props.podium[0], props.podium[2]]
        .map((team, index) => (team ? { team, place: [2, 1, 3][index] } : null))
        .filter((step): step is { team: PodiumTeam; place: number } => step !== null),
);

const showPodium = () => {
    count.value = null;
    emit('podium');
    timers.push(window.setTimeout(() => emit('close'), 12000));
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
onBeforeUnmount(() => timers.forEach((timer) => clearTimeout(timer)));
</script>

<template>
    <Teleport to="body">
        <div class="ceremony" role="dialog" aria-modal="true" aria-label="Podium final" @click="emit('close')">
            <p v-if="count !== null" :key="count" class="ceremony__count royal-title" aria-live="assertive">{{ count }}</p>
            <div v-else class="ceremony__podium">
                <p class="text-sm font-black uppercase tracking-[0.4em] text-amber-200 sm:text-lg">Victoire royale</p>
                <div class="mt-6 flex items-end justify-center gap-3 sm:gap-6">
                    <div
                        v-for="(step, index) in steps"
                        :key="step.team.id"
                        class="ceremony__step flex w-28 flex-col items-center sm:w-44"
                        :style="{ animationDelay: `${[0.5, 1, 0][index]}s` }"
                    >
                        <span v-if="step.place === 1" class="ceremony__crown text-5xl" aria-hidden="true">👑</span>
                        <TeamAvatar :avatar="step.team.avatar" :color="step.team.color" size="lg" />
                        <strong class="mt-2 max-w-full truncate text-lg sm:text-2xl" :style="{ color: step.team.color }">{{ step.team.name }}</strong>
                        <small v-if="step.team.points !== undefined && step.team.points !== null" class="text-violet-100/60"
                            >{{ step.team.points }} pts</small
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
    padding: 1rem;
    background: radial-gradient(circle at 50% 60%, rgba(76, 29, 149, 0.55), rgba(5, 2, 10, 0.96) 70%);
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
.ceremony__step {
    animation: ceremony-rise 0.8s cubic-bezier(0.22, 1, 0.36, 1) backwards;
}
.ceremony__crown {
    animation: ceremony-crown 1.6s ease-in-out infinite alternate;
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
@keyframes ceremony-rise {
    from {
        opacity: 0;
        transform: translateY(120px);
    }
}
@keyframes ceremony-crown {
    to {
        transform: translateY(-8px) rotate(-6deg);
    }
}
@media (prefers-reduced-motion: reduce) {
    .ceremony,
    .ceremony__step,
    .ceremony__crown {
        animation: none;
    }
}
</style>
