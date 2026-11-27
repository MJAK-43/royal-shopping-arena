<script setup lang="ts">
import { Clock3, EyeOff, Flag, RotateCcw, Trophy } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

export type MysteryTimerMetadata = { target_ms?: number; countdown_seconds?: number; safety_seconds?: number };
export type MysteryTimerResult = { participant: { id: number; nickname: string; team_id: number }; elapsed_ms: number; difference_ms: number };
const props = withDefaults(
    defineProps<{
        metadata: MysteryTimerMetadata;
        presentedAt?: string | null;
        hasStopped?: boolean;
        allAnswered?: boolean;
        results?: MysteryTimerResult[];
        disabled?: boolean;
        demo?: boolean;
        canContinue?: boolean;
    }>(),
    { presentedAt: null, hasStopped: false, allAnswered: false, results: () => [], disabled: false, demo: false, canContinue: true },
);
const emit = defineEmits<{ stop: []; continue: []; demoResult: [differenceMs: number] }>();
const now = ref(Date.now());
const demoPresentedAt = ref<number | null>(null);
const demoStoppedAt = ref<number | null>(null);
let timer: ReturnType<typeof setInterval> | undefined;
const targetMs = computed(() => props.metadata.target_ms ?? 30000);
const startAt = computed(() => {
    const base = props.demo ? demoPresentedAt.value : props.presentedAt ? new Date(props.presentedAt).getTime() : null;
    return base === null ? null : base + (props.metadata.countdown_seconds ?? 3) * 1000;
});
const countdown = computed(() => (startAt.value === null ? null : Math.max(0, Math.ceil((startAt.value - now.value) / 1000))));
const running = computed(() => startAt.value !== null && now.value >= startAt.value && !props.hasStopped && demoStoppedAt.value === null);
const stopped = computed(() => props.hasStopped || demoStoppedAt.value !== null);
const demoElapsed = computed(() => (demoStoppedAt.value && startAt.value ? demoStoppedAt.value - startAt.value : null));
const format = (milliseconds: number) => {
    const minutes = Math.floor(milliseconds / 60000);
    const seconds = Math.floor((milliseconds % 60000) / 1000);
    const hundredths = Math.floor((milliseconds % 1000) / 10);
    return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}.${String(hundredths).padStart(2, '0')}`;
};
const startDemo = () => {
    demoPresentedAt.value = Date.now();
    demoStoppedAt.value = null;
};
const resetDemo = () => {
    demoPresentedAt.value = null;
    demoStoppedAt.value = null;
};
const stop = () => {
    if (!running.value || props.disabled) return;
    if (props.demo) {
        demoStoppedAt.value = Date.now();
        emit('demoResult', Math.abs(demoStoppedAt.value - (startAt.value ?? demoStoppedAt.value) - targetMs.value));
    } else emit('stop');
};
onMounted(() => {
    timer = setInterval(() => (now.value = Date.now()), 25);
});
onBeforeUnmount(() => timer && clearInterval(timer));
</script>

<template>
    <div class="text-center">
        <div class="rounded-3xl border border-amber-300/25 bg-black/25 p-7 sm:p-10">
            <p class="text-xs font-black uppercase tracking-[.22em] text-violet-200/55">Temps à atteindre</p>
            <strong class="mt-2 block text-5xl font-black text-amber-300 sm:text-7xl">{{ format(targetMs) }}</strong>
            <div class="mx-auto mt-8 grid min-h-44 max-w-2xl place-items-center rounded-3xl border border-violet-300/15 bg-violet-950/70 p-6">
                <template v-if="demo && startAt === null"
                    ><Clock3 class="h-12 w-12 text-violet-200/50" /><strong class="text-3xl">Prêt à relever le défi ?</strong></template
                >
                <template v-else-if="countdown && countdown > 0"
                    ><span class="text-8xl font-black text-amber-300">{{ countdown }}</span
                    ><strong class="block text-xl">Préparez-vous…</strong></template
                >
                <template v-else-if="running"
                    ><EyeOff class="h-14 w-14 text-fuchsia-200" /><strong class="block text-4xl tracking-widest">--:--.--</strong>
                    <p class="text-violet-100/55">Le chronomètre est en marche et reste totalement invisible.</p></template
                >
                <template v-else-if="stopped"
                    ><Flag class="h-14 w-14 text-emerald-300" /><strong class="block text-3xl text-emerald-200">Temps verrouillé</strong>
                    <p v-if="demoElapsed !== null" class="text-violet-100/65">
                        Votre temps : {{ format(demoElapsed) }} · écart {{ format(Math.abs(demoElapsed - targetMs)) }}
                    </p>
                    <p v-else class="text-violet-100/55">Impossible de modifier votre arrêt.</p></template
                >
            </div>
        </div>
        <button v-if="demo && startAt === null" type="button" class="royal-button royal-button--gold mt-6 w-full" @click="startDemo">
            Démarrer le chronomètre
        </button>
        <button v-else-if="running" type="button" class="stop-button mt-6" :disabled="disabled" @click="stop"><Flag class="h-8 w-8" /> STOP</button>
        <button v-else-if="demo && stopped" type="button" class="royal-button royal-button--ghost mt-6 w-full" @click="resetDemo">
            <RotateCcw class="h-5 w-5" /> Recommencer
        </button>
        <p v-else-if="stopped && !allAnswered" class="mt-5 font-bold text-violet-100/60">En attente de l’arrêt des autres joueurs…</p>
        <div v-if="allAnswered && results.length" class="mt-6 rounded-3xl border border-amber-300/25 bg-amber-300/10 p-5 text-left">
            <h3 class="text-center text-xl font-black">Résultats révélés</h3>
            <div class="mt-4 space-y-2">
                <div v-for="(result, index) in results" :key="result.participant.id" class="flex items-center gap-3 rounded-xl bg-black/20 p-3">
                    <Trophy v-if="index === 0" class="h-5 w-5 text-amber-300" /><b v-else class="w-5 text-center">{{ index + 1 }}</b
                    ><strong class="flex-1">{{ result.participant.nickname }}</strong
                    ><span>{{ format(result.elapsed_ms) }}</span
                    ><b class="text-amber-200">écart {{ format(result.difference_ms) }}</b>
                </div>
            </div>
            <button v-if="canContinue" type="button" class="royal-button royal-button--gold mt-5 w-full" @click="emit('continue')">
                Voir le classement
            </button>
        </div>
    </div>
</template>

<style scoped>
.stop-button {
    display: inline-flex;
    width: min(100%, 520px);
    min-height: 110px;
    align-items: center;
    justify-content: center;
    gap: 14px;
    border: 2px solid #fecaca;
    border-radius: 28px;
    background: linear-gradient(135deg, #ef4444, #991b1b);
    color: white;
    font-size: 2rem;
    font-weight: 1000;
    box-shadow: 0 18px 50px rgba(239, 68, 68, 0.3);
    transition: 0.15s;
}
.stop-button:hover {
    transform: scale(1.02);
    box-shadow: 0 22px 60px rgba(239, 68, 68, 0.45);
}
</style>
