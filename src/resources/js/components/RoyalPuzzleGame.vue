<script setup lang="ts">
import { CheckCircle2, Clock3, Eye, Grip, RotateCcw, Trophy } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

export type RoyalPuzzleMetadata = {
    image?: string;
    title?: string;
    grid?: number;
    initial_order?: number[];
    preview_seconds?: number;
    countdown_seconds?: number;
    seconds?: number;
};

export type RoyalPuzzleResult = {
    participant: { id: number; nickname: string; avatar?: string | null; team_id: number };
    complete: number;
    correct: number;
    moves: number;
    elapsed: number;
};

const props = withDefaults(
    defineProps<{
        metadata: RoyalPuzzleMetadata;
        presentedAt?: string | null;
        hasAnswered?: boolean;
        allAnswered?: boolean;
        results?: RoyalPuzzleResult[];
        disabled?: boolean;
        demo?: boolean;
        canContinue?: boolean;
    }>(),
    { presentedAt: null, hasAnswered: false, allAnswered: false, results: () => [], disabled: false, demo: false, canContinue: true },
);
const emit = defineEmits<{ finish: [actions: number[][]]; continue: []; demoResult: [result: { correct: number; elapsedMs: number }] }>();
const now = ref(Date.now());
const demoPresentedAt = ref<number | null>(null);
const selected = ref<number | null>(null);
const actions = ref<number[][]>([]);
const sent = ref(false);
const order = ref<number[]>([]);
let timer: ReturnType<typeof setInterval> | undefined;

const grid = computed(() => props.metadata.grid ?? 4);
const initialOrder = () => [...(props.metadata.initial_order ?? Array.from({ length: 16 }, (_, index) => index))];
const resetBoard = () => {
    order.value = initialOrder();
    selected.value = null;
    actions.value = [];
    sent.value = false;
};
resetBoard();

const baseAt = computed(() => (props.demo ? demoPresentedAt.value : props.presentedAt ? new Date(props.presentedAt).getTime() : null));
const previewEndsAt = computed(() => (baseAt.value === null ? null : baseAt.value + (props.metadata.preview_seconds ?? 5) * 1000));
const startsAt = computed(() => (previewEndsAt.value === null ? null : previewEndsAt.value + (props.metadata.countdown_seconds ?? 3) * 1000));
const limitMs = computed(() => (props.metadata.seconds ?? 180) * 1000);
const elapsed = computed(() => (startsAt.value === null ? 0 : Math.max(0, Math.min(limitMs.value, now.value - startsAt.value))));
const remaining = computed(() => Math.max(0, limitMs.value - elapsed.value));
const stage = computed(() => {
    if (props.allAnswered || props.hasAnswered) return 'result';
    if (baseAt.value === null) return 'ready';
    if (previewEndsAt.value !== null && now.value < previewEndsAt.value) return 'preview';
    if (startsAt.value !== null && now.value < startsAt.value) return 'countdown';
    if (remaining.value > 0) return 'playing';
    return 'ended';
});
const countdown = computed(() => (startsAt.value === null ? 0 : Math.max(1, Math.ceil((startsAt.value - now.value) / 1000))));
const correctCount = computed(() => order.value.filter((piece, position) => piece === position).length);
const complete = computed(() => correctCount.value === order.value.length && order.value.length === 16);
const formattedRemaining = computed(
    () => `${Math.floor(remaining.value / 60000)}:${String(Math.floor((remaining.value % 60000) / 1000)).padStart(2, '0')}`,
);
const formattedElapsed = (milliseconds: number) => `${(milliseconds / 1000).toFixed(1)} s`;

const pieceStyle = (piece: number) => {
    const column = piece % grid.value;
    const row = Math.floor(piece / grid.value);
    const divisor = Math.max(1, grid.value - 1);

    return {
        backgroundImage: `url(${props.metadata.image})`,
        backgroundSize: `${grid.value * 100}% ${grid.value * 100}%`,
        backgroundPosition: `${(column / divisor) * 100}% ${(row / divisor) * 100}%`,
    };
};

const selectPiece = (position: number) => {
    if (stage.value !== 'playing' || props.disabled || sent.value) return;
    if (selected.value === null) {
        selected.value = position;
        return;
    }
    if (selected.value === position) {
        selected.value = null;
        return;
    }
    const first = selected.value;
    [order.value[first], order.value[position]] = [order.value[position], order.value[first]];
    order.value = [...order.value];
    actions.value.push([first, position]);
    selected.value = null;
};

const finish = () => {
    if (sent.value || (props.disabled && !props.demo)) return;
    sent.value = true;
    if (!props.demo) emit('finish', actions.value);
    else emit('demoResult', { correct: correctCount.value, elapsedMs: elapsed.value });
};

const startDemo = () => {
    resetBoard();
    demoPresentedAt.value = Date.now();
};

const restartDemo = () => {
    demoPresentedAt.value = null;
    resetBoard();
};

watch([complete, stage], ([isComplete, currentStage]) => {
    if (isComplete && currentStage === 'playing') finish();
    if (currentStage === 'ended') finish();
});
watch(
    () => [props.presentedAt, props.metadata.image],
    () => resetBoard(),
);

onMounted(() => {
    timer = setInterval(() => (now.value = Date.now()), 100);
});
onBeforeUnmount(() => timer && clearInterval(timer));
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-black/25 p-4 sm:p-5">
            <div>
                <small class="font-black uppercase tracking-widest text-violet-200/55">Objectif</small>
                <strong class="mt-1 block text-xl text-amber-200">{{ metadata.title ?? 'Reconstituez la photographie' }}</strong>
            </div>
            <div class="flex gap-2 text-sm font-black">
                <span class="rounded-full bg-white/5 px-4 py-2">{{ actions.length }} déplacement{{ actions.length > 1 ? 's' : '' }}</span>
                <span class="rounded-full border border-amber-300/30 px-4 py-2 text-amber-200"
                    ><Clock3 class="mr-1 inline h-4 w-4" />{{ formattedRemaining }}</span
                >
            </div>
        </div>

        <div v-if="stage === 'ready'" class="grid min-h-96 place-items-center rounded-3xl border border-white/10 bg-black/20 p-8 text-center">
            <div>
                <Grip class="mx-auto h-14 w-14 text-amber-300" />
                <h3 class="mt-4 text-3xl font-black">Puzzle 4 × 4</h3>
                <p class="mt-2 text-violet-100/60">L’image sera visible 5 secondes avant le départ.</p>
            </div>
        </div>
        <div v-else-if="stage === 'preview'" class="text-center">
            <div
                class="relative mx-auto aspect-square w-full max-w-xl overflow-hidden rounded-3xl border-4 border-amber-300/70 shadow-2xl shadow-amber-500/20"
            >
                <img :src="metadata.image" :alt="metadata.title" class="h-full w-full object-cover" />
                <div class="absolute inset-x-0 bottom-0 bg-violet-950/85 p-3 font-black"><Eye class="mr-2 inline h-5 w-5" />Mémorisez l’image</div>
            </div>
        </div>
        <div v-else-if="stage === 'countdown'" class="grid min-h-96 place-items-center rounded-3xl bg-violet-950/80">
            <span class="text-9xl font-black text-amber-300">{{ countdown }}</span>
        </div>
        <div v-else-if="['playing', 'ended'].includes(stage)" class="space-y-4">
            <div
                class="mx-auto grid aspect-square w-full max-w-xl grid-cols-4 overflow-hidden rounded-2xl border-4 border-amber-300/70 bg-violet-950 shadow-2xl"
            >
                <button
                    v-for="(piece, position) in order"
                    :key="`${position}-${piece}`"
                    type="button"
                    class="puzzle-piece"
                    :class="{ 'puzzle-piece--selected': selected === position }"
                    :style="pieceStyle(piece)"
                    :disabled="stage !== 'playing' || disabled"
                    :aria-label="`Pièce ${position + 1}`"
                    @click="selectPiece(position)"
                />
            </div>
            <div class="flex items-center justify-between rounded-2xl bg-black/20 px-5 py-3 font-bold">
                <span>{{ correctCount }} / 16 pièces bien placées</span
                ><span class="text-violet-100/55">Cliquez sur deux cases pour les échanger</span>
            </div>
        </div>

        <div v-if="stage === 'result'" class="rounded-3xl border border-amber-300/25 bg-amber-300/10 p-5">
            <h3 class="text-center text-xl font-black"><Trophy class="mr-2 inline h-6 w-6 text-amber-300" />Résultats du puzzle</h3>
            <div class="mt-4 space-y-2">
                <div
                    v-for="(result, index) in results"
                    :key="result.participant.id"
                    class="flex flex-wrap items-center gap-3 rounded-xl bg-black/20 p-3"
                >
                    <b class="w-6 text-amber-200">{{ index + 1 }}</b
                    ><strong class="flex-1">{{ result.participant.nickname }}</strong>
                    <span><CheckCircle2 class="mr-1 inline h-4 w-4" />{{ result.correct }}/16</span><span>{{ formattedElapsed(result.elapsed) }}</span
                    ><span>{{ result.moves }} déplacements</span>
                </div>
            </div>
            <button
                v-if="allAnswered && !demo && canContinue"
                type="button"
                class="royal-button royal-button--gold mt-5 w-full"
                @click="emit('continue')"
            >
                Voir la suite
            </button>
        </div>

        <button v-if="demo && stage === 'ready'" type="button" class="royal-button royal-button--gold w-full" @click="startDemo">
            Démarrer la démonstration
        </button>
        <button v-if="demo && sent" type="button" class="royal-button royal-button--ghost w-full" @click="restartDemo">
            <RotateCcw class="h-5 w-5" /> Recommencer
        </button>
    </div>
</template>

<style scoped>
.puzzle-piece {
    aspect-ratio: 1;
    border: 1px solid rgba(253, 230, 138, 0.55);
    background-repeat: no-repeat;
    transition:
        transform 0.16s ease,
        filter 0.16s ease,
        box-shadow 0.16s ease;
}
.puzzle-piece:hover {
    filter: brightness(1.12);
}
.puzzle-piece--selected {
    z-index: 2;
    transform: scale(0.92);
    box-shadow: inset 0 0 0 5px #fbbf24;
    filter: brightness(1.18);
}
</style>
