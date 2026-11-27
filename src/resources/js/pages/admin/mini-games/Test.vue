<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Bot, CheckCircle2, ChevronRight, Clock3, Crown, RotateCcw, Sparkles, XCircle } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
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
type DuelCard = 'Roi' | 'Citoyen' | 'Esclave';
const fullHand = (): Record<DuelCard, number> => ({ Roi: 1, Citoyen: 3, Esclave: 1 });
const royalDuelInventory = ref<Record<number, Record<DuelCard, number>>>({ 1: fullHand(), 2: fullHand() });
// Royal Duel: 5 games (plus deciding games on a tie); each game is played with a full hand of 5 cards.
const royalDuelMatch = ref({ game: 1, confrontation: 1, pending: null as null | 'player' | 'bot' | 'tie' | 'draw' });
const royalNumberScores = ref<Record<number, number>>({ 1: 0, 2: 0, 3: 0, 4: 0 });
const royalNumberReveal = ref<RoyalNumberReveal[]>([]);
const royalCoinScores = ref<Record<number, number>>({ 1: 0, 2: 0 });
const royalCoinReveal = ref<RoyalCoinReveal[]>([]);
const secretCodeState = ref<SecretCodeState | null>(null);

// ---------------------------------------------------------------------------------------------
// Test mode against the computer: every game is played against a simulated opponent, with a
// real countdown, and ends with a comparison of both results.
// ---------------------------------------------------------------------------------------------
type Outcome = 'win' | 'lose' | 'draw';
const bot = ref(0);
const botLastAnswer = ref<string | null>(null);
const finalResult = ref<{ player: string; bot: string; outcome: Outcome } | null>(null);
const runId = ref(0);
const now = ref(Date.now());
const clockEndsAt = ref<number | null>(null);
let ticker: ReturnType<typeof setInterval> | undefined;
onMounted(() => (ticker = setInterval(() => (now.value = Date.now()), 250)));
onBeforeUnmount(() => ticker && clearInterval(ticker));
const testRemaining = computed(() => (clockEndsAt.value === null ? null : Math.max(0, Math.ceil((clockEndsAt.value - now.value) / 1000))));
const clockLabel = computed(() =>
    testRemaining.value === null
        ? null
        : `${String(Math.floor(testRemaining.value / 60)).padStart(2, '0')}:${String(testRemaining.value % 60).padStart(2, '0')}`,
);
const GENERIC_SLUGS = ['general_knowledge', 'deduction', 'logic', 'sequence'];
const random = (max: number) => Math.floor(Math.random() * max);
const compare = (player: number, opponent: number, higherIsBetter = true): Outcome =>
    player === opponent ? 'draw' : player > opponent === higherIsBetter ? 'win' : 'lose';
const finishAgainstComputer = (player: string, opponent: string, outcome: Outcome, delayMs = 0) => {
    clockEndsAt.value = null;
    window.setTimeout(() => {
        finalResult.value = { player, bot: opponent, outcome };
        completed.value = true;
    }, delayMs);
};
// Secret code: the computer cracks the code after a random delay (or only finds part of it).
const secretBot = ref({ finishSeconds: 120, cracks: true });
const secretBotCorrect = computed(() => {
    if (props.mini_game.slug !== 'royal_secret_code' || testRemaining.value === null) return 0;
    const elapsed = 180 - testRemaining.value;
    if (secretBot.value.cracks && elapsed >= secretBot.value.finishSeconds) return 5;
    return Math.min(secretBot.value.cracks ? 4 : 3, Math.floor((elapsed / secretBot.value.finishSeconds) * 5));
});
const roundSeconds = (question: Question | null): number | null => {
    if (!question) return null;
    if (props.mini_game.slug === 'royal_pyramid') return 180;
    if (props.mini_game.slug === 'word_scramble') return 45;
    if (props.mini_game.slug === 'count_words') return Number(question.metadata?.seconds ?? 45);
    if (props.mini_game.slug === 'royal_secret_code') return 180;
    return GENERIC_SLUGS.includes(props.mini_game.slug) ? 30 : null;
};
const demoTeams = [
    { id: 1, name: 'Vous', color: '#fb7185' },
    { id: 2, name: 'Ordinateur', color: '#60a5fa' },
];
const secretProgress = computed<SecretProgress[]>(() => [
    {
        team: demoTeams[0],
        correct_count: secretCodeState.value?.correct_count ?? 0,
        completed: secretCodeState.value?.completed ?? false,
        elapsed_ms: null,
    },
    { team: demoTeams[1], correct_count: secretBotCorrect.value, completed: secretBotCorrect.value === 5, elapsed_ms: null },
]);
const rpsPlayers = [
    { id: 1, nickname: 'Administrateur', team_id: 1 },
    { id: 2, nickname: 'Ordinateur', team_id: 2 },
];
const royalNumberPlayers = [...rpsPlayers, { id: 3, nickname: 'Ordinateur 2', team_id: 3 }, { id: 4, nickname: 'Ordinateur 3', team_id: 4 }];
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

// Each question (or the whole pyramid) gets a fresh countdown.
watch(
    [() => currentQuestion.value?.id, runId],
    () => {
        if (props.mini_game.slug === 'royal_pyramid' && currentIndex.value > 0) return;
        const seconds = roundSeconds(currentQuestion.value);
        clockEndsAt.value = seconds === null ? null : Date.now() + seconds * 1000;
        botLastAnswer.value = null;
        if (props.mini_game.slug === 'royal_secret_code') secretBot.value = { finishSeconds: 70 + random(100), cracks: Math.random() < 0.85 };
    },
    { immediate: true },
);

const simulateWheel = (segments: (number | '*2' | '/2')[]) => {
    let total = 0;
    for (let turn = 0; turn < 3; turn++) {
        let multiplier = 1;
        let landed: number | '*2' | '/2';
        do {
            landed = segments[random(segments.length)];
            if (landed === '*2') multiplier *= 2;
            if (landed === '/2') multiplier *= 0.5;
        } while (landed === '*2' || landed === '/2');
        total += Math.round(Number(landed) * multiplier * 100) / 100;
    }
    return total;
};

// The computer answers the same question, with a realistic success rate.
const botPlays = () => {
    const question = currentQuestion.value;
    const slug = props.mini_game.slug;
    if (slug === 'royal_baccalaureate') return void (bot.value += [1, 2, 3, 3, 4, 5][random(6)]);
    if (slug === 'count_words') return void (bot.value += [150, 100, 70, 40, 20][random(5)]);
    if (slug === 'extreme_wheel') {
        bot.value = simulateWheel(question?.metadata?.segments ?? [100, -100, 200, -200, 300, -300, 500, -500, 1000, -1000, 0, '*2', '/2']);
        return;
    }
    const success = Math.random() < (slug === 'royal_pyramid' ? 0.4 : 0.6);
    if (success) bot.value += 1;
    const wrong = (question?.options ?? []).filter((option) => option !== question?.correct_answer);
    botLastAnswer.value = success ? (question?.correct_answer ?? null) : (wrong[random(wrong.length)] ?? 'pas de réponse');
};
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
        const player = String(answer.value) as DuelCard;
        if (royalDuelInventory.value[1][player] < 1) return;
        // The computer plays a random card from what is left in its own hand.
        const opponentCards = (['Roi', 'Citoyen', 'Esclave'] as const).flatMap((card) => Array(royalDuelInventory.value[2][card]).fill(card));
        const opponent = opponentCards[Math.floor(Math.random() * opponentCards.length)] as DuelCard;
        const wins: Record<string, string> = { Roi: 'Citoyen', Citoyen: 'Esclave', Esclave: 'Roi' };
        const cardsLeft = Object.values(royalDuelInventory.value[1]).reduce((sum, count) => sum + count, 0);
        royalDuelMatch.value.pending = player === opponent ? (cardsLeft <= 1 ? 'draw' : 'tie') : wins[player] === opponent ? 'player' : 'bot';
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
        botPlays();
        return;
    }
    revealed.value = true;
    botPlays();
    if (props.mini_game.slug === 'royal_baccalaureate') score.value += baccalaureateScore.value;
    else if (props.mini_game.slug === 'extreme_wheel') score.value = Number(answer.value);
    else if (isCorrect.value) score.value += 1;
};

// Images Mystères: words found, then fewest errors, then time — for both the player and the computer.
const mysteryTally = ref({ reported: [] as number[], errors: 0, timeMs: 0, botErrors: 0, botTimeMs: 0 });
const onMysteryResult = (result: { found: boolean; errors: number; elapsedMs: number }) => {
    if (mysteryTally.value.reported.includes(currentIndex.value)) return;
    mysteryTally.value.reported.push(currentIndex.value);
    if (result.found) score.value += 1;
    mysteryTally.value.errors += result.errors;
    mysteryTally.value.timeMs += result.found ? result.elapsedMs : 0;
    const botFound = Math.random() < 0.65;
    if (botFound) bot.value += 1;
    mysteryTally.value.botErrors += random(3);
    mysteryTally.value.botTimeMs += botFound ? 8000 + random(30000) : 0;
};
const nextMysteryImages = () => {
    onMysteryResult({ found: false, errors: 0, elapsedMs: 0 });
    if (currentIndex.value >= activeQuestions.value.length - 1) {
        const tally = mysteryTally.value;
        const outcome =
            score.value !== bot.value
                ? compare(score.value, bot.value)
                : tally.errors !== tally.botErrors
                  ? compare(tally.errors, tally.botErrors, false)
                  : compare(tally.timeMs, tally.botTimeMs, false);
        finishAgainstComputer(
            `${score.value} mot(s) · ${tally.errors} erreur(s) · ${(tally.timeMs / 1000).toFixed(1)} s`,
            `${bot.value} mot(s) · ${tally.botErrors} erreur(s) · ${(tally.botTimeMs / 1000).toFixed(1)} s`,
            outcome,
        );
        return;
    }
    revealed.value = true;
    next();
};

const onTimerResult = (differenceMs: number) => {
    const opponent = 150 + random(2350);
    finishAgainstComputer(
        `écart ${(differenceMs / 1000).toFixed(2)} s`,
        `écart ${(opponent / 1000).toFixed(2)} s`,
        compare(differenceMs, opponent, false),
        1800,
    );
};
const onPuzzleResult = (result: { correct: number; elapsedMs: number }) => {
    const opponent = Math.random() < 0.6 ? 16 : 10 + random(6);
    const opponentMs = 70000 + random(105000);
    const outcome = result.correct !== opponent ? compare(result.correct, opponent) : compare(result.elapsedMs, opponentMs, false);
    finishAgainstComputer(
        `${result.correct}/16 pièces · ${(result.elapsedMs / 1000).toFixed(1)} s`,
        `${opponent}/16 pièces · ${(opponentMs / 1000).toFixed(1)} s`,
        outcome,
        1800,
    );
};
const onClickResult = (clicks: number) => {
    const opponent = 140 + random(90);
    finishAgainstComputer(`${clicks} clics`, `${opponent} clics`, compare(clicks, opponent), 1800);
};
const onVersusResult = (unit: string) => (result: { player: number; bot: number }) =>
    finishAgainstComputer(`${result.player} ${unit}`, `${result.bot} ${unit}`, compare(result.player, result.bot), 2500);

const settleSecretCode = () => {
    if (completed.value || props.mini_game.slug !== 'royal_secret_code') return;
    const state = secretCodeState.value;
    const elapsed = 180 - (testRemaining.value ?? 0);
    const botDone = secretBotCorrect.value === 5;
    const playerDone = Boolean(state?.completed);
    const outcome: Outcome =
        playerDone && botDone
            ? compare(elapsed, secretBot.value.finishSeconds, false)
            : playerDone || botDone
              ? playerDone
                  ? 'win'
                  : 'lose'
              : compare(state?.correct_count ?? 0, secretBotCorrect.value);
    finishAgainstComputer(
        playerDone ? `code trouvé en ${elapsed} s` : `${state?.correct_count ?? 0}/5 positions`,
        botDone ? `code trouvé en ${secretBot.value.finishSeconds} s` : `${secretBotCorrect.value}/5 positions`,
        outcome,
        1200,
    );
};
watch(
    () => secretCodeState.value?.completed,
    (done) => done && settleSecretCode(),
);

// When the countdown reaches zero, the round ends for the player (unanswered = wrong).
watch(testRemaining, (value, previous) => {
    if (value !== 0 || previous === 0 || completed.value) return;
    const slug = props.mini_game.slug;
    if (slug === 'royal_secret_code') return settleSecretCode();
    if ((GENERIC_SLUGS.includes(slug) || slug === 'royal_pyramid' || slug === 'count_words') && !revealed.value) {
        revealed.value = true;
        botPlays();
    }
});

const next = () => {
    if (!revealed.value) return;
    // The pyramid shares one timer for its 3 levels: once it is over, the test ends.
    const pyramidTimeOver = props.mini_game.slug === 'royal_pyramid' && testRemaining.value === 0;
    if (currentIndex.value >= activeQuestions.value.length - 1 || pyramidTimeOver) {
        clockEndsAt.value = null;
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
    const match = royalDuelMatch.value;
    const [player, opponent] = royalDuelReveal.value.map((entry) => entry.choice as DuelCard);
    if (match.pending === 'tie' || match.pending === 'draw') {
        royalDuelInventory.value[1][player] -= 1;
        royalDuelInventory.value[2][opponent] -= 1;
    }
    if (match.pending === 'tie') {
        match.confrontation += 1;
    } else {
        if (match.pending === 'player' || match.pending === 'draw') royalDuelScores.value[1] += 1;
        if (match.pending === 'bot' || match.pending === 'draw') royalDuelScores.value[2] += 1;
        if (match.game >= 5 && royalDuelScores.value[1] !== royalDuelScores.value[2]) {
            score.value = royalDuelScores.value[1];
            completed.value = true;
            return;
        }
        match.game += 1;
        match.confrontation = 1;
        royalDuelInventory.value = { 1: fullHand(), 2: fullHand() };
    }
    match.pending = null;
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
    botPlays();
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
    royalDuelInventory.value = { 1: fullHand(), 2: fullHand() };
    royalDuelMatch.value = { game: 1, confrontation: 1, pending: null };
    royalNumberScores.value = { 1: 0, 2: 0, 3: 0, 4: 0 };
    royalNumberReveal.value = [];
    royalCoinScores.value = { 1: 0, 2: 0 };
    royalCoinReveal.value = [];
    secretCodeState.value = null;
    bot.value = 0;
    botLastAnswer.value = null;
    finalResult.value = null;
    mysteryTally.value = { reported: [], errors: 0, timeMs: 0, botErrors: 0, botTimeMs: 0 };
    runId.value += 1;
};

const completeMemory = (state: MemoryGameState) => {
    memoryResult.value = state;
    // The computer also finds the 8 pairs: fewer errors wins, then the fastest.
    const botErrors = 3 + random(8);
    const botMs = 45000 + random(65000);
    const outcome = state.error_count !== botErrors ? compare(state.error_count, botErrors, false) : compare(state.duration_ms ?? 0, botMs, false);
    finishAgainstComputer(
        `8/8 paires · ${state.error_count} erreur(s) · ${((state.duration_ms ?? 0) / 1000).toFixed(1)} s`,
        `8/8 paires · ${botErrors} erreur(s) · ${(botMs / 1000).toFixed(1)} s`,
        outcome,
    );
};

// Final comparison with the computer, for games scored question by question.
const verdict = computed(() => {
    if (finalResult.value) return finalResult.value;
    const slug = props.mini_game.slug;
    const [player, opponent] =
        slug === 'rock_paper_scissors'
            ? [rpsScores.value[1], rpsScores.value[2]]
            : slug === 'royal_duel'
              ? [royalDuelScores.value[1], royalDuelScores.value[2]]
              : slug === 'royal_coin_flip'
                ? [royalCoinScores.value[1], royalCoinScores.value[2]]
                : slug === 'royal_number'
                  ? [royalNumberScores.value[1], Math.max(royalNumberScores.value[2], royalNumberScores.value[3], royalNumberScores.value[4])]
                  : [score.value, bot.value];
    return { player: String(player), bot: String(opponent), outcome: compare(player, opponent) };
});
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
                <div class="mx-auto mt-6 grid max-w-xl gap-3 sm:grid-cols-2">
                    <div class="rounded-2xl border border-amber-300/25 bg-amber-300/10 p-4">
                        <small class="font-black uppercase tracking-widest text-amber-200">Vous</small>
                        <strong class="mt-1 block text-xl">{{ verdict.player }}</strong>
                    </div>
                    <div class="rounded-2xl border border-sky-300/25 bg-sky-300/10 p-4">
                        <small class="flex items-center justify-center gap-1 font-black uppercase tracking-widest text-sky-200"
                            ><Bot class="h-4 w-4" /> Ordinateur</small
                        >
                        <strong class="mt-1 block text-xl">{{ verdict.bot }}</strong>
                    </div>
                </div>
                <p
                    class="mt-5 text-3xl font-black"
                    :class="verdict.outcome === 'win' ? 'text-emerald-300' : verdict.outcome === 'lose' ? 'text-rose-300' : 'text-amber-200'"
                >
                    {{
                        verdict.outcome === 'win'
                            ? 'Victoire contre l’ordinateur !'
                            : verdict.outcome === 'lose'
                              ? 'L’ordinateur l’emporte'
                              : 'Égalité'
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
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                v-if="clockLabel"
                                class="flex items-center gap-1.5 rounded-full bg-black/30 px-3 py-1 font-black tabular-nums"
                                :class="(testRemaining ?? 0) <= 10 ? 'text-rose-300' : 'text-white'"
                            >
                                <Clock3 class="h-4 w-4" /> {{ clockLabel }}
                            </span>
                            <span class="rounded-full bg-amber-300/10 px-3 py-1 font-black text-amber-200">Vous {{ score }}</span>
                            <span class="flex items-center gap-1 rounded-full bg-sky-300/10 px-3 py-1 font-black text-sky-200">
                                <Bot class="h-4 w-4" /> Ordinateur {{ bot }}
                            </span>
                        </div>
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
                                :remaining-seconds="testRemaining"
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
                                :game="royalDuelMatch.game"
                                :games="5"
                                :confrontation="royalDuelMatch.confrontation"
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
                                :remaining-seconds="testRemaining ?? 45"
                                @completed="completeWord"
                            />
                            <CountWordsRoyalGame
                                v-else-if="mini_game.slug === 'count_words'"
                                v-model="answer"
                                :metadata="currentQuestion.metadata ?? {}"
                                :remaining-seconds="testRemaining ?? currentQuestion.metadata?.seconds"
                                :revealed="revealed"
                                :correct-count="Number(currentQuestion.correct_answer)"
                                @submit="validate"
                            />
                            <MysteryTimerGame
                                v-else-if="mini_game.slug === 'mystery_timer'"
                                :metadata="currentQuestion.metadata ?? {}"
                                demo
                                :can-continue="false"
                                @demo-result="onTimerResult"
                            />
                            <RoyalPuzzleGame
                                v-else-if="mini_game.slug === 'royal_puzzle'"
                                :metadata="currentQuestion.metadata ?? {}"
                                demo
                                :can-continue="false"
                                @demo-result="onPuzzleResult"
                            />
                            <ClickRoyalGame
                                v-else-if="mini_game.slug === 'click_royal'"
                                :metadata="currentQuestion.metadata ?? {}"
                                demo
                                :can-continue="false"
                                @demo-result="onClickResult"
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
                                @demo-result="onVersusResult('clics')($event)"
                            />
                            <RoyalSecretCodeGame
                                v-else-if="mini_game.slug === 'royal_secret_code'"
                                :images="currentQuestion.metadata?.images ?? []"
                                :state="secretCodeState"
                                :progress="secretProgress"
                                :remaining-seconds="testRemaining ?? 180"
                                :disabled="completed || testRemaining === 0"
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
                                @demo-result="onMysteryResult"
                            />
                            <RoyalReflexGame v-else-if="mini_game.slug === 'royal_reflex'" demo @demo-result="onVersusResult('pts')($event)" />
                            <RoyalSequenceGame
                                v-else-if="mini_game.slug === 'royal_sequence'"
                                :rounds="3"
                                demo
                                @demo-result="onVersusResult('pts')($event)"
                            />
                            <RoyalMinefieldGame v-else-if="mini_game.slug === 'royal_minefield'" demo @demo-result="onVersusResult('pts')($event)" />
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
                            <p v-if="botLastAnswer" class="mt-1 flex items-center gap-1.5 text-sky-200">
                                <Bot class="h-4 w-4" /> L’ordinateur a répondu : <strong>{{ botLastAnswer }}</strong>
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
