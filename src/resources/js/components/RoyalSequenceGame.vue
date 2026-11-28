<script setup lang="ts">
import {
    BookOpen,
    Car,
    CheckCircle2,
    Clock3,
    Crown,
    Eye,
    Gem,
    Heart,
    Key,
    RotateCcw,
    ShieldCheck,
    Sparkles,
    Star,
    Trophy,
    Volleyball,
    XCircle,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch, type Component } from 'vue';

export type SequenceTeam = {
    team: { id: number; name: string; color: string };
    playing: boolean;
    answered: boolean;
    round_correct: number | null;
    round_elapsed_ms: number | null;
    total_correct: number;
    perfect: number;
    total_time_ms: number;
    points: number;
};
export type SequenceRoundConfig = { length: number; display_ms: number; answer_seconds: number };
export type SequenceConfig = { mode: 'progressive' | 'colors' | 'objects' | 'mixed'; rounds: SequenceRoundConfig[] };
export type RoyalSequenceState = {
    server_now: string;
    config: SequenceConfig;
    tie_break: boolean;
    eligible: boolean;
    round: {
        length: number;
        display_ms: number;
        answer_seconds: number;
        mode: string;
        palette: string[];
        countdown_ends_at: string;
        display_ends_at: string;
        answer_ends_at: string;
    } | null;
    sequence: string[] | null;
    revealed: boolean;
    team_answer: { sequence: string[]; nickname: string | null; correct_positions: number[] | null } | null;
    teams: SequenceTeam[];
};

const props = withDefaults(
    defineProps<{
        state?: RoyalSequenceState | null;
        position?: number;
        rounds?: number;
        isStaff?: boolean;
        disabled?: boolean;
        demo?: boolean;
        demoRound?: number;
        teamLabel?: (team: { id: number; name: string }) => string;
    }>(),
    { state: null, position: 1, rounds: 3, isStaff: false, disabled: false, demo: false, demoRound: 1, teamLabel: undefined },
);
const emit = defineEmits<{ submit: [sequence: string[]]; expired: []; demoResult: [result: { player: number; bot: number }] }>();

const COLORS: Record<string, { label: string; color: string }> = {
    red: { label: 'Rouge', color: '#ef4444' },
    blue: { label: 'Bleu', color: '#3b82f6' },
    green: { label: 'Vert', color: '#22c55e' },
    yellow: { label: 'Jaune', color: '#facc15' },
    purple: { label: 'Violet', color: '#a855f7' },
    orange: { label: 'Orange', color: '#f97316' },
    pink: { label: 'Rose', color: '#ec4899' },
    cyan: { label: 'Turquoise', color: '#06b6d4' },
};
const OBJECTS: Record<string, { label: string; icon: Component }> = {
    crown: { label: 'Couronne', icon: Crown },
    key: { label: 'Clé', icon: Key },
    gem: { label: 'Diamant', icon: Gem },
    ball: { label: 'Ballon', icon: Volleyball },
    car: { label: 'Voiture', icon: Car },
    book: { label: 'Livre', icon: BookOpen },
    star: { label: 'Étoile', icon: Star },
    heart: { label: 'Cœur', icon: Heart },
};
const DEMO_ROUNDS = [
    { length: 3, display_ms: 2000, answer_seconds: 20, mode: 'colors' },
    { length: 4, display_ms: 1500, answer_seconds: 25, mode: 'objects' },
    { length: 5, display_ms: 1200, answer_seconds: 30, mode: 'mixed' },
];

type Timeline = {
    length: number;
    displayMs: number;
    answerSeconds: number;
    palette: string[];
    countdownEndsAt: number;
    displayEndsAt: number;
    answerEndsAt: number;
};

const now = ref(Date.now());
const clockOffset = ref(0);
const memorized = ref<string[] | null>(null);
const picks = ref<(string | null)[]>([]);
const demoTimeline = ref<Timeline | null>(null);
const demoSubmitted = ref<string[] | null>(null);
// Test mode: three rounds in a row against the computer, which also tries to remember each sequence.
const match = ref({ round: 0, player: 0, bot: 0, botRound: null as number | null, settled: false });
const notifiedEnd = ref(false);
let frame = 0;

const serverNow = computed(() => now.value + clockOffset.value);
const timeline = computed<Timeline | null>(() => {
    if (props.demo) return demoTimeline.value;
    const round = props.state?.round;
    if (!round) return null;
    return {
        length: round.length,
        displayMs: round.display_ms,
        answerSeconds: round.answer_seconds,
        palette: round.palette,
        countdownEndsAt: Date.parse(round.countdown_ends_at),
        displayEndsAt: Date.parse(round.display_ends_at),
        answerEndsAt: Date.parse(round.answer_ends_at),
    };
});
const submitted = computed(() => (props.demo ? demoSubmitted.value : (props.state?.team_answer?.sequence ?? null)));
const revealed = computed(() =>
    props.demo
        ? Boolean(demoSubmitted.value) || (timeline.value !== null && serverNow.value >= timeline.value.answerEndsAt)
        : Boolean(props.state?.revealed),
);
const phase = computed<'idle' | 'countdown' | 'display' | 'answer' | 'reveal'>(() => {
    const line = timeline.value;
    if (!line) return 'idle';
    if (revealed.value) return 'reveal';
    if (serverNow.value < line.countdownEndsAt) return 'countdown';
    if (serverNow.value < line.displayEndsAt) return 'display';
    return 'answer';
});
const countdown = computed(() => (timeline.value ? Math.max(1, Math.ceil((timeline.value.countdownEndsAt - serverNow.value) / 1000)) : 0));
const displayIndex = computed(() => (timeline.value ? Math.floor((serverNow.value - timeline.value.countdownEndsAt) / timeline.value.displayMs) : 0));
// A short blank at the end of each slot makes two identical elements in a row visible.
const displayGap = computed(() =>
    timeline.value ? (serverNow.value - timeline.value.countdownEndsAt) % timeline.value.displayMs > timeline.value.displayMs * 0.85 : false,
);
const currentItem = computed(() => memorized.value?.[displayIndex.value] ?? null);
const answerRemaining = computed(() => (timeline.value ? Math.max(0, Math.ceil((timeline.value.answerEndsAt - serverNow.value) / 1000)) : 0));
const eligible = computed(() => props.demo || (props.state?.eligible ?? true));
const canAnswer = computed(() => phase.value === 'answer' && eligible.value && !props.isStaff && !submitted.value && !props.disabled);
const complete = computed(() => picks.value.length > 0 && picks.value.every(Boolean));
const correctPositions = computed<number[]>(() => {
    if (props.demo) return (demoSubmitted.value ?? []).flatMap((item, index) => (item === memorized.value?.[index] ? [index] : []));
    return props.state?.team_answer?.correct_positions ?? [];
});
const label = (team: { id: number; name: string }) => props.teamLabel?.(team) ?? team.name;
const itemLabel = (id: string) => COLORS[id]?.label ?? OBJECTS[id]?.label ?? id;

const resetPicks = () => {
    picks.value = Array.from({ length: timeline.value?.length ?? 0 }, () => null);
};
const pick = (id: string) => {
    if (!canAnswer.value) return;
    const index = picks.value.indexOf(null);
    if (index >= 0) picks.value[index] = id;
};
const unpick = (index: number) => {
    if (canAnswer.value) picks.value[index] = null;
};
const submit = () => {
    if (!canAnswer.value || !complete.value) return;
    const sequence = picks.value as string[];
    if (props.demo) demoSubmitted.value = [...sequence];
    else emit('submit', [...sequence]);
};
const demoOver = computed(() => props.demo && match.value.round >= DEMO_ROUNDS.length && match.value.settled);
const settleDemoRound = () => {
    if (!props.demo || match.value.settled || !demoTimeline.value) return;
    const length = demoTimeline.value.length;
    // The computer forgets more elements as the sequence gets longer.
    const botCorrect = Math.max(0, length - Math.floor(Math.random() * (match.value.round + 1)));
    match.value.botRound = botCorrect;
    match.value.player += correctPositions.value.length * 100;
    match.value.bot += botCorrect * 100;
    match.value.settled = true;
    if (match.value.round >= DEMO_ROUNDS.length) emit('demoResult', { player: match.value.player, bot: match.value.bot });
};
const startDemo = () => {
    if (demoOver.value) Object.assign(match.value, { round: 0, player: 0, bot: 0 });
    match.value.round++;
    match.value.settled = false;
    match.value.botRound = null;
    const settings = DEMO_ROUNDS[match.value.round - 1];
    const palette =
        settings.mode === 'colors'
            ? Object.keys(COLORS)
            : settings.mode === 'objects'
              ? Object.keys(OBJECTS)
              : [...Object.keys(COLORS), ...Object.keys(OBJECTS)];
    const sequence: string[] = [];
    while (sequence.length < settings.length) {
        const candidate = palette[Math.floor(Math.random() * palette.length)];
        if (candidate !== sequence.at(-1) && (settings.mode === 'mixed' || !sequence.includes(candidate))) sequence.push(candidate);
    }
    const start = Date.now();
    memorized.value = sequence;
    demoSubmitted.value = null;
    demoTimeline.value = {
        length: settings.length,
        displayMs: settings.display_ms,
        answerSeconds: settings.answer_seconds,
        palette,
        countdownEndsAt: start + 3000,
        displayEndsAt: start + 3000 + settings.length * settings.display_ms,
        answerEndsAt: start + 3000 + settings.length * settings.display_ms + settings.answer_seconds * 1000,
    };
    resetPicks();
};

const tick = () => {
    now.value = Date.now();
    if (props.demo && phase.value === 'reveal') settleDemoRound();
    frame = requestAnimationFrame(tick);
};

watch(
    () => props.state?.server_now,
    (value) => {
        if (value) clockOffset.value = Date.parse(value) - Date.now();
    },
    { immediate: true },
);
// The server stops sending the sequence once it has been shown: keep the copy received during the display.
watch(
    () => props.state?.sequence,
    (sequence) => {
        if (sequence) memorized.value = [...sequence];
    },
    { immediate: true },
);
watch(
    () => props.state?.round?.countdown_ends_at,
    (value, previous) => {
        if (value !== previous) {
            if (!props.state?.sequence) memorized.value = null;
            notifiedEnd.value = false;
            resetPicks();
        }
    },
    { immediate: true },
);
watch(answerRemaining, (value) => {
    if (!props.demo && value === 0 && phase.value === 'answer' && !notifiedEnd.value) {
        notifiedEnd.value = true;
        emit('expired');
    }
});

onMounted(() => (frame = requestAnimationFrame(tick)));
onBeforeUnmount(() => cancelAnimationFrame(frame));
</script>

<template>
    <div class="space-y-4">
        <div class="sequence-panel rounded-3xl border border-violet-300/25 p-4 sm:p-5">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <small class="text-[0.7rem] font-black uppercase tracking-widest text-amber-200">Défi de mémoire</small>
                    <strong class="block">
                        {{
                            state?.tie_break
                                ? 'Manche de départage'
                                : `Manche ${demo ? Math.max(1, match.round) : position} / ${demo ? DEMO_ROUNDS.length : rounds}`
                        }}
                        <span v-if="timeline" class="text-violet-100/55">· {{ timeline.length }} éléments</span>
                    </strong>
                </div>
                <span
                    v-if="phase === 'answer'"
                    class="flex items-center gap-1.5 font-black tabular-nums"
                    :class="answerRemaining <= 10 ? 'text-rose-300' : 'text-amber-300'"
                >
                    <Clock3 class="h-4 w-4" /> {{ answerRemaining }} s
                </span>
                <span v-else-if="phase === 'display'" class="flex items-center gap-1.5 text-sm font-bold text-violet-100/70">
                    <Eye class="h-4 w-4" /> {{ Math.min(displayIndex + 1, timeline?.length ?? 0) }} / {{ timeline?.length }}
                </span>
            </div>

            <div class="stage mt-4">
                <template v-if="!eligible">
                    <ShieldCheck class="h-12 w-12 text-violet-200/50" />
                    <strong class="mt-3 text-xl">Manche de départage</strong>
                    <small>Votre équipe observe les équipes à égalité.</small>
                </template>
                <template v-else-if="phase === 'idle'">
                    <Sparkles class="h-12 w-12 text-amber-300" />
                    <strong class="mt-3 text-xl">Prêt à mémoriser ?</strong>
                    <small>Les éléments vont apparaître un par un.</small>
                </template>
                <template v-else-if="phase === 'countdown'">
                    <span class="text-8xl font-black text-amber-300">{{ countdown }}</span>
                    <small class="mt-2">Observez bien…</small>
                </template>
                <template v-else-if="phase === 'display'">
                    <div v-if="currentItem && !displayGap" :key="displayIndex" class="item-pop">
                        <span v-if="COLORS[currentItem]" class="color-disc" :style="{ backgroundColor: COLORS[currentItem].color }" />
                        <span v-else-if="OBJECTS[currentItem]" class="object-disc"
                            ><component :is="OBJECTS[currentItem].icon" class="h-20 w-20"
                        /></span>
                        <strong class="mt-3 block text-lg">{{ itemLabel(currentItem) }}</strong>
                    </div>
                    <div v-else-if="!memorized" class="text-center">
                        <strong>Séquence en cours…</strong>
                        <small class="block">Rechargez au début de la prochaine manche.</small>
                    </div>
                </template>
                <template v-else-if="phase === 'answer' && submitted">
                    <CheckCircle2 class="h-12 w-12 text-emerald-300" />
                    <strong class="mt-3 text-xl text-emerald-200">Séquence validée</strong>
                    <small>{{ state?.team_answer?.nickname ? `par ${state.team_answer.nickname} · ` : '' }}en attente des autres équipes…</small>
                </template>
                <template v-else-if="phase === 'answer'">
                    <strong class="text-lg">{{ isStaff ? 'Les équipes reconstituent la séquence…' : 'À vous ! Reconstituez la séquence.' }}</strong>
                    <small>{{
                        isStaff ? 'Le chronomètre de réponse est lancé.' : 'Touchez les éléments dans l’ordre ; touchez une case pour la vider.'
                    }}</small>
                </template>
                <template v-else>
                    <Trophy class="h-10 w-10 text-amber-300" />
                    <strong class="mt-2 text-xl">Bonne combinaison</strong>
                </template>
            </div>

            <!-- Answer slots / reveal comparison -->
            <div v-if="(phase === 'answer' && !submitted && !isStaff && eligible) || phase === 'reveal'" class="mt-4 space-y-3">
                <div v-if="phase === 'reveal' && memorized" class="slot-row">
                    <span v-for="(item, index) in memorized" :key="`secret-${index}`" class="slot slot--secret">
                        <span v-if="COLORS[item]" class="slot-color" :style="{ backgroundColor: COLORS[item].color }" />
                        <component :is="OBJECTS[item].icon" v-else-if="OBJECTS[item]" class="h-6 w-6" />
                    </span>
                </div>
                <div v-if="phase === 'answer' || submitted" class="slot-row">
                    <button
                        v-for="(item, index) in phase === 'reveal' ? (submitted ?? []) : picks"
                        :key="`pick-${index}`"
                        type="button"
                        class="slot"
                        :class="{
                            'slot--good': phase === 'reveal' && correctPositions.includes(index),
                            'slot--bad': phase === 'reveal' && !correctPositions.includes(index),
                        }"
                        :aria-label="item ? itemLabel(item) : `Case ${index + 1} vide`"
                        @click="unpick(index)"
                    >
                        <template v-if="item">
                            <span v-if="COLORS[item]" class="slot-color" :style="{ backgroundColor: COLORS[item].color }" />
                            <component :is="OBJECTS[item].icon" v-else-if="OBJECTS[item]" class="h-6 w-6" />
                        </template>
                        <small v-else class="text-violet-100/35">{{ index + 1 }}</small>
                    </button>
                </div>
                <p v-if="phase === 'reveal' && submitted" class="text-center font-black text-amber-200">
                    {{ correctPositions.length }} / {{ memorized?.length ?? submitted.length }} positions exactes ·
                    {{ correctPositions.length * 100 }} points
                </p>
                <p v-else-if="phase === 'reveal' && !isStaff && eligible" class="text-center text-sm text-rose-200">
                    Aucune séquence validée par votre équipe.
                </p>
            </div>

            <div v-if="canAnswer && timeline" class="mt-4">
                <div class="grid grid-cols-4 gap-2 sm:grid-cols-8">
                    <button
                        v-for="id in timeline.palette"
                        :key="id"
                        type="button"
                        class="palette-button"
                        :aria-label="itemLabel(id)"
                        @click="pick(id)"
                    >
                        <span v-if="COLORS[id]" class="slot-color h-8 w-8" :style="{ backgroundColor: COLORS[id].color }" />
                        <component :is="OBJECTS[id].icon" v-else-if="OBJECTS[id]" class="h-7 w-7 text-amber-200" />
                        <small>{{ itemLabel(id) }}</small>
                    </button>
                </div>
                <div class="mt-3 flex gap-2">
                    <button type="button" class="royal-button royal-button--ghost" @click="resetPicks"><RotateCcw class="h-4 w-4" /> Effacer</button>
                    <button type="button" class="royal-button royal-button--gold flex-1" :disabled="!complete" @click="submit">
                        Valider l’ordre
                    </button>
                </div>
                <p class="mt-2 text-center text-xs text-violet-100/45">Une seule réponse par équipe : la première validation compte.</p>
            </div>
        </div>

        <div v-if="demo" class="space-y-2">
            <div v-if="match.settled" class="rounded-2xl border border-amber-300/25 bg-amber-300/10 p-3 text-center">
                <strong class="block text-amber-100"> Ordinateur : {{ match.botRound }} / {{ timeline?.length }} positions exactes </strong>
                <small class="text-violet-100/60">Total : vous {{ match.player }} pts – ordinateur {{ match.bot }} pts</small>
                <p v-if="demoOver" class="mt-2 text-lg font-black">
                    {{ match.player > match.bot ? 'Victoire !' : match.player < match.bot ? 'L’ordinateur gagne' : 'Égalité' }}
                </p>
            </div>
            <button v-if="!match.round || match.settled" type="button" class="royal-button royal-button--gold w-full" @click="startDemo">
                {{
                    !match.round
                        ? 'Commencer la manche 1 contre l’ordinateur'
                        : demoOver
                          ? 'Rejouer les 3 manches'
                          : `Manche suivante (${match.round + 1}/${DEMO_ROUNDS.length})`
                }}
            </button>
            <p class="text-center text-xs text-violet-100/50">Mode test : dans le jeu réel, la séquence est tirée et chronométrée par le serveur.</p>
        </div>

        <div v-if="!demo && state" class="rounded-3xl border border-white/10 bg-black/20 p-4">
            <p class="flex items-center gap-2 text-sm font-black uppercase tracking-[0.18em] text-amber-200">
                <Trophy class="h-4 w-4" /> Progression des équipes
            </p>
            <div class="mt-3 space-y-1.5">
                <div
                    v-for="(entry, index) in [...state.teams].sort(
                        (left, right) =>
                            right.total_correct - left.total_correct || right.perfect - left.perfect || left.total_time_ms - right.total_time_ms,
                    )"
                    :key="entry.team.id"
                    class="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-xl bg-white/5 px-3 py-2 text-sm"
                    :class="{ 'opacity-50': !entry.playing }"
                >
                    <b class="w-5 text-amber-200">{{ index + 1 }}</b>
                    <span class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: entry.team.color }" />
                    <strong class="min-w-0 flex-1 truncate">{{ label(entry.team) }}</strong>
                    <span v-if="state.revealed && entry.round_correct !== null" class="text-amber-100">+{{ entry.round_correct }} pos.</span>
                    <CheckCircle2 v-else-if="entry.answered" class="h-4 w-4 text-emerald-300" />
                    <XCircle v-else-if="state.revealed && entry.playing" class="h-4 w-4 text-rose-300/70" />
                    <small class="basis-full pl-7 text-violet-100/55 sm:basis-auto sm:pl-0"
                        >{{ entry.total_correct }} pos. · {{ entry.perfect }} parfaite(s) · {{ (entry.total_time_ms / 1000).toFixed(1) }} s</small
                    >
                </div>
            </div>
            <p class="mt-3 text-xs text-violet-100/45">Classement : positions exactes, séquences parfaites, puis temps cumulé.</p>
        </div>
    </div>
</template>

<style scoped>
.sequence-panel {
    background: linear-gradient(180deg, rgba(76, 29, 149, 0.35), rgba(30, 12, 60, 0.85));
}
.stage {
    display: flex;
    min-height: 15rem;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.25rem;
    border-radius: 1.5rem;
    background: #1a1030;
    padding: 1.5rem;
    text-align: center;
}
.stage small {
    color: rgba(237, 233, 254, 0.6);
}
.item-pop {
    animation: pop 0.25s ease-out;
}
.color-disc {
    display: block;
    width: 8.5rem;
    height: 8.5rem;
    border: 4px solid rgba(255, 255, 255, 0.85);
    border-radius: 999px;
    box-shadow: 0 0 40px rgba(255, 255, 255, 0.2);
}
.object-disc {
    display: grid;
    width: 8.5rem;
    height: 8.5rem;
    place-items: center;
    border: 3px solid #fcd34d;
    border-radius: 1.75rem;
    background: radial-gradient(circle at 35% 25%, rgba(253, 230, 138, 0.35), rgba(91, 33, 182, 0.7));
    color: #fde68a;
}
.slot-row {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 0.4rem;
}
.slot {
    display: grid;
    width: 2.75rem;
    height: 2.75rem;
    place-items: center;
    border: 1px dashed rgba(252, 211, 77, 0.45);
    border-radius: 0.75rem;
    background: rgba(91, 33, 182, 0.3);
    color: #fde68a;
}
.slot--secret {
    border-style: solid;
    border-color: #fcd34d;
}
.slot--good {
    border: 2px solid #6ee7b7;
    background: rgba(16, 185, 129, 0.2);
}
.slot--bad {
    border: 2px solid #fda4af;
    background: rgba(244, 63, 94, 0.15);
}
.slot-color {
    display: block;
    width: 1.6rem;
    height: 1.6rem;
    border-radius: 999px;
    border: 2px solid rgba(255, 255, 255, 0.8);
}
.palette-button {
    display: grid;
    place-items: center;
    gap: 0.2rem;
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 0.9rem;
    background: rgba(255, 255, 255, 0.05);
    padding: 0.5rem 0.25rem;
    font-size: 0.7rem;
    color: rgba(237, 233, 254, 0.75);
    touch-action: manipulation;
}
.palette-button:active {
    transform: scale(0.95);
}
@keyframes pop {
    from {
        transform: scale(0.7);
        opacity: 0;
    }
}
</style>
