<script setup lang="ts">
import { Crown, RotateCcw, Sparkles, Timer, Trophy, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

export type MemoryGameState = {
    cards: { index: number; image: string | null; matched: boolean; selected: boolean }[];
    matched_pairs: number;
    error_count: number;
    duration_ms: number | null;
    started_at: string | null;
    completed_at: string | null;
    pending_hide_at: string | null;
};

const props = withDefaults(
    defineProps<{ state?: MemoryGameState | null; flipUrl?: string | null; readonly?: boolean; demo?: boolean; demoPhotos?: string[] }>(),
    {
        state: null,
        flipUrl: null,
        readonly: false,
        demo: false,
        demoPhotos: () => [],
    },
);
const emit = defineEmits<{ completed: [state: MemoryGameState] }>();
const defaultPhotos = [
    '/images/games/camera.webp',
    '/images/games/chair.webp',
    '/images/games/headphones.webp',
    '/images/games/mall.webp',
    '/images/games/perfume.webp',
    '/images/games/sneaker.webp',
    '/images/games/sunglasses.webp',
    '/images/games/watch.webp',
];
const blankState = (): MemoryGameState => ({
    cards: Array.from({ length: 16 }, (_, index) => ({ index, image: null, matched: false, selected: false })),
    matched_pairs: 0,
    error_count: 0,
    duration_ms: null,
    started_at: new Date().toISOString(),
    completed_at: null,
    pending_hide_at: null,
});
// Vue reactive proxies (such as Inertia page props) cannot go through structuredClone: copy the plain data.
const cloneState = (state: MemoryGameState): MemoryGameState => JSON.parse(JSON.stringify(state));
const shuffle = <T,>(items: T[]) => {
    const result = [...items];
    for (let index = result.length - 1; index > 0; index -= 1) {
        const swap = Math.floor(Math.random() * (index + 1));
        [result[index], result[swap]] = [result[swap], result[index]];
    }
    return result;
};
const current = ref<MemoryGameState>(props.state ? cloneState(props.state) : blankState());
const demoDeck = ref<string[]>([]);
const busy = ref(false);
const error = ref('');
const now = ref(Date.now());
let clock: ReturnType<typeof setInterval> | undefined;
let hideTimer: ReturnType<typeof setTimeout> | undefined;
const elapsedMs = computed(
    () => current.value.duration_ms ?? (current.value.started_at ? Math.max(0, now.value - new Date(current.value.started_at).getTime()) : 0),
);
const formattedTime = computed(() => {
    const total = Math.floor(elapsedMs.value / 1000);
    return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
});
const isComplete = computed(() => current.value.matched_pairs === 8 || Boolean(current.value.completed_at));
const clearMismatch = () => {
    current.value.cards = current.value.cards.map((card) => (card.matched ? card : { ...card, image: null, selected: false }));
    current.value.pending_hide_at = null;
};
const scheduleHide = () => {
    if (!current.value.pending_hide_at) return;
    if (hideTimer) clearTimeout(hideTimer);
    hideTimer = setTimeout(clearMismatch, Math.max(0, new Date(current.value.pending_hide_at).getTime() - Date.now() + 80));
};
const flipDemo = (index: number) => {
    const selected = current.value.cards.filter((card) => card.selected && !card.matched);
    const card = current.value.cards[index];
    if (selected.length >= 2 || card.selected || card.matched) return;
    card.selected = true;
    card.image = demoDeck.value[index];
    if (selected.length === 0) return;
    const first = selected[0];
    if (demoDeck.value[first.index] === demoDeck.value[index]) {
        first.matched = true;
        first.selected = false;
        card.matched = true;
        card.selected = false;
        current.value.matched_pairs += 1;
        if (current.value.matched_pairs === 8) {
            current.value.completed_at = new Date().toISOString();
            current.value.duration_ms = elapsedMs.value;
            emit('completed', cloneState(current.value));
        }
    } else {
        current.value.error_count += 1;
        current.value.pending_hide_at = new Date(Date.now() + 900).toISOString();
        scheduleHide();
    }
};
const flip = async (index: number) => {
    const card = current.value.cards[index];
    if (props.readonly || busy.value || isComplete.value || current.value.pending_hide_at || card.matched || card.selected) return;
    error.value = '';
    if (props.demo) return flipDemo(index);
    if (!props.flipUrl) return;
    busy.value = true;
    try {
        const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        const response = await fetch(props.flipUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ card_index: index }),
        });
        const payload = await response.json();
        if (!response.ok) throw new Error(payload?.errors?.card?.[0] ?? payload?.message ?? 'Impossible de retourner cette carte.');
        current.value = payload.state;
        scheduleHide();
        if (payload.all_completed) window.setTimeout(() => window.location.reload(), 800);
    } catch (exception) {
        error.value = exception instanceof Error ? exception.message : 'Une erreur est survenue.';
    } finally {
        busy.value = false;
    }
};
const restartDemo = () => {
    const photos = props.demoPhotos.length === 8 ? props.demoPhotos : defaultPhotos;
    demoDeck.value = shuffle([...photos, ...photos]);
    current.value = blankState();
    error.value = '';
};
watch(
    () => props.state,
    (state) => {
        if (!props.demo && state) current.value = cloneState(state);
    },
    { deep: true },
);
onMounted(() => {
    if (props.demo) restartDemo();
    clock = setInterval(() => (now.value = Date.now()), 200);
    scheduleHide();
});
onBeforeUnmount(() => {
    if (clock) clearInterval(clock);
    if (hideTimer) clearTimeout(hideTimer);
});
</script>

<template>
    <div class="rounded-[2rem] border border-amber-300/20 bg-[#160925]/80 p-3 shadow-2xl sm:p-5">
        <div class="mb-4 grid grid-cols-3 gap-2 sm:gap-3">
            <div class="memory-stat">
                <Timer class="h-4 w-4 text-cyan-300" /><strong>{{ formattedTime }}</strong
                ><span>Temps</span>
            </div>
            <div class="memory-stat">
                <Trophy class="h-4 w-4 text-amber-300" /><strong>{{ current.matched_pairs }} / 8</strong><span>Paires</span>
            </div>
            <div class="memory-stat">
                <X class="h-4 w-4 text-rose-300" /><strong>{{ current.error_count }}</strong
                ><span>Erreurs</span>
            </div>
        </div>
        <p v-if="readonly && !demo" class="mb-4 rounded-xl bg-white/5 p-3 text-center text-sm text-violet-100/60">
            Chaque joueur progresse sur son propre plateau. Le classement se met à jour en direct.
        </p>
        <div class="grid grid-cols-4 gap-2 sm:gap-3" :class="{ 'pointer-events-none opacity-80': readonly }">
            <button
                v-for="card in current.cards"
                :key="card.index"
                type="button"
                class="memory-card aspect-[4/3] min-h-16 sm:aspect-square"
                :class="{ 'is-visible': card.image, 'is-matched': card.matched }"
                :disabled="readonly || busy || isComplete || !!current.pending_hide_at || card.matched || card.selected"
                :aria-label="card.image ? 'Carte découverte' : `Retourner la carte ${card.index + 1}`"
                @click="flip(card.index)"
            >
                <span class="memory-card__inner"
                    ><span class="memory-card__back"><Crown class="h-7 w-7 sm:h-9 sm:w-9" /></span
                    ><span class="memory-card__front"><img v-if="card.image" :src="card.image" alt="Objet à mémoriser" draggable="false" /></span
                ></span>
                <Sparkles v-if="card.matched" class="match-spark h-6 w-6" />
            </button>
        </div>
        <p v-if="error" class="mt-4 rounded-xl border border-rose-300/30 bg-rose-300/10 p-3 text-sm font-bold text-rose-100">{{ error }}</p>
        <div v-if="isComplete" class="mt-5 rounded-2xl border border-amber-300/30 bg-amber-300/10 p-5 text-center">
            <Sparkles class="mx-auto h-8 w-8 text-amber-300" /><strong class="mt-2 block text-xl text-amber-100">Les 8 paires sont réunies !</strong>
            <p class="mt-1 text-sm text-violet-100/65">
                {{ formattedTime }} · {{ current.error_count }} erreur{{ current.error_count > 1 ? 's' : '' }}
            </p>
            <button v-if="demo" type="button" class="royal-button royal-button--gold mt-4" @click="restartDemo">
                <RotateCcw class="h-4 w-4" /> Rejouer
            </button>
        </div>
    </div>
</template>

<style scoped>
.memory-stat {
    display: grid;
    place-items: center;
    gap: 0.15rem;
    border: 1px solid rgb(255 255 255/0.08);
    border-radius: 1rem;
    background: rgb(255 255 255/0.07);
    padding: 0.7rem 0.25rem;
}
.memory-stat strong {
    color: #fde68a;
    font-size: 1.15rem;
    line-height: 1;
}
.memory-stat span {
    color: rgb(237 233 254/0.55);
    font-size: 0.68rem;
}
.memory-card {
    position: relative;
    perspective: 900px;
    border-radius: 1rem;
    outline: none;
}
.memory-card__inner {
    position: absolute;
    inset: 0;
    transform-style: preserve-3d;
    transition: transform 0.5s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.memory-card.is-visible .memory-card__inner {
    transform: rotateY(180deg);
}
.memory-card__back,
.memory-card__front {
    position: absolute;
    inset: 0;
    display: grid;
    place-items: center;
    overflow: hidden;
    border-radius: 1rem;
    backface-visibility: hidden;
}
.memory-card__back {
    border: 1px solid rgb(252 211 77/0.55);
    background: linear-gradient(145deg, #71305e, #3c174e);
    color: #fcd34d;
    box-shadow: inset 0 0 24px rgb(255 255 255/0.04);
}
.memory-card:not(:disabled):hover .memory-card__back {
    transform: translateY(-2px);
    border-color: #fde68a;
    box-shadow: 0 10px 25px rgb(0 0 0/0.28);
}
.memory-card__front {
    transform: rotateY(180deg);
    border: 2px solid rgb(255 255 255/0.7);
    background: #fff1c8;
}
.memory-card__front img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    user-select: none;
}
.memory-card.is-matched .memory-card__front {
    border-color: #fbbf24;
    animation: royal-glow 1.2s ease-in-out infinite alternate;
}
.match-spark {
    position: absolute;
    right: -0.25rem;
    top: -0.3rem;
    z-index: 5;
    color: #fcd34d;
    filter: drop-shadow(0 0 7px #f59e0b);
    animation: sparkle 1s ease-in-out infinite alternate;
}
@keyframes royal-glow {
    from {
        box-shadow: 0 0 8px rgb(251 191 36/0.5);
    }
    to {
        box-shadow:
            0 0 25px rgb(251 191 36),
            inset 0 0 14px rgb(254 240 138/0.5);
    }
}
@keyframes sparkle {
    to {
        transform: scale(1.25) rotate(15deg);
    }
}
@media (prefers-reduced-motion: reduce) {
    .memory-card__inner,
    .memory-card.is-matched .memory-card__front,
    .match-spark {
        transition: none;
        animation: none;
    }
}
</style>
