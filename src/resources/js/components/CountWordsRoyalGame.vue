<script setup lang="ts">
import { CheckCircle2, Clock3, Search, Trophy } from 'lucide-vue-next';
import { computed } from 'vue';

export type CountWordsMetadata = {
    difficulty?: string;
    seconds?: number;
    search_word?: string;
    paragraph?: string;
    word_count?: number;
    round?: number;
};
export type CountWordsResult = {
    participant: { id: number; nickname: string; avatar?: string | null; team_id: number };
    answer: number;
    difference: number;
    points: number;
    elapsed_ms: number;
};
const props = withDefaults(
    defineProps<{
        modelValue: string | number;
        metadata: CountWordsMetadata;
        remainingSeconds?: number | null;
        disabled?: boolean;
        revealed?: boolean;
        correctCount?: number | null;
        results?: CountWordsResult[];
    }>(),
    { remainingSeconds: null, disabled: false, revealed: false, correctCount: null, results: () => [] },
);
const emit = defineEmits<{ 'update:modelValue': [value: string]; submit: [] }>();
const escapeRegex = (value: string) => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const pieces = computed(() => {
    const paragraph = props.metadata.paragraph ?? '';
    const word = props.metadata.search_word ?? '';
    if (!props.revealed || !word) return [{ text: paragraph, match: false }];
    const matcher = new RegExp(`(?<![\\p{L}\\p{N}_])(${escapeRegex(word)})(?![\\p{L}\\p{N}_])`, 'giu');
    return paragraph
        .split(matcher)
        .filter(Boolean)
        .map((text) => ({ text, match: text.localeCompare(word, 'fr', { sensitivity: 'base' }) === 0 }));
});
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-black/25 p-5">
            <div>
                <small class="font-black uppercase tracking-widest text-violet-200/55">Difficulté</small
                ><strong class="mt-1 block text-xl text-amber-200">{{ metadata.difficulty }}</strong>
            </div>
            <div class="rounded-2xl border border-amber-300/35 px-4 py-2 text-right">
                <small class="block font-black uppercase tracking-wider text-violet-200/55">Chronomètre</small
                ><strong class="flex items-center gap-2 text-xl"
                    ><Clock3 class="h-5 w-5" /> 00:{{ String(remainingSeconds ?? metadata.seconds ?? 45).padStart(2, '0') }}</strong
                >
            </div>
        </div>
        <div class="rounded-3xl border border-fuchsia-300/20 bg-fuchsia-300/10 p-5 text-center">
            <p class="text-xs font-black uppercase tracking-[.2em] text-violet-100/55">Combien de fois apparaît le mot</p>
            <strong class="mt-2 block text-4xl text-amber-300">« {{ metadata.search_word }} »</strong>
        </div>
        <div class="rounded-3xl bg-violet-50 p-5 text-[16px] leading-8 text-violet-950 shadow-inner sm:p-7">
            <p>
                <template v-for="(piece, index) in pieces" :key="index"
                    ><mark v-if="piece.match" class="rounded bg-amber-300 px-1 font-black text-violet-950">{{ piece.text }}</mark
                    ><template v-else>{{ piece.text }}</template></template
                >
            </p>
        </div>
        <div v-if="!revealed" class="space-y-3">
            <label class="font-black" for="count-words-answer">Votre réponse définitive</label>
            <div class="grid gap-3 sm:grid-cols-[1fr_auto]">
                <input
                    id="count-words-answer"
                    :value="modelValue"
                    type="number"
                    min="0"
                    max="99"
                    inputmode="numeric"
                    class="royal-input text-xl"
                    placeholder="Nombre d’occurrences"
                    :disabled="disabled"
                    @input="emit('update:modelValue', ($event.target as HTMLInputElement).value)"
                    @keydown.enter.prevent="emit('submit')"
                />
                <button type="button" class="royal-button royal-button--gold" :disabled="disabled || modelValue === ''" @click="emit('submit')">
                    <CheckCircle2 class="h-5 w-5" /> Valider définitivement
                </button>
            </div>
        </div>
        <div v-else class="rounded-3xl border border-amber-300/25 bg-amber-300/10 p-5">
            <div class="flex items-center gap-3">
                <Search class="h-7 w-7 text-amber-300" />
                <div>
                    <small class="text-violet-100/55">Bonne réponse</small
                    ><strong class="block text-2xl text-amber-200">{{ correctCount }} occurrences</strong>
                </div>
            </div>
            <div class="mt-4 space-y-2">
                <div v-for="(result, index) in results" :key="result.participant.id" class="flex items-center gap-3 rounded-xl bg-black/20 p-3">
                    <Trophy v-if="index === 0" class="h-5 w-5 text-amber-300" /><span v-else class="w-5 text-center font-black text-violet-100/40">{{
                        index + 1
                    }}</span
                    ><strong class="flex-1">{{ result.participant.nickname }}</strong
                    ><span>{{ result.answer }} · écart {{ result.difference }}</span
                    ><b class="text-amber-200">+{{ result.points }} pts</b>
                </div>
            </div>
        </div>
    </div>
</template>
