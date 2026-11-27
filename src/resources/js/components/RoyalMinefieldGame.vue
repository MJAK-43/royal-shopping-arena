<script setup lang="ts">
import { Bomb, Clock3, Crown, Flag, RotateCcw, Swords, Trophy } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

export type MinefieldTeam = { id: number; name: string; color: string };
export type MinefieldCell = {
    type: 'bomb' | 'points';
    value: number;
    team_id: number;
    nickname: string | null;
    automatic: boolean;
    turn: number;
    points_after: number;
};
export type RoyalMinefieldState = {
    server_now: string;
    config: { values: number[]; turn_seconds: number; order: number[] } | null;
    turn_ends_at: string | null;
    board: {
        kind: 'main' | 'tiebreak';
        cell_count: number;
        bomb_count: number;
        revealed: Record<string, MinefieldCell>;
        order: number[];
        points: Record<string, number>;
        finished: boolean;
    } | null;
    active_team_id: number | null;
    can_pick: boolean;
    is_captain: boolean;
    main_points: Record<string, number> | null;
    teams: { team: MinefieldTeam; points: number; cells: number; bombs: number }[];
};

const props = withDefaults(
    defineProps<{
        state?: RoyalMinefieldState | null;
        viewerTeamId?: number | null;
        isStaff?: boolean;
        disabled?: boolean;
        demo?: boolean;
        teamLabel?: (team: { id: number; name: string }) => string;
    }>(),
    { state: null, viewerTeamId: null, isStaff: false, disabled: false, demo: false, teamLabel: undefined },
);
const emit = defineEmits<{ pick: [cell: number]; expired: []; demoResult: [result: { player: number; bot: number }] }>();

const DEMO_TEAMS: MinefieldTeam[] = [
    { id: 1, name: 'Rouge', color: '#fb7185' },
    { id: 2, name: 'Bleue', color: '#60a5fa' },
    { id: 3, name: 'Verte', color: '#4ade80' },
    { id: 4, name: 'Jaune', color: '#facc15' },
];
const VALUES = [50, 100, 150, 200, 250, 300, 500];

const now = ref(Date.now());
const clockOffset = ref(0);
const lastOpened = ref<string | null>(null);
const pending = ref(false);
const demoCells = ref<{ type: 'bomb' | 'points'; value: number }[]>([]);
const demoRevealed = ref<Record<string, MinefieldCell>>({});
const demoPoints = ref<Record<string, number>>({});
const demoTurn = ref(0);
let timer: ReturnType<typeof setInterval> | undefined;

const board = computed(() => {
    if (!props.demo) return props.state?.board ?? null;
    if (!demoCells.value.length) return null;
    return {
        kind: 'main' as const,
        cell_count: demoCells.value.length,
        bomb_count: demoCells.value.filter((cell) => cell.type === 'bomb').length,
        revealed: demoRevealed.value,
        order: DEMO_TEAMS.map((team) => team.id),
        points: demoPoints.value,
        finished: Object.keys(demoRevealed.value).length === demoCells.value.length,
    };
});
const teams = computed<MinefieldTeam[]>(() => (props.demo ? DEMO_TEAMS : (props.state?.teams ?? []).map((entry) => entry.team)));
const teamById = (id: number | null | undefined) => teams.value.find((team) => team.id === id);
const label = (team: { id: number; name: string } | undefined) => (team ? (props.teamLabel?.(team) ?? team.name) : '—');
const activeTeamId = computed(() => {
    if (!props.demo) return props.state?.active_team_id ?? null;
    return board.value && !board.value.finished ? DEMO_TEAMS[demoTurn.value % DEMO_TEAMS.length].id : null;
});
// Test mode: the admin plays the Red team; the three other teams are played by the computer.
const PLAYER_TEAM_ID = 1;
const canPick = computed(
    () =>
        (props.demo ? Boolean(board.value && !board.value.finished && activeTeamId.value === PLAYER_TEAM_ID) : Boolean(props.state?.can_pick)) &&
        !props.disabled &&
        !pending.value,
);
const turnRemaining = computed(() => {
    if (props.demo || !props.state?.turn_ends_at) return null;
    return Math.max(0, Math.ceil((Date.parse(props.state.turn_ends_at) - (now.value + clockOffset.value)) / 1000));
});
const bombsFound = computed(() => Object.values(board.value?.revealed ?? {}).filter((cell) => cell.type === 'bomb').length);
const columns = computed(() => {
    const count = board.value?.cell_count ?? 16;
    return count <= 8 ? 4 : count <= 16 ? 4 : count <= 24 ? 6 : 7;
});
const scoreboard = computed(() => {
    const points = board.value?.points ?? {};
    const order = board.value?.order ?? [];
    return teams.value
        .filter((team) => order.includes(team.id))
        .map((team) => ({ team, points: points[String(team.id)] ?? 0 }))
        .sort((left, right) => right.points - left.points);
});
const ranking = computed(() => (props.demo ? null : board.value?.kind === 'tiebreak' ? (props.state?.teams ?? []) : null));

const open = (index: number, byComputer = false) => {
    if ((!canPick.value && !byComputer) || board.value?.revealed[String(index)]) return;
    if (props.demo) {
        const teamId = activeTeamId.value as number;
        const cell = demoCells.value[index];
        const key = String(teamId);
        demoPoints.value[key] = cell.type === 'bomb' ? 0 : (demoPoints.value[key] ?? 0) + cell.value;
        demoRevealed.value[String(index)] = {
            ...cell,
            team_id: teamId,
            nickname: null,
            automatic: false,
            turn: demoTurn.value + 1,
            points_after: demoPoints.value[key],
        };
        demoTurn.value++;
        lastOpened.value = String(index);
        if (board.value?.finished) {
            const others = DEMO_TEAMS.filter((team) => team.id !== PLAYER_TEAM_ID).map((team) => demoPoints.value[String(team.id)] ?? 0);
            emit('demoResult', { player: demoPoints.value[String(PLAYER_TEAM_ID)] ?? 0, bot: Math.max(...others) });
        }
        return;
    }
    pending.value = true;
    emit('pick', index);
};
const startDemo = () => {
    const cells: { type: 'bomb' | 'points'; value: number }[] = Array.from({ length: DEMO_TEAMS.length - 1 }, () => ({ type: 'bomb', value: 0 }));
    while (cells.length < DEMO_TEAMS.length * 4) cells.push({ type: 'points', value: VALUES[Math.floor(Math.random() * VALUES.length)] });
    cells.sort(() => Math.random() - 0.5);
    demoCells.value = cells;
    demoRevealed.value = {};
    demoPoints.value = Object.fromEntries(DEMO_TEAMS.map((team) => [String(team.id), 0]));
    demoTurn.value = 0;
    lastOpened.value = null;
};

watch(
    () => props.state?.server_now,
    (value) => {
        if (value) clockOffset.value = Date.parse(value) - Date.now();
        pending.value = false;
    },
    { immediate: true },
);
watch(
    () => Object.keys(props.state?.board?.revealed ?? {}),
    (keys, previous) => {
        const added = keys.find((key) => !(previous ?? []).includes(key));
        if (added) lastOpened.value = added;
    },
);
// The computer teams think for a moment, then open a random hidden cell.
let computerTimer: ReturnType<typeof setTimeout> | undefined;
watch([activeTeamId, () => Object.keys(demoRevealed.value).length], ([teamId]) => {
    if (!props.demo || !board.value || board.value.finished || teamId === PLAYER_TEAM_ID || teamId === null) return;
    clearTimeout(computerTimer);
    computerTimer = setTimeout(() => {
        const hidden = demoCells.value.map((_, index) => index).filter((index) => !demoRevealed.value[String(index)]);
        if (hidden.length) open(hidden[Math.floor(Math.random() * hidden.length)], true);
    }, 900);
});
watch(turnRemaining, (value, previous) => {
    if (value === 0 && previous !== 0) emit('expired');
});

onMounted(() => (timer = setInterval(() => (now.value = Date.now()), 250)));
onBeforeUnmount(() => {
    if (timer) clearInterval(timer);
    clearTimeout(computerTimer);
});
</script>

<template>
    <div class="space-y-4">
        <div class="mine-panel rounded-3xl border border-violet-300/25 p-4 sm:p-5">
            <div class="grid grid-cols-3 items-center gap-3">
                <div>
                    <small class="text-[0.7rem] font-black uppercase tracking-widest text-violet-200/60">Équipes</small>
                    <strong class="block text-xl">{{ board?.order.length ?? teams.length }}</strong>
                </div>
                <div class="text-center">
                    <small class="text-[0.7rem] font-black uppercase tracking-widest text-violet-200/60">
                        {{ board?.kind === 'tiebreak' ? 'Départage' : 'Bombes cachées' }}
                    </small>
                    <strong class="block text-xl">💣 {{ (board?.bomb_count ?? 0) - bombsFound }}</strong>
                </div>
                <div class="text-right">
                    <small class="text-[0.7rem] font-black uppercase tracking-widest text-violet-200/60">Cases restantes</small>
                    <strong class="block text-xl">{{ (board?.cell_count ?? 0) - Object.keys(board?.revealed ?? {}).length }}</strong>
                </div>
            </div>

            <div v-if="board && !board.finished" class="turn-banner mt-4" :style="{ borderColor: teamById(activeTeamId)?.color }">
                <Flag class="h-5 w-5" :style="{ color: teamById(activeTeamId)?.color }" />
                <strong class="flex-1">
                    {{ canPick ? 'À vous de jouer : choisissez une case !' : `Au tour de l’équipe ${label(teamById(activeTeamId))}` }}
                </strong>
                <span
                    v-if="turnRemaining !== null"
                    class="flex items-center gap-1 font-black tabular-nums"
                    :class="turnRemaining <= 5 ? 'text-rose-300' : 'text-amber-300'"
                >
                    <Clock3 class="h-4 w-4" /> {{ turnRemaining }} s
                </span>
            </div>
            <p
                v-if="!demo && board && !board.finished && viewerTeamId === activeTeamId && !state?.is_captain && !isStaff"
                class="mt-2 text-center text-xs text-violet-100/55"
            >
                Le capitaine choisit la case au nom de l’équipe.
            </p>
            <div v-if="board?.finished" class="mt-4 rounded-2xl border border-amber-300/30 bg-amber-300/10 p-3 text-center font-black text-amber-100">
                <Trophy class="mr-1 inline h-5 w-5 text-amber-300" />
                {{ board.kind === 'tiebreak' ? 'Grille de départage terminée' : 'Toutes les cases sont ouvertes !' }}
            </div>
            <div
                v-if="board?.kind === 'tiebreak' && !board.finished"
                class="mt-3 flex items-center justify-center gap-2 text-sm font-bold text-fuchsia-200"
            >
                <Swords class="h-4 w-4" /> Égalité en tête : petite grille avec une seule bombe.
            </div>

            <div v-if="board" class="mt-4 grid gap-2" :style="{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }">
                <button
                    v-for="index in board.cell_count"
                    :key="index - 1"
                    type="button"
                    class="mine-cell"
                    :class="{
                        'mine-cell--bomb': board.revealed[String(index - 1)]?.type === 'bomb',
                        'mine-cell--points': board.revealed[String(index - 1)]?.type === 'points',
                        'mine-cell--fresh': lastOpened === String(index - 1),
                        'mine-cell--active': canPick && !board.revealed[String(index - 1)],
                    }"
                    :disabled="!canPick || Boolean(board.revealed[String(index - 1)])"
                    @click="open(index - 1)"
                >
                    <template v-if="board.revealed[String(index - 1)]">
                        <Bomb v-if="board.revealed[String(index - 1)].type === 'bomb'" class="h-7 w-7" />
                        <strong v-else>+{{ board.revealed[String(index - 1)].value }}</strong>
                        <span class="cell-owner" :style="{ backgroundColor: teamById(board.revealed[String(index - 1)].team_id)?.color }" />
                    </template>
                    <span v-else class="text-violet-200/40">?</span>
                </button>
            </div>
            <div v-else class="mt-4 grid min-h-48 place-items-center rounded-2xl bg-black/25 text-center">
                <div>
                    <Bomb class="mx-auto h-12 w-12 text-amber-300" />
                    <strong class="mt-2 block text-lg">Choisissez une case. Gagnez des points ou perdez tout !</strong>
                </div>
            </div>
        </div>

        <div v-if="demo" class="space-y-2">
            <button type="button" class="royal-button royal-button--gold w-full" @click="startDemo">
                <RotateCcw v-if="board" class="h-5 w-5" /> {{ board ? 'Nouvelle partie' : 'Démarrer la partie' }}
            </button>
            <p class="text-center text-xs text-violet-100/50">
                Mode test : vous jouez l’équipe Rouge contre 3 équipes jouées par l’ordinateur · 16 cases, 3 bombes, redistribuées à chaque partie.
            </p>
        </div>

        <div class="rounded-3xl border border-white/10 bg-black/20 p-4">
            <p class="flex items-center gap-2 text-sm font-black uppercase tracking-[0.18em] text-amber-200">
                <Crown class="h-4 w-4" /> {{ board?.kind === 'tiebreak' ? 'Points de départage' : 'Classement en direct' }}
            </p>
            <div class="mt-3 space-y-1.5">
                <div v-for="(entry, index) in scoreboard" :key="entry.team.id" class="flex items-center gap-2 rounded-xl bg-white/5 px-3 py-2">
                    <b class="w-5 text-amber-200">{{ index + 1 }}</b>
                    <span class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: entry.team.color }" />
                    <strong class="flex-1 truncate text-sm">{{ label(entry.team) }}</strong>
                    <Flag v-if="entry.team.id === activeTeamId" class="h-4 w-4 text-amber-300" />
                    <b class="text-amber-200">{{ entry.points }} pts</b>
                </div>
            </div>
            <div v-if="ranking" class="mt-3 border-t border-white/10 pt-3 text-xs text-violet-100/55">
                Score de la grille principale :
                <span v-for="entry in ranking" :key="entry.team.id" class="mr-2">{{ label(entry.team) }} {{ entry.points }} pts</span>
            </div>
        </div>
    </div>
</template>

<style scoped>
.mine-panel {
    background: linear-gradient(180deg, rgba(76, 29, 149, 0.35), rgba(30, 12, 60, 0.85));
}
.turn-banner {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    border: 1px solid;
    border-radius: 1rem;
    background: rgba(0, 0, 0, 0.25);
    padding: 0.7rem 1rem;
}
.mine-cell {
    position: relative;
    display: grid;
    aspect-ratio: 1;
    place-items: center;
    border: 1px solid rgba(196, 181, 253, 0.2);
    border-radius: 0.9rem;
    background: linear-gradient(160deg, rgba(91, 33, 182, 0.55), rgba(46, 16, 101, 0.9));
    font-size: 1.05rem;
    font-weight: 900;
    transition: transform 0.1s;
}
.mine-cell--active {
    cursor: pointer;
    border-color: rgba(252, 211, 77, 0.55);
}
.mine-cell--active:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(251, 191, 36, 0.25);
}
.mine-cell--points {
    border-color: #fcd34d;
    background: linear-gradient(160deg, #fde68a, #f59e0b);
    color: #2e1065;
}
.mine-cell--bomb {
    border-color: #fda4af;
    background: radial-gradient(circle, #be123c, #4c0519);
    color: #ffe4e6;
}
.mine-cell--fresh {
    animation: flip-in 0.45s ease-out;
}
.cell-owner {
    position: absolute;
    right: 0.35rem;
    bottom: 0.35rem;
    width: 0.55rem;
    height: 0.55rem;
    border-radius: 999px;
    box-shadow: 0 0 0 2px rgba(0, 0, 0, 0.35);
}
@keyframes flip-in {
    from {
        transform: rotateY(90deg) scale(0.9);
    }
}
</style>
