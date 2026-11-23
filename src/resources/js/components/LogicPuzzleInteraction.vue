<script setup lang="ts">
import { BrainCircuit, Grid3X3, Puzzle, Route, Search, Sparkles } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

export type LogicPuzzleMetadata = {
    logic_category?: 'sequences' | 'intruder' | 'grids' | 'mazes' | 'assembly' | 'deduction_royal';
    category_label?: string;
    sequence?: string[];
    symbols?: string[];
    grid?: string[];
    columns?: number;
    maze?: string[];
    pieces?: string[];
    target?: string;
    clues?: string[];
    hint?: string;
};

const props = defineProps<{
    modelValue: string | number;
    question: { prompt: string; options: string[] | null; metadata?: LogicPuzzleMetadata | null };
    disabled?: boolean;
}>();
const emit = defineEmits<{ 'update:modelValue': [value: string]; submit: [] }>();
const rotations = ref<number[]>([]);
const metadata = computed(() => props.question.metadata ?? {});
const category = computed(() => metadata.value.logic_category ?? 'sequences');
const columns = computed(() => metadata.value.columns ?? 3);
const categoryTone = computed(
    () =>
        ({
            sequences: 'text-cyan-200 bg-cyan-300/10 border-cyan-300/20',
            intruder: 'text-fuchsia-200 bg-fuchsia-300/10 border-fuchsia-300/20',
            grids: 'text-violet-200 bg-violet-300/10 border-violet-300/20',
            mazes: 'text-emerald-200 bg-emerald-300/10 border-emerald-300/20',
            assembly: 'text-orange-200 bg-orange-300/10 border-orange-300/20',
            deduction_royal: 'text-amber-200 bg-amber-300/10 border-amber-300/20',
        })[category.value],
);
const rotatePiece = (index: number) => {
    if (props.disabled) return;
    rotations.value[index] = ((rotations.value[index] ?? 0) + 90) % 360;
};
watch(
    () => props.question.prompt,
    () => (rotations.value = []),
);
</script>

<template>
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <span class="inline-flex items-center gap-2 rounded-full border px-3 py-2 text-sm font-black" :class="categoryTone">
                <BrainCircuit v-if="category === 'sequences'" class="h-4 w-4" />
                <Search v-else-if="category === 'intruder'" class="h-4 w-4" />
                <Grid3X3 v-else-if="category === 'grids'" class="h-4 w-4" />
                <Route v-else-if="category === 'mazes'" class="h-4 w-4" />
                <Puzzle v-else-if="category === 'assembly'" class="h-4 w-4" />
                <Sparkles v-else class="h-4 w-4" />
                {{ metadata.category_label ?? 'Défi logique' }}
            </span>
            <span class="text-sm font-bold text-violet-100/45">Une seule solution</span>
        </div>

        <div class="logic-stage">
            <div v-if="category === 'sequences'" class="flex flex-wrap justify-center gap-2 sm:gap-3">
                <div v-for="(item, index) in metadata.sequence" :key="index" class="logic-tile" :class="item === '?' ? 'logic-tile--missing' : ''">
                    {{ item }}
                </div>
            </div>

            <div v-else-if="category === 'intruder'" class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div v-for="(item, index) in metadata.symbols" :key="index" class="logic-tile min-h-24 text-3xl">{{ item }}</div>
            </div>

            <div
                v-else-if="category === 'grids'"
                class="mx-auto grid max-w-lg gap-2"
                :style="{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }"
            >
                <div
                    v-for="(item, index) in metadata.grid"
                    :key="index"
                    class="logic-tile min-h-20 text-2xl"
                    :class="item === '?' ? 'logic-tile--missing' : ''"
                >
                    {{ item }}
                </div>
            </div>

            <div v-else-if="category === 'mazes'" class="mx-auto grid w-fit gap-1 rounded-2xl border border-emerald-300/20 bg-black/25 p-3">
                <div v-for="(row, rowIndex) in metadata.maze" :key="rowIndex" class="flex gap-1">
                    <span
                        v-for="(cell, cellIndex) in row.split('')"
                        :key="cellIndex"
                        class="maze-cell"
                        :class="{ 'maze-cell--wall': cell === '#', 'maze-cell--start': cell === 'S', 'maze-cell--target': cell === 'T' }"
                    >
                        {{ cell === 'S' ? 'S' : cell === 'T' ? '♛' : '' }}
                    </span>
                </div>
            </div>

            <div v-else-if="category === 'assembly'" class="text-center">
                <p class="mb-5 font-bold text-violet-100/60">{{ metadata.target }}</p>
                <div class="flex flex-wrap justify-center gap-5">
                    <button
                        v-for="(piece, index) in metadata.pieces"
                        :key="index"
                        type="button"
                        class="assembly-piece"
                        :disabled="disabled"
                        title="Touchez pour faire pivoter"
                        @click="rotatePiece(index)"
                    >
                        <span :style="{ transform: `rotate(${rotations[index] ?? 0}deg)` }">{{ piece }}</span>
                    </button>
                </div>
                <p class="mt-4 text-sm text-orange-100/55">Touchez les pièces pour les faire pivoter, puis choisissez la figure obtenue.</p>
            </div>

            <div v-else class="grid gap-3 sm:grid-cols-3">
                <div
                    v-for="(clue, index) in metadata.clues"
                    :key="index"
                    class="rounded-2xl border border-amber-300/15 bg-amber-300/[0.06] p-4 text-center font-bold leading-relaxed text-amber-50"
                >
                    <span class="mx-auto mb-3 grid h-9 w-9 place-items-center rounded-full bg-amber-300/15 text-amber-200">{{ index + 1 }}</span
                    >{{ clue }}
                </div>
            </div>
        </div>

        <div class="rounded-2xl border border-white/10 bg-black/15 p-3 sm:p-4">
            <p class="mb-3 text-sm font-black uppercase tracking-wider text-violet-100/55">Sélectionnez la bonne réponse</p>
            <div class="grid gap-2 sm:grid-cols-2">
                <button
                    v-for="(option, index) in question.options"
                    :key="`${option}-${index}`"
                    type="button"
                    class="rounded-xl border px-4 py-3 text-left text-lg font-black transition hover:-translate-y-0.5"
                    :class="
                        modelValue === option
                            ? 'border-amber-300 bg-amber-300/20 text-amber-100 shadow-lg shadow-amber-950/30'
                            : 'border-white/10 bg-white/[0.06] hover:border-violet-300/50'
                    "
                    :disabled="disabled"
                    @click="emit('update:modelValue', option)"
                >
                    {{ option }}
                </button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.logic-stage {
    border: 1px solid rgb(255 255 255/0.1);
    border-radius: 1.5rem;
    background: linear-gradient(145deg, rgb(255 255 255/0.07), rgb(0 0 0/0.13));
    padding: 1.25rem;
}
.logic-tile {
    display: grid;
    min-width: 4rem;
    min-height: 4rem;
    place-items: center;
    border: 1px solid rgb(255 255 255/0.14);
    border-radius: 1rem;
    background: rgb(255 255 255/0.07);
    padding: 0.7rem;
    font-size: 1.25rem;
    font-weight: 900;
    box-shadow: inset 0 1px rgb(255 255 255/0.08);
}
.logic-tile--missing {
    border-color: #fcd34d;
    background: rgb(252 211 77/0.16);
    color: #fde68a;
    box-shadow: 0 0 20px rgb(245 158 11/0.12);
}
.maze-cell {
    display: grid;
    width: 2.65rem;
    height: 2.65rem;
    place-items: center;
    border-radius: 0.55rem;
    background: rgb(255 255 255/0.09);
    font-weight: 900;
    color: #fff;
}
.maze-cell--wall {
    background: #3b1b4c;
    box-shadow: inset 0 0 0 1px rgb(216 180 254/0.16);
}
.maze-cell--start {
    background: rgb(34 211 153/0.25);
    color: #a7f3d0;
}
.maze-cell--target {
    background: rgb(251 191 36/0.25);
    color: #fde68a;
}
.assembly-piece {
    display: grid;
    width: 6rem;
    height: 6rem;
    place-items: center;
    border: 1px solid rgb(251 146 60/0.35);
    border-radius: 1.25rem;
    background: rgb(251 146 60/0.1);
    font-size: 3rem;
    color: #fed7aa;
}
.assembly-piece span {
    transition: transform 0.3s ease;
}
@media (min-width: 640px) {
    .logic-stage {
        padding: 1.75rem;
    }
    .logic-tile {
        min-width: 5rem;
        min-height: 5rem;
        font-size: 1.5rem;
    }
    .maze-cell {
        width: 3.35rem;
        height: 3.35rem;
    }
}
@media (prefers-reduced-motion: reduce) {
    .assembly-piece span {
        transition: none;
    }
}
</style>
