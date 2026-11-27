<script setup lang="ts">
import { CircleDollarSign, Crown, LockKeyhole, Trophy } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
export type RoyalCoinPlayer = { id: number; nickname: string; avatar?: string | null; team_id: number };
export type RoyalCoinReveal = { participant: RoyalCoinPlayer; choice: 'Pile' | 'Face' };
const props = defineProps<{
    players: RoyalCoinPlayer[];
    scores: Record<number, number>;
    submittedParticipantIds: number[];
    reveal: RoyalCoinReveal[];
    result: 'Pile' | 'Face' | null;
    suddenDeath: boolean;
    round: number;
    viewerParticipantId: number | null;
    allAnswered: boolean;
    disabled?: boolean;
}>();
const emit = defineEmits<{ answer: [value: 'Pile' | 'Face']; continue: [] }>();
const selected = ref<'Pile' | 'Face' | null>(null);
const countdown = ref(3);
let timer: ReturnType<typeof setInterval> | null = null;
const revealed = computed(() => props.allAnswered && countdown.value === 0);
const viewerSubmitted = computed(() => props.viewerParticipantId !== null && props.submittedParticipantIds.includes(props.viewerParticipantId));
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
    <section class="coin-game">
        <header>
            <div>
                <span>DUEL 1 VS 1</span>
                <h3>Pile ou Face Royal</h3>
                <p>{{ suddenDeath ? 'Mort subite : un seul bon pronostic doit départager les joueurs.' : 'Lancer ' + round + ' / 5' }}</p>
            </div>
            <div class="scores">
                <div v-for="player in players" :key="player.id">
                    <strong>{{ player.nickname }}</strong
                    ><b>{{ scores[player.team_id] ?? 0 }}</b
                    ><small>points</small>
                </div>
            </div>
        </header>
        <div class="stage">
            <div class="coin" :class="{ flipping: allAnswered && !revealed, face: revealed && result === 'Face' }">
                <div class="side pile"><Crown /><b>PILE</b></div>
                <div class="side reverse"><CircleDollarSign /><b>FACE</b></div>
            </div>
            <p>{{ revealed ? 'Résultat : ' + result : allAnswered ? 'La pièce royale tourne…' : 'La pièce attend les deux choix secrets' }}</p>
        </div>
        <div class="duelists">
            <article
                v-for="player in players"
                :key="player.id"
                :class="{ winner: revealed && reveal.find((item) => item.participant.id === player.id)?.choice === result }"
            >
                <div class="avatar">{{ player.avatar || '♛' }}</div>
                <strong>{{ player.nickname }}</strong>
                <template v-if="revealed"
                    ><b>{{ reveal.find((item) => item.participant.id === player.id)?.choice }}</b
                    ><small>{{
                        reveal.find((item) => item.participant.id === player.id)?.choice === result ? '+1 point' : '0 point'
                    }}</small></template
                >
                <template v-else
                    ><LockKeyhole v-if="submittedParticipantIds.includes(player.id)" /><small>{{
                        submittedParticipantIds.includes(player.id) ? 'Choix verrouillé' : 'En attente…'
                    }}</small></template
                >
            </article>
        </div>
        <div v-if="viewerParticipantId && !viewerSubmitted && !allAnswered" class="private">
            <span>VOTRE CHOIX SECRET</span>
            <div>
                <button type="button" :class="{ selected: selected === 'Pile' }" :disabled="disabled" @click="selected = 'Pile'"><Crown />Pile</button
                ><button type="button" :class="{ selected: selected === 'Face' }" :disabled="disabled" @click="selected = 'Face'">
                    <CircleDollarSign />Face
                </button>
            </div>
            <button
                class="royal-button royal-button--gold lock"
                type="button"
                :disabled="disabled || !selected"
                @click="selected && emit('answer', selected)"
            >
                <LockKeyhole />Valider mon choix
            </button>
        </div>
        <div v-else-if="!allAnswered" class="waiting">Les choix restent invisibles jusqu’à la double validation.</div>
        <div v-if="allAnswered && !revealed" class="countdown">
            <span>Révélation dans</span><strong>{{ countdown }}</strong>
        </div>
        <div v-if="revealed" class="result">
            <Trophy /><strong
                >{{
                    reveal
                        .filter((item) => item.choice === result)
                        .map((item) => item.participant.nickname)
                        .join(' et ') || 'Aucun joueur'
                }}
                {{ reveal.filter((item) => item.choice === result).length > 1 ? 'marquent' : 'marque' }} 1 point</strong
            ><button class="royal-button royal-button--gold" type="button" @click="emit('continue')">
                {{ suddenDeath ? 'Lancer de mort subite' : round >= 5 ? 'Voir le résultat' : 'Lancer suivant' }}
            </button>
        </div>
    </section>
</template>

<style scoped>
.coin-game {
    position: relative;
    overflow: hidden;
    border: 1px solid #fcd34d44;
    border-radius: 28px;
    padding: clamp(18px, 4vw, 34px);
    background: radial-gradient(circle at 50% 35%, #f6c45329, transparent 30%), linear-gradient(145deg, #241039, #12071f);
}
header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 24px;
}
header span,
.private > span {
    color: #fcd34d;
    font-size: 0.76rem;
    font-weight: 900;
    letter-spacing: 0.16em;
}
h3 {
    margin: 0.25rem 0;
    font-size: clamp(2rem, 6vw, 3.5rem);
    font-weight: 950;
}
header p {
    color: #c4b5fd;
}
.scores {
    display: flex;
    gap: 8px;
}
.scores div {
    min-width: 105px;
    text-align: center;
    padding: 10px;
    border-radius: 15px;
    background: #ffffff12;
}
.scores strong,
.scores small {
    display: block;
    color: #ddd6fe;
}
.scores b {
    display: block;
    font-size: 2rem;
    color: #fde68a;
}
.stage {
    text-align: center;
    padding: 25px 0;
}
.coin {
    width: 170px;
    aspect-ratio: 1;
    margin: auto;
    position: relative;
    transform-style: preserve-3d;
    transition: transform 0.8s;
}
.side {
    position: absolute;
    inset: 0;
    display: grid;
    place-content: center;
    gap: 6px;
    border: 7px double #fff1ad;
    border-radius: 50%;
    backface-visibility: hidden;
    background: radial-gradient(circle at 35% 30%, #fff0a9, #e5ad29 58%, #9c6512);
    color: #4a2a00;
    box-shadow:
        0 15px 45px #00000073,
        inset 0 0 24px #ffffff73;
}
.side svg {
    width: 52px;
    height: 52px;
}
.reverse {
    transform: rotateY(180deg);
}
.coin.flipping {
    animation: coinFlip 0.7s linear infinite;
}
.coin.face {
    transform: rotateY(180deg);
}
.stage p {
    margin-top: 14px;
    color: #fde68a;
    font-weight: 800;
}
.duelists {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}
.duelists article {
    display: grid;
    grid-template-columns: auto 1fr auto;
    align-items: center;
    gap: 10px;
    padding: 14px;
    border: 1px solid #ffffff1a;
    border-radius: 18px;
    background: #ffffff0e;
}
.duelists article.winner {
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
.duelists small {
    color: #c4b5fd;
}
.duelists b {
    color: #fde68a;
}
.private {
    margin-top: 20px;
    padding: 20px;
    text-align: center;
    border-radius: 20px;
    background: #ffffff0f;
}
.private > div {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-top: 14px;
}
.private > div button {
    min-height: 110px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    border: 1px solid #ffffff26;
    border-radius: 18px;
    background: #351849;
    font-size: 1.25rem;
    font-weight: 900;
}
.private > div button.selected {
    border-color: #fcd34d;
    background: #5a2c65;
    box-shadow: 0 0 24px #fcd34d26;
}
.private svg {
    color: #fcd34d;
}
.lock {
    width: 100%;
    margin-top: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}
.waiting,
.result {
    margin-top: 18px;
    padding: 16px;
    border-radius: 18px;
    background: #ffffff0f;
    text-align: center;
    color: #ddd6fe;
}
.result {
    display: flex;
    align-items: center;
    gap: 10px;
    color: #fde68a;
    border: 1px solid #fcd34d4d;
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
@keyframes coinFlip {
    to {
        transform: rotateY(1080deg) rotateX(360deg);
    }
}
@media (max-width: 640px) {
    header {
        flex-direction: column;
    }
    .scores {
        width: 100%;
    }
    .scores div {
        flex: 1;
    }
    .duelists {
        grid-template-columns: 1fr;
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
