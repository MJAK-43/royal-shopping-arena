<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CheckCircle2, ChevronRight, Crown, RotateCcw, Sparkles, XCircle } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import LogicPuzzleInteraction, { type LogicPuzzleMetadata } from '@/components/LogicPuzzleInteraction.vue';
import MemoryPairsGame, { type MemoryGameState } from '@/components/MemoryPairsGame.vue';
import MiniGameInteraction from '@/components/MiniGameInteraction.vue';
import ExtremeWheelGame from '@/components/ExtremeWheelGame.vue';
import RoyalBaccalaureateGame, { type BaccalaureateMetadata } from '@/components/RoyalBaccalaureateGame.vue';
import RoyalPyramidGame, { type PyramidMetadata } from '@/components/RoyalPyramidGame.vue';
import RpsDuelGame, { type RpsReveal } from '@/components/RpsDuelGame.vue';
import RoyalDuelGame, { type RoyalDuelReveal } from '@/components/RoyalDuelGame.vue';
import LettersInFolieGame, { type WordScrambleMetadata } from '@/components/LettersInFolieGame.vue';
import CountWordsRoyalGame, { type CountWordsMetadata } from '@/components/CountWordsRoyalGame.vue';
import MysteryTimerGame, { type MysteryTimerMetadata } from '@/components/MysteryTimerGame.vue';
import RoyalPuzzleGame, { type RoyalPuzzleMetadata } from '@/components/RoyalPuzzleGame.vue';
import ClickRoyalGame, { type ClickRoyalMetadata } from '@/components/ClickRoyalGame.vue';
import RoyalNumberGame, { type RoyalNumberReveal } from '@/components/RoyalNumberGame.vue';
import RoyalCoinFlipGame, { type RoyalCoinReveal } from '@/components/RoyalCoinFlipGame.vue';
import ColorWarGame from '@/components/ColorWarGame.vue';
import MysteryImagesGame, { type MysteryImagesMetadata } from '@/components/MysteryImagesGame.vue';
import RoyalReflexGame from '@/components/RoyalReflexGame.vue';
import RoyalSequenceGame from '@/components/RoyalSequenceGame.vue';
import RoyalMinefieldGame from '@/components/RoyalMinefieldGame.vue';
import RoyalSecretCodeGame, { type SecretCodeState, type SecretImage, type SecretProgress } from '@/components/RoyalSecretCodeGame.vue';

type Question = {
    id: number;
    prompt: string;
    options: string[] | null;
    correct_answer: string;
    difficulty: number;
    metadata:
        | ({
              image?: string;
              images?: SecretImage[];
              min?: number;
              max?: number;
              segments?: (number | '*2' | '/2')[];
              memory_images?: string[];
          } & LogicPuzzleMetadata &
              PyramidMetadata &
              BaccalaureateMetadata &
              WordScrambleMetadata &
              CountWordsMetadata &
              MysteryTimerMetadata &
              RoyalPuzzleMetadata &
              ClickRoyalMetadata)
        | null;
};

type MiniGame = {
    id: number;
    slug: string;
    name: string;
    input_type: 'choice' | 'text' | 'number';
    mechanic: string;
    gameplay_scope: 'inauguration' | 'liquidation' | 'both' | 'special';
    cover_image: string | null;
    instructions: string;
    active: boolean;
};

const props = defineProps<{ mini_game: MiniGame; questions: Question[] }>();

const currentIndex = ref(0);
const answer = ref<string | number>('');
const revealed = ref(false);
const score = ref(0);
const completed = ref(false);
const memoryResult = ref<MemoryGameState | null>(null);
const memoryRun = ref(0);
const baccalaureateRoundCount = ref<3 | 5>(3);
const rpsScores = ref<Record<number, number>>({ 1: 0, 2: 0 });
const rpsReveal = ref<RpsReveal[]>([]);
const royalDuelScores = ref<Record<number, number>>({ 1: 0, 2: 0 });
const royalDuelReveal = ref<RoyalDuelReveal[]>([]);
const royalDuelInventory = ref({
    1: { Roi: 1, Citoyen: 3, Esclave: 1 },
    2: { Roi: 1, Citoyen: 3, Esclave: 1 },
});
const royalNumberScores = ref<Record<number, number>>({ 1: 0, 2: 0, 3: 0, 4: 0 });
const royalNumberReveal = ref<RoyalNumberReveal[]>([]);
const royalCoinScores = ref<Record<number, number>>({ 1: 0, 2: 0 });
const royalCoinReveal = ref<RoyalCoinReveal[]>([]);
const secretCodeState = ref<SecretCodeState | null>(null);
const demoTeams = [
    { id: 1, name: 'Équipe Rouge', color: '#fb7185' },
    { id: 2, name: 'Équipe Bleue', color: '#60a5fa' },
];
const secretProgress = computed<SecretProgress[]>(() => [
    {
        team: demoTeams[0],
        correct_count: secretCodeState.value?.correct_count ?? 0,
        completed: secretCodeState.value?.completed ?? false,
        elapsed_ms: null,
    },
    { team: demoTeams[1], correct_count: 3, completed: false, elapsed_ms: null },
]);
const rpsPlayers = [
    { id: 1, nickname: 'Administrateur', team_id: 1 },
    { id: 2, nickname: 'Adversaire test', team_id: 2 },
];
const royalNumberPlayers = [...rpsPlayers, { id: 3, nickname: 'Joueur test 3', team_id: 3 }, { id: 4, nickname: 'Joueur test 4', team_id: 4 }];
const activeQuestions = computed(() =>
    props.mini_game.slug === 'royal_baccalaureate'
        ? props.questions.slice(0, baccalaureateRoundCount.value)
        : props.mini_game.slug === 'royal_number'
          ? props.questions.slice(0, 3)
          : props.mini_game.slug === 'royal_coin_flip'
            ? props.questions.slice(0, 5)
            : ['color_war', 'royal_secret_code', 'royal_reflex', 'royal_minefield', 'royal_sequence'].includes(props.mini_game.slug)
              ? props.questions.slice(0, 1)
              : props.questions,
);
const currentQuestion = computed(() => activeQuestions.value[currentIndex.value] ?? null);
const normalized = (value: string | number) => String(value).trim().toLocaleLowerCase('fr-FR');
const hasAnswer = computed(() => normalized(answer.value).length > 0);
const isCorrect = computed(() => (currentQuestion.value ? normalized(answer.value) === normalized(currentQuestion.value.correct_answer) : false));
const baccalaureateScore = computed(() => {
    if (props.mini_game.slug !== 'royal_baccalaureate' || !currentQuestion.value) return 0;
    const words = String(answer.value).split('|');
    // Same rule as the server: accents, case, spaces and punctuation are ignored.
    const plain = (value: string) =>
        value
            .normalize('NFD')
            .replace(/[̀-ͯ]/g, '')
            .toLocaleLowerCase('fr-FR')
            .replace(/[^a-z0-9]/g, '');
    const letter = plain(currentQuestion.value.metadata?.letter ?? '');
    return (currentQuestion.value.metadata?.categories ?? []).filter((category, index) => {
        const word = plain(words[index] ?? '');
        return word.startsWith(letter) && (category.accepted_words ?? []).map(plain).includes(word);
    }).length;
});

const validate = () => {
    if ((!hasAnswer.value && props.mini_game.slug !== 'royal_baccalaureate') || revealed.value) return;
    if (props.mini_game.slug === 'rock_paper_scissors') {
        const options = ['Pierre', 'Feuille', 'Ciseaux'];
        const opponent = options[Math.floor(Math.random() * options.length)];
        const player = String(answer.value);
        const wins =
            (player === 'Pierre' && opponent === 'Ciseaux') ||
            (player === 'Feuille' && opponent === 'Pierre') ||
            (player === 'Ciseaux' && opponent === 'Feuille');
        const loses =
            (opponent === 'Pierre' && player === 'Ciseaux') ||
            (opponent === 'Feuille' && player === 'Pierre') ||
            (opponent === 'Ciseaux' && player === 'Feuille');
        if (wins) rpsScores.value[1] += 1;
        if (loses) rpsScores.value[2] += 1;
        rpsReveal.value = [
            { participant: rpsPlayers[0], choice: player },
            { participant: rpsPlayers[1], choice: opponent },
        ];
        revealed.value = true;
        return;
    }
    if (props.mini_game.slug === 'royal_duel') {
        const player = String(answer.value) as 'Roi' | 'Citoyen' | 'Esclave';
        if (royalDuelInventory.value[1][player] < 1) return;
        const opponentCards = (['Roi', 'Citoyen', 'Esclave'] as const).flatMap((card) => Array(royalDuelInventory.value[2][card]).fill(card));
        const opponent = opponentCards[Math.floor(Math.random() * opponentCards.length)];
        royalDuelInventory.value[1][player] -= 1;
        royalDuelInventory.value[2][opponent] -= 1;
        const wins: Record<string, string> = { Roi: 'Citoyen', Citoyen: 'Esclave', Esclave: 'Roi' };
        if (player === opponent) {
            royalDuelScores.value[1] += 1;
            royalDuelScores.value[2] += 1;
        } else if (wins[player] === opponent) royalDuelScores.value[1] += 1;
        else royalDuelScores.value[2] += 1;
        royalDuelReveal.value = [
            { participant: rpsPlayers[0], choice: player },
            { participant: rpsPlayers[1], choice: opponent },
        ];
        revealed.value = true;
        return;
    }
    if (props.mini_game.slug === 'count_words') {
        const difference = Math.abs(Number(answer.value) - Number(currentQuestion.value?.correct_answer ?? 0));
        const base = difference === 0 ? 100 : difference === 1 ? 70 : difference === 2 ? 40 : difference === 3 ? 20 : 0;
        score.value += base + (difference === 0 ? 50 : 0);
        revealed.value = true;
        return;
    }
    revealed.value = true;
    if (props.mini_game.slug === 'royal_baccalaureate') score.value += baccalaureateScore.value;
    else if (props.mini_game.slug === 'extreme_wheel') score.value = Number(answer.value);
    else if (isCorrect.value) score.value += 1;
};

const sequenceDemoRound = ref(1);

const nextMysteryImages = () => {
    revealed.value = true;
    next();
};

const next = () => {
    if (!revealed.value) return;
    if (currentIndex.value >= activeQuestions.value.length - 1) {
        completed.value = true;
        return;
    }

    currentIndex.value += 1;
    answer.value = '';
    revealed.value = false;
};

const nextRps = () => {
    if (Math.max(...Object.values(rpsScores.value)) >= 3) {
        score.value = rpsScores.value[1];
        completed.value = true;
        return;
    }
    answer.value = '';
    revealed.value = false;
    rpsReveal.value = [];
};

const nextRoyalDuel = () => {
    if (currentIndex.value >= 4) {
        score.value = royalDuelScores.value[1];
        completed.value = true;
        return;
    }
    currentIndex.value += 1;
    answer.value = '';
    revealed.value = false;
    royalDuelReveal.value = [];
};

const testRoyalNumber = (value: number) => {
    const target = Number(currentQuestion.value?.correct_answer ?? 50);
    const values = [value, Math.floor(Math.random() * 101), Math.floor(Math.random() * 101), Math.floor(Math.random() * 101)];
    royalNumberReveal.value = royalNumberPlayers.map((participant, index) => ({
        participant,
        value: values[index],
        difference: Math.abs(values[index] - target),
    }));
    const best = Math.min(...royalNumberReveal.value.map((entry) => entry.difference));
    royalNumberReveal.value.filter((entry) => entry.difference === best).forEach((entry) => (royalNumberScores.value[entry.participant.id] += 1));
};

const nextRoyalNumber = () => {
    if (currentIndex.value >= 2) {
        score.value = royalNumberScores.value[1];
        completed.value = true;
        return;
    }
    currentIndex.value += 1;
    royalNumberReveal.value = [];
};

const testRoyalCoin = (choice: 'Pile' | 'Face') => {
    const opponent: 'Pile' | 'Face' = Math.random() < 0.5 ? 'Pile' : 'Face';
    const result = currentQuestion.value?.correct_answer as 'Pile' | 'Face';
    royalCoinReveal.value = [
        { participant: rpsPlayers[0], choice },
        { participant: rpsPlayers[1], choice: opponent },
    ];
    royalCoinReveal.value.filter((entry) => entry.choice === result).forEach((entry) => (royalCoinScores.value[entry.participant.team_id] += 1));
};

const nextRoyalCoin = () => {
    if (currentIndex.value >= 4) {
        score.value = royalCoinScores.value[1];
        completed.value = true;
        return;
    }
    currentIndex.value += 1;
    royalCoinReveal.value = [];
};

const completeWord = (found: boolean) => {
    if (found) score.value += 1;
    revealed.value = true;
};

const testSecretCode = (order: string[]) => {
    const secret = String(currentQuestion.value?.correct_answer ?? '').split('|');
    const correctPositions = order.map((id, index) => (id === secret[index] ? index : -1)).filter((index) => index >= 0);
    secretCodeState.value = {
        submitted_order: order,
        correct_positions: correctPositions,
        correct_count: correctPositions.length,
        attempts: (secretCodeState.value?.attempts ?? 0) + 1,
        completed: correctPositions.length === 5,
    };
};

const restart = () => {
    currentIndex.value = 0;
    answer.value = '';
    revealed.value = false;
    score.value = 0;
    completed.value = false;
    memoryResult.value = null;
    memoryRun.value += 1;
    rpsScores.value = { 1: 0, 2: 0 };
    rpsReveal.value = [];
    royalDuelScores.value = { 1: 0, 2: 0 };
    royalDuelReveal.value = [];
    royalDuelInventory.value = { 1: { Roi: 1, Citoyen: 3, Esclave: 1 }, 2: { Roi: 1, Citoyen: 3, Esclave: 1 } };
    royalNumberScores.value = { 1: 0, 2: 0, 3: 0, 4: 0 };
    royalNumberReveal.value = [];
    royalCoinScores.value = { 1: 0, 2: 0 };
    royalCoinReveal.value = [];
    secretCodeState.value = null;
};

const completeMemory = (state: MemoryGameState) => {
    memoryResult.value = state;
    completed.value = true;
};
</script>

<template>
    <Head :title="`Test · ${mini_game.name}`" />
    <main class="royal-shell min-h-screen px-4 py-6 text-white sm:px-7">
        <div class="mx-auto max-w-4xl">
            <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
                <Link :href="route('dashboard')" class="flex items-center gap-2 font-black tracking-wider text-amber-200">
                    <Crown class="h-5 w-5" /> ROYAL SHOPPING ARENA
                </Link>
                <Link :href="route('admin.mini-games.index')" class="royal-button royal-button--ghost">Tous les jeux du système</Link>
            </header>

            <section class="mb-6">
                <p class="text-sm font-black uppercase tracking-[0.2em] text-amber-300">Mode test administrateur</p>
                <h1 class="mt-2 text-4xl font-black sm:text-5xl">{{ mini_game.name }}</h1>
                <p class="mt-3 text-violet-100/65">{{ mini_game.instructions }}</p>
                <div v-if="mini_game.slug === 'royal_baccalaureate' && currentIndex === 0 && !revealed" class="mt-5 flex items-center gap-3">
                    <span class="text-sm font-bold text-violet-100/60">Durée du test :</span>
                    <button
                        type="button"
                        class="royal-button !px-4 !py-2"
                        :class="baccalaureateRoundCount === 3 ? 'royal-button--gold' : 'royal-button--ghost'"
                        @click="baccalaureateRoundCount = 3"
                    >
                        3 manches
                    </button>
                    <button
                        type="button"
                        class="royal-button !px-4 !py-2"
                        :class="baccalaureateRoundCount === 5 ? 'royal-button--gold' : 'royal-button--ghost'"
                        @click="baccalaureateRoundCount = 5"
                    >
                        5 manches
                    </button>
                </div>
            </section>

            <div v-if="!questions.length" class="royal-glass p-10 text-center">
                <XCircle class="mx-auto h-12 w-12 text-rose-300" />
                <h2 class="mt-4 text-2xl font-black">Aucune question active</h2>
                <p class="mt-2 text-violet-100/60">Ce mini-jeu ne peut pas encore être testé.</p>
            </div>

            <section v-else-if="completed" class="royal-glass p-8 text-center sm:p-12">
                <Sparkles class="mx-auto h-14 w-14 text-amber-300" />
                <p class="mt-5 text-sm font-black uppercase tracking-widest text-violet-200/60">Test terminé</p>
                <h2 class="mt-2 text-4xl font-black">
                    {{
                        mini_game.slug === 'visual_memory'
                            ? '8 / 8 paires'
                            : mini_game.slug === 'royal_baccalaureate'
                              ? `${score} / ${activeQuestions.length * 5} mots`
                              : mini_game.slug === 'extreme_wheel'
                                ? `${score} points`
                                : mini_game.slug === 'rock_paper_scissors'
                                  ? `${rpsScores[1]} — ${rpsScores[2]}`
                                  : mini_game.slug === 'royal_duel'
                                    ? `${royalDuelScores[1]} — ${royalDuelScores[2]}`
                                    : mini_game.slug === 'word_scramble'
                                      ? `${score} / 3 mots trouvés`
                                      : mini_game.slug === 'count_words'
                                        ? `${score} / 450 points`
                                        : `${score} / ${activeQuestions.length}`
                    }}
                </h2>
                <p v-if="memoryResult" class="mt-3 font-bold text-amber-200">
                    {{ (memoryResult.duration_ms! / 1000).toFixed(1) }} s · {{ memoryResult.error_count }} erreur{{
                        memoryResult.error_count > 1 ? 's' : ''
                    }}
                </p>
                <p class="mt-3 text-violet-100/65">Ce test n’a modifié aucune partie ni aucun score réel.</p>
                <div class="mt-7 flex flex-wrap justify-center gap-3">
                    <button type="button" class="royal-button royal-button--gold" @click="restart"><RotateCcw class="h-4 w-4" /> Recommencer</button>
                    <Link :href="route('admin.mini-games.index')" class="royal-button royal-button--ghost">Choisir un autre jeu</Link>
                </div>
            </section>

            <section v-else-if="currentQuestion" class="royal-glass overflow-hidden">
                <div v-if="mini_game.slug === 'visual_memory'" class="p-4 sm:p-7">
                    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-black uppercase tracking-widest text-amber-300">Manche complète</p>
                            <h2 class="mt-1 text-2xl font-black">Retrouvez les 8 paires</h2>
                        </div>
                        <span class="rounded-full bg-white/5 px-4 py-2 text-sm text-violet-100/60">Photos réelles · classement chronométré</span>
                    </div>
                    <MemoryPairsGame :key="memoryRun" demo :demo-photos="currentQuestion.metadata?.memory_images" @completed="completeMemory" />
                </div>
                <template v-else>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 px-6 py-4">
                        <p class="font-bold text-violet-100/65">
                            {{ ['logic', 'royal_pyramid'].includes(mini_game.slug) ? (mini_game.slug === 'logic' ? 'Défi' : 'Niveau') : 'Manche' }}
                            {{ currentIndex + 1 }} / {{ activeQuestions.length }}
                        </p>
                        <p class="rounded-full bg-amber-300/10 px-3 py-1 font-black text-amber-200">Score {{ score }}</p>
                    </div>
                    <div class="p-6 sm:p-8">
                        <h2 class="text-2xl font-black leading-snug sm:text-3xl">{{ currentQuestion.prompt }}</h2>

                        <div class="mt-7">
                            <RoyalPyramidGame
                                v-if="mini_game.slug === 'royal_pyramid'"
                                v-model="answer"
                                :metadata="currentQuestion.metadata ?? {}"
                                :correct-answer="currentQuestion.correct_answer"
                                :revealed="revealed"
                            />
                            <RoyalBaccalaureateGame
                                v-else-if="mini_game.slug === 'royal_baccalaureate'"
                                v-model="answer"
                                :metadata="currentQuestion.metadata ?? {}"
                                :revealed="revealed"
                                demo
                                @submit="validate"
                            />
                            <ExtremeWheelGame
                                v-else-if="mini_game.slug === 'extreme_wheel'"
                                v-model="answer"
                                :segments="currentQuestion.metadata?.segments"
                                :revealed="revealed"
                                demo
                                @submit="validate"
                            />
                            <RpsDuelGame
                                v-else-if="mini_game.slug === 'rock_paper_scissors'"
                                v-model="answer"
                                :players="rpsPlayers"
                                :scores="rpsScores"
                                :reveal="rpsReveal"
                                :all-answered="revealed"
                                can-continue
                                @submit="validate"
                                @continue="nextRps"
                            />
                            <RoyalDuelGame
                                v-else-if="mini_game.slug === 'royal_duel'"
                                v-model="answer"
                                :players="rpsPlayers"
                                :scores="royalDuelScores"
                                :inventory="royalDuelInventory"
                                :submitted-participant-ids="revealed ? [1, 2] : []"
                                :reveal="royalDuelReveal"
                                :viewer-participant-id="1"
                                :round="currentIndex + 1"
                                :all-answered="revealed"
                                can-continue
                                @submit="validate"
                                @continue="nextRoyalDuel"
                            />
                            <RoyalNumberGame
                                v-else-if="mini_game.slug === 'royal_number'"
                                :players="royalNumberPlayers"
                                :participant-scores="royalNumberScores"
                                :eligible-participant-ids="royalNumberPlayers.map((player) => player.id)"
                                :submitted-participant-ids="royalNumberReveal.length ? royalNumberPlayers.map((player) => player.id) : []"
                                :reveal="royalNumberReveal"
                                :target="royalNumberReveal.length ? Number(currentQuestion.correct_answer) : null"
                                :sudden-death="false"
                                :round="currentIndex + 1"
                                :viewer-participant-id="1"
                                :all-answered="royalNumberReveal.length > 0"
                                @answer="testRoyalNumber"
                                @continue="nextRoyalNumber"
                            />
                            <RoyalCoinFlipGame
                                v-else-if="mini_game.slug === 'royal_coin_flip'"
                                :players="rpsPlayers"
                                :scores="royalCoinScores"
                                :submitted-participant-ids="royalCoinReveal.length ? [1, 2] : []"
                                :reveal="royalCoinReveal"
                                :result="royalCoinReveal.length ? (currentQuestion.correct_answer as 'Pile' | 'Face') : null"
                                :sudden-death="false"
                                :round="currentIndex + 1"
                                :viewer-participant-id="1"
                                :all-answered="royalCoinReveal.length > 0"
                                @answer="testRoyalCoin"
                                @continue="nextRoyalCoin"
                            />
                            <LettersInFolieGame
                                v-else-if="mini_game.slug === 'word_scramble'"
                                :key="currentQuestion.id"
                                :metadata="currentQuestion.metadata ?? {}"
                                :demo-answer="currentQuestion.correct_answer"
                                :remaining-seconds="45"
                                @completed="completeWord"
                            />
                            <CountWordsRoyalGame
                                v-else-if="mini_game.slug === 'count_words'"
                                v-model="answer"
                                :metadata="currentQuestion.metadata ?? {}"
                                :remaining-seconds="currentQuestion.metadata?.seconds"
                                :revealed="revealed"
                                :correct-count="Number(currentQuestion.correct_answer)"
                                @submit="validate"
                            />
                            <MysteryTimerGame
                                v-else-if="mini_game.slug === 'mystery_timer'"
                                :metadata="currentQuestion.metadata ?? {}"
                                demo
                                :can-continue="false"
                            />
                            <RoyalPuzzleGame
                                v-else-if="mini_game.slug === 'royal_puzzle'"
                                :metadata="currentQuestion.metadata ?? {}"
                                demo
                                :can-continue="false"
                            />
                            <ClickRoyalGame
                                v-else-if="mini_game.slug === 'click_royal'"
                                :metadata="currentQuestion.metadata ?? {}"
                                demo
                                :can-continue="false"
                            />
                            <ColorWarGame
                                v-else-if="mini_game.slug === 'color_war'"
                                :teams="demoTeams"
                                :assignments="{ red: [1], blue: [2] }"
                                :red-clicks="0"
                                :blue-clicks="0"
                                :personal-clicks="0"
                                viewer-color="red"
                                :duration-seconds="30"
                                demo
                            />
                            <RoyalSecretCodeGame
                                v-else-if="mini_game.slug === 'royal_secret_code'"
                                :images="currentQuestion.metadata?.images ?? []"
                                :state="secretCodeState"
                                :progress="secretProgress"
                                :remaining-seconds="180"
                                :demo-secret="String(currentQuestion.correct_answer).split('|')"
                                @submit="testSecretCode"
                            />
                            <MysteryImagesGame
                                v-else-if="mini_game.slug === 'mystery_images'"
                                :metadata="(currentQuestion.metadata ?? {}) as MysteryImagesMetadata"
                                :round="currentIndex + 1"
                                :rounds="activeQuestions.length"
                                :demo-word="currentQuestion.correct_answer"
                                demo
                            />
                            <RoyalReflexGame v-else-if="mini_game.slug === 'royal_reflex'" demo />
                            <template v-else-if="mini_game.slug === 'royal_sequence'">
                                <div class="mb-4 flex gap-2">
                                    <button
                                        v-for="round in [1, 2, 3]"
                                        :key="round"
                                        type="button"
                                        class="royal-button"
                                        :class="sequenceDemoRound === round ? 'royal-button--gold' : 'royal-button--ghost'"
                                        @click="sequenceDemoRound = round"
                                    >
                                        Manche {{ round }}
                                    </button>
                                </div>
                                <RoyalSequenceGame :demo-round="sequenceDemoRound" :rounds="3" demo />
                            </template>
                            <RoyalMinefieldGame v-else-if="mini_game.slug === 'royal_minefield'" demo />
                            <LogicPuzzleInteraction
                                v-else-if="mini_game.slug === 'logic'"
                                v-model="answer"
                                :question="currentQuestion"
                                :disabled="revealed"
                                @submit="validate"
                            />
                            <MiniGameInteraction
                                v-else
                                v-model="answer"
                                :mechanic="mini_game.mechanic"
                                :input-type="mini_game.input_type"
                                :question="currentQuestion"
                                :cover-image="mini_game.cover_image"
                                :disabled="revealed"
                                @submit="validate"
                            />
                        </div>

                        <div
                            v-if="
                                revealed &&
                                ![
                                    'royal_pyramid',
                                    'royal_baccalaureate',
                                    'extreme_wheel',
                                    'rock_paper_scissors',
                                    'royal_duel',
                                    'royal_number',
                                    'royal_coin_flip',
                                    'word_scramble',
                                    'count_words',
                                    'mystery_timer',
                                    'royal_puzzle',
                                    'click_royal',
                                    'color_war',
                                    'royal_secret_code',
                                    'mystery_images',
                                    'royal_reflex',
                                    'royal_sequence',
                                    'royal_minefield',
                                ].includes(mini_game.slug)
                            "
                            class="mt-6 rounded-2xl border p-4"
                            :class="isCorrect ? 'border-emerald-300/30 bg-emerald-400/10' : 'border-rose-300/30 bg-rose-400/10'"
                        >
                            <p class="flex items-center gap-2 text-lg font-black" :class="isCorrect ? 'text-emerald-200' : 'text-rose-200'">
                                <CheckCircle2 v-if="isCorrect" class="h-5 w-5" />
                                <XCircle v-else class="h-5 w-5" />
                                {{ isCorrect ? 'Bonne réponse' : 'Réponse incorrecte' }}
                            </p>
                            <p class="mt-2 text-violet-100/75">
                                Bonne réponse : <strong class="text-white">{{ currentQuestion.correct_answer }}</strong>
                            </p>
                        </div>

                        <div
                            v-if="
                                ![
                                    'rock_paper_scissors',
                                    'royal_duel',
                                    'royal_number',
                                    'royal_coin_flip',
                                    'word_scramble',
                                    'count_words',
                                    'mystery_timer',
                                    'royal_puzzle',
                                    'click_royal',
                                    'color_war',
                                    'royal_secret_code',
                                    'mystery_images',
                                    'royal_reflex',
                                    'royal_sequence',
                                    'royal_minefield',
                                ].includes(mini_game.slug)
                            "
                            class="mt-7 flex justify-end"
                        >
                            <button
                                v-if="!revealed"
                                type="button"
                                class="royal-button royal-button--gold"
                                :disabled="
                                    !hasAnswer || (mini_game.slug === 'royal_pyramid' && String(answer).split('|').filter(Boolean).length !== 10)
                                "
                                @click="validate"
                            >
                                {{
                                    mini_game.slug === 'logic'
                                        ? 'Valider ma solution'
                                        : mini_game.slug === 'royal_pyramid'
                                          ? 'Valider les placements'
                                          : mini_game.slug === 'royal_baccalaureate'
                                            ? 'Valider les 5 mots'
                                            : mini_game.slug === 'extreme_wheel'
                                              ? 'Terminez les 3 tours'
                                              : 'Valider la réponse'
                                }}
                            </button>
                            <button v-else type="button" class="royal-button royal-button--gold" @click="next">
                                {{
                                    currentIndex === activeQuestions.length - 1
                                        ? 'Voir le résultat'
                                        : mini_game.slug === 'logic'
                                          ? 'Défi suivant'
                                          : 'Question suivante'
                                }}
                                <ChevronRight class="h-4 w-4" />
                            </button>
                        </div>
                        <div v-else-if="mini_game.slug === 'mystery_images'" class="mt-7 flex justify-end">
                            <button type="button" class="royal-button royal-button--gold" @click="nextMysteryImages">
                                {{ currentIndex === activeQuestions.length - 1 ? 'Terminer le test' : 'Énigme suivante' }}
                                <ChevronRight class="h-4 w-4" />
                            </button>
                        </div>
                        <div v-else-if="['word_scramble', 'count_words'].includes(mini_game.slug) && revealed" class="mt-7 flex justify-end">
                            <button type="button" class="royal-button royal-button--gold" @click="next">
                                {{
                                    currentIndex === activeQuestions.length - 1
                                        ? 'Voir le résultat'
                                        : mini_game.slug === 'count_words'
                                          ? 'Texte suivant'
                                          : 'Mot suivant'
                                }}
                                <ChevronRight class="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                </template>
            </section>
        </div>
    </main>
</template>
