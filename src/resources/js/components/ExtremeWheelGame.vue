<script setup lang="ts">
import { Play, RotateCcw, Sparkles } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

type WheelValue = number | '*2' | '/2';
type TurnResult = { chain: WheelValue[]; value: number };
/** The turns the server drew for this player (game mode). */
export type WheelState = { turns: (TurnResult & { indexes: number[] })[]; total: number };

/**
 * La Roue Extrême. In a game the server draws every turn: the component asks for a turn ("spin"), then turns the
 * wheel to the drawn segments. Without a state (admin test page) it draws the turns itself.
 */
const props = withDefaults(
    defineProps<{
        modelValue: string | number;
        disabled?: boolean;
        revealed?: boolean;
        demo?: boolean;
        segments?: WheelValue[];
        state?: WheelState | null;
        /** A spin request is on its way to the server. */
        pending?: boolean;
    }>(),
    {
        disabled: false,
        revealed: false,
        demo: false,
        segments: () => [100, -100, 200, -200, 300, -300, 500, -500, 1000, -1000, 0, '*2', '/2'],
        state: null,
        pending: false,
    },
);
const emit = defineEmits<{ 'update:modelValue': [value: string]; submit: []; spin: [] }>();

const segments = computed(() => props.segments);
const serverMode = computed(() => props.state !== null);
const colors = [
    '#d39b15',
    '#a71932',
    '#b48a10',
    '#8b1730',
    '#cc9b18',
    '#a81936',
    '#e1ad20',
    '#94162e',
    '#d6a21d',
    '#a51935',
    '#5d536d',
    '#7c2bb5',
    '#1475a9',
];
const rotation = ref(0);
const spinning = ref(false);
const localTurns = ref<TurnResult[]>([]);
/** Server turns already shown: the turns of a reloaded page appear at once, a new turn is animated first. */
const shownServerTurns = ref(props.state?.turns.length ?? 0);
const currentChain = ref<WheelValue[]>([]);
const multiplier = ref(1);
const lastLanded = ref<WheelValue | null>(null);
const turns = computed<TurnResult[]>(() => (serverMode.value ? (props.state?.turns ?? []).slice(0, shownServerTurns.value) : localTurns.value));
const total = computed(() => Math.round(turns.value.reduce((sum, turn) => sum + turn.value, 0) * 100) / 100);
const complete = computed(() => turns.value.length >= 3);
const segmentAngle = computed(() => 360 / segments.value.length);

const randomIndex = () => {
    const values = new Uint32Array(1);
    crypto.getRandomValues(values);
    return values[0] % segments.value.length;
};
const wait = (ms: number) => new Promise((resolve) => window.setTimeout(resolve, ms));

/** Turns the wheel so that the given segment stops under the pointer. */
const spinTo = async (index: number) => {
    const target = 360 - (index * segmentAngle.value + segmentAngle.value / 2);
    const currentNormalized = ((rotation.value % 360) + 360) % 360;
    rotation.value += 360 * 5 + ((target - currentNormalized + 360) % 360);
    await wait(2400);
    return segments.value[index];
};

/** Shows one turn: every segment of its chain, ×2 and ÷2 included. */
const animateTurn = async (indexes: number[]) => {
    for (const [position, index] of indexes.entries()) {
        if (position > 0) await wait(850);
        const landed = await spinTo(index);
        currentChain.value.push(landed);
        lastLanded.value = landed;
        if (landed === '*2' || landed === '/2') multiplier.value *= landed === '*2' ? 2 : 0.5;
    }
    currentChain.value = [];
    multiplier.value = 1;
};

// A new turn drawn by the server: animate it, then add it to the summary.
watch(
    () => props.state?.turns.length ?? 0,
    async (count) => {
        if (!serverMode.value || count <= shownServerTurns.value) return;
        spinning.value = true;
        while (shownServerTurns.value < count) {
            await animateTurn(props.state?.turns[shownServerTurns.value]?.indexes ?? []);
            shownServerTurns.value += 1;
        }
        spinning.value = false;
    },
);
// The request failed: the wheel can be spun again.
watch(
    () => props.pending,
    (pending) => {
        if (!pending && serverMode.value && (props.state?.turns.length ?? 0) <= shownServerTurns.value) spinning.value = false;
    },
);

const spin = async () => {
    if (spinning.value || complete.value || props.disabled || props.revealed) return;
    spinning.value = true;
    if (serverMode.value) {
        emit('spin');
        return;
    }
    let landed = await spinTo(randomIndex());
    currentChain.value.push(landed);
    lastLanded.value = landed;

    while (landed === '*2' || landed === '/2') {
        multiplier.value *= landed === '*2' ? 2 : 0.5;
        await wait(850);
        landed = await spinTo(randomIndex());
        currentChain.value.push(landed);
        lastLanded.value = landed;
    }

    const value = Math.round(Number(landed) * multiplier.value * 100) / 100;
    localTurns.value.push({ chain: [...currentChain.value], value });
    currentChain.value = [];
    multiplier.value = 1;
    spinning.value = false;
    emit('update:modelValue', String(total.value));
    if (complete.value) emit('submit');
};

const reset = () => {
    // Once the three turns are played the score is final; in a game, the server keeps the turns.
    if (serverMode.value || spinning.value || complete.value || props.disabled || props.revealed) return;
    localTurns.value = [];
    currentChain.value = [];
    multiplier.value = 1;
    lastLanded.value = null;
    emit('update:modelValue', '');
};

const wheelBackground = computed(
    () =>
        `conic-gradient(${colors.map((color, index) => `${color} ${index * segmentAngle.value}deg ${(index + 1) * segmentAngle.value}deg`).join(',')})`,
);
</script>

<template>
    <div>
        <div class="wheel-layout">
            <div class="wheel-wrap">
                <div class="pointer" />
                <div class="wheel" :style="{ background: wheelBackground, transform: `rotate(${rotation}deg)` }">
                    <span
                        v-for="(segment, index) in segments"
                        :key="String(segment)"
                        class="wheel-label"
                        :style="{ transform: `rotate(${index * segmentAngle + segmentAngle / 2}deg) translateY(-43%)` }"
                    >
                        <b :style="{ transform: `rotate(${-index * segmentAngle - segmentAngle / 2}deg)` }">{{ segment }}</b>
                    </span>
                    <div class="wheel-hub">♛</div>
                </div>
            </div>

            <div class="space-y-4">
                <div class="rounded-2xl border border-white/10 bg-black/20 p-5">
                    <p class="text-xs font-black uppercase tracking-widest text-violet-200/55">Résultat du lancer</p>
                    <strong class="mt-2 block text-3xl text-amber-200">
                        {{ spinning ? (currentChain.length ? currentChain.join(' → ') : 'La roue tourne…') : (lastLanded ?? 'Prêt') }}
                    </strong>
                    <p v-if="multiplier !== 1" class="mt-2 rounded-xl bg-violet-400/15 p-3 text-sm font-bold text-violet-200">
                        Relance automatique · coefficient actuel × {{ multiplier }}
                    </p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/5 p-5">
                    <div class="flex items-center justify-between">
                        <strong>Récapitulatif</strong><b class="text-amber-200">Total {{ total }}</b>
                    </div>
                    <ol class="mt-3 space-y-2 text-sm">
                        <li v-for="(turn, index) in turns" :key="index" class="flex justify-between rounded-lg bg-black/15 px-3 py-2">
                            <span>Tour {{ index + 1 }} : {{ turn.chain.join(' → ') }}</span
                            ><strong>{{ turn.value }}</strong>
                        </li>
                        <li v-for="index in 3 - turns.length" :key="`pending-${index}`" class="px-3 py-2 text-violet-100/35">
                            Tour {{ turns.length + index }} : en attente
                        </li>
                    </ol>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/5 p-5 text-sm text-violet-100/65">
                    <strong class="text-white">Règle rapide</strong>
                    <p class="mt-2">3 tours par joueur. ×2 ou ÷2 déclenche une relance et les effets se cumulent jusqu’à obtenir un nombre.</p>
                </div>
            </div>
        </div>

        <div
            v-if="complete && !spinning"
            class="mt-6 rounded-3xl border border-amber-300/40 bg-gradient-to-r from-amber-300/20 to-violet-500/20 p-6 text-center"
        >
            <p class="text-sm font-black uppercase tracking-[0.2em] text-amber-200">Score final</p>
            <strong class="mt-1 block text-6xl font-black" :class="total < 0 ? 'text-rose-300' : 'text-amber-200'">{{ total }}</strong>
            <p class="mt-1 text-violet-100/65">points après les 3 tours ({{ turns.map((turn) => turn.value).join(' + ') }})</p>
        </div>

        <div class="mt-6 flex flex-wrap gap-3">
            <!-- The score could not be sent (network, time): it can be sent again without spinning again. -->
            <button
                v-if="!serverMode && complete && !spinning && !disabled && !revealed"
                type="button"
                class="royal-button royal-button--gold flex-1"
                @click="(emit('update:modelValue', String(total)), emit('submit'))"
            >
                <Sparkles class="h-5 w-5" /> Envoyer mon score ({{ total }})
            </button>
            <button
                v-else
                type="button"
                class="royal-button royal-button--gold flex-1"
                :disabled="spinning || complete || disabled || revealed"
                @click="spin"
            >
                <Sparkles v-if="spinning" class="h-5 w-5 animate-spin" /><Play v-else class="h-5 w-5" />
                {{ spinning ? 'La roue tourne…' : complete ? '3 tours terminés' : `Tourner la roue · tour ${turns.length + 1}/3` }}
            </button>
            <button
                v-if="!serverMode"
                type="button"
                class="royal-button royal-button--ghost"
                :disabled="spinning || complete || disabled || revealed"
                @click="reset"
            >
                <RotateCcw class="h-4 w-4" /> Réinitialiser
            </button>
        </div>
    </div>
</template>

<style scoped>
.wheel-layout {
    display: grid;
    grid-template-columns: minmax(290px, 1fr) minmax(260px, 0.85fr);
    align-items: center;
    gap: 28px;
}
.wheel-wrap {
    position: relative;
    width: min(100%, 430px);
    aspect-ratio: 1;
    margin-inline: auto;
    padding: 14px;
    border-radius: 50%;
    background: radial-gradient(circle, #fff3a6, #d89a19 54%, #6b3204 73%, #f7ce53);
    box-shadow: 0 0 34px rgba(251, 191, 36, 0.35);
}
.pointer {
    position: absolute;
    z-index: 4;
    top: -9px;
    left: 50%;
    width: 0;
    height: 0;
    transform: translateX(-50%);
    border-left: 18px solid transparent;
    border-right: 18px solid transparent;
    border-top: 50px solid #ffe988;
    filter: drop-shadow(0 3px 4px #4b1d00);
}
.wheel {
    position: relative;
    width: 100%;
    height: 100%;
    overflow: hidden;
    border: 4px solid #fff0a4;
    border-radius: 50%;
    transition: transform 2.4s cubic-bezier(0.12, 0.68, 0.08, 1);
    box-shadow: inset 0 0 28px rgba(0, 0, 0, 0.5);
}
.wheel-label {
    position: absolute;
    top: 50%;
    left: 46%;
    width: 8%;
    height: 86%;
    transform-origin: 50% 0;
    text-align: center;
    color: white;
    text-shadow: 0 2px 3px #000;
}
.wheel-label b {
    display: block;
    font-size: clamp(11px, 2vw, 17px);
}
.wheel-hub {
    position: absolute;
    top: 50%;
    left: 50%;
    display: grid;
    width: 22%;
    aspect-ratio: 1;
    place-items: center;
    transform: translate(-50%, -50%);
    border: 5px solid #f8dc72;
    border-radius: 50%;
    background: #311147;
    color: #ffe67d;
    font-size: 34px;
    box-shadow: 0 0 18px #000;
}
@media (max-width: 760px) {
    .wheel-layout {
        grid-template-columns: 1fr;
    }
    .wheel-wrap {
        max-width: 350px;
    }
}
</style>
