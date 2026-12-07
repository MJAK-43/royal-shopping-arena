<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Crown, Play, Sparkles, Volume2, VolumeX } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';
import BidReveal from '@/components/BidReveal.vue';
import CardReveal from '@/components/CardReveal.vue';
import LiquidationVictory, { type LiquidationOutcome } from '@/components/LiquidationVictory.vue';
import StoreCapture, { type StoreCaptureEvent } from '@/components/StoreCapture.vue';
import DuelIntro from '@/components/DuelIntro.vue';
import PowerCinematic, { type PowerTransfer } from '@/components/PowerCinematic.vue';
import TransferEffect, { type TransferKind } from '@/components/TransferEffect.vue';
import CardSignature from '@/components/CardSignature.vue';
import FinalCeremony from '@/components/FinalCeremony.vue';
import LandscapeBackdrop from '@/components/LandscapeBackdrop.vue';
import LottieFx from '@/components/LottieFx.vue';
import PhoneJolt, { type Jolt, type JoltKind } from '@/components/PhoneJolt.vue';
import LiveScoreboard from '@/components/LiveScoreboard.vue';
import PhaseCurtain from '@/components/PhaseCurtain.vue';
import PointsToast from '@/components/PointsToast.vue';
import TeamAvatar from '@/components/TeamAvatar.vue';
import { useGameExperience } from '@/composables/useGameExperience';
import { SIGNATURES, signatureOf } from '@/lib/cardSignatures';
import { confettiBurst, fireworks } from '@/lib/effects';
import type { LandscapeKey } from '@/lib/landscapes';
import { type LottieName, preloadLottie } from '@/lib/lottie';
import type { Sfx } from '@/lib/sfx';

/**
 * Every animation of the game, played on demand without a game: to check them on the main screen before an event
 * and to show them to the organisers. Sounds follow the sound button, like in a game.
 */
const props = defineProps<{ cards: { key: string; name: string; description: string }[]; landscapes: { key: string; name: string }[] }>();

const { soundEnabled, toggleSound, sfx, fanfare, ambience, vibrate, setEffectsLevel } = useGameExperience();
// The main screen's level: it also loads the recorded sounds.
setEffectsLevel(1);
preloadLottie();
onBeforeUnmount(() => ambience(null));

const teams = ref([
    { id: 1, name: 'Les Renards', color: '#f97316', avatar: 'crown-fox', points: 1200, stores_count: 3, status: 'active' },
    { id: 2, name: 'Les Lions', color: '#eab308', avatar: 'royal-lion', points: 900, stores_count: 2, status: 'active' },
    { id: 3, name: 'Les Pandas', color: '#06b6d4', avatar: 'star-panda', points: 750, stores_count: 2, status: 'active' },
    { id: 4, name: 'Les Dragons', color: '#e11d48', avatar: 'ruby-dragon', points: 400, stores_count: 1, status: 'active' },
]);
const pick = <T,>(items: T[]) => items[Math.floor(Math.random() * items.length)];

// Lot A.
const curtain = ref<{ title: string; subtitle: string } | null>(null);
const playCurtain = () => {
    curtain.value = { title: 'Manche 2', subtitle: pick(['Enchères', 'Inauguration', 'Boutique des pouvoirs', 'Liquidation']) };
    void sfx('whoosh');
    window.setTimeout(() => (curtain.value = null), 2000);
};
const changePoints = (delta: number) => {
    const team = pick(teams.value);
    team.points = Math.max(0, team.points + delta);
};
const timer = ref<number | null>(null);
let timerInterval = 0;
const playTimer = () => {
    clearInterval(timerInterval);
    timer.value = 10;
    void sfx('tick');
    timerInterval = window.setInterval(() => {
        if (!timer.value) return clearInterval(timerInterval);
        timer.value -= 1;
        if (timer.value > 0) void sfx('tick');
        if (timer.value > 0 && timer.value <= 3) vibrate(90);
        if (timer.value === 0) window.setTimeout(() => (timer.value = null), 1500);
    }, 1000);
};
onBeforeUnmount(() => clearInterval(timerInterval));

// Lot B.
const bidsKey = ref(0);
const bids = computed(() =>
    [...teams.value].map((team, index) => ({ ...team, amount: [450, 300, 120, 80][index] })).sort((left, right) => left.amount - right.amount),
);
const rankingKey = ref(0);
const playRanking = () => {
    rankingKey.value++;
    void sfx('drumroll');
    window.setTimeout(() => void sfx('reveal'), 0.45 * 3 * 1000 + 300);
};
const showCeremony = ref(false);
const podium = computed(() => [...teams.value].sort((left, right) => right.points - left.points).slice(0, 3));
const onPodium = () => {
    void fanfare();
    [1800, 3400, 5200].forEach((delay) => window.setTimeout(() => void sfx('firework'), delay));
    const colors = [podium.value[0].color, '#fde68a', '#ffffff'];
    confettiBurst('large', colors);
    fireworks(6, colors);
};
const toast = ref<number | null>(null);
const playToast = (delta: number) => {
    toast.value = delta;
    vibrate(delta > 0 ? [60, 40, 60] : 220);
    void sfx(delta > 0 ? 'coins' : 'hit');
    window.setTimeout(() => (toast.value = null), 2600);
};

// Liquidation, stores and powers.
const duel = ref<{ outcome: LiquidationOutcome; key: number } | null>(null);
const playDuel = (outcome: LiquidationOutcome) => (duel.value = { outcome, key: Date.now() });
const onDuelBeat = (beat: 'clash' | 'loot' | 'verdict') => {
    void sfx(({ clash: 'boom', loot: 'cash', verdict: 'crowd' } as const)[beat]);
    if (beat === 'loot') void sfx('coins');
    if (beat === 'verdict') confettiBurst('large', [teams.value[0].color, '#fde68a', '#ffffff']);
};
const side = (index: number) => ({ name: teams.value[index].name, color: teams.value[index].color, avatar: teams.value[index].avatar });
const capture = ref<StoreCaptureEvent | null>(null);
const playCapture = (mode: 'stolen' | 'distribution', target: number | null = null) => {
    capture.value =
        mode === 'stolen'
            ? { id: Date.now(), target, gains: [{ team: side(1), from: side(3), stores: ['Bijouterie', 'Parfumerie', 'Fleuriste'], total: 4 }] }
            : {
                  id: Date.now(),
                  target,
                  gains: [
                      { team: side(0), from: null, stores: ['Chocolaterie', 'Librairie'], total: 3 },
                      { team: side(2), from: null, stores: ['Fleuriste'], total: 1 },
                  ],
              };
    void sfx('flip');
};
// The start of a duel.
const duelIntro = ref<{ bankruptcy: boolean; key: number } | null>(null);
const playDuelIntro = (bankruptcy: boolean) => (duelIntro.value = { bankruptcy, key: Date.now() });
const onIntroBeat = (beat: 'land' | 'slam') => {
    if (beat === 'land') return void sfx('whoosh');
    void sfx('gong');
    void sfx('boom');
};
const onPowerBeat = (beat: 'hit' | 'blocked' | 'effect') => void sfx(({ hit: 'boom', blocked: 'shatter', effect: 'reveal' } as const)[beat]);
const onCrown = () => {
    void sfx('gong');
    void sfx('crowd');
};
const stake = (index: number, points: number, stores: number) => ({ ...side(index), points, stores });
// A power card played, then its effect after the reaction window.
const power = ref<{
    key: number;
    card: { key: string; name: string };
    status: 'pending_reaction' | 'resolved';
    seconds: number;
    blocked: boolean;
} | null>(null);
let powerTimer = 0;
const playPower = (blocked: boolean) => {
    clearInterval(powerTimer);
    const card = pick(props.cards);
    power.value = { key: Date.now(), card: { key: card.key, name: card.name }, status: 'pending_reaction', seconds: 4, blocked };
    window.setTimeout(() => void sfx(SIGNATURES[signatureOf(card.key)].sfx), 1000);
    powerTimer = window.setInterval(() => {
        if (!power.value) return clearInterval(powerTimer);
        power.value.seconds--;
        if (power.value.seconds > 0) return void sfx('tick');
        clearInterval(powerTimer);
        power.value.status = 'resolved';
    }, 1000);
};
onBeforeUnmount(() => clearInterval(powerTimer));
const powerTransfer = computed<PowerTransfer | null>(() =>
    power.value
        ? power.value.blocked
            ? { kind: 'shield', from: side(0), to: side(3), amount: 'Bloquée !' }
            : { kind: 'points', from: side(3), to: side(0), amount: '+350 pts' }
        : null,
);
const revealCard = ref<{ key: string; name: string; id: number } | null>(null);
const playReveal = () => {
    const card = pick(props.cards);
    revealCard.value = { key: card.key, name: card.name, id: Date.now() };
    window.setTimeout(() => void sfx(SIGNATURES[signatureOf(card.key)].sfx), 1000);
};
const TRANSFERS: { kind: TransferKind; name: string; amount: string | null }[] = [
    { kind: 'points', name: 'Points volés', amount: '+350 pts' },
    { kind: 'stores', name: 'Boutiques prises', amount: '+2 boutiques' },
    { kind: 'card', name: 'Carte volée', amount: '+1 carte' },
    { kind: 'spy', name: 'Espionnage', amount: null },
    { kind: 'power', name: 'Pouvoir subi', amount: null },
    { kind: 'shield', name: 'Bloquée par un bouclier', amount: 'Bloquée !' },
];
const storesToast = ref<number | null>(null);
const playStoresToast = (delta: number) => {
    storesToast.value = delta;
    vibrate(delta > 0 ? [60, 40, 60] : 220);
    void sfx(delta > 0 ? 'flip' : 'hit');
    window.setTimeout(() => (storesToast.value = null), 2800);
};

// Lot C.
const replays = ref<Record<string, number>>({});
const playCard = (key: string) => {
    replays.value[key] = (replays.value[key] ?? 0) + 1;
    void sfx(SIGNATURES[signatureOf(key)].sfx);
};
const stores = ref(
    ['Bijouterie', 'Chocolaterie', 'Parfumerie', 'Librairie', 'Fleuriste', 'Horlogerie'].map((name, index) => ({
        id: index + 1,
        name,
        owner: teams.value[index % 4],
    })),
);
const flipped = ref<number[]>([]);
const flipStore = () => {
    const store = pick(stores.value);
    store.owner = pick(teams.value.filter((team) => team.id !== store.owner.id));
    flipped.value = [store.id];
    void sfx('flip');
    window.setTimeout(() => (flipped.value = []), 1400);
};

// Landscapes and sounds.
const playing = ref<string | null>(null);
const playLandscape = (key: string) => {
    playing.value = playing.value === key ? null : key;
    ambience((playing.value as LandscapeKey | null) ?? null, 0.45);
};
const SOUNDS: { key: Sfx; name: string }[] = [
    { key: 'tick', name: 'Tic du minuteur' },
    { key: 'whoosh', name: 'Rideau' },
    { key: 'drumroll', name: 'Roulement de tambour' },
    { key: 'reveal', name: 'Révélation' },
    { key: 'coins', name: 'Pièces' },
    { key: 'hit', name: 'Coup' },
    { key: 'shield', name: 'Bouclier' },
    { key: 'pop', name: 'Pop' },
    { key: 'flip', name: 'Retournement' },
    { key: 'fall', name: 'Chute' },
    { key: 'gong', name: 'Gong du duel' },
    { key: 'boom', name: 'Impact' },
    { key: 'crowd', name: 'Foule qui applaudit' },
    { key: 'cash', name: 'Caisse enregistreuse' },
    { key: 'shatter', name: 'Bouclier brisé' },
    { key: 'firework', name: 'Feu d’artifice' },
];
// The illustrated animations (Lottie).
const LOTTIES: { key: LottieName; name: string }[] = [
    { key: 'impact', name: 'Impact' },
    { key: 'fireworks', name: 'Feux d’artifice' },
    { key: 'sparkles', name: 'Étincelles' },
    { key: 'shatter', name: 'Bouclier brisé' },
];
const lottie = ref<{ name: LottieName; key: number } | null>(null);
const playLottie = (name: LottieName) => (lottie.value = { name, key: Date.now() });
// What a player feels on the phone.
const jolt = ref<Jolt | null>(null);
const JOLTS: { kind: JoltKind; name: string; vibration: number[]; sound: Sfx }[] = [
    { kind: 'hurt', name: 'Équipe attaquée', vibration: [300, 80, 300], sound: 'boom' },
    { kind: 'gain', name: 'Équipe gagnante', vibration: [80, 50, 80, 50, 160], sound: 'cash' },
    { kind: 'target', name: 'Équipe visée', vibration: [120, 60, 120, 60, 120], sound: 'tick' },
    { kind: 'shield', name: 'Bouclier qui bloque', vibration: [40, 30, 40], sound: 'shatter' },
];
const playJolt = (item: (typeof JOLTS)[number]) => {
    jolt.value = { id: Date.now(), kind: item.kind };
    vibrate(item.vibration);
    void sfx(item.sound);
};
const sortedCards = computed(() => props.cards);
</script>

<template>
    <Head title="Démo des animations" />
    <main class="royal-shell min-h-screen px-4 py-6 text-white sm:px-7">
        <div class="mx-auto max-w-7xl">
            <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
                <Link :href="route('dashboard')" class="flex items-center gap-2 font-black tracking-wider text-amber-200">
                    <Crown class="h-5 w-5" /> ROYAL SHOPPING ARENA
                </Link>
                <nav class="flex flex-wrap gap-3" aria-label="Administration">
                    <Link :href="route('admin.games.index')" class="royal-button royal-button--ghost">Tous les jeux</Link>
                    <Link :href="route('admin.showcase.characters')" class="royal-button royal-button--ghost">Démo des personnages</Link>
                    <button type="button" class="royal-button royal-button--ghost" :aria-pressed="soundEnabled" @click="toggleSound">
                        <Volume2 v-if="soundEnabled" class="h-4 w-4" /><VolumeX v-else class="h-4 w-4" />
                        {{ soundEnabled ? 'Sons activés' : 'Sons coupés' }}
                    </button>
                </nav>
            </header>

            <section class="mb-8">
                <p class="flex items-center gap-2 text-sm font-black uppercase tracking-[0.2em] text-amber-300">
                    <Sparkles class="h-4 w-4" /> Administration
                </p>
                <h1 class="mt-2 text-4xl font-black sm:text-5xl">Démo des animations</h1>
                <p class="mt-3 max-w-3xl text-violet-100/65">
                    Toutes les animations de la partie, à lancer à la demande. Chacune dure trois secondes au plus et ne bloque jamais le jeu. Le
                    grand spectacle est pour l’écran principal ; les téléphones reçoivent un message court et une vibration (Android seulement). Si
                    l’appareil demande moins d’animations, seule l’image finale est montrée.
                </p>
            </section>

            <!-- Lot A -->
            <h2 class="text-2xl font-black text-amber-200">Lot A · Le rythme de la partie</h2>
            <div class="mt-4 grid gap-5 lg:grid-cols-3">
                <article class="royal-glass p-5">
                    <h3 class="font-black">Rideau entre deux phases</h3>
                    <p class="mt-1 text-sm text-violet-100/55">Deux secondes sur l’écran principal, avec un souffle.</p>
                    <button type="button" class="royal-button royal-button--gold mt-4" @click="playCurtain"><Play class="h-4 w-4" /> Lancer</button>
                </article>
                <article class="royal-glass p-5">
                    <h3 class="font-black">Minuteur sous tension</h3>
                    <p class="mt-1 text-sm text-violet-100/55">Les 10 dernières secondes : rouge qui pulse, tic, vibration à 3-2-1.</p>
                    <div class="mt-4 flex items-center gap-4">
                        <button type="button" class="royal-button royal-button--gold" @click="playTimer"><Play class="h-4 w-4" /> Lancer</button>
                        <span
                            v-if="timer !== null"
                            class="rounded-full border px-4 py-2 text-2xl font-black tabular-nums"
                            :class="timer > 0 ? 'demo-tense border-rose-300/60 bg-rose-500/20 text-rose-100' : 'border-white/10 text-violet-100/60'"
                            >{{ timer }}s</span
                        >
                    </div>
                </article>
                <article class="royal-glass p-5">
                    <h3 class="font-black">Points et dépassements</h3>
                    <p class="mt-1 text-sm text-violet-100/55">Les points défilent, une bulle « +300 » s’envole, la ligne qui monte brille.</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="button" class="royal-button royal-button--gold" @click="changePoints(300)">+300 au hasard</button>
                        <button type="button" class="royal-button royal-button--ghost" @click="changePoints(-200)">−200 au hasard</button>
                        <button type="button" class="royal-button royal-button--ghost" @click="changePoints(700)">+700 (dépassement)</button>
                    </div>
                </article>
            </div>
            <LiveScoreboard :teams="teams" @overtake="sfx('pop')" />

            <!-- Lot B -->
            <h2 class="mt-12 text-2xl font-black text-amber-200">Lot B · Le suspense des révélations</h2>
            <div class="mt-4 grid gap-5 lg:grid-cols-2">
                <article class="royal-glass p-5">
                    <h3 class="font-black">Enchères révélées</h3>
                    <p class="mt-1 text-sm text-violet-100/55">De la plus basse à la plus haute, roulement de tambour, puis le gagnant.</p>
                    <button type="button" class="royal-button royal-button--gold mt-4" @click="bidsKey++"><Play class="h-4 w-4" /> Lancer</button>
                    <BidReveal
                        v-if="bidsKey"
                        :key="bidsKey"
                        class="mt-5"
                        :bids="bids"
                        :winner-id="bids[bids.length - 1].id"
                        @start="sfx('drumroll')"
                        @step="sfx('pop')"
                        @done="
                            sfx('reveal');
                            confettiBurst('small', [bids[bids.length - 1].color, '#fde68a']);
                        "
                    />
                </article>
                <article class="royal-glass p-5">
                    <h3 class="font-black">Classement d’un jeu</h3>
                    <p class="mt-1 text-sm text-violet-100/55">Du dernier au premier ; le premier arrive en grand.</p>
                    <button type="button" class="royal-button royal-button--gold mt-4" @click="playRanking"><Play class="h-4 w-4" /> Lancer</button>
                    <ol v-if="rankingKey" :key="rankingKey" class="mt-5 space-y-2">
                        <li
                            v-for="(team, index) in podium.concat(teams.filter((item) => !podium.includes(item)))"
                            :key="team.id"
                            class="demo-reveal flex items-center gap-3 rounded-2xl border border-white/10 bg-white/5 p-3"
                            :class="{ 'demo-reveal--first': index === 0 }"
                            :style="{ animationDelay: `${(3 - index) * 0.45}s` }"
                        >
                            <b class="w-6 text-center text-amber-200">{{ index + 1 }}</b>
                            <TeamAvatar :avatar="team.avatar" :color="team.color" size="sm" />
                            <strong class="flex-1">{{ team.name }}</strong>
                            <span class="font-black text-amber-200">+{{ [300, 200, 100, 50][index] }}</span>
                        </li>
                    </ol>
                </article>
                <article class="royal-glass p-5">
                    <h3 class="font-black">Podium final</h3>
                    <p class="mt-1 text-sm text-violet-100/55">
                        Écran sombre, 3-2-1, le podium avec les photos, confettis et feux d’artifice aux couleurs du vainqueur.
                    </p>
                    <button type="button" class="royal-button royal-button--gold mt-4" @click="showCeremony = true">
                        <Play class="h-4 w-4" /> Lancer
                    </button>
                </article>
                <article class="royal-glass p-5">
                    <h3 class="font-black">Message sur le téléphone</h3>
                    <p class="mt-1 text-sm text-violet-100/55">« Votre équipe gagne +X », avec une vibration.</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="button" class="royal-button royal-button--gold" @click="playToast(300)">Gain</button>
                        <button type="button" class="royal-button royal-button--ghost" @click="playToast(-500)">Perte</button>
                    </div>
                </article>
            </div>

            <!-- Lot C -->
            <h2 class="mt-12 text-2xl font-black text-amber-200">Lot C · Les cartes pouvoir et la galerie</h2>
            <p class="mt-1 text-sm text-violet-100/55">Touchez une carte pour rejouer son animation.</p>
            <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
                <button
                    v-for="card in sortedCards"
                    :key="card.key"
                    type="button"
                    class="royal-glass flex flex-col items-center gap-3 p-4 text-center transition hover:border-amber-300/50"
                    :title="card.description"
                    @click="playCard(card.key)"
                >
                    <CardSignature :key="`${card.key}-${replays[card.key] ?? 0}`" :card-key="card.key" size="md" />
                    <strong class="text-sm">{{ card.name }}</strong>
                    <small class="text-xs text-violet-100/45">{{ SIGNATURES[signatureOf(card.key)].name }}</small>
                </button>
            </div>
            <article class="royal-glass mt-5 p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="font-black">Carte de la galerie</h3>
                        <p class="mt-1 text-sm text-violet-100/55">
                            Chaque boutique prend la couleur de son équipe et se retourne quand elle change de mains.
                        </p>
                    </div>
                    <button type="button" class="royal-button royal-button--gold" @click="flipStore">
                        <Play class="h-4 w-4" /> Une boutique change de mains
                    </button>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <div
                        v-for="store in stores"
                        :key="store.id"
                        class="rounded-2xl border p-4"
                        :class="{ 'demo-flip': flipped.includes(store.id) }"
                        :style="{
                            borderColor: `${store.owner.color}66`,
                            background: `color-mix(in srgb, ${store.owner.color} 16%, rgba(0,0,0,.25))`,
                            color: store.owner.color,
                        }"
                    >
                        <strong class="block text-white">{{ store.name }}</strong>
                        <small class="font-bold">{{ store.owner.name }}</small>
                    </div>
                </div>
            </article>

            <!-- Liquidation, stores and powers -->
            <h2 class="mt-12 text-2xl font-black text-amber-200">Liquidation, conquêtes et pouvoirs</h2>
            <div class="mt-4 grid gap-5 lg:grid-cols-3">
                <article class="royal-glass p-5">
                    <h3 class="font-black">Victoire en liquidation</h3>
                    <p class="mt-1 text-sm text-violet-100/55">Face-à-face, choc, chute du perdant, butin qui change de camp, verdict.</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="button" class="royal-button royal-button--gold" @click="playDuel('eliminated')">Élimination</button>
                        <button type="button" class="royal-button royal-button--ghost" @click="playDuel('bankrupt')">Faillite</button>
                        <button type="button" class="royal-button royal-button--ghost" @click="playDuel('saved')">Ange Gardien</button>
                    </div>
                </article>
                <article class="royal-glass p-5">
                    <h3 class="font-black">Début d’un duel</h3>
                    <p class="mt-1 text-sm text-violet-100/55">
                        Les deux équipes face à face, ce qu’elles possèdent, et ce que le perdant va perdre.
                    </p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="button" class="royal-button royal-button--gold" @click="playDuelIntro(false)">Mode élimination</button>
                        <button type="button" class="royal-button royal-button--ghost" @click="playDuelIntro(true)">Mode faillite</button>
                    </div>
                </article>
                <article class="royal-glass p-5">
                    <h3 class="font-black">Boutiques récupérées</h3>
                    <p class="mt-1 text-sm text-violet-100/55">
                        En plein écran : les enseignes tombent sur les équipes servies, ou passent de l’équipe qui les perd à celle qui les prend.
                    </p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="button" class="royal-button royal-button--gold" @click="playCapture('distribution')">Distribution</button>
                        <button type="button" class="royal-button royal-button--ghost" @click="playCapture('stolen')">Boutiques conquises</button>
                        <button type="button" class="royal-button royal-button--ghost" @click="playCapture('distribution', 5)">
                            Avec objectif (faillite)
                        </button>
                    </div>
                </article>
                <article class="royal-glass p-5">
                    <h3 class="font-black">Carte pouvoir en plein écran</h3>
                    <p class="mt-1 text-sm text-violet-100/55">
                        La carte jouée, le temps de réaction de l’équipe visée, puis l’effet et ce qui change de camp.
                    </p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="button" class="royal-button royal-button--gold" @click="playPower(false)">Carte qui touche</button>
                        <button type="button" class="royal-button royal-button--ghost" @click="playPower(true)">Carte bloquée</button>
                    </div>
                </article>
                <article class="royal-glass p-5">
                    <h3 class="font-black">Activation d’un pouvoir</h3>
                    <p class="mt-1 text-sm text-violet-100/55">La carte part de l’équipe qui la joue, se retourne et lance son animation.</p>
                    <button type="button" class="royal-button royal-button--gold mt-4" @click="playReveal">
                        <Play class="h-4 w-4" /> Carte au hasard
                    </button>
                    <div v-if="revealCard" class="mt-4 flex justify-center overflow-hidden py-2">
                        <CardReveal :key="revealCard.id" :card-key="revealCard.key" :name="revealCard.name" :color="teams[0].color" />
                    </div>
                </article>
            </div>
            <article class="royal-glass mt-5 p-5">
                <h3 class="font-black">Effets de transfert</h3>
                <p class="mt-1 text-sm text-violet-100/55">Ce qui passe d’une équipe à l’autre, avec le montant au-dessus de l’équipe qui reçoit.</p>
                <div class="mt-5 grid gap-8 lg:grid-cols-2">
                    <div v-for="transfer in TRANSFERS" :key="transfer.kind">
                        <p class="mb-8 text-sm font-black text-amber-200">{{ transfer.name }}</p>
                        <TransferEffect :from="side(3)" :to="side(0)" :kind="transfer.kind" :amount="transfer.amount" />
                    </div>
                </div>
            </article>
            <article class="royal-glass mt-5 p-5">
                <h3 class="font-black">Messages sur le téléphone</h3>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" class="royal-button royal-button--gold" @click="playStoresToast(2)">Boutiques gagnées</button>
                    <button type="button" class="royal-button royal-button--ghost" @click="playStoresToast(-3)">Boutiques perdues</button>
                </div>
            </article>
            <div class="mt-5 grid gap-5 lg:grid-cols-2">
                <article class="royal-glass p-5">
                    <h3 class="font-black">Effets sur le téléphone des joueurs</h3>
                    <p class="mt-1 text-sm text-violet-100/55">
                        L’écran tremble, s’illumine ou clignote selon ce qui arrive à l’équipe, avec une vibration (sauf sur iPhone).
                    </p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button v-for="item in JOLTS" :key="item.kind" type="button" class="royal-button royal-button--ghost" @click="playJolt(item)">
                            {{ item.name }}
                        </button>
                    </div>
                </article>
                <article class="royal-glass p-5">
                    <h3 class="font-black">Animations illustrées</h3>
                    <p class="mt-1 text-sm text-violet-100/55">Les effets dessinés utilisés dans les cinématiques.</p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button
                            v-for="item in LOTTIES"
                            :key="item.key"
                            type="button"
                            class="royal-button royal-button--ghost"
                            @click="playLottie(item.key)"
                        >
                            {{ item.name }}
                        </button>
                    </div>
                    <div class="relative mt-4 h-64 overflow-hidden rounded-2xl bg-black/40">
                        <LottieFx v-if="lottie" :key="lottie.key" :name="lottie.name" class="absolute inset-0" />
                    </div>
                </article>
            </div>

            <!-- Landscapes and sounds -->
            <h2 class="mt-12 text-2xl font-black text-amber-200">Paysages et sons</h2>
            <p class="mt-1 text-sm text-violet-100/55">Touchez un paysage pour écouter son ambiance ; touchez-le encore pour l’arrêter.</p>
            <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                <button
                    v-for="landscape in landscapes"
                    :key="landscape.key"
                    type="button"
                    class="relative h-36 overflow-hidden rounded-3xl border text-left"
                    :class="playing === landscape.key ? 'border-amber-300' : 'border-white/10'"
                    :aria-pressed="playing === landscape.key"
                    @click="playLandscape(landscape.key)"
                >
                    <LandscapeBackdrop :landscape="landscape.key" contained />
                    <span class="absolute left-3 top-3 rounded-full bg-black/40 px-3 py-1 text-sm font-black">
                        {{ playing === landscape.key ? '🔊 ' : '' }}{{ landscape.name }}
                    </span>
                </button>
            </div>
            <div class="royal-glass mt-5 flex flex-wrap gap-2 p-5">
                <button v-for="sound in SOUNDS" :key="sound.key" type="button" class="royal-button royal-button--ghost" @click="sfx(sound.key)">
                    {{ sound.name }}
                </button>
                <button type="button" class="royal-button royal-button--gold" @click="fanfare()">Fanfare de victoire</button>
            </div>
        </div>

        <PhaseCurtain :title="curtain?.title ?? null" :subtitle="curtain?.subtitle" />
        <FinalCeremony v-if="showCeremony" :podium="podium" @count="sfx('tick')" @podium="onPodium" @crown="onCrown" @close="showCeremony = false" />
        <PhoneJolt :jolt="jolt" />
        <PointsToast :delta="toast" :stores="storesToast" />
        <LiquidationVictory
            v-if="duel"
            :key="duel.key"
            :winner="side(0)"
            :loser="side(3)"
            :points="850"
            :stores="3"
            :outcome="duel.outcome"
            @beat="onDuelBeat"
            @close="duel = null"
        />
        <StoreCapture v-if="capture" :key="capture.id" :capture="capture" @arrive="sfx('cash')" @done="capture = null" />
        <DuelIntro
            v-if="duelIntro"
            :key="duelIntro.key"
            :first="stake(0, 1850, 3)"
            :second="stake(3, 920, 2)"
            subtitle="Épreuve : Quiz royal"
            :bankruptcy="duelIntro.bankruptcy"
            @beat="onIntroBeat"
            @close="duelIntro = null"
        />
        <PowerCinematic
            v-if="power"
            :key="power.key"
            :source="side(0)"
            :targets="[side(3)]"
            :card-key="power.card.key"
            :card-name="power.card.name"
            description="Vole 350 points à l’équipe visée."
            hostile
            :status="power.status"
            :failed="power.blocked && power.status === 'resolved'"
            :result="power.status === 'resolved' ? (power.blocked ? 'Bloquée par un bouclier' : '350 points volés') : null"
            :transfer="power.status === 'resolved' ? powerTransfer : null"
            :seconds="power.seconds"
            :reaction-seconds="4"
            @beat="onPowerBeat"
            @close="power = null"
        />
    </main>
</template>

<style scoped>
.demo-tense {
    animation: demo-tense 1s ease-in-out infinite;
}
@keyframes demo-tense {
    50% {
        transform: scale(1.08);
        box-shadow: 0 0 22px 4px rgba(244, 63, 94, 0.45);
    }
}
.demo-reveal {
    animation: demo-reveal 0.5s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.demo-reveal--first {
    border-color: rgba(252, 211, 77, 0.6);
    animation-name: demo-reveal-first;
    animation-duration: 0.9s;
}
@keyframes demo-reveal {
    from {
        opacity: 0;
        transform: translateX(-40px);
    }
}
@keyframes demo-reveal-first {
    0% {
        opacity: 0;
        transform: scale(0.6);
    }
    60% {
        opacity: 1;
        transform: scale(1.05);
        box-shadow: 0 0 40px rgba(252, 211, 77, 0.5);
    }
}
.demo-flip {
    animation: demo-flip 1.2s ease-in-out;
}
@keyframes demo-flip {
    50% {
        transform: rotateY(90deg);
    }
}
@media (prefers-reduced-motion: reduce) {
    .demo-tense,
    .demo-reveal,
    .demo-flip {
        animation: none;
    }
}
</style>
