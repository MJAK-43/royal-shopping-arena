<script setup lang="ts">
import { CheckCircle2, Clock3, XCircle } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

export type BaccalaureateCategory = { key: string; label: string; accepted_words?: string[] };
export type BaccalaureateMetadata = { letter?: string; categories?: BaccalaureateCategory[] };

const props = withDefaults(
    defineProps<{
        modelValue: string | number;
        metadata: BaccalaureateMetadata;
        remainingSeconds?: number | null;
        revealed?: boolean;
        disabled?: boolean;
        demo?: boolean;
    }>(),
    { remainingSeconds: null, revealed: false, disabled: false, demo: false },
);
const emit = defineEmits<{ 'update:modelValue': [value: string]; submit: [] }>();
const words = ref<string[]>([]);
const demoSeconds = ref(60);
let timer: ReturnType<typeof setInterval> | undefined;
const normalized = (value: string) =>
    value
        .trim()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLocaleLowerCase('fr-FR')
        // Spaces and punctuation are ignored, as on the server: "loreal" matches "L'Oréal".
        .replace(/[^a-z0-9]/g, '');

watch(
    () => [props.modelValue, props.metadata.categories?.length] as const,
    ([value]) => {
        const expected = props.metadata.categories?.length ?? 5;
        const parsed = String(value || '').split('|');
        words.value = Array.from({ length: expected }, (_, index) => parsed[index] ?? '');
    },
    { immediate: true },
);

const sync = () => emit('update:modelValue', words.value.map((word) => word.trim()).join('|'));
const seconds = computed(() => (props.demo ? demoSeconds.value : props.remainingSeconds));
const clock = computed(() => {
    const total = Math.max(0, seconds.value ?? 60);
    return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
});
const letter = computed(() => (props.metadata.letter ?? '?').toLocaleUpperCase('fr-FR'));
const feedback = computed(() =>
    (props.metadata.categories ?? []).map((category, index) => {
        const word = normalized(words.value[index] ?? '');
        const beginsCorrectly = word.startsWith(normalized(letter.value));
        const accepted = (category.accepted_words ?? []).map(normalized);
        return word.length > 0 && beginsCorrectly && (accepted.length === 0 || accepted.includes(word));
    }),
);
const score = computed(() => feedback.value.filter(Boolean).length);

if (props.demo) {
    timer = setInterval(() => {
        if (props.revealed || props.disabled || demoSeconds.value <= 0) return;
        demoSeconds.value -= 1;
        if (demoSeconds.value === 0) emit('submit');
    }, 1000);
}
// Each round has its own letter: the demo timer restarts at one full minute.
watch(
    () => props.metadata.letter,
    () => {
        demoSeconds.value = 60;
    },
);
watch(
    () => props.remainingSeconds,
    (value, old) => {
        if (!props.demo && value !== null && value <= 1 && (old === null || old > 1) && !props.revealed && !props.disabled) emit('submit');
    },
);
onBeforeUnmount(() => timer && clearInterval(timer));
</script>

<template>
    <div>
        <div class="mb-6 flex items-center justify-between gap-4 rounded-3xl bg-black/25 p-5">
            <div>
                <p class="text-xs font-black uppercase tracking-[0.18em] text-violet-200/60">Lettre imposée</p>
                <strong class="mt-1 block text-5xl font-black text-amber-300">{{ letter }}</strong>
            </div>
            <div class="text-right">
                <p class="text-xs font-black uppercase tracking-[0.18em] text-violet-200/60">Temps par manche</p>
                <strong class="mt-2 flex items-center gap-2 text-2xl font-black" :class="(seconds ?? 60) <= 10 ? 'text-rose-300' : 'text-white'">
                    <Clock3 class="h-5 w-5" /> {{ clock }}
                </strong>
            </div>
        </div>

        <h3 class="mb-4 text-xl font-black">Complétez les 5 catégories</h3>
        <div class="category-grid">
            <label v-for="(category, index) in metadata.categories" :key="category.key" class="category-card">
                <span>{{ category.label }}</span>
                <div class="relative">
                    <input
                        v-model="words[index]"
                        type="text"
                        maxlength="30"
                        autocomplete="off"
                        :placeholder="`${letter}…`"
                        :disabled="disabled || revealed"
                        @input="sync"
                        @keydown.enter.prevent="emit('submit')"
                    />
                    <CheckCircle2 v-if="revealed && feedback[index]" class="field-icon text-emerald-300" />
                    <XCircle v-else-if="revealed" class="field-icon text-rose-300" />
                </div>
            </label>
        </div>
        <div v-if="revealed" class="mt-5 rounded-2xl border border-amber-300/20 bg-amber-300/10 p-4 text-center">
            <strong class="text-xl text-amber-100">{{ score }} / {{ metadata.categories?.length ?? 5 }} réponses valides</strong>
        </div>
    </div>
</template>

<style scoped>
.category-grid {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 10px;
}
.category-card {
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 16px;
    background: rgba(255, 255, 255, 0.06);
}
.category-card > span {
    display: grid;
    min-height: 76px;
    place-items: center;
    padding: 10px;
    text-align: center;
    font-size: 13px;
    font-weight: 900;
    color: #fde68a;
}
.category-card input {
    width: 100%;
    border: 0;
    border-top: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(8, 3, 18, 0.45);
    padding: 15px 36px 15px 12px;
    color: white;
    font-size: 16px;
    outline: none;
}
.category-card input:focus {
    box-shadow: inset 0 0 0 2px #fcd34d;
}
.field-icon {
    position: absolute;
    top: 50%;
    right: 10px;
    width: 20px;
    transform: translateY(-50%);
}
@media (max-width: 780px) {
    .category-grid {
        grid-template-columns: 1fr;
    }
    .category-card {
        display: grid;
        grid-template-columns: 120px 1fr;
    }
    .category-card > span {
        min-height: 56px;
    }
    .category-card input {
        border-top: 0;
        border-left: 1px solid rgba(255, 255, 255, 0.1);
    }
}
</style>
