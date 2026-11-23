<script setup lang="ts">
import { Crown, LockKeyhole, Swords } from 'lucide-vue-next';
import { computed } from 'vue';

export type RpsPlayer = { id: number; nickname: string; avatar?: string | null; team_id: number };
export type RpsReveal = { participant: RpsPlayer; choice: string };

const props = withDefaults(
    defineProps<{
        modelValue: string | number;
        players: RpsPlayer[];
        scores: Record<number, number>;
        reveal?: RpsReveal[];
        viewerParticipantId?: number | null;
        disabled?: boolean;
        allAnswered?: boolean;
        canContinue?: boolean;
    }>(),
    { reveal: () => [], viewerParticipantId: null, disabled: false, allAnswered: false, canContinue: false },
);
const emit = defineEmits<{ 'update:modelValue': [value: string]; submit: []; continue: [] }>();
const choices = [
    { value: 'Pierre', symbol: '✊', rule: 'Batte les ciseaux' },
    { value: 'Feuille', symbol: '✋', rule: 'Batte la pierre' },
    { value: 'Ciseaux', symbol: '✌️', rule: 'Battent la feuille' },
];
const symbol = (choice?: string) => choices.find((item) => item.value === choice)?.symbol ?? '❔';
const score = (player?: RpsPlayer) => (player ? Number(props.scores[player.team_id] ?? 0) : 0);
const winnerId = computed(() => Object.entries(props.scores).find(([, value]) => Number(value) >= 3)?.[0]);
const revealFor = (player?: RpsPlayer) => props.reveal.find((item) => item.participant.id === player?.id);
</script>

<template>
    <div class="space-y-5">
        <div class="grid gap-3 sm:grid-cols-[1fr_auto_1fr] sm:items-center">
            <div v-for="(player, index) in players" :key="player.id" :class="['duelist-card', index === 1 && 'sm:order-3']">
                <Crown v-if="winnerId === String(player.team_id)" class="mx-auto mb-2 h-8 w-8 animate-bounce text-amber-300" />
                <strong class="block text-lg">{{ player.nickname }}</strong>
                <span class="mt-2 block text-4xl font-black text-amber-300">{{ score(player) }}</span>
            </div>
            <div class="hidden h-14 w-14 place-items-center rounded-full bg-fuchsia-300/15 font-black text-fuchsia-100 sm:grid">VS</div>
        </div>

        <div v-if="allAnswered" class="rounded-3xl border border-amber-300/25 bg-black/25 p-5">
            <p class="mb-4 text-center text-xs font-black uppercase tracking-[0.22em] text-amber-200">Révélation simultanée</p>
            <div class="grid grid-cols-2 gap-3">
                <div v-for="player in players" :key="`reveal-${player.id}`" class="bg-white/7 rounded-2xl p-5 text-center">
                    <span class="block text-6xl">{{ symbol(revealFor(player)?.choice) }}</span>
                    <strong class="mt-2 block">{{ revealFor(player)?.choice }}</strong>
                    <small class="text-violet-100/55">{{ player.nickname }}</small>
                </div>
            </div>
            <button v-if="canContinue" type="button" class="royal-button royal-button--gold mt-5 w-full" @click="emit('continue')">
                <Swords class="h-5 w-5" /> {{ winnerId ? 'Afficher le vainqueur' : 'Manche suivante' }}
            </button>
        </div>

        <div v-else>
            <div class="mb-4 flex items-center justify-center gap-2 text-violet-100/60">
                <LockKeyhole class="h-5 w-5" /> Les choix restent secrets jusqu’à la double validation.
            </div>
            <div class="grid gap-3 sm:grid-cols-3">
                <button
                    v-for="choice in choices"
                    :key="choice.value"
                    type="button"
                    :disabled="disabled"
                    :class="['choice-card', String(modelValue) === choice.value && 'choice-card--selected']"
                    @click="emit('update:modelValue', choice.value)"
                >
                    <span class="text-6xl">{{ choice.symbol }}</span
                    ><strong>{{ choice.value }}</strong
                    ><small>{{ choice.rule }}</small>
                </button>
            </div>
            <button type="button" class="royal-button royal-button--gold mt-5 w-full" :disabled="disabled || !modelValue" @click="emit('submit')">
                <LockKeyhole class="h-5 w-5" /> Verrouiller mon choix
            </button>
        </div>
    </div>
</template>

<style scoped>
.duelist-card {
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 22px;
    background: rgba(255, 255, 255, 0.06);
    padding: 18px;
    text-align: center;
}
.choice-card {
    display: flex;
    min-height: 180px;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 9px;
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 22px;
    background: rgba(255, 255, 255, 0.06);
    transition: 0.2s;
}
.choice-card:hover,
.choice-card--selected {
    border-color: #fcd34d;
    background: rgba(252, 211, 77, 0.14);
    transform: translateY(-3px);
    box-shadow: 0 12px 30px rgba(252, 211, 77, 0.12);
}
.choice-card small {
    color: rgba(237, 233, 254, 0.55);
}
</style>
