<script setup lang="ts">
import { CheckCircle2, Clock3, RotateCcw, XCircle } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

export type PyramidCategory = { level: number; label: string; slots: number };
export type PyramidItem = { id: string; name: string; image: string };
export type PyramidMetadata = {
    pyramid_categories?: PyramidCategory[];
    pyramid_items?: PyramidItem[];
    round_label?: string;
};

const props = withDefaults(
    defineProps<{
        modelValue: string | number;
        metadata: PyramidMetadata;
        feedback?: Record<string, boolean> | null;
        correctAnswer?: string;
        revealed?: boolean;
        disabled?: boolean;
        remainingSeconds?: number | null;
    }>(),
    { feedback: null, correctAnswer: '', revealed: false, disabled: false, remainingSeconds: null },
);
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const placements = ref<Record<string, number>>({});
const selectedItem = ref<string | null>(null);
const draggedItem = ref<string | null>(null);

const parse = (value: string | number) =>
    Object.fromEntries(
        String(value || '')
            .split('|')
            .map((part) => part.split(':'))
            .filter(([item, level]) => item && Number.isFinite(Number(level)))
            .map(([item, level]) => [item, Number(level)]),
    ) as Record<string, number>;

watch(
    () => props.modelValue,
    (value) => {
        const next = parse(value);
        if (JSON.stringify(next) !== JSON.stringify(placements.value)) placements.value = next;
    },
    { immediate: true },
);

const categories = computed(() => [...(props.metadata.pyramid_categories ?? [])].sort((a, b) => b.level - a.level));
const items = computed(() => props.metadata.pyramid_items ?? []);
const itemById = computed(() => Object.fromEntries(items.value.map((item) => [item.id, item])));
const unplaced = computed(() => items.value.filter((item) => placements.value[item.id] === undefined));
const locked = computed(() => props.disabled || props.revealed || !!props.feedback);
const derivedFeedback = computed<Record<string, boolean> | null>(() => {
    if (props.feedback) return props.feedback;
    if (!props.revealed || !props.correctAnswer) return null;
    const correct = parse(props.correctAnswer);
    return Object.fromEntries(items.value.map((item) => [item.id, placements.value[item.id] === correct[item.id]]));
});
const clock = computed(() =>
    props.remainingSeconds === null
        ? null
        : `${String(Math.floor(Math.max(0, props.remainingSeconds) / 60)).padStart(2, '0')}:${String(Math.max(0, props.remainingSeconds) % 60).padStart(2, '0')}`,
);
const correctCount = computed(() => Object.values(derivedFeedback.value ?? {}).filter(Boolean).length);

const emitPlacements = () => {
    const value = items.value
        .filter((item) => placements.value[item.id] !== undefined)
        .map((item) => `${item.id}:${placements.value[item.id]}`)
        .join('|');
    emit('update:modelValue', value);
};

const place = (itemId: string, level: number) => {
    if (locked.value) return;
    const category = categories.value.find((entry) => entry.level === level);
    const occupied = Object.values(placements.value).filter((entry) => entry === level).length;
    if (!category || (placements.value[itemId] !== level && occupied >= category.slots)) return;
    placements.value = { ...placements.value, [itemId]: level };
    selectedItem.value = null;
    draggedItem.value = null;
    emitPlacements();
};

const remove = (itemId: string) => {
    if (locked.value) return;
    const next = { ...placements.value };
    delete next[itemId];
    placements.value = next;
    selectedItem.value = itemId;
    emitPlacements();
};

const drop = (event: DragEvent, level: number) => {
    event.preventDefault();
    const itemId = event.dataTransfer?.getData('text/plain') || draggedItem.value;
    if (itemId) place(itemId, level);
};

const startDrag = (event: DragEvent, itemId: string) => {
    if (locked.value) return;
    draggedItem.value = itemId;
    event.dataTransfer?.setData('text/plain', itemId);
    if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
};

const reset = () => {
    if (locked.value) return;
    placements.value = {};
    selectedItem.value = null;
    emitPlacements();
};
</script>

<template>
    <div class="pyramid-game">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs font-black uppercase tracking-[0.18em] text-amber-300">{{ metadata.round_label ?? 'Classement royal' }}</p>
                <p class="mt-1 text-sm text-violet-100/60">Glissez une photo ou touchez-la, puis choisissez un étage.</p>
            </div>
            <div class="flex items-center gap-3">
                <span
                    v-if="clock"
                    class="flex items-center gap-2 rounded-full bg-black/30 px-4 py-2 text-xl font-black tabular-nums"
                    :class="(remainingSeconds ?? 0) <= 20 ? 'text-rose-300' : 'text-amber-200'"
                >
                    <Clock3 class="h-5 w-5" /> {{ clock }}
                </span>
                <button v-if="!locked" type="button" class="royal-button royal-button--ghost !px-4 !py-2" @click="reset">
                    <RotateCcw class="h-4 w-4" /> Réinitialiser
                </button>
            </div>
        </div>

        <div class="pyramid-stage">
            <div
                v-for="category in categories"
                :key="category.level"
                class="pyramid-floor"
                :style="{ '--floor-width': `${32 + category.slots * 15}%` }"
                @dragover.prevent
                @drop="drop($event, category.level)"
                @click.self="selectedItem && place(selectedItem, category.level)"
            >
                <span class="floor-label">Étage {{ category.level }}</span>
                <div class="floor-slots">
                    <button
                        v-for="slot in category.slots"
                        :key="slot"
                        type="button"
                        class="pyramid-slot"
                        :class="{
                            'is-empty': !Object.entries(placements).filter(([, level]) => level === category.level)[slot - 1],
                            'is-correct':
                                derivedFeedback?.[Object.entries(placements).filter(([, level]) => level === category.level)[slot - 1]?.[0]],
                            'is-wrong':
                                derivedFeedback &&
                                derivedFeedback[Object.entries(placements).filter(([, level]) => level === category.level)[slot - 1]?.[0]] === false,
                        }"
                        @dragover.prevent
                        @drop.stop="drop($event, category.level)"
                        @click.stop="
                            Object.entries(placements).filter(([, level]) => level === category.level)[slot - 1]
                                ? remove(Object.entries(placements).filter(([, level]) => level === category.level)[slot - 1][0])
                                : selectedItem && place(selectedItem, category.level)
                        "
                    >
                        <template v-if="Object.entries(placements).filter(([, level]) => level === category.level)[slot - 1]">
                            <img
                                :src="itemById[Object.entries(placements).filter(([, level]) => level === category.level)[slot - 1][0]]?.image"
                                :alt="itemById[Object.entries(placements).filter(([, level]) => level === category.level)[slot - 1][0]]?.name"
                            />
                            <small>{{
                                itemById[Object.entries(placements).filter(([, level]) => level === category.level)[slot - 1][0]]?.name
                            }}</small>
                            <CheckCircle2
                                v-if="derivedFeedback?.[Object.entries(placements).filter(([, level]) => level === category.level)[slot - 1][0]]"
                                class="status-icon"
                            />
                            <XCircle
                                v-else-if="
                                    derivedFeedback &&
                                    derivedFeedback[Object.entries(placements).filter(([, level]) => level === category.level)[slot - 1][0]] === false
                                "
                                class="status-icon"
                            />
                        </template>
                        <span v-else class="empty-mark">+</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="mt-6 rounded-3xl border border-white/10 bg-black/20 p-4">
            <div class="mb-3 flex items-center justify-between gap-3">
                <strong>Objets à classer</strong>
                <span class="text-sm font-bold text-violet-100/50">{{ items.length - unplaced.length }} / {{ items.length }}</span>
            </div>
            <div v-if="unplaced.length" class="item-pool">
                <button
                    v-for="item in unplaced"
                    :key="item.id"
                    type="button"
                    class="object-card"
                    :class="{ 'is-selected': selectedItem === item.id }"
                    :draggable="!locked"
                    @dragstart="startDrag($event, item.id)"
                    @click="selectedItem = selectedItem === item.id ? null : item.id"
                >
                    <img :src="item.image" :alt="item.name" />
                    <span>{{ item.name }}</span>
                </button>
            </div>
            <p v-else class="py-3 text-center font-bold text-emerald-200">Les 10 objets sont placés. Vous pouvez valider.</p>
        </div>

        <div v-if="derivedFeedback" class="mt-5 rounded-2xl border border-amber-300/20 bg-amber-300/10 p-4 text-center">
            <strong class="text-xl text-amber-100">{{ correctCount }} / {{ items.length }} bons placements</strong>
            <p class="mt-1 text-sm text-violet-100/60">Vert : bon étage · Rouge : étage incorrect</p>
        </div>
    </div>
</template>

<style scoped>
.pyramid-stage {
    position: relative;
    display: flex;
    min-height: 510px;
    flex-direction: column;
    justify-content: flex-end;
    gap: 8px;
    padding: 42px 12px 16px;
    overflow: hidden;
    border-radius: 28px;
    background: radial-gradient(circle at 50% 35%, rgba(250, 204, 21, 0.18), transparent 48%), linear-gradient(180deg, #160828, #28133f);
}
.pyramid-stage::before,
.pyramid-stage::after {
    content: '';
    position: absolute;
    bottom: 8px;
    left: 50%;
    width: 3px;
    height: 94%;
    transform-origin: bottom;
    background: linear-gradient(#fff4a8, #f6b82b);
    box-shadow: 0 0 14px #f6b82b;
}
.pyramid-stage::before {
    transform: translateX(-50%) rotate(28deg);
}
.pyramid-stage::after {
    transform: translateX(-50%) rotate(-28deg);
}
.pyramid-floor {
    position: relative;
    z-index: 1;
    width: var(--floor-width);
    min-width: 180px;
    margin-inline: auto;
    padding: 31px 10px 8px;
    border: 1px solid rgba(251, 191, 36, 0.36);
    border-radius: 15px;
    background: rgba(61, 29, 83, 0.76);
    box-shadow: inset 0 0 22px rgba(250, 204, 21, 0.07);
}
.floor-label {
    position: absolute;
    top: 7px;
    inset-inline: 8px;
    overflow: hidden;
    text-align: center;
    font-size: 11px;
    font-weight: 900;
    color: #fde68a;
    text-transform: uppercase;
    letter-spacing: 0.07em;
    white-space: nowrap;
    text-overflow: ellipsis;
}
.floor-slots {
    display: flex;
    justify-content: center;
    gap: 7px;
}
.pyramid-slot {
    position: relative;
    width: clamp(60px, 9vw, 92px);
    aspect-ratio: 1;
    overflow: hidden;
    border: 1px dashed rgba(255, 255, 255, 0.22);
    border-radius: 12px;
    background: rgba(7, 3, 18, 0.58);
    color: white;
    transition: 0.18s ease;
}
.pyramid-slot img {
    width: 100%;
    height: 68%;
    object-fit: cover;
}
.pyramid-slot small {
    display: block;
    overflow: hidden;
    padding: 3px;
    font-size: 9px;
    font-weight: 800;
    white-space: nowrap;
    text-overflow: ellipsis;
}
.pyramid-slot.is-empty:hover {
    border-color: #fcd34d;
    background: rgba(252, 211, 77, 0.12);
}
.pyramid-slot.is-correct {
    border: 3px solid #34d399;
    box-shadow: 0 0 18px rgba(52, 211, 153, 0.7);
}
.pyramid-slot.is-wrong {
    border: 3px solid #fb7185;
    box-shadow: 0 0 18px rgba(251, 113, 133, 0.55);
}
.status-icon {
    position: absolute;
    top: 4px;
    right: 4px;
    width: 20px;
    color: white;
    filter: drop-shadow(0 1px 3px #000);
}
.empty-mark {
    font-size: 30px;
    color: rgba(255, 255, 255, 0.2);
}
.item-pool {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 9px;
}
.object-card {
    overflow: hidden;
    border: 2px solid transparent;
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.08);
    color: white;
    transition: 0.18s ease;
    cursor: grab;
}
.object-card:hover,
.object-card.is-selected {
    transform: translateY(-2px);
    border-color: #fcd34d;
    box-shadow: 0 0 16px rgba(252, 211, 77, 0.25);
}
.object-card img {
    width: 100%;
    height: 72px;
    object-fit: cover;
}
.object-card span {
    display: block;
    overflow: hidden;
    padding: 7px 4px;
    font-size: 11px;
    font-weight: 800;
    white-space: nowrap;
    text-overflow: ellipsis;
}
@media (max-width: 640px) {
    .pyramid-stage {
        min-height: 430px;
        padding-inline: 2px;
    }
    .pyramid-floor {
        min-width: 0;
        padding-inline: 4px;
    }
    .pyramid-slot {
        width: clamp(48px, 18vw, 72px);
    }
    .item-pool {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .object-card img {
        height: 88px;
    }
}
</style>
