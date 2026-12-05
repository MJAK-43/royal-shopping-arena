<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import TeamAvatar from '@/components/TeamAvatar.vue';
import { prefersReducedMotion } from '@/lib/effects';

export type RevealedBid = { id: number; name: string; color: string; avatar?: string | null; amount: number };

/**
 * The sealed bids opened one by one, from the lowest to the highest, then the winning one crowned. Three seconds
 * at most whatever the number of teams. `start` fires with the drum roll, `step` for each bid, `done` at the end.
 */
const props = defineProps<{ bids: RevealedBid[]; winnerId?: number | null }>();
const emit = defineEmits<{ start: []; step: [index: number]; done: [] }>();

const shown = ref(0);
const done = ref(false);
const max = computed(() => Math.max(1, ...props.bids.map((bid) => bid.amount)));
const timers: number[] = [];

onMounted(() => {
    if (!props.bids.length || prefersReducedMotion()) {
        shown.value = props.bids.length;
        done.value = true;
        emit('done');
        return;
    }
    emit('start');
    const step = Math.min(650, 2400 / props.bids.length);
    props.bids.forEach((_, index) =>
        timers.push(
            window.setTimeout(
                () => {
                    shown.value = index + 1;
                    emit('step', index);
                },
                400 + index * step,
            ),
        ),
    );
    timers.push(
        window.setTimeout(
            () => {
                done.value = true;
                emit('done');
            },
            400 + props.bids.length * step + 200,
        ),
    );
});
onBeforeUnmount(() => timers.forEach((timer) => clearTimeout(timer)));
</script>

<template>
    <ol class="mx-auto max-w-xl space-y-2 text-left" aria-label="Les mises, de la plus basse à la plus haute">
        <li
            v-for="(bid, index) in bids"
            :key="bid.id"
            class="bid-row relative flex items-center gap-3 overflow-hidden rounded-2xl border px-3 py-2"
            :class="[
                index < shown ? 'bid-row--shown' : 'bid-row--hidden',
                done && bid.id === winnerId ? 'bid-row--winner border-amber-300/80' : 'border-white/10',
            ]"
        >
            <span
                class="bid-row__bar absolute inset-y-0 left-0 opacity-25"
                :style="{ width: index < shown ? `${(bid.amount / max) * 100}%` : '0%', background: bid.color }"
                aria-hidden="true"
            />
            <TeamAvatar class="relative" :avatar="bid.avatar" :color="bid.color" size="sm" />
            <strong class="relative min-w-0 flex-1 truncate">{{ bid.name }}</strong>
            <span class="relative text-xl font-black tabular-nums text-amber-100">{{ index < shown ? `${bid.amount} pts` : '???' }}</span>
            <span v-if="done && bid.id === winnerId" class="relative text-2xl" aria-label="Gagnant">👑</span>
        </li>
    </ol>
</template>

<style scoped>
.bid-row {
    background: rgba(255, 255, 255, 0.05);
    transition:
        opacity 0.3s,
        transform 0.3s;
}
.bid-row--hidden {
    opacity: 0.35;
    filter: blur(1px);
}
.bid-row--shown {
    animation: bid-pop 0.35s ease-out;
}
.bid-row__bar {
    transition: width 0.5s ease-out;
}
.bid-row--winner {
    box-shadow: 0 0 30px rgba(252, 211, 77, 0.45);
    animation: bid-win 0.8s ease-out;
}
@keyframes bid-pop {
    0% {
        transform: scale(0.96);
    }
    60% {
        transform: scale(1.03);
    }
    100% {
        transform: scale(1);
    }
}
@keyframes bid-win {
    0% {
        transform: scale(1);
    }
    40% {
        transform: scale(1.06);
    }
    100% {
        transform: scale(1);
    }
}
@media (prefers-reduced-motion: reduce) {
    .bid-row,
    .bid-row--shown,
    .bid-row--winner,
    .bid-row__bar {
        animation: none;
        transition: none;
        filter: none;
    }
}
</style>
