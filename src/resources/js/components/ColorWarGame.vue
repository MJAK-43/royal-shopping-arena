<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

export type ColorWarTeam = { id: number; name: string; color?: string };
const props = defineProps<{
    teams: ColorWarTeam[];
    assignments: { red: number[]; blue: number[] };
    redClicks: number;
    blueClicks: number;
    personalClicks: number;
    viewerColor: 'red' | 'blue' | null;
    presentedAt?: string | null;
    durationSeconds?: number;
    disabled?: boolean;
    demo?: boolean;
    /** The name shown for a team: its player's name rather than "Équipe N". */
    teamLabel?: (team: { id: number; name: string }) => string;
}>();
const emit = defineEmits<{ click: [count: number]; demoResult: [result: { player: number; bot: number }] }>();
const now = ref(Date.now());
const optimisticRed = ref(0);
const optimisticBlue = ref(0);
const demoRed = ref(0);
const demoBlue = ref(0);
const demoStartedAt = ref<number | null>(null);
const demoReported = ref(false);
let clock: ReturnType<typeof setInterval>;
let flushTimer: ReturnType<typeof setTimeout> | null = null;
let pending = 0;
const startsAt = computed(() =>
    props.demo ? (demoStartedAt.value ?? now.value) + 3000 : props.presentedAt ? new Date(props.presentedAt).getTime() + 3000 : Date.now(),
);
const endsAt = computed(() => startsAt.value + (props.durationSeconds ?? 30) * 1000);
const countdown = computed(() => Math.max(0, Math.ceil((startsAt.value - now.value) / 1000)));
const remaining = computed(() =>
    props.demo && demoStartedAt.value === null ? (props.durationSeconds ?? 30) : Math.max(0, (endsAt.value - now.value) / 1000),
);
const demoStarted = computed(() => demoStartedAt.value !== null);
const running = computed(() => (!props.demo || demoStarted.value) && countdown.value === 0 && remaining.value > 0);
const demoFinished = computed(() => props.demo && demoStarted.value && remaining.value === 0);
// Test mode: the admin plays Red against the computer, which clicks Blue at a human-like pace.
const startDemo = () => {
    demoRed.value = 0;
    demoBlue.value = 0;
    demoReported.value = false;
    demoStartedAt.value = Date.now();
};
const redTotal = computed(() => (props.demo ? demoRed.value : props.redClicks + optimisticRed.value));
const blueTotal = computed(() => (props.demo ? demoBlue.value : props.blueClicks + optimisticBlue.value));
const redPercent = computed(() => Math.max(0, Math.min(100, 50 + (redTotal.value - blueTotal.value) * 0.5)));
const bluePercent = computed(() => 100 - redPercent.value);
const redNames = computed(() =>
    props.teams
        .filter((team) => props.assignments.red.includes(team.id))
        .map((team) => props.teamLabel?.(team) ?? team.name)
        .join(' + '),
);
const blueNames = computed(() =>
    props.teams
        .filter((team) => props.assignments.blue.includes(team.id))
        .map((team) => props.teamLabel?.(team) ?? team.name)
        .join(' + '),
);
const flush = () => {
    if (!pending) return;
    emit('click', pending);
    pending = 0;
};
const press = (color?: 'red' | 'blue') => {
    const activeColor = color ?? props.viewerColor;
    if (!activeColor || !running.value || props.disabled) return;
    if (props.demo) {
        if (activeColor === 'red') demoRed.value++;
        return;
    }
    if (activeColor === 'red') optimisticRed.value++;
    else optimisticBlue.value++;
    pending++;
    navigator.vibrate?.(12);
    if (flushTimer) clearTimeout(flushTimer);
    flushTimer = setTimeout(flush, 120);
};
onMounted(
    () =>
        (clock = setInterval(() => {
            now.value = Date.now();
            if (props.demo && running.value && Math.random() < 0.31) demoBlue.value++;
            if (demoFinished.value && !demoReported.value) {
                demoReported.value = true;
                emit('demoResult', { player: demoRed.value, bot: demoBlue.value });
            }
        }, 50)),
);
watch(
    () => props.redClicks,
    () => (optimisticRed.value = 0),
);
watch(
    () => props.blueClicks,
    () => (optimisticBlue.value = 0),
);
onBeforeUnmount(() => {
    clearInterval(clock);
    if (flushTimer) clearTimeout(flushTimer);
    flush();
});
</script>

<template>
    <section class="war">
        <header>
            <div>
                <span>DUEL D’ÉQUIPES</span>
                <h3>Guerre des Couleurs</h3>
                <p>Chaque clic conquiert le territoire adverse.</p>
            </div>
            <div class="timer">
                <small>{{ countdown > 0 ? 'DÉPART DANS' : 'TEMPS RESTANT' }}</small
                ><strong>{{ countdown > 0 ? countdown : remaining.toFixed(1) + 's' }}</strong>
            </div>
        </header>
        <div class="totals">
            <div class="red">
                <strong>ROUGE</strong><b>{{ redPercent.toFixed(1) }} %</b><small>{{ redTotal }} clics · {{ redNames }}</small>
            </div>
            <div class="blue">
                <strong>BLEU</strong><b>{{ bluePercent.toFixed(1) }} %</b><small>{{ blueTotal }} clics · {{ blueNames }}</small>
            </div>
        </div>
        <div class="gauge">
            <div class="red-fill" :style="{ width: redPercent + '%' }">{{ redPercent.toFixed(0) }}%</div>
            <div class="blue-fill" :style="{ width: bluePercent + '%' }">{{ bluePercent.toFixed(0) }}%</div>
        </div>
        <div v-if="countdown > 0 && (!demo || demoStarted)" class="countdown">
            <span>Préparez-vous</span><strong>{{ countdown }}</strong>
        </div>
        <div v-if="demo" class="demo-switch">
            <span v-if="demoFinished" class="demo-result">
                {{ demoRed > demoBlue ? 'Victoire de Rouge (vous) !' : demoRed < demoBlue ? 'Victoire de Bleu (ordinateur)' : 'Égalité parfaite' }}
            </span>
            <button v-if="!demoStarted || demoFinished" class="active" @click="startDemo">
                {{ demoStarted ? 'Rejouer contre l’ordinateur' : 'Lancer le duel contre l’ordinateur' }}
            </button>
            <span v-else class="demo-result">Vous êtes Rouge · l’ordinateur joue Bleu</span>
        </div>
        <button
            v-if="viewerColor || demo"
            type="button"
            class="battle-button"
            :class="demo ? 'red' : viewerColor"
            :disabled="disabled || !running"
            @pointerdown.prevent="press(demo ? 'red' : undefined)"
        >
            <span>CLIQUEZ !</span><strong>{{ demo ? demoRed : personalClicks + (viewerColor === 'red' ? optimisticRed : optimisticBlue) }}</strong
            ><small>clics personnels</small>
        </button>
        <p v-else class="spectator">Écran public · suivez la jauge en temps réel</p>
    </section>
</template>

<style scoped>
.war {
    position: relative;
    overflow: hidden;
    border: 1px solid #ffffff1f;
    border-radius: 26px;
    padding: clamp(18px, 3vw, 30px);
    background: #170a2a;
}
header {
    display: flex;
    justify-content: space-between;
    gap: 20px;
}
header span {
    color: #fcd34d;
    font-size: 0.75rem;
    font-weight: 900;
    letter-spacing: 0.15em;
}
h3 {
    margin: 0.25rem 0;
    font-size: clamp(2rem, 5vw, 3.2rem);
    font-weight: 950;
}
header p,
small {
    color: #c4b5fd;
}
.timer {
    text-align: center;
    padding: 10px 18px;
    border-radius: 16px;
    background: #ffffff0f;
}
.timer small,
.timer strong {
    display: block;
}
.timer strong {
    font-size: 2rem;
    color: #fde68a;
}
.totals {
    display: flex;
    justify-content: space-between;
    margin: 24px 0 12px;
}
.totals > div {
    display: flex;
    flex-direction: column;
}
.totals .blue {
    text-align: right;
}
.totals b {
    font-size: 2rem;
}
.red {
    color: #fb7185;
}
.blue {
    color: #60a5fa;
}
.gauge {
    height: 76px;
    display: flex;
    overflow: hidden;
    border: 5px solid #ffffff12;
    border-radius: 20px;
    background: #0d0618;
}
.gauge > div {
    display: grid;
    place-items: center;
    min-width: 0;
    font-size: 1.25rem;
    font-weight: 950;
    transition: width 0.18s ease;
}
.red-fill {
    background: linear-gradient(90deg, #be123c, #fb7185);
}
.blue-fill {
    background: linear-gradient(90deg, #60a5fa, #1d4ed8);
}
.battle-button {
    width: 100%;
    min-height: 180px;
    margin-top: 20px;
    border-radius: 28px;
    display: grid;
    place-content: center;
    gap: 3px;
    box-shadow:
        inset 0 -10px 0 #0003,
        0 18px 40px #0005;
    touch-action: manipulation;
    user-select: none;
}
.battle-button:active {
    transform: translateY(5px);
    box-shadow: inset 0 -4px 0 #0003;
}
.battle-button.red {
    background: linear-gradient(145deg, #fb7185, #be123c);
}
.battle-button.blue {
    background: linear-gradient(145deg, #60a5fa, #1d4ed8);
}
.battle-button span {
    font-size: 1.6rem;
    font-weight: 950;
}
.battle-button strong {
    font-size: 3rem;
}
.battle-button small {
    color: #fff;
}
.countdown {
    position: absolute;
    inset: 0;
    z-index: 3;
    display: grid;
    place-content: center;
    text-align: center;
    background: #10051fe8;
}
.countdown span {
    color: #fde68a;
    font-weight: 900;
    letter-spacing: 0.2em;
}
.countdown strong {
    font-size: 8rem;
}
.spectator {
    text-align: center;
    margin-top: 18px;
    color: #c4b5fd;
}
.demo-switch {
    display: flex;
    gap: 8px;
    margin-top: 18px;
}
.demo-switch button {
    flex: 1;
    padding: 10px;
    border-radius: 12px;
    background: #ffffff12;
}
.demo-result {
    align-self: center;
    font-weight: 900;
    color: #fde68a;
}
.demo-switch button.active {
    outline: 2px solid #fde68a;
}
@media (max-width: 640px) {
    header {
        flex-direction: column;
    }
    .totals small {
        max-width: 140px;
    }
    .gauge {
        height: 62px;
    }
}
</style>
