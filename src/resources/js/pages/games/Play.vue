<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Crown, Gavel, LockKeyhole, Pause, Play, Sparkles, Timer, Trophy } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { echo } from '@/lib/echo';

type Team = { id: number; name: string; color: string; points: number | null };
type MiniGame = {
    id: number;
    type: { slug: string; name: string; input_type: 'choice' | 'number' | 'text'; instructions: string };
    position: number;
    question_count: number;
    question: { id: number; prompt: string; options: string[] | null } | null;
    answer_count: number;
    participant_count: number;
    has_answered: boolean;
};
type Ranking = { id: number; team_id: number; score: number; correct_answers: number; team: Team };
type PhaseData = {
    bid_count?: number;
    eligible_team_count?: number;
    own_bid?: number | null;
    can_bid?: boolean;
    auction_result?: {
        winner: Team | null;
        amount: number;
        advantage: { key: string; name: string; description: string } | null;
        mini_game_type: { slug: string; name: string };
    } | null;
    mini_game?: MiniGame;
    ranking?: Ranking[];
    mini_game_name?: string;
};

const props = defineProps<{
    game: {
        code: string;
        name: string;
        status: string;
        current_round: number;
        current_phase: { value: string; label: string } | null;
        state_version: number;
        phase_deadline_at: string | null;
        teams: Team[];
    };
    viewer: { is_staff: boolean; participant_id: number | null; team_id: number | null; is_captain: boolean };
    phase_data: PhaseData;
}>();

const now = ref(Date.now());
const busy = ref(false);
const bidAmount = ref<number | null>(props.phase_data.own_bid ?? null);
const answer = ref('');
const currentTeam = computed(() => props.game.teams.find((team) => team.id === props.viewer.team_id));
const remainingSeconds = computed(() =>
    props.game.phase_deadline_at ? Math.max(0, Math.ceil((new Date(props.game.phase_deadline_at).getTime() - now.value) / 1000)) : null,
);
const progress = computed(() => {
    const mini = props.phase_data.mini_game;
    return mini ? Math.round((mini.position / mini.question_count) * 100) : 0;
});

let clockTimer: ReturnType<typeof setInterval>;
let fallbackTimer: ReturnType<typeof setInterval>;
const key = () => crypto.randomUUID();
const refresh = () => router.reload({ only: ['game', 'viewer', 'phase_data'] });

const submitBid = () => {
    if (!bidAmount.value) return;
    busy.value = true;
    router.post(
        route('games.bid', { game: props.game.code }),
        { amount: bidAmount.value, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const submitAnswer = () => {
    if (answer.value === '') return;
    busy.value = true;
    router.post(
        route('games.answer', { game: props.game.code }),
        { answer: answer.value, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const control = (action: 'pause' | 'resume' | 'cancel' | 'advance') => {
    busy.value = true;
    router.post(
        route(`games.${action}`, { game: props.game.code }),
        { expected_version: props.game.state_version, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

watch(
    () => props.phase_data.mini_game?.position,
    () => (answer.value = ''),
);

onMounted(() => {
    clockTimer = setInterval(() => (now.value = Date.now()), 1000);
    fallbackTimer = setInterval(refresh, 10000);
    echo?.channel(`games.${props.game.code}`).listen('.game.state.changed', refresh);
});

onBeforeUnmount(() => {
    clearInterval(clockTimer);
    clearInterval(fallbackTimer);
    echo?.leave(`games.${props.game.code}`);
});
</script>

<template>
    <Head :title="`${game.name} · Arène`" />
    <main class="royal-shell min-h-screen px-4 py-5 text-white sm:px-6 lg:px-8">
        <div class="mx-auto max-w-6xl">
            <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
                <Link
                    :href="viewer.is_staff ? route('dashboard') : route('home')"
                    class="flex items-center gap-2 font-black tracking-wider text-amber-200"
                >
                    <Crown class="h-5 w-5" /> ROYAL SHOPPING ARENA
                </Link>
                <div class="flex items-center gap-3">
                    <span class="rounded-full border border-white/10 bg-white/5 px-3 py-2 text-sm text-violet-100/70"
                        >Manche {{ game.current_round }}</span
                    >
                    <span
                        v-if="remainingSeconds !== null"
                        class="flex items-center gap-2 rounded-full border border-amber-300/20 bg-amber-300/10 px-3 py-2 font-bold text-amber-200"
                    >
                        <Timer class="h-4 w-4" /> {{ remainingSeconds }}s
                    </span>
                </div>
            </header>

            <section class="royal-glass relative overflow-hidden p-5 sm:p-8">
                <div class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full bg-violet-500/20 blur-3xl" />
                <div class="relative flex flex-wrap items-start justify-between gap-5">
                    <div>
                        <p class="text-xs font-black uppercase tracking-[0.24em] text-amber-300">{{ game.name }} · {{ game.code }}</p>
                        <h1 class="mt-2 text-3xl font-black sm:text-5xl">{{ game.current_phase?.label ?? 'Partie terminée' }}</h1>
                    </div>
                    <div v-if="currentTeam" class="rounded-2xl border border-white/10 bg-black/15 px-4 py-3 text-right">
                        <p class="text-sm font-bold" :style="{ color: currentTeam.color }">{{ currentTeam.name }}</p>
                        <p class="text-2xl font-black">{{ currentTeam.points ?? '—' }} <span class="text-xs text-violet-100/50">pts</span></p>
                    </div>
                </div>
            </section>

            <div v-if="game.status === 'paused'" class="royal-glass mt-5 flex items-center gap-4 border-amber-300/30 p-5">
                <Pause class="h-8 w-8 text-amber-300" />
                <div>
                    <h2 class="font-black">Partie en pause</h2>
                    <p class="text-sm text-violet-100/60">Le chronomètre reprendra exactement là où il s’est arrêté.</p>
                </div>
            </div>

            <section v-else-if="game.current_phase?.value === 'auction'" class="mt-5 grid gap-5 lg:grid-cols-[1fr_320px]">
                <article class="royal-glass p-6 sm:p-8">
                    <Gavel class="h-10 w-10 text-amber-300" />
                    <h2 class="mt-4 text-3xl font-black">Enchère royale secrète</h2>
                    <p class="mt-3 max-w-2xl text-violet-100/65">
                        Le meilleur enchérisseur remportera un avantage compatible avec la prochaine épreuve. Seul le gagnant paiera.
                    </p>
                    <div v-if="phase_data.can_bid" class="mt-7 max-w-md">
                        <label for="bid" class="text-sm font-bold text-amber-200">Votre mise confidentielle</label>
                        <div class="mt-2 flex gap-2">
                            <input
                                id="bid"
                                v-model.number="bidAmount"
                                type="number"
                                min="1"
                                :max="currentTeam?.points ?? undefined"
                                class="min-w-0 flex-1 rounded-xl border border-white/10 bg-black/20 px-4 py-3 text-lg font-bold outline-none focus:border-amber-300"
                            />
                            <button class="royal-button royal-button--gold" :disabled="busy" @click="submitBid">
                                {{ phase_data.own_bid ? 'Modifier' : 'Miser' }}
                            </button>
                        </div>
                        <p v-if="phase_data.own_bid" class="mt-3 flex items-center gap-2 text-sm text-emerald-300">
                            <LockKeyhole class="h-4 w-4" /> Une mise a été enregistrée pour votre équipe.
                        </p>
                    </div>
                    <p
                        v-else-if="!viewer.is_staff && currentTeam?.points === 0"
                        class="mt-7 rounded-xl border border-white/10 bg-white/5 p-4 text-violet-100/60"
                    >
                        Aucune mise positive n’est possible : cette enchère sera automatiquement passée.
                    </p>
                    <p v-else-if="!viewer.is_staff" class="mt-7 rounded-xl border border-white/10 bg-white/5 p-4 text-violet-100/60">
                        Le capitaine de votre équipe prend la décision.
                    </p>
                </article>
                <aside class="royal-glass p-6">
                    <p class="text-sm font-bold uppercase tracking-[0.18em] text-violet-200/60">Participation</p>
                    <p class="mt-3 text-4xl font-black">
                        {{ phase_data.bid_count ?? 0 }} <span class="text-lg text-violet-100/40">/ {{ phase_data.eligible_team_count ?? 0 }}</span>
                    </p>
                    <p class="mt-2 text-sm text-violet-100/50">Les montants restent invisibles jusqu’à la clôture.</p>
                </aside>
            </section>

            <section v-else-if="game.current_phase?.value === 'advantage_reveal'" class="royal-glass mt-5 p-7 text-center sm:p-12">
                <Sparkles class="mx-auto h-12 w-12 text-amber-300" />
                <template v-if="phase_data.auction_result?.winner">
                    <p class="mt-5 text-sm font-black uppercase tracking-[0.2em] text-amber-300">Enchère remportée par</p>
                    <h2 class="mt-2 text-4xl font-black" :style="{ color: phase_data.auction_result.winner.color }">
                        {{ phase_data.auction_result.winner.name }}
                    </h2>
                    <p class="mt-2 text-violet-100/60">Mise gagnante : {{ phase_data.auction_result.amount }} points</p>
                    <div class="mx-auto mt-7 max-w-xl rounded-2xl border border-amber-300/20 bg-amber-300/10 p-6">
                        <h3 class="text-2xl font-black text-amber-200">{{ phase_data.auction_result.advantage?.name }}</h3>
                        <p class="mt-2 text-violet-100/70">{{ phase_data.auction_result.advantage?.description }}</p>
                    </div>
                </template>
                <template v-else>
                    <h2 class="mt-5 text-3xl font-black">Aucune mise positive</h2>
                    <p class="mt-2 text-violet-100/60">Aucun avantage n’est attribué pour cette manche.</p>
                </template>
                <p v-if="phase_data.auction_result" class="mt-6 text-sm text-violet-100/50">
                    Prochaine épreuve : {{ phase_data.auction_result.mini_game_type.name }}
                </p>
            </section>

            <section
                v-else-if="game.current_phase?.value === 'inauguration' && phase_data.mini_game"
                class="mt-5 grid gap-5 lg:grid-cols-[1fr_300px]"
            >
                <article class="royal-glass p-6 sm:p-8">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-bold text-amber-300">{{ phase_data.mini_game.type.name }}</p>
                            <p class="mt-1 text-sm text-violet-100/50">{{ phase_data.mini_game.type.instructions }}</p>
                        </div>
                        <span class="rounded-full bg-white/5 px-3 py-2 text-sm font-bold"
                            >{{ phase_data.mini_game.position }}/{{ phase_data.mini_game.question_count }}</span
                        >
                    </div>
                    <div class="mt-5 h-2 overflow-hidden rounded-full bg-white/10">
                        <div class="h-full rounded-full bg-gradient-to-r from-violet-400 to-amber-300" :style="{ width: `${progress}%` }" />
                    </div>
                    <h2 class="mt-8 text-2xl font-black leading-tight sm:text-4xl">{{ phase_data.mini_game.question?.prompt }}</h2>

                    <div v-if="!viewer.is_staff && !phase_data.mini_game.has_answered" class="mt-7">
                        <div v-if="phase_data.mini_game.question?.options" class="grid gap-3 sm:grid-cols-2">
                            <button
                                v-for="(option, optionIndex) in phase_data.mini_game.question.options"
                                :key="optionIndex"
                                class="rounded-2xl border p-4 text-left font-bold transition"
                                :class="
                                    answer === option
                                        ? 'border-amber-300 bg-amber-300/15 text-amber-100'
                                        : 'border-white/10 bg-white/5 hover:border-violet-300/40'
                                "
                                @click="answer = option"
                            >
                                {{ option }}
                            </button>
                        </div>
                        <input
                            v-else
                            v-model="answer"
                            :type="phase_data.mini_game.type.input_type === 'number' ? 'number' : 'text'"
                            class="w-full rounded-2xl border border-white/10 bg-black/20 px-5 py-4 text-xl font-bold outline-none focus:border-amber-300"
                            placeholder="Votre réponse"
                            @keyup.enter="submitAnswer"
                        />
                        <button class="royal-button royal-button--gold mt-5 w-full sm:w-auto" :disabled="busy || answer === ''" @click="submitAnswer">
                            Verrouiller ma réponse
                        </button>
                    </div>
                    <div
                        v-else-if="phase_data.mini_game.has_answered"
                        class="mt-7 flex items-center gap-3 rounded-2xl border border-emerald-300/20 bg-emerald-300/10 p-5 text-emerald-200"
                    >
                        <LockKeyhole class="h-6 w-6" /><strong>Réponse enregistrée. En attente des autres joueurs.</strong>
                    </div>
                </article>
                <aside class="royal-glass p-6">
                    <p class="text-sm font-bold uppercase tracking-[0.18em] text-violet-200/60">Réponses reçues</p>
                    <p class="mt-3 text-4xl font-black">
                        {{ phase_data.mini_game.answer_count }}
                        <span class="text-lg text-violet-100/40">/ {{ phase_data.mini_game.participant_count }}</span>
                    </p>
                    <p class="mt-4 text-sm text-violet-100/50">
                        La majorité décide pour l’équipe. En cas d’égalité, la réponse du capitaine tranche.
                    </p>
                </aside>
            </section>

            <section v-else-if="game.current_phase?.value === 'ranking' && phase_data.ranking" class="royal-glass mt-5 p-6 sm:p-8">
                <Trophy class="h-10 w-10 text-amber-300" />
                <h2 class="mt-3 text-3xl font-black">Classement · {{ phase_data.mini_game_name }}</h2>
                <div class="mt-6 space-y-3">
                    <div
                        v-for="(entry, index) in phase_data.ranking"
                        :key="entry.id"
                        class="flex items-center gap-4 rounded-2xl border border-white/10 bg-white/5 p-4"
                    >
                        <span class="grid h-10 w-10 place-items-center rounded-full bg-black/20 text-lg font-black">{{ index + 1 }}</span>
                        <span class="h-3 w-3 rounded-full" :style="{ backgroundColor: entry.team.color }" />
                        <strong class="flex-1">{{ entry.team.name }}</strong>
                        <span class="text-right"
                            ><b class="text-xl text-amber-200">{{ entry.score }}</b
                            ><small class="ml-1 text-violet-100/40">pts</small></span
                        >
                    </div>
                </div>
            </section>

            <section v-else class="royal-glass mt-5 p-8 text-center">
                <Crown class="mx-auto h-12 w-12 text-amber-300" />
                <h2 class="mt-4 text-2xl font-black">Préparation de la phase</h2>
                <p class="mt-2 text-violet-100/60">Les mécaniques de cette étape seront activées dans la phase de développement correspondante.</p>
            </section>

            <section v-if="viewer.is_staff" class="royal-glass mt-5 flex flex-wrap items-center gap-3 p-4">
                <span class="mr-auto text-sm font-bold text-violet-100/60">Console organisateur · état {{ game.state_version }}</span>
                <button
                    v-if="game.status === 'in_progress'"
                    class="royal-button border border-white/10 bg-white/10"
                    :disabled="busy"
                    @click="control('pause')"
                >
                    <Pause class="mr-2 inline h-4 w-4" /> Pause
                </button>
                <button v-if="game.status === 'paused'" class="royal-button royal-button--gold" :disabled="busy" @click="control('resume')">
                    <Play class="mr-2 inline h-4 w-4" /> Reprendre
                </button>
                <button v-if="game.status === 'in_progress'" class="royal-button royal-button--gold" :disabled="busy" @click="control('advance')">
                    Clore / continuer
                </button>
                <button
                    v-if="!['cancelled', 'completed'].includes(game.status)"
                    class="px-3 text-sm font-bold text-rose-300"
                    :disabled="busy"
                    @click="control('cancel')"
                >
                    Annuler
                </button>
            </section>
        </div>
    </main>
</template>
