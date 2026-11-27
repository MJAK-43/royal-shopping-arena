<script setup lang="ts">
import { Clock3, Delete, LockKeyhole, Send } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

export type WordScrambleMetadata = { category?: string; letters?: string[]; max_errors?: number; seconds?: number };
export type WordScrambleState = {
    attempt_count: number;
    error_count: number;
    best_well_placed: number;
    attempts: { word: string; well_placed: number; is_correct: boolean }[];
};
const props = withDefaults(
    defineProps<{
        metadata: WordScrambleMetadata;
        state?: WordScrambleState | null;
        remainingSeconds?: number | null;
        attemptUrl?: string;
        disabled?: boolean;
        demoAnswer?: string;
    }>(),
    { state: null, remainingSeconds: null, attemptUrl: '', disabled: false, demoAnswer: '' },
);
const emit = defineEmits<{ completed: [found: boolean] }>();
const selected = ref<number[]>([]);
const busy = ref(false);
const message = ref('');
const localErrors = ref(props.state?.error_count ?? 0);
const bestPlaced = ref(props.state?.best_well_placed ?? 0);
const done = ref(Boolean(props.state?.attempts.some((attempt) => attempt.is_correct)));
const letters = computed(() => props.metadata.letters ?? []);
const word = computed(() => selected.value.map((index) => letters.value[index]).join(''));
const maxErrors = computed(() => props.metadata.max_errors ?? 5);
const clear = () => {
    selected.value = [];
};
const choose = (index: number) => {
    if (!props.disabled && !done.value && !selected.value.includes(index)) selected.value.push(index);
};
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
const finish = async (forced = false) => {
    if (busy.value || done.value || props.disabled || (!forced && selected.value.length !== letters.value.length)) return;
    busy.value = true;
    try {
        if (!props.attemptUrl) {
            // Test mode: when the time runs out, the word is lost.
            if (forced) {
                done.value = true;
                message.value = `Temps écoulé · le mot était ${props.demoAnswer.toLocaleUpperCase('fr-FR')}.`;
                emit('completed', false);
                return;
            }
            const expected = props.demoAnswer.toLocaleUpperCase('fr-FR');
            const wellPlaced = [...word.value].filter((letter, index) => letter === expected[index]).length;
            bestPlaced.value = Math.max(bestPlaced.value, wellPlaced);
            if (word.value === expected) {
                done.value = true;
                message.value = 'Mot trouvé !';
                emit('completed', true);
            } else {
                localErrors.value += 1;
                message.value = `${wellPlaced} lettre(s) bien placée(s).`;
                clear();
                if (localErrors.value >= maxErrors.value) {
                    done.value = true;
                    emit('completed', false);
                }
            }
            return;
        }
        const response = await fetch(props.attemptUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
            body: JSON.stringify({ word: forced ? '' : word.value, finish: forced, idempotency_key: crypto.randomUUID() }),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data?.message ?? 'Validation impossible.');
        localErrors.value = data.error_count;
        bestPlaced.value = Math.max(bestPlaced.value, data.well_placed ?? 0);
        message.value = data.correct ? 'Mot trouvé !' : `${data.well_placed ?? 0} lettre(s) bien placée(s).`;
        if (data.complete) {
            done.value = true;
            emit('completed', Boolean(data.correct));
            window.setTimeout(() => window.location.reload(), 650);
        } else clear();
    } catch (error) {
        message.value = error instanceof Error ? error.message : 'Validation impossible.';
    } finally {
        busy.value = false;
    }
};
watch(
    () => props.remainingSeconds,
    (value, old) => {
        if (value !== null && value <= 1 && (old === null || old > 1)) void finish(true);
    },
);
</script>

<template>
    <div class="rounded-3xl border border-violet-300/20 bg-black/20 p-5 sm:p-7">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <span class="rounded-full bg-fuchsia-300/15 px-4 py-2 text-sm font-black text-fuchsia-100">Catégorie : {{ metadata.category }}</span>
            <strong class="flex items-center gap-2 rounded-2xl border border-amber-300/40 px-4 py-2 text-amber-200"
                ><Clock3 class="h-5 w-5" /> 00:{{ String(remainingSeconds ?? metadata.seconds ?? 45).padStart(2, '0') }}</strong
            >
        </div>
        <p class="mt-6 text-center text-xs font-black uppercase tracking-[.2em] text-violet-200/55">Lettres mélangées</p>
        <div class="mt-3 flex flex-wrap justify-center gap-2">
            <button
                v-for="(letter, index) in letters"
                :key="index"
                type="button"
                class="letter-tile"
                :disabled="selected.includes(index) || disabled || done"
                @click="choose(index)"
            >
                {{ letter }}
            </button>
        </div>
        <p class="mt-6 text-center text-xs font-black uppercase tracking-[.2em] text-violet-200/55">Votre réponse</p>
        <div class="mt-3 flex flex-wrap justify-center gap-2">
            <span v-for="(_, index) in letters" :key="index" class="answer-tile">{{
                selected[index] === undefined ? '–' : letters[selected[index]]
            }}</span>
        </div>
        <div class="mt-5 flex justify-between gap-4 text-sm">
            <strong
                >Lettres bien placées : <b class="text-amber-200">{{ bestPlaced }} / {{ letters.length }}</b></strong
            ><strong
                >Erreurs : <b class="text-rose-300">{{ localErrors }} / {{ maxErrors }}</b></strong
            >
        </div>
        <p v-if="message" class="bg-white/7 mt-4 rounded-xl p-3 text-center font-bold">{{ message }}</p>
        <div class="mt-5 grid gap-3 sm:grid-cols-[1fr_auto]">
            <button
                type="button"
                class="royal-button royal-button--gold"
                :disabled="busy || disabled || done || selected.length !== letters.length"
                @click="finish(false)"
            >
                <Send class="h-5 w-5" /> Valider
            </button>
            <button type="button" class="royal-button royal-button--ghost" :disabled="busy || disabled || done || !selected.length" @click="clear">
                <Delete class="h-5 w-5" /> Effacer
            </button>
        </div>
        <div v-if="done" class="mt-4 flex items-center justify-center gap-2 text-emerald-200"><LockKeyhole class="h-5 w-5" /> Manche terminée</div>
    </div>
</template>

<style scoped>
.letter-tile,
.answer-tile {
    display: grid;
    width: clamp(44px, 8vw, 78px);
    aspect-ratio: 1;
    place-items: center;
    border: 1px solid rgba(216, 180, 254, 0.45);
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.1);
    font-size: clamp(20px, 3vw, 30px);
    font-weight: 900;
}
.letter-tile:hover:not(:disabled) {
    border-color: #fcd34d;
    transform: translateY(-2px);
}
.letter-tile:disabled {
    opacity: 0.28;
}
.answer-tile {
    background: rgba(9, 3, 20, 0.45);
    color: #fde68a;
}
</style>
