<script setup lang="ts">
import { Crown, LockKeyhole, Target, Trophy } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

export type RoyalNumberPlayer = { id: number; nickname: string; avatar?: string | null; team_id: number };
export type RoyalNumberReveal = { participant: RoyalNumberPlayer; value: number; difference: number };
const props = defineProps<{
    players: RoyalNumberPlayer[];
    participantScores: Record<number, number>;
    eligibleParticipantIds: number[];
    submittedParticipantIds: number[];
    reveal: RoyalNumberReveal[];
    target: number | null;
    suddenDeath: boolean;
    round: number;
    viewerParticipantId: number | null;
    allAnswered: boolean;
    disabled?: boolean;
}>();
const emit = defineEmits<{ answer: [value: number]; continue: [] }>();
const choice = ref(50);
const countdown = ref(3);
let timer: ReturnType<typeof setInterval> | null = null;
const revealed = computed(() => props.allAnswered && countdown.value === 0);
const viewerEligible = computed(() => props.viewerParticipantId !== null && props.eligibleParticipantIds.includes(props.viewerParticipantId));
const viewerSubmitted = computed(() => props.viewerParticipantId !== null && props.submittedParticipantIds.includes(props.viewerParticipantId));
const leaders = computed(() => {
    if (!props.reveal.length) return [];
    const best = Math.min(...props.reveal.map((entry) => entry.difference));
    return props.reveal.filter((entry) => entry.difference === best);
});
const startReveal = () => {
    if (timer) clearInterval(timer);
    countdown.value = 3;
    if (!props.allAnswered) return;
    timer = setInterval(() => {
        countdown.value -= 1;
        if (countdown.value <= 0 && timer) {
            clearInterval(timer);
            timer = null;
        }
    }, 700);
};
watch(() => props.allAnswered, startReveal, { immediate: true });
onBeforeUnmount(() => timer && clearInterval(timer));
</script>

<template>
    <section class="royal-special">
        <header>
            <div>
                <span>{{ suddenDeath ? 'DÉPARTAGE ROYAL' : 'MANCHE ' + round + ' / 3' }}</span>
                <h3>Le Nombre Royal</h3>
                <p>Approchez-vous du tirage secret entre 0 et 100.</p>
            </div>
            <div class="target" :class="{ revealed }">
                <Target /><strong>{{ revealed ? target : '??' }}</strong
                ><small>{{ revealed ? 'nombre tiré' : 'tirage secret' }}</small>
            </div>
        </header>
        <div class="players">
            <article
                v-for="player in players"
                :key="player.id"
                :class="{
                    inactive: !eligibleParticipantIds.includes(player.id),
                    winner: revealed && leaders.some((entry) => entry.participant.id === player.id),
                }"
            >
                <div class="avatar">{{ player.avatar || '♛' }}</div>
                <div>
                    <strong>{{ player.nickname }}</strong
                    ><span>{{ participantScores[player.id] ?? 0 }} pt</span>
                </div>
                <LockKeyhole v-if="submittedParticipantIds.includes(player.id) && !revealed" />
                <template v-if="revealed"
                    ><b>{{ reveal.find((entry) => entry.participant.id === player.id)?.value ?? '—' }}</b
                    ><small>écart {{ reveal.find((entry) => entry.participant.id === player.id)?.difference ?? '—' }}</small></template
                >
                <small v-else-if="!eligibleParticipantIds.includes(player.id)">Spectateur</small
                ><small v-else>{{ submittedParticipantIds.includes(player.id) ? 'Choix verrouillé' : 'Réfléchit…' }}</small>
            </article>
        </div>
        <div v-if="viewerEligible && !viewerSubmitted && !allAnswered" class="private">
            <span>VOTRE NOMBRE SECRET</span><output>{{ choice }}</output
            ><input v-model.number="choice" type="range" min="0" max="100" step="1" :disabled="disabled" />
            <div class="scale"><span>0</span><span>50</span><span>100</span></div>
            <button class="royal-button royal-button--gold" type="button" :disabled="disabled" @click="emit('answer', choice)">
                <LockKeyhole /> Verrouiller {{ choice }}
            </button>
        </div>
        <div v-else-if="!allAnswered" class="waiting">
            <Crown />{{ viewerSubmitted ? 'Votre nombre est verrouillé. Attente des autres joueurs…' : 'Observez le départage en direct…' }}
        </div>
        <div v-if="allAnswered && !revealed" class="countdown">
            <span>Révélation dans</span><strong>{{ countdown }}</strong>
        </div>
        <div v-if="revealed" class="result">
            <Trophy /><strong
                >{{ leaders.map((entry) => entry.participant.nickname).join(' et ') }}
                {{ leaders.length > 1 ? 'marquent 1 point' : 'marque 1 point' }}</strong
            ><button class="royal-button royal-button--gold" type="button" @click="emit('continue')">
                {{ suddenDeath ? 'Continuer le départage' : round >= 3 ? 'Voir le résultat' : 'Manche suivante' }}
            </button>
        </div>
    </section>
</template>

<style scoped>
.royal-special {
    position: relative;
    overflow: hidden;
    border: 1px solid #fcd34d44;
    border-radius: 28px;
    padding: clamp(18px, 4vw, 34px);
    background: radial-gradient(circle at 80% 5%, #f6c45329, transparent 28%), linear-gradient(145deg, #241039, #130824);
}
header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
}
header span,
.private > span {
    color: #fcd34d;
    font-size: 0.78rem;
    font-weight: 900;
    letter-spacing: 0.16em;
}
h3 {
    margin: 0.25rem 0;
    font-size: clamp(2rem, 6vw, 3.5rem);
    font-weight: 950;
}
header p,
.players span,
.players small {
    color: #c4b5fd;
}
.target {
    width: 145px;
    aspect-ratio: 1;
    flex: none;
    display: grid;
    place-items: center;
    align-content: center;
    border: 2px solid #fcd34d55;
    border-radius: 50%;
    background: #1a0a2e;
}
.target svg {
    color: #fcd34d;
}
.target strong {
    font-size: 2.6rem;
}
.target.revealed {
    background: linear-gradient(145deg, #f9dc78, #b87c16);
    color: #2a123e;
    box-shadow: 0 0 55px #fcd34d66;
}
.players {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
    gap: 12px;
    margin-top: 24px;
}
.players article {
    min-height: 105px;
    display: grid;
    grid-template-columns: auto 1fr auto;
    align-items: center;
    gap: 10px;
    padding: 14px;
    border: 1px solid #ffffff1a;
    border-radius: 18px;
    background: #ffffff0e;
}
.players article.inactive {
    opacity: 0.5;
}
.players article.winner {
    border-color: #fcd34d;
    box-shadow: 0 0 28px #fcd34d33;
}
.avatar {
    width: 42px;
    height: 42px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: #5b2b72;
    color: #fde68a;
}
.players article > div:nth-child(2) {
    display: flex;
    flex-direction: column;
}
.players b {
    color: #fde68a;
    font-size: 1.4rem;
}
.private {
    margin-top: 22px;
    padding: 22px;
    text-align: center;
    border-radius: 22px;
    background: #ffffff0f;
}
.private output {
    display: block;
    font-size: 4rem;
    line-height: 1;
    font-weight: 950;
    color: #fde68a;
}
.private input {
    width: 100%;
    accent-color: #f6c453;
}
.scale {
    display: flex;
    justify-content: space-between;
    color: #a78bfa;
}
.private button {
    width: 100%;
    margin-top: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}
.waiting,
.result {
    margin-top: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 16px;
    border-radius: 18px;
    background: #ffffff0f;
    color: #ddd6fe;
}
.result {
    color: #fde68a;
    border: 1px solid #fcd34d55;
}
.result button {
    margin-left: auto;
}
.countdown {
    position: absolute;
    inset: 0;
    z-index: 5;
    display: grid;
    place-content: center;
    text-align: center;
    background: #0c0419d9;
    backdrop-filter: blur(7px);
}
.countdown span {
    color: #fde68a;
    letter-spacing: 0.2em;
    font-weight: 900;
}
.countdown strong {
    font-size: 8rem;
    line-height: 1;
}
@media (max-width: 640px) {
    header {
        align-items: flex-start;
    }
    .target {
        width: 105px;
    }
    .result {
        flex-wrap: wrap;
    }
    .result button {
        width: 100%;
        margin-left: 0;
    }
}
</style>
