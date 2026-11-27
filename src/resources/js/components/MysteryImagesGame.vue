<script setup lang="ts">
import { CheckCircle2, Clock3, Crown, Images, Sparkles, XCircle } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

export type MysteryImage = { src: string; alt?: string };
export type MysteryImagesMetadata = {
    images?: MysteryImage[];
    length?: number;
    round?: number;
    difficulty?: string;
    category?: string;
    seconds?: number;
};
export type MysteryAttempt = { id: number; guess: string; is_correct: boolean; nickname?: string | null };
export type MysteryProgress = {
    team: { id: number; name: string; color: string };
    found: boolean;
    errors: number;
    elapsed_ms: number | null;
    words_found: number;
    total_errors: number;
    total_time_ms: number;
};
export type MysteryImagesState = {
    seconds: number;
    closes_at: string | null;
    revealed: boolean;
    word: string | null;
    team_found: boolean;
    team_attempts: MysteryAttempt[];
    progress: MysteryProgress[];
};

const props = withDefaults(
    defineProps<{
        metadata: MysteryImagesMetadata;
        state?: MysteryImagesState | null;
        round?: number;
        rounds?: number;
        disabled?: boolean;
        demo?: boolean;
        demoWord?: string | null;
        teamLabel?: (team: { id: number; name: string }) => string;
    }>(),
    { state: null, round: 1, rounds: 3, disabled: false, demo: false, demoWord: null, teamLabel: undefined },
);
const emit = defineEmits<{
    guess: [word: string];
    expired: [];
    demoResult: [result: { found: boolean; errors: number; elapsedMs: number }];
}>();
const demoReported = ref(false);

const CATEGORY_LABELS: Record<string, string> = {
    object: 'Objet ou élément',
    concept: 'Concept abstrait',
    common_word: 'Mot commun',
    association: 'Association d’idées',
};

const guess = ref('');
const now = ref(Date.now());
const demoStartedAt = ref(Date.now());
const demoAttempts = ref<MysteryAttempt[]>([]);
const shake = ref(false);
let timer: ReturnType<typeof setInterval> | undefined;

const normalize = (value: string) =>
    value
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toUpperCase()
        .replace(/[^A-Z]/g, '');

const length = computed(() => props.metadata.length ?? 0);
const seconds = computed(() => props.state?.seconds ?? props.metadata.seconds ?? 45);
const closesAt = computed(() =>
    props.demo ? demoStartedAt.value + seconds.value * 1000 : props.state?.closes_at ? new Date(props.state.closes_at).getTime() : null,
);
const remaining = computed(() => (closesAt.value === null ? seconds.value : Math.max(0, Math.ceil((closesAt.value - now.value) / 1000))));
const formattedRemaining = computed(
    () => `${String(Math.floor(remaining.value / 60)).padStart(2, '0')}:${String(remaining.value % 60).padStart(2, '0')}`,
);
const attempts = computed(() => (props.demo ? demoAttempts.value : (props.state?.team_attempts ?? [])));
const teamFound = computed(() => (props.demo ? demoAttempts.value.some((attempt) => attempt.is_correct) : Boolean(props.state?.team_found)));
const revealed = computed(() => (props.demo ? teamFound.value || remaining.value === 0 : Boolean(props.state?.revealed)));
const revealedWord = computed(() => (props.demo ? normalize(props.demoWord ?? '') : normalize(props.state?.word ?? '')));
const errors = computed(() => attempts.value.filter((attempt) => !attempt.is_correct).length);
const typed = computed(() => normalize(guess.value).slice(0, length.value));
const boxes = computed(() =>
    Array.from({ length: length.value }, (_, index) => {
        if (revealed.value && revealedWord.value) return revealedWord.value[index] ?? '';
        if (teamFound.value) return attempts.value.find((attempt) => attempt.is_correct)?.guess[index] ?? '';
        return typed.value[index] ?? '';
    }),
);
const locked = computed(() => props.disabled || teamFound.value || revealed.value || remaining.value === 0);
const canSubmit = computed(() => !locked.value && typed.value.length === length.value);
const urgent = computed(() => !locked.value && remaining.value <= 10);
const label = (team: { id: number; name: string }) => props.teamLabel?.(team) ?? team.name;

const submit = () => {
    if (!canSubmit.value) return;
    const word = typed.value;
    if (props.demo) {
        const correct = word === normalize(props.demoWord ?? '');
        demoAttempts.value.push({ id: Date.now(), guess: word, is_correct: correct, nickname: 'Vous' });
        if (!correct) triggerShake();
    } else {
        emit('guess', word);
    }
    guess.value = '';
};

const triggerShake = () => {
    shake.value = true;
    setTimeout(() => (shake.value = false), 450);
};

watch(
    () => attempts.value.length,
    (count, previous) => {
        const last = attempts.value.at(-1);
        if (!props.demo && count > previous && last && !last.is_correct) triggerShake();
    },
);
watch(
    () => props.state?.closes_at,
    () => {
        guess.value = '';
    },
);
watch(
    () => props.metadata.images,
    () => {
        demoStartedAt.value = Date.now();
        demoAttempts.value = [];
        demoReported.value = false;
        guess.value = '';
    },
);
watch(remaining, (value, previous) => {
    if (previous > 0 && value === 0 && !props.demo) emit('expired');
});
// Test mode: report each puzzle once (found, or time over) so the page can compare with the computer.
watch(
    () => props.demo && (teamFound.value || remaining.value === 0),
    (finished) => {
        if (!finished || demoReported.value) return;
        demoReported.value = true;
        emit('demoResult', {
            found: teamFound.value,
            errors: errors.value,
            elapsedMs: Math.min(Date.now() - demoStartedAt.value, seconds.value * 1000),
        });
    },
);

onMounted(() => (timer = setInterval(() => (now.value = Date.now()), 250)));
onBeforeUnmount(() => timer && clearInterval(timer));
</script>

<template>
    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_260px]">
        <div class="mystery-card rounded-3xl border border-violet-300/25 p-4 sm:p-5">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <strong class="text-base">Manche {{ round }} / {{ rounds }}</strong>
                    <small class="ml-2 rounded-full bg-amber-300/10 px-2 py-0.5 text-xs font-bold text-amber-200">
                        {{ metadata.difficulty ?? 'Facile' }}
                    </small>
                </div>
                <span class="flex items-center gap-1.5 font-black tabular-nums" :class="urgent ? 'text-rose-300' : 'text-amber-300'">
                    <Clock3 class="h-4 w-4" /> {{ formattedRemaining }}
                </span>
            </div>
            <p v-if="metadata.category" class="mt-1 text-xs text-violet-100/50">
                <Images class="mr-1 inline h-3.5 w-3.5" />{{ CATEGORY_LABELS[metadata.category] ?? metadata.category }}
            </p>

            <div class="mt-4 grid grid-cols-2 gap-2.5 sm:gap-3">
                <div
                    v-for="(image, index) in metadata.images ?? []"
                    :key="image.src"
                    class="mystery-tile overflow-hidden rounded-2xl bg-black/30"
                    :style="{ animationDelay: `${index * 90}ms` }"
                >
                    <img
                        :src="image.src"
                        :alt="image.alt ?? `Image mystère ${index + 1}`"
                        class="aspect-[4/3] w-full object-cover"
                        draggable="false"
                    />
                </div>
            </div>

            <p class="mt-5 text-center text-sm text-violet-100/75">Quel mot relie ces 4 images ?</p>
            <div class="mt-3 flex flex-wrap justify-center gap-2" :class="{ 'mystery-shake': shake }">
                <span
                    v-for="(letter, index) in boxes"
                    :key="`${index}-${revealed}`"
                    class="letter-box"
                    :class="{
                        'letter-box--found': teamFound,
                        'letter-box--reveal': revealed && !teamFound,
                        'letter-box--filled': letter && !teamFound && !revealed,
                    }"
                    :style="{ animationDelay: `${index * 70}ms` }"
                >
                    {{ letter || '_' }}
                </span>
            </div>

            <form v-if="!locked" class="mt-5 space-y-3" @submit.prevent="submit">
                <input
                    v-model="guess"
                    type="text"
                    :maxlength="length + 4"
                    autocomplete="off"
                    autocapitalize="characters"
                    spellcheck="false"
                    placeholder="Entrez le mot..."
                    class="w-full rounded-full border border-violet-300/25 bg-violet-950/60 px-5 py-3 font-bold uppercase tracking-widest text-white placeholder:normal-case placeholder:tracking-normal placeholder:text-violet-100/40 focus:border-amber-300/60 focus:outline-none"
                />
                <button type="submit" class="royal-button royal-button--gold w-full" :disabled="!canSubmit">Valider la réponse</button>
                <p class="text-center text-xs text-violet-100/45">
                    {{ length }} lettres · {{ errors }} erreur{{ errors > 1 ? 's' : '' }} pour votre équipe
                </p>
            </form>
            <div v-else-if="teamFound" class="mt-5 rounded-2xl border border-emerald-300/25 bg-emerald-300/10 p-4 text-center">
                <CheckCircle2 class="mx-auto h-8 w-8 text-emerald-300" />
                <strong class="mt-2 block text-emerald-200">Mot trouvé ! La manche est terminée pour votre équipe.</strong>
                <small class="text-violet-100/55">{{ errors }} erreur{{ errors > 1 ? 's' : '' }} avant de trouver.</small>
            </div>
            <div v-else-if="revealed" class="mt-5 rounded-2xl border border-amber-300/25 bg-amber-300/10 p-4 text-center">
                <Sparkles class="mx-auto h-8 w-8 text-amber-300" />
                <strong class="mt-2 block text-amber-100">Le mot était « {{ revealedWord }} »</strong>
                <small class="text-violet-100/55">{{ round < rounds ? 'La manche suivante arrive…' : 'Classement final dans un instant…' }}</small>
            </div>
            <p v-else class="mt-5 text-center text-sm text-violet-100/50">Temps écoulé · révélation du mot…</p>

            <div v-if="attempts.length" class="mt-4 flex flex-wrap justify-center gap-2">
                <span
                    v-for="attempt in attempts"
                    :key="attempt.id"
                    class="flex items-center gap-1 rounded-full px-3 py-1 text-xs font-bold"
                    :class="
                        attempt.is_correct ? 'bg-emerald-400/15 text-emerald-200' : 'bg-rose-400/10 text-rose-200 line-through decoration-rose-300/60'
                    "
                >
                    <CheckCircle2 v-if="attempt.is_correct" class="h-3.5 w-3.5" /><XCircle v-else class="h-3.5 w-3.5" /> {{ attempt.guess
                    }}<small v-if="attempt.nickname" class="font-normal no-underline opacity-60">· {{ attempt.nickname }}</small>
                </span>
            </div>
        </div>

        <aside class="rounded-3xl border border-white/10 bg-black/20 p-4">
            <p class="flex items-center gap-2 text-sm font-black uppercase tracking-[0.18em] text-amber-200"><Crown class="h-4 w-4" /> Classement</p>
            <p class="mt-1 text-xs text-violet-100/45">Mots trouvés, puis erreurs, puis temps cumulé.</p>
            <div v-if="state?.progress?.length" class="mt-4 space-y-2">
                <div
                    v-for="(entry, index) in [...state.progress].sort(
                        (left, right) =>
                            right.words_found + Number(right.found) - (left.words_found + Number(left.found)) ||
                            left.total_errors + left.errors - (right.total_errors + right.errors) ||
                            left.total_time_ms + (left.elapsed_ms ?? 0) - (right.total_time_ms + (right.elapsed_ms ?? 0)),
                    )"
                    :key="entry.team.id"
                    class="rounded-xl bg-white/5 p-3"
                >
                    <div class="flex items-center gap-2">
                        <b class="w-4 text-amber-200">{{ index + 1 }}</b>
                        <span class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: entry.team.color }" />
                        <strong class="flex-1 truncate text-sm">{{ label(entry.team) }}</strong>
                        <CheckCircle2 v-if="entry.found" class="h-4 w-4 text-emerald-300" />
                    </div>
                    <small class="mt-1 block text-violet-100/50">
                        {{ entry.words_found + Number(entry.found) }}/{{ rounds }} mots · {{ entry.total_errors + entry.errors }} erreur(s) ·
                        {{ ((entry.total_time_ms + (entry.elapsed_ms ?? 0)) / 1000).toFixed(1) }} s
                    </small>
                </div>
            </div>
            <p v-else class="mt-4 text-sm text-violet-100/45">Le classement apparaît pendant la partie.</p>
        </aside>
    </div>
</template>

<style scoped>
.mystery-card {
    background: linear-gradient(180deg, rgba(76, 29, 149, 0.35), rgba(30, 12, 60, 0.85));
}
.mystery-tile {
    animation: tile-in 0.45s ease-out both;
}
.letter-box {
    display: grid;
    width: 2.75rem;
    height: 2.75rem;
    place-items: center;
    border: 1px solid rgba(252, 211, 77, 0.45);
    border-radius: 0.75rem;
    background: rgba(91, 33, 182, 0.35);
    font-size: 1.25rem;
    font-weight: 900;
    color: rgba(237, 233, 254, 0.75);
}
.letter-box--filled {
    border-color: rgba(252, 211, 77, 0.85);
    color: #fde68a;
}
.letter-box--found {
    border-color: rgba(110, 231, 183, 0.8);
    background: rgba(16, 185, 129, 0.2);
    color: #a7f3d0;
    animation: letter-flip 0.5s ease-out both;
}
.letter-box--reveal {
    border-color: #fcd34d;
    background: linear-gradient(160deg, #fde68a, #f59e0b);
    color: #2e1065;
    box-shadow: 0 0 18px rgba(251, 191, 36, 0.45);
    animation: letter-flip 0.5s ease-out both;
}
.mystery-shake {
    animation: shake 0.45s;
}
@keyframes tile-in {
    from {
        opacity: 0;
        transform: scale(0.94);
    }
}
@keyframes letter-flip {
    from {
        transform: rotateX(90deg);
        opacity: 0;
    }
}
@keyframes shake {
    20%,
    60% {
        transform: translateX(-8px);
    }
    40%,
    80% {
        transform: translateX(8px);
    }
}
@media (max-width: 420px) {
    .letter-box {
        width: 2.25rem;
        height: 2.25rem;
        font-size: 1.05rem;
    }
}
</style>
