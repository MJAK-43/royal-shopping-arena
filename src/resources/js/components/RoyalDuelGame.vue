<script setup lang="ts">
import { Crown, LockKeyhole, Swords, UserRound, Link2 } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

export type RoyalDuelPlayer = { id: number; nickname: string; avatar?: string | null; team_id: number };
export type RoyalDuelReveal = { participant: RoyalDuelPlayer; choice: string };

type CardName = 'Roi' | 'Citoyen' | 'Esclave';

const props = withDefaults(
    defineProps<{
        modelValue: string | number;
        players: RoyalDuelPlayer[];
        scores: Record<number, number>;
        inventory: Record<number, Record<CardName, number>>;
        submittedParticipantIds?: number[];
        reveal?: RoyalDuelReveal[];
        viewerParticipantId?: number | null;
        round?: number;
        game?: number;
        games?: number;
        confrontation?: number;
        disabled?: boolean;
        allAnswered?: boolean;
        canContinue?: boolean;
    }>(),
    {
        submittedParticipantIds: () => [],
        reveal: () => [],
        viewerParticipantId: null,
        round: 1,
        game: 1,
        games: 5,
        confrontation: 1,
        disabled: false,
        allAnswered: false,
        canContinue: false,
    },
);

const emit = defineEmits<{ 'update:modelValue': [value: string]; submit: []; continue: [] }>();
const cards: { value: CardName; rule: string; tone: string }[] = [
    { value: 'Roi', rule: 'Batte le Citoyen', tone: 'king' },
    { value: 'Citoyen', rule: "Batte l'Esclave", tone: 'citizen' },
    { value: 'Esclave', rule: 'Batte le Roi', tone: 'slave' },
];
const countdown = ref<number | null>(null);
const revealed = ref(false);
let timer: ReturnType<typeof setInterval> | null = null;

const viewer = computed(() => props.players.find((player) => player.id === props.viewerParticipantId));
const isPrivatePlayer = computed(() => Boolean(viewer.value));
const revealFor = (player?: RoyalDuelPlayer) => props.reveal.find((item) => item.participant.id === player?.id);
const hasDeposited = (player?: RoyalDuelPlayer) => Boolean(player && props.submittedParticipantIds.includes(player.id));
const score = (player?: RoyalDuelPlayer) => (player ? Number(props.scores[player.team_id] ?? 0) : 0);
const remaining = (card: CardName) => (viewer.value ? Number(props.inventory[viewer.value.id]?.[card] ?? 0) : 0);

const cardIcon = (card?: string) => (card === 'Roi' ? Crown : card === 'Citoyen' ? UserRound : Link2);
const winnerText = computed(() => {
    const first = revealFor(props.players[0]);
    const second = revealFor(props.players[1]);
    if (!first || !second) return '';
    if (first.choice === second.choice) {
        // Both hands are identical after a tie: the game ends when the last card has been played.
        const cardsLeft = Object.values(props.inventory[first.participant.id] ?? {}).reduce((sum, count) => sum + Number(count), 0);
        return cardsLeft <= 1
            ? 'Plus aucune carte : partie nulle, 1 point pour chaque équipe'
            : 'Même carte : la partie continue avec les cartes restantes';
    }
    const wins: Record<string, string> = { Roi: 'Citoyen', Citoyen: 'Esclave', Esclave: 'Roi' };
    return `${wins[first.choice] === second.choice ? first.participant.nickname : second.participant.nickname} remporte la partie (+1 point)`;
});

const stopCountdown = () => {
    if (timer) clearInterval(timer);
    timer = null;
};

const startReveal = () => {
    stopCountdown();
    revealed.value = false;
    countdown.value = 3;
    timer = setInterval(() => {
        if (countdown.value === null) return;
        if (countdown.value > 1) {
            countdown.value -= 1;
            return;
        }
        stopCountdown();
        countdown.value = null;
        revealed.value = true;
    }, 1000);
};

watch(
    () => props.allAnswered,
    (value) => {
        if (value) startReveal();
        else {
            stopCountdown();
            countdown.value = null;
            revealed.value = false;
        }
    },
    { immediate: true },
);
onBeforeUnmount(stopCountdown);
</script>

<template>
    <section class="royal-duel" aria-live="polite">
        <header class="duel-heading">
            <div>
                <p class="eyebrow">{{ game > games ? 'Partie décisive' : `Partie ${game} / ${games}` }} · confrontation {{ confrontation }}</p>
                <h2>Duel Royal</h2>
                <p>Roi bat Citoyen · Citoyen bat Esclave · Esclave bat Roi</p>
            </div>
            <span class="target"><Swords /> {{ games }} parties</span>
        </header>

        <div class="scoreboard">
            <article v-for="(player, index) in players" :key="player.id" :class="['player-score', index === 1 && 'player-score--right']">
                <span>{{ player.nickname }}</span>
                <strong>{{ score(player) }}</strong>
            </article>
            <div class="versus">VS</div>
        </div>

        <div class="arena">
            <div v-for="player in players" :key="`slot-${player.id}`" class="slot-wrap">
                <div :class="['battle-card', hasDeposited(player) && 'battle-card--locked', revealed && 'battle-card--revealed']">
                    <template v-if="revealed && revealFor(player)">
                        <component :is="cardIcon(revealFor(player)?.choice)" class="card-symbol" />
                        <strong>{{ revealFor(player)?.choice }}</strong>
                    </template>
                    <template v-else-if="hasDeposited(player)">
                        <Crown class="card-back-crown" />
                        <span>ROYAL</span>
                    </template>
                    <template v-else>
                        <LockKeyhole class="empty-icon" />
                        <span>En attente</span>
                    </template>
                </div>
                <small>{{ hasDeposited(player) ? (revealed ? 'Carte révélée' : 'Carte verrouillée') : 'Aucun dépôt' }}</small>
            </div>

            <div v-if="countdown !== null" class="reveal-countdown">
                <span>Révélation</span>
                <strong :key="countdown">{{ countdown }}</strong>
            </div>
        </div>

        <div v-if="revealed" class="result-banner">
            <Crown />
            <strong>{{ winnerText }}</strong>
            <button v-if="canContinue" type="button" class="royal-button royal-button--gold" @click="emit('continue')">Continuer</button>
        </div>

        <div v-else-if="isPrivatePlayer && !hasDeposited(viewer)" class="private-hand">
            <div class="private-title">
                <LockKeyhole />
                <div>
                    <strong>Votre main privée</strong
                    ><span>5 cartes par partie : une carte jouée en égalité est défaussée · votre choix reste invisible jusqu’au second dépôt.</span>
                </div>
            </div>
            <div class="hand-grid">
                <button
                    v-for="card in cards"
                    :key="card.value"
                    type="button"
                    :disabled="disabled || remaining(card.value) < 1"
                    :class="['hand-card', `hand-card--${card.tone}`, String(modelValue) === card.value && 'hand-card--selected']"
                    @click="emit('update:modelValue', card.value)"
                >
                    <component :is="cardIcon(card.value)" />
                    <strong>{{ card.value }}</strong>
                    <span>{{ card.rule }}</span>
                    <b>× {{ remaining(card.value) }}</b>
                </button>
            </div>
            <button type="button" class="royal-button royal-button--gold lock-button" :disabled="disabled || !modelValue" @click="emit('submit')">
                <LockKeyhole /> Verrouiller cette carte
            </button>
        </div>

        <div v-else-if="!allAnswered" class="waiting-banner">
            <LockKeyhole />
            <span>{{ isPrivatePlayer ? "Carte déposée. En attente de l'adversaire…" : 'En attente des deux dépôts privés…' }}</span>
        </div>
    </section>
</template>

<style scoped>
.royal-duel {
    border: 1px solid rgba(246, 196, 83, 0.28);
    border-radius: 28px;
    padding: clamp(16px, 3vw, 28px);
    background: radial-gradient(circle at 50% 0, rgba(122, 67, 151, 0.25), transparent 42%), rgba(19, 7, 39, 0.72);
}
.duel-heading,
.scoreboard,
.private-title {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}
.duel-heading h2 {
    margin: 3px 0;
    font-size: clamp(1.65rem, 4vw, 2.5rem);
    font-weight: 900;
}
.duel-heading p {
    color: rgba(237, 233, 254, 0.68);
}
.eyebrow {
    color: #fcd34d !important;
    font-size: 0.78rem;
    font-weight: 900;
    letter-spacing: 0.16em;
    text-transform: uppercase;
}
.target {
    display: flex;
    align-items: center;
    gap: 8px;
    border: 1px solid rgba(252, 211, 77, 0.26);
    border-radius: 999px;
    padding: 10px 14px;
    color: #fde68a;
    font-weight: 800;
    white-space: nowrap;
}
.target svg,
.private-title svg,
.waiting-banner svg,
.result-banner svg,
.lock-button svg {
    width: 20px;
}
.scoreboard {
    position: relative;
    margin: 22px 0 14px;
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
    align-items: center;
    gap: 8px;
}
.player-score {
    padding: 14px 18px;
    border-radius: 18px;
    background: rgba(255, 255, 255, 0.06);
}
.player-score--right {
    text-align: right;
}
.player-score span {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: rgba(237, 233, 254, 0.7);
    font-weight: 700;
}
.player-score strong {
    font-size: 2.3rem;
    color: #fcd34d;
}
.versus {
    display: grid;
    place-items: center;
    width: 48px;
    height: 48px;
    border-radius: 50%;
    background: #68406f;
    font-weight: 900;
}
.arena {
    position: relative;
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: clamp(18px, 7vw, 90px);
    padding: clamp(22px, 5vw, 48px);
    border-radius: 24px;
    background: linear-gradient(135deg, rgba(65, 31, 92, 0.78), rgba(26, 10, 49, 0.9));
    overflow: hidden;
}
.slot-wrap {
    text-align: center;
}
.slot-wrap small {
    display: block;
    margin-top: 9px;
    color: rgba(237, 233, 254, 0.62);
}
.battle-card {
    aspect-ratio: 0.72;
    max-height: 260px;
    min-height: 170px;
    margin: auto;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
    border: 2px dashed rgba(255, 255, 255, 0.18);
    border-radius: 22px;
    color: rgba(237, 233, 254, 0.5);
    background: rgba(255, 255, 255, 0.035);
    transition:
        transform 0.6s,
        background 0.4s,
        border-color 0.4s;
}
.battle-card--locked {
    border-style: solid;
    border-color: #f6c453;
    color: #fcd34d;
    background: repeating-linear-gradient(135deg, #4d2162 0 12px, #351449 12px 24px);
    box-shadow: 0 0 34px rgba(246, 196, 83, 0.16);
}
.battle-card--revealed {
    transform: rotateY(360deg);
    background: linear-gradient(145deg, #fff4cf, #e9c568);
    color: #351449;
}
.card-back-crown,
.card-symbol {
    width: 58px;
    height: 58px;
}
.battle-card strong {
    font-size: 1.25rem;
}
.reveal-countdown {
    position: absolute;
    inset: 0;
    display: grid;
    place-content: center;
    text-align: center;
    background: rgba(12, 4, 25, 0.72);
    backdrop-filter: blur(6px);
}
.reveal-countdown span {
    text-transform: uppercase;
    letter-spacing: 0.2em;
    color: #fde68a;
    font-weight: 900;
}
.reveal-countdown strong {
    font-size: clamp(5rem, 16vw, 9rem);
    line-height: 1;
    color: white;
    animation: pop 0.65s ease both;
}
.private-hand {
    margin-top: 18px;
    padding: 18px;
    border-radius: 22px;
    background: rgba(255, 255, 255, 0.055);
}
.private-title {
    justify-content: flex-start;
    margin-bottom: 14px;
}
.private-title span {
    display: block;
    color: rgba(237, 233, 254, 0.62);
}
.hand-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
}
.hand-card {
    position: relative;
    min-height: 170px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 20px;
    background: #321847;
    transition: 0.2s;
}
.hand-card:hover:not(:disabled),
.hand-card--selected {
    transform: translateY(-4px);
    border-color: #fcd34d;
    box-shadow: 0 12px 30px rgba(252, 211, 77, 0.14);
}
.hand-card:disabled {
    opacity: 0.3;
}
.hand-card svg {
    width: 42px;
    height: 42px;
    color: #fcd34d;
}
.hand-card span {
    color: rgba(237, 233, 254, 0.6);
}
.hand-card b {
    position: absolute;
    top: 10px;
    right: 12px;
    color: #fde68a;
}
.lock-button {
    width: 100%;
    margin-top: 14px;
}
.waiting-banner,
.result-banner {
    margin-top: 18px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    border-radius: 18px;
    padding: 16px;
    background: rgba(255, 255, 255, 0.06);
    color: #ddd6fe;
}
.result-banner {
    flex-wrap: wrap;
    border: 1px solid rgba(252, 211, 77, 0.35);
    color: #fde68a;
}
.result-banner .royal-button {
    margin-left: auto;
}
@keyframes pop {
    from {
        transform: scale(0.45);
        opacity: 0.2;
    }
    to {
        transform: scale(1);
        opacity: 1;
    }
}
@media (max-width: 640px) {
    .duel-heading {
        align-items: flex-start;
        flex-direction: column;
    }
    .hand-grid {
        grid-template-columns: 1fr;
    }
    .hand-card {
        min-height: 125px;
    }
    .arena {
        padding: 16px;
        gap: 12px;
    }
    .player-score {
        padding: 10px 12px;
    }
    .player-score strong {
        font-size: 1.8rem;
    }
    .versus {
        width: 34px;
        height: 34px;
        font-size: 0.75rem;
    }
    .battle-card {
        min-height: 150px;
    }
    .result-banner .royal-button {
        width: 100%;
        margin-left: 0;
    }
}
</style>
