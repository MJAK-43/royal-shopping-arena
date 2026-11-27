<script setup lang="ts">
import { Crown, MousePointerClick, RotateCcw, ShieldCheck, Trophy } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

export type ClickRoyalMetadata = { seconds?: number; countdown_seconds?: number; tie_break?: boolean; round?: number };
export type ClickRoyalResult = {
    participant: { id: number; nickname: string; avatar?: string | null; team_id: number };
    clicks: number;
    clicks_per_second: number;
};

const props = withDefaults(
    defineProps<{
        metadata: ClickRoyalMetadata;
        presentedAt?: string | null;
        hasAnswered?: boolean;
        allAnswered?: boolean;
        eligible?: boolean;
        results?: ClickRoyalResult[];
        disabled?: boolean;
        demo?: boolean;
        canContinue?: boolean;
    }>(),
    { presentedAt: null, hasAnswered: false, allAnswered: false, eligible: true, results: () => [], disabled: false, demo: false, canContinue: true },
);
const emit = defineEmits<{ finish: [clicks: number[]]; continue: []; demoResult: [clicks: number] }>();
const now = ref(Date.now());
const demoPresentedAt = ref<number | null>(null);
const clickTimes = ref<number[]>([]);
const submitted = ref(false);
let timer: ReturnType<typeof setInterval> | undefined;

const durationMs = computed(() => (props.metadata.seconds ?? 30) * 1000);
const baseAt = computed(() => (props.demo ? demoPresentedAt.value : props.presentedAt ? new Date(props.presentedAt).getTime() : null));
const startsAt = computed(() => (baseAt.value === null ? null : baseAt.value + (props.metadata.countdown_seconds ?? 3) * 1000));
const elapsed = computed(() => (startsAt.value === null ? 0 : Math.max(0, Math.min(durationMs.value, now.value - startsAt.value))));
const remaining = computed(() => Math.max(0, durationMs.value - elapsed.value));
const countdown = computed(() => (startsAt.value === null ? 0 : Math.max(1, Math.ceil((startsAt.value - now.value) / 1000))));
const running = computed(
    () => props.eligible && !props.hasAnswered && !submitted.value && startsAt.value !== null && now.value >= startsAt.value && remaining.value > 0,
);
const clicksPerSecond = computed(() => (clickTimes.value.length / Math.max(1, props.metadata.seconds ?? 30)).toFixed(2));
const ending = computed(() => running.value && remaining.value <= 5000);
const formattedRemaining = computed(() => `${(remaining.value / 1000).toFixed(1)}s`);

const registerClick = () => {
    if (!running.value || props.disabled || startsAt.value === null) return;
    const offset = Math.max(0, Math.min(durationMs.value, Math.round(Date.now() - startsAt.value)));
    const previous = clickTimes.value.at(-1);
    if (previous !== undefined && offset - previous < 10) return;
    clickTimes.value.push(offset);
};

const finish = () => {
    if (submitted.value || !props.eligible || (props.disabled && !props.demo)) return;
    submitted.value = true;
    if (!props.demo) emit('finish', clickTimes.value);
    else emit('demoResult', clickTimes.value.length);
};

const reset = () => {
    clickTimes.value = [];
    submitted.value = false;
    demoPresentedAt.value = null;
};

const startDemo = () => {
    reset();
    demoPresentedAt.value = Date.now();
};

watch(remaining, (value, previous) => {
    if (previous > 0 && value === 0 && startsAt.value !== null) finish();
});
watch(
    () => props.presentedAt,
    () => {
        clickTimes.value = [];
        submitted.value = false;
    },
);

onMounted(() => {
    timer = setInterval(() => (now.value = Date.now()), 25);
});
onBeforeUnmount(() => timer && clearInterval(timer));
</script>

<template>
    <div class="space-y-5">
        <div class="grid gap-3 sm:grid-cols-2">
            <div class="rounded-3xl bg-black/25 p-5 text-center">
                <small class="font-black uppercase tracking-widest text-violet-200/55">Clics</small
                ><strong class="mt-1 block text-5xl text-amber-300">{{ clickTimes.length }}</strong>
            </div>
            <div class="rounded-3xl bg-black/25 p-5 text-center">
                <small class="font-black uppercase tracking-widest text-violet-200/55">Temps restant</small
                ><strong class="mt-1 block text-5xl" :class="ending ? 'text-rose-300' : 'text-white'">{{ formattedRemaining }}</strong>
            </div>
        </div>

        <div
            class="relative grid min-h-80 place-items-center overflow-hidden rounded-3xl border border-violet-300/20 bg-violet-950/75 p-6"
            :class="{ 'ending-zone': ending }"
        >
            <div v-if="!eligible" class="text-center">
                <ShieldCheck class="mx-auto h-16 w-16 text-violet-200/50" />
                <h3 class="mt-4 text-2xl font-black">Duel de départage en cours</h3>
                <p class="mt-2 text-violet-100/60">Vous pouvez observer les joueurs arrivés à égalité.</p>
            </div>
            <div v-else-if="baseAt === null" class="text-center">
                <MousePointerClick class="mx-auto h-16 w-16 text-amber-300" />
                <h3 class="mt-4 text-3xl font-black">Prêt ?</h3>
                <p class="mt-2">{{ metadata.seconds ?? 30 }} secondes</p>
            </div>
            <div v-else-if="startsAt && now < startsAt" class="text-center">
                <span class="text-9xl font-black text-amber-300">{{ countdown }}</span>
                <p class="mt-3 text-xl font-bold">Préparez vos doigts…</p>
            </div>
            <button v-else-if="running" type="button" class="click-button" :disabled="disabled" @pointerdown.prevent="registerClick">
                <Crown class="h-14 w-14" /><strong>CLIQUEZ !</strong><small>{{ clicksPerSecond }} clics/s</small>
            </button>
            <div v-else-if="hasAnswered || submitted" class="text-center">
                <ShieldCheck class="mx-auto h-16 w-16 text-emerald-300" />
                <h3 class="mt-4 text-3xl font-black text-emerald-200">Performance verrouillée</h3>
                <p class="mt-2 text-xl">{{ clickTimes.length }} clics · {{ clicksPerSecond }} clics/s</p>
                <p v-if="!allAnswered" class="mt-2 text-violet-100/50">En attente des autres joueurs…</p>
            </div>
        </div>

        <div v-if="allAnswered && results.length" class="rounded-3xl border border-amber-300/25 bg-amber-300/10 p-5">
            <h3 class="text-center text-xl font-black">
                <Trophy class="mr-2 inline h-6 w-6 text-amber-300" />Classement {{ metadata.tie_break ? 'du duel' : 'des 30 secondes' }}
            </h3>
            <div class="mt-4 space-y-2">
                <div v-for="(result, index) in results" :key="result.participant.id" class="flex items-center gap-3 rounded-xl bg-black/20 p-3">
                    <b class="w-6 text-amber-200">{{ index + 1 }}</b
                    ><strong class="flex-1">{{ result.participant.nickname }}</strong
                    ><b>{{ result.clicks }} clics</b><span class="text-violet-100/55">{{ result.clicks_per_second.toFixed(2) }}/s</span>
                </div>
            </div>
            <button v-if="!demo && canContinue" type="button" class="royal-button royal-button--gold mt-5 w-full" @click="emit('continue')">
                {{ metadata.tie_break ? 'Voir le classement final' : 'Continuer' }}
            </button>
        </div>

        <button v-if="demo && baseAt === null" type="button" class="royal-button royal-button--gold w-full" @click="startDemo">
            Démarrer le défi
        </button>
        <button v-if="demo && submitted" type="button" class="royal-button royal-button--ghost w-full" @click="reset">
            <RotateCcw class="h-5 w-5" /> Recommencer
        </button>
    </div>
</template>

<style scoped>
.click-button {
    display: grid;
    width: min(68vw, 300px);
    aspect-ratio: 1;
    place-items: center;
    align-content: center;
    gap: 8px;
    border: 5px solid #fde68a;
    border-radius: 999px;
    background: radial-gradient(circle at 35% 25%, #fde68a, #f59e0b 48%, #7c2d12);
    color: #2e1065;
    font-size: 2rem;
    font-weight: 1000;
    box-shadow:
        0 0 0 14px rgba(251, 191, 36, 0.12),
        0 24px 60px rgba(245, 158, 11, 0.35);
    user-select: none;
    touch-action: manipulation;
    transition: transform 0.05s;
}
.click-button:active {
    transform: scale(0.93);
}
.click-button small {
    font-size: 0.9rem;
}
.ending-zone {
    animation: danger-pulse 0.7s infinite alternate;
}
@keyframes danger-pulse {
    to {
        box-shadow: inset 0 0 80px rgba(244, 63, 94, 0.3);
        border-color: rgba(253, 164, 175, 0.7);
    }
}
</style>
