<script setup lang="ts">
import { AlertTriangle, Crown, RotateCcw, ShieldCheck, Trophy, Zap } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

export type ReflexTeam = { id: number; name: string; color: string };
export type ReflexResult = {
    participant: { id: number; nickname: string; avatar?: string | null; team_id: number } | null;
    team_id: number;
    false_start: boolean;
    reaction_ms: number | null;
    rank: number | null;
    points: number;
};
export type ReflexConfig = { rounds: number; first_points: number; second_points: number; false_start_penalty: number };
export type RoyalReflexState = {
    server_now: string;
    countdown_ends_at: string | null;
    signal_at: string | null;
    window_seconds: number;
    config: ReflexConfig;
    tie_break: boolean;
    eligible: boolean;
    eligible_team_ids: number[];
    own: ReflexResult | null;
    results: ReflexResult[];
    teams: { team: ReflexTeam; points: number; false_starts: number }[];
    false_start_log: { round: number; nickname: string | null; team_id: number }[];
    history: {
        position: number;
        fastest_nickname: string | null;
        fastest_team_id: number | null;
        reaction_ms: number | null;
        false_starts: number;
    }[];
};

const props = withDefaults(
    defineProps<{
        state?: RoyalReflexState | null;
        round?: number;
        rounds?: number;
        viewerTeamId?: number | null;
        isStaff?: boolean;
        disabled?: boolean;
        demo?: boolean;
        teamLabel?: (team: { id: number; name: string }) => string;
    }>(),
    { state: null, round: 1, rounds: 5, viewerTeamId: null, isStaff: false, disabled: false, demo: false, teamLabel: undefined },
);
const emit = defineEmits<{
    press: [payload: { early: boolean; reaction_ms: number | null }];
    demoResult: [result: { player: number; bot: number }];
}>();

type Phase = 'idle' | 'countdown' | 'waiting' | 'signal' | 'closed';

const clockOffset = ref(0);
const now = ref(Date.now());
const goldShownAt = ref<number | null>(null);
const localPress = ref<{ early: boolean; reaction_ms: number | null } | null>(null);
const DEMO_ROUNDS = 5;
// Test mode: 5 rounds against the computer, which also reacts to the signal (and sometimes jumps the gun).
const practice = ref({
    round: 0,
    countdownEndsAt: 0,
    signalAt: 0,
    score: 0,
    falseStarts: 0,
    best: null as number | null,
    botScore: 0,
    botReaction: null as number | null,
    botFalseStart: false,
    settled: false,
    outcome: '',
});
let frame = 0;

const serverNow = () => now.value + clockOffset.value;
const countdownEndsAt = computed(() =>
    props.demo ? practice.value.countdownEndsAt : props.state?.countdown_ends_at ? Date.parse(props.state.countdown_ends_at) : null,
);
const signalAt = computed(() => (props.demo ? practice.value.signalAt : props.state?.signal_at ? Date.parse(props.state.signal_at) : null));
const windowMs = computed(() => (props.state?.window_seconds ?? 5) * 1000);
const phase = computed<Phase>(() => {
    if (countdownEndsAt.value === null || signalAt.value === null || (props.demo && !practice.value.signalAt)) return 'idle';
    const current = serverNow();
    if (current < countdownEndsAt.value) return 'countdown';
    if (current < signalAt.value) return 'waiting';
    if (current < signalAt.value + windowMs.value) return 'signal';
    return 'closed';
});
const countdown = computed(() => (countdownEndsAt.value === null ? 0 : Math.max(1, Math.ceil((countdownEndsAt.value - serverNow()) / 1000))));
const own = computed(() =>
    props.demo
        ? localPress.value
            ? { false_start: localPress.value.early, reaction_ms: localPress.value.reaction_ms, rank: localPress.value.early ? null : 1, points: 0 }
            : null
        : (props.state?.own ??
          (localPress.value ? { false_start: localPress.value.early, reaction_ms: localPress.value.reaction_ms, rank: null, points: 0 } : null)),
);
const eligible = computed(() => props.demo || (props.state?.eligible ?? true));
const canPress = computed(() => !props.isStaff && eligible.value && !own.value && !props.disabled && ['waiting', 'signal'].includes(phase.value));
const config = computed<ReflexConfig>(() => props.state?.config ?? { rounds: 5, first_points: 100, second_points: 50, false_start_penalty: 100 });
const ownTeam = computed(() => props.state?.teams.find((entry) => entry.team.id === props.viewerTeamId) ?? null);
const fastest = computed(() => props.state?.results.find((entry) => entry.rank === 1) ?? null);
const label = (team: { id: number; name: string } | undefined | null) => (team ? (props.teamLabel?.(team) ?? team.name) : '—');
const teamById = (id: number | null | undefined) => props.state?.teams.find((entry) => entry.team.id === id)?.team;

const press = () => {
    if (!canPress.value) return;
    const early = phase.value !== 'signal';
    const reaction = early || goldShownAt.value === null ? null : Math.max(0, Math.round(performance.now() - goldShownAt.value));
    localPress.value = { early, reaction_ms: reaction };
    if ('vibrate' in navigator) navigator.vibrate?.(early ? [80, 40, 80] : 40);
    if (props.demo) {
        if (early) practice.value.falseStarts++;
        else practice.value.best = practice.value.best === null ? reaction : Math.min(practice.value.best, reaction ?? Infinity);
        settleDemoRound();
        return;
    }
    emit('press', { early, reaction_ms: reaction });
};

const demoOver = computed(() => props.demo && practice.value.round >= DEMO_ROUNDS && practice.value.settled);
const displayRound = computed(() => (props.demo ? Math.max(1, practice.value.round) : props.round));
const displayRounds = computed(() => (props.demo ? DEMO_ROUNDS : props.rounds));

// Same scoring as a real round: first valid click +100, second +50, false start −100.
const settleDemoRound = () => {
    if (!props.demo || practice.value.settled || !practice.value.signalAt) return;
    const player = localPress.value;
    const { first_points: first, second_points: second, false_start_penalty: penalty } = config.value;
    const botValid = !practice.value.botFalseStart;
    const playerValid = Boolean(player && !player.early);
    let outcome: string;
    if (player?.early) practice.value.score -= penalty;
    if (!botValid) practice.value.botScore -= penalty;
    if (playerValid && botValid) {
        const playerFirst = (player!.reaction_ms ?? Infinity) <= (practice.value.botReaction ?? Infinity);
        practice.value.score += playerFirst ? first : second;
        practice.value.botScore += playerFirst ? second : first;
        outcome = playerFirst ? 'Vous êtes le plus rapide !' : 'L’ordinateur a été plus rapide.';
    } else if (playerValid) {
        practice.value.score += first;
        outcome = 'L’ordinateur a fait un faux départ : vous marquez.';
    } else if (botValid) {
        practice.value.botScore += first;
        outcome = player?.early ? 'Faux départ : l’ordinateur marque.' : 'Trop tard : l’ordinateur marque.';
    } else {
        outcome = 'Double faux départ !';
    }
    practice.value.outcome = outcome;
    practice.value.settled = true;
    if (practice.value.round >= DEMO_ROUNDS) emit('demoResult', { player: practice.value.score, bot: practice.value.botScore });
};

const startDemo = () => {
    if (demoOver.value) {
        Object.assign(practice.value, { round: 0, score: 0, falseStarts: 0, best: null, botScore: 0 });
    }
    const start = Date.now();
    localPress.value = null;
    goldShownAt.value = null;
    practice.value.round++;
    practice.value.settled = false;
    practice.value.outcome = '';
    practice.value.botFalseStart = Math.random() < 0.08;
    practice.value.botReaction = 230 + Math.round(Math.random() * 220);
    practice.value.countdownEndsAt = start + 3000;
    practice.value.signalAt = start + 3000 + 2000 + Math.round(Math.random() * 4000);
};

const tick = () => {
    now.value = Date.now();
    if (phase.value === 'signal' && goldShownAt.value === null) goldShownAt.value = performance.now();
    if (props.demo && phase.value === 'closed') settleDemoRound();
    frame = requestAnimationFrame(tick);
};

watch(
    () => props.state?.server_now,
    (value) => {
        if (value) clockOffset.value = Date.parse(value) - Date.now();
    },
    { immediate: true },
);
watch(
    () => props.state?.signal_at,
    () => {
        localPress.value = null;
        goldShownAt.value = null;
    },
);

onMounted(() => (frame = requestAnimationFrame(tick)));
onBeforeUnmount(() => cancelAnimationFrame(frame));
</script>

<template>
    <div class="space-y-4">
        <div class="reflex-panel rounded-3xl border border-violet-300/25 p-4 sm:p-5">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <small class="text-[0.7rem] font-black uppercase tracking-widest text-violet-200/60">Score</small>
                    <strong class="block text-2xl text-amber-300"> {{ demo ? practice.score : (ownTeam?.points ?? 0) }} pts </strong>
                    <small v-if="demo" class="text-violet-100/55">Ordinateur : {{ practice.botScore }} pts</small>
                </div>
                <div class="text-center">
                    <small class="text-[0.7rem] font-black uppercase tracking-widest text-violet-200/60">
                        {{ state?.tie_break ? 'Départage' : 'Manche' }}
                    </small>
                    <strong class="block text-xl">{{ displayRound }} / {{ displayRounds }}</strong>
                </div>
                <div class="text-right">
                    <small class="text-[0.7rem] font-black uppercase tracking-widest text-violet-200/60">Faux départs</small>
                    <strong class="block text-2xl">{{ demo ? practice.falseStarts : (ownTeam?.false_starts ?? 0) }}</strong>
                </div>
            </div>

            <div
                role="button"
                tabindex="0"
                :aria-disabled="!canPress"
                class="reflex-zone mt-4"
                :class="{
                    'reflex-zone--gold': phase === 'signal' && !own,
                    'reflex-zone--false': own?.false_start,
                    'reflex-zone--valid': own && !own.false_start,
                    'cursor-pointer': canPress,
                }"
                @pointerdown.prevent="press"
                @keydown.space.prevent="press"
                @keydown.enter.prevent="press"
            >
                <template v-if="!eligible">
                    <ShieldCheck class="h-12 w-12 text-violet-200/50" />
                    <strong class="mt-3 text-xl">Départage en cours</strong>
                    <small>Votre équipe observe les équipes à égalité.</small>
                </template>
                <template v-else-if="phase === 'idle'">
                    <Zap class="h-12 w-12 text-amber-300" />
                    <strong class="mt-3 text-xl">Le Bouton Surprise</strong>
                    <small>Attendez le signal… puis cliquez !</small>
                </template>
                <template v-else-if="phase === 'countdown'">
                    <span class="text-8xl font-black text-amber-300">{{ countdown }}</span>
                    <small class="mt-2">Lancement de la manche…</small>
                </template>
                <template v-else-if="own?.false_start">
                    <AlertTriangle class="h-12 w-12 text-rose-200" />
                    <strong class="mt-3 text-2xl text-rose-100">Faux départ !</strong>
                    <small>−{{ config.false_start_penalty }} points · bouton verrouillé jusqu’à la manche suivante.</small>
                </template>
                <template v-else-if="own">
                    <Crown class="h-12 w-12 text-amber-200" />
                    <strong class="mt-3 text-3xl text-amber-100">{{ own.reaction_ms ?? '…' }} ms</strong>
                    <small>
                        {{ own.rank ? `Clic valide · ${own.rank}${own.rank === 1 ? 'er' : 'e'} pour l’instant` : 'Clic valide envoyé au serveur' }}
                    </small>
                </template>
                <template v-else-if="phase === 'waiting'">
                    <strong class="text-lg uppercase tracking-[0.2em] text-violet-100/80">Préparez-vous</strong>
                    <small>Le bouton s’illumine à un moment aléatoire.</small>
                </template>
                <template v-else-if="phase === 'signal'">
                    <strong class="text-5xl font-black text-violet-950 sm:text-6xl">CLIQUEZ !</strong>
                </template>
                <template v-else>
                    <strong class="text-xl">Trop tard</strong>
                    <small>Aucun clic enregistré pour cette manche.</small>
                </template>
            </div>
            <p v-if="isStaff" class="mt-3 text-center text-xs text-violet-100/50">Écran principal : les joueurs cliquent depuis leur appareil.</p>
        </div>

        <div v-if="demo" class="space-y-2">
            <div v-if="practice.settled" class="rounded-2xl border border-amber-300/25 bg-amber-300/10 p-3 text-center">
                <strong class="block text-amber-100">{{ practice.outcome }}</strong>
                <small class="text-violet-100/60">
                    Ordinateur : {{ practice.botFalseStart ? 'faux départ' : `${practice.botReaction} ms` }}
                    <template v-if="own?.reaction_ms"> · vous : {{ own.reaction_ms }} ms</template>
                </small>
                <p v-if="demoOver" class="mt-2 text-lg font-black">
                    Score final : vous {{ practice.score }} – ordinateur {{ practice.botScore }} ·
                    {{ practice.score > practice.botScore ? 'Victoire !' : practice.score < practice.botScore ? 'Défaite' : 'Égalité' }}
                </p>
            </div>
            <button v-if="!practice.round || practice.settled" type="button" class="royal-button royal-button--gold w-full" @click="startDemo">
                <RotateCcw v-if="demoOver" class="h-5 w-5" />
                {{
                    !practice.round
                        ? 'Lancer la manche 1 contre l’ordinateur'
                        : demoOver
                          ? 'Rejouer les 5 manches'
                          : `Manche suivante (${practice.round + 1}/${DEMO_ROUNDS})`
                }}
            </button>
            <p class="text-center text-xs text-violet-100/50">
                Mode test : cliquez sur le bouton gris pour simuler un faux départ. Le chronométrage réel est géré côté serveur.
                <template v-if="practice.best !== null"> Meilleur temps : {{ practice.best }} ms.</template>
            </p>
        </div>

        <div v-if="!demo && state" class="grid gap-4 md:grid-cols-2">
            <div class="rounded-3xl border border-amber-300/20 bg-amber-300/5 p-4">
                <p class="flex items-center gap-2 text-sm font-black uppercase tracking-[0.18em] text-amber-200">
                    <Zap class="h-4 w-4" /> Manche en cours
                </p>
                <div v-if="fastest" class="mt-3 rounded-2xl bg-black/25 p-3 text-center">
                    <small class="text-violet-100/55">Joueur le plus rapide</small>
                    <strong class="block text-xl">{{ fastest.participant?.nickname }}</strong>
                    <small class="text-amber-200">{{ label(teamById(fastest.team_id)) }} · {{ fastest.reaction_ms }} ms</small>
                </div>
                <div v-if="state.results.length" class="mt-3 space-y-1.5">
                    <div
                        v-for="entry in state.results"
                        :key="entry.participant?.id"
                        class="flex items-center gap-2 rounded-xl bg-white/5 px-3 py-2 text-sm"
                    >
                        <b class="w-6 text-amber-200">{{ entry.rank ?? '✕' }}</b>
                        <strong class="flex-1 truncate">{{ entry.participant?.nickname }}</strong>
                        <span class="text-violet-100/55">{{ entry.false_start ? 'faux départ' : `${entry.reaction_ms} ms` }}</span>
                        <b :class="entry.points < 0 ? 'text-rose-300' : entry.points > 0 ? 'text-emerald-300' : 'text-violet-100/40'">
                            {{ entry.points > 0 ? '+' : '' }}{{ entry.points }}
                        </b>
                    </div>
                </div>
                <p v-else class="mt-3 text-sm text-violet-100/45">Les résultats s’affichent après le signal.</p>
                <p class="mt-3 text-xs text-violet-100/45">
                    1er clic +{{ config.first_points }} · 2e clic +{{ config.second_points }} · faux départ −{{ config.false_start_penalty }}
                </p>
            </div>
            <div class="rounded-3xl border border-white/10 bg-black/20 p-4">
                <p class="flex items-center gap-2 text-sm font-black uppercase tracking-[0.18em] text-violet-200/70">
                    <Trophy class="h-4 w-4 text-amber-300" /> Scores des équipes
                </p>
                <div class="mt-3 space-y-1.5">
                    <div v-for="(entry, index) in state.teams" :key="entry.team.id" class="flex items-center gap-2 rounded-xl bg-white/5 px-3 py-2">
                        <b class="w-5 text-amber-200">{{ index + 1 }}</b>
                        <span class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: entry.team.color }" />
                        <strong class="flex-1 truncate text-sm">{{ label(entry.team) }}</strong>
                        <small v-if="entry.false_starts" class="text-rose-200/70">{{ entry.false_starts }} faux départ(s)</small>
                        <b class="text-amber-200">{{ entry.points }} pts</b>
                    </div>
                </div>
                <div v-if="state.history.length" class="mt-4 border-t border-white/10 pt-3">
                    <small class="font-bold uppercase tracking-widest text-violet-200/50">Manches précédentes</small>
                    <p v-for="entry in state.history" :key="entry.position" class="mt-1 text-xs text-violet-100/60">
                        M{{ entry.position }} ·
                        {{ entry.fastest_nickname ? `${entry.fastest_nickname} (${entry.reaction_ms} ms)` : 'aucun clic valide' }}
                        <template v-if="entry.false_starts"> · {{ entry.false_starts }} faux départ(s)</template>
                    </p>
                </div>
                <div v-if="isStaff && state.false_start_log.length" class="mt-4 border-t border-white/10 pt-3">
                    <small class="font-bold uppercase tracking-widest text-rose-200/70">Suivi des faux départs</small>
                    <p v-for="(entry, index) in state.false_start_log" :key="index" class="mt-1 text-xs text-violet-100/60">
                        M{{ entry.round }} · {{ entry.nickname }} · {{ label(teamById(entry.team_id)) }}
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.reflex-panel {
    background: linear-gradient(180deg, rgba(76, 29, 149, 0.35), rgba(30, 12, 60, 0.85));
}
.reflex-zone {
    display: flex;
    min-height: 16rem;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.25rem;
    border: 1px solid rgba(255, 255, 255, 0.06);
    border-radius: 1.5rem;
    background: #1a1030;
    padding: 1.5rem;
    text-align: center;
    user-select: none;
    touch-action: manipulation;
    transition:
        background 0.08s,
        box-shadow 0.08s,
        transform 0.05s;
}
.reflex-zone small {
    color: rgba(237, 233, 254, 0.6);
    font-size: 0.85rem;
}
.reflex-zone:active {
    transform: scale(0.99);
}
.reflex-zone--gold {
    border-color: #fde68a;
    background: radial-gradient(circle at 50% 35%, #fef3c7, #fbbf24 45%, #b45309);
    box-shadow:
        0 0 0 10px rgba(251, 191, 36, 0.15),
        0 20px 60px rgba(245, 158, 11, 0.45);
    animation: gold-in 0.12s ease-out;
}
.reflex-zone--false {
    border-color: rgba(253, 164, 175, 0.5);
    background: rgba(136, 19, 55, 0.45);
    animation: shake 0.4s;
}
.reflex-zone--valid {
    border-color: rgba(252, 211, 77, 0.6);
    background: linear-gradient(160deg, rgba(120, 53, 15, 0.6), rgba(46, 16, 101, 0.8));
}
@keyframes gold-in {
    from {
        transform: scale(0.97);
    }
}
@keyframes shake {
    25%,
    75% {
        transform: translateX(-6px);
    }
    50% {
        transform: translateX(6px);
    }
}
</style>
