<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import AnimatedNumber from '@/components/AnimatedNumber.vue';
import TeamAvatar from '@/components/TeamAvatar.vue';

export type ScoreboardTeam = {
    id: number;
    name: string;
    color: string;
    avatar?: string | null;
    points: number | null;
    stores_count?: number;
    status?: string;
};

/**
 * The main screen's live ranking: the rows slide to their new place when a team overtakes another, the team
 * that climbs flashes, and the points count up or down with a floating "+300" / "−200".
 */
// Players mode: no stores, only points (and the round out of the number of rounds).
const props = withDefaults(defineProps<{ teams: ScoreboardTeam[]; storesToWin?: number | null; noStores?: boolean; roundLabel?: string | null }>(), {
    storesToWin: null,
    noStores: false,
    roundLabel: null,
});
const emit = defineEmits<{ overtake: [teamId: number] }>();

const ranked = computed(() =>
    [...props.teams].sort(
        (left, right) =>
            Number(right.status !== 'eliminated') - Number(left.status !== 'eliminated') ||
            // Racing to a store target: the stores count first.
            (props.storesToWin ? (right.stores_count ?? 0) - (left.stores_count ?? 0) : 0) ||
            (right.points ?? 0) - (left.points ?? 0) ||
            (right.stores_count ?? 0) - (left.stores_count ?? 0) ||
            left.id - right.id,
    ),
);
const climbing = ref<number[]>([]);
watch(
    () => ranked.value.map((team) => team.id),
    (order, previous) => {
        if (!previous?.length) return;
        const climbed = order.filter((id, index) => previous.includes(id) && index < previous.indexOf(id));
        if (!climbed.length) return;
        climbing.value = climbed;
        climbed.forEach((id) => emit('overtake', id));
        window.setTimeout(() => (climbing.value = []), 1600);
    },
);
</script>

<template>
    <section class="royal-glass mt-5 p-4 sm:p-5" aria-label="Classement en direct">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <p class="text-xs font-black uppercase tracking-[0.2em] text-amber-200">Classement en direct</p>
            <p v-if="storesToWin" class="text-xs font-bold text-violet-100/60">Objectif : {{ storesToWin }} boutiques</p>
            <p v-else-if="roundLabel" class="text-xs font-bold text-violet-100/60">{{ roundLabel }}</p>
        </div>
        <TransitionGroup tag="ol" name="scoreboard" class="mt-3 space-y-2">
            <li
                v-for="(team, index) in ranked"
                :key="team.id"
                class="scoreboard-row flex items-center gap-3 rounded-2xl border border-white/10 bg-white/5 px-3 py-2"
                :class="{ 'scoreboard-row--climb': climbing.includes(team.id), 'opacity-45': team.status === 'eliminated' }"
                :style="{ '--team': team.color }"
            >
                <b class="w-6 text-center text-lg text-amber-200">{{ index + 1 }}</b>
                <TeamAvatar :avatar="team.avatar" :color="team.color" size="sm" />
                <strong class="min-w-0 flex-1 truncate">{{ team.name }}</strong>
                <span
                    v-if="storesToWin && team.stores_count !== undefined"
                    class="hidden w-40 items-center gap-2 sm:flex"
                    :title="`${team.stores_count} / ${storesToWin} boutiques`"
                >
                    <span class="h-2 flex-1 overflow-hidden rounded-full bg-white/10">
                        <span
                            class="block h-full rounded-full transition-[width] duration-700"
                            :style="{ width: `${Math.min(100, (team.stores_count / storesToWin) * 100)}%`, background: team.color }"
                        />
                    </span>
                    <small class="text-xs font-bold text-violet-100/70">{{ team.stores_count }}/{{ storesToWin }}</small>
                </span>
                <span v-else-if="!noStores && team.stores_count !== undefined" class="hidden text-sm text-violet-100/50 sm:inline"
                    >{{ team.stores_count }} 🏬</span
                >
                <span class="min-w-[5rem] text-right text-xl font-black text-amber-100"
                    ><AnimatedNumber :value="team.points" /> <small class="text-xs text-violet-100/45">pts</small></span
                >
            </li>
        </TransitionGroup>
    </section>
</template>

<style scoped>
.scoreboard-move {
    transition: transform 0.7s cubic-bezier(0.22, 1, 0.36, 1);
}
.scoreboard-row--climb {
    position: relative;
    z-index: 1;
    animation: scoreboard-climb 1.6s ease-out;
}
@keyframes scoreboard-climb {
    0% {
        box-shadow: 0 0 0 0 var(--team);
        background: color-mix(in srgb, var(--team) 45%, transparent);
    }
    40% {
        box-shadow: 0 0 28px 4px var(--team);
    }
    100% {
        box-shadow: 0 0 0 0 transparent;
        background: rgba(255, 255, 255, 0.05);
    }
}
@media (prefers-reduced-motion: reduce) {
    .scoreboard-move {
        transition: none;
    }
    .scoreboard-row--climb {
        animation: none;
        outline: 2px solid var(--team);
    }
}
</style>
