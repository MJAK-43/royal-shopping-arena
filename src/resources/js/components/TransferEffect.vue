<script setup lang="ts">
import { computed } from 'vue';
import TeamAvatar from '@/components/TeamAvatar.vue';

export type TransferKind = 'points' | 'stores' | 'card' | 'spy' | 'shield' | 'power';
type Side = { name: string; avatar?: string | null; color?: string | null };

/**
 * Shows what moves between two teams: coins for points, stores, a card, the spy's look or a shield that blocks.
 * The items fly from the first team to the second, again and again, while the effect is on screen.
 */
const props = withDefaults(defineProps<{ from: Side; to: Side; kind: TransferKind; size?: 'sm' | 'lg'; label?: string | null }>(), {
    size: 'lg',
    label: null,
});
const item = computed(() => ({ points: '🪙', stores: '🏬', card: '🃏', spy: '🔍', shield: '🛡️', power: '✨' })[props.kind]);
const blocked = computed(() => props.kind === 'shield');
</script>

<template>
    <div
        class="transfer"
        :class="[`transfer--${size}`, { 'transfer--blocked': blocked }]"
        role="img"
        :aria-label="label ?? `${from.name} → ${to.name}`"
    >
        <div class="transfer__team">
            <TeamAvatar :avatar="from.avatar" :color="from.color" :size="size === 'lg' ? 'lg' : 'sm'" />
            <strong>{{ from.name }}</strong>
        </div>
        <div class="transfer__lane" aria-hidden="true">
            <span v-for="index in 5" :key="index" class="transfer__item" :style="{ animationDelay: `${(index - 1) * 0.28}s` }">{{ item }}</span>
        </div>
        <div class="transfer__team transfer__team--target">
            <TeamAvatar :avatar="to.avatar" :color="to.color" :size="size === 'lg' ? 'lg' : 'sm'" />
            <strong>{{ to.name }}</strong>
        </div>
    </div>
</template>

<style scoped>
.transfer {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
    gap: 12px;
}
.transfer__team {
    display: flex;
    min-width: 0;
    max-width: 9rem;
    flex-direction: column;
    align-items: center;
    gap: 6px;
}
.transfer__team strong {
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 0.85rem;
}
.transfer--lg .transfer__team strong {
    font-size: 1.05rem;
}
.transfer__team--target {
    animation: transfer-receive 1.4s ease-in-out infinite;
}
.transfer__lane {
    position: relative;
    height: 48px;
    /* The items arc above the lane: only the sides clip them. */
    overflow: visible;
    clip-path: inset(-60px 0 -20px 0);
    border-radius: 999px;
    background: linear-gradient(90deg, rgba(252, 211, 77, 0.06), rgba(252, 211, 77, 0.18), rgba(252, 211, 77, 0.06));
}
.transfer--sm .transfer__lane {
    height: 34px;
}
.transfer__item {
    position: absolute;
    top: 50%;
    left: 0;
    font-size: 1.6rem;
    transform: translate(-100%, -50%);
    animation: transfer-fly 1.4s cubic-bezier(0.45, 0, 0.3, 1) infinite;
}
.transfer--sm .transfer__item {
    font-size: 1.1rem;
}
/* A blocked card: the item bounces back on the shield. */
.transfer--blocked .transfer__item {
    animation-name: transfer-blocked;
}
.transfer--blocked .transfer__team--target {
    animation: transfer-shield 1.4s ease-in-out infinite;
}
@keyframes transfer-fly {
    0% {
        left: 0;
        opacity: 0;
        transform: translate(-100%, -50%) scale(0.6);
    }
    15% {
        opacity: 1;
    }
    50% {
        transform: translate(-50%, -95%) scale(1.15);
    }
    85% {
        opacity: 1;
    }
    100% {
        left: 100%;
        opacity: 0;
        transform: translate(0, -50%) scale(0.7);
    }
}
@keyframes transfer-blocked {
    0% {
        left: 0;
        opacity: 0;
    }
    20% {
        opacity: 1;
    }
    60% {
        left: 85%;
        transform: translate(-50%, -50%) rotate(20deg);
    }
    100% {
        left: 30%;
        opacity: 0;
        transform: translate(-50%, 40%) rotate(-40deg);
    }
}
@keyframes transfer-receive {
    0%,
    70%,
    100% {
        transform: scale(1);
    }
    85% {
        transform: scale(1.08);
    }
}
@keyframes transfer-shield {
    0%,
    100% {
        filter: drop-shadow(0 0 0 rgba(103, 232, 249, 0));
    }
    55% {
        filter: drop-shadow(0 0 14px rgba(103, 232, 249, 0.9));
    }
}
@media (prefers-reduced-motion: reduce) {
    .transfer__item,
    .transfer__team--target {
        animation: none;
    }
    .transfer__item {
        left: 50%;
        opacity: 1;
        transform: translate(-50%, -50%);
    }
}
</style>
