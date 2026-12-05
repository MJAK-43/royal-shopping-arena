<script setup lang="ts">
import { computed } from 'vue';
import TeamAvatar from '@/components/TeamAvatar.vue';

export type TransferKind = 'points' | 'stores' | 'card' | 'spy' | 'shield' | 'power';
type Side = { name: string; avatar?: string | null; color?: string | null };

/**
 * What moves between two teams: coins, stores, a card, the spy's look, a power, or a shield that blocks it.
 * The items arc from one team to the other along a glowing path; the team that receives them glows on each
 * arrival and the amount pops above it ("+350 pts"). Blocked: the items hit a shield halfway and fall back.
 * The source is drained (it shakes and dims) when something is taken from it.
 */
const props = withDefaults(
    defineProps<{ from: Side; to: Side; kind: TransferKind; size?: 'sm' | 'lg'; label?: string | null; amount?: string | null }>(),
    { size: 'lg', label: null, amount: null },
);
const item = computed(() => ({ points: '🪙', stores: '🏬', card: '🃏', spy: '🔍', shield: '⚡', power: '✨' })[props.kind]);
const blocked = computed(() => props.kind === 'shield');
const taken = computed(() => ['points', 'stores', 'card'].includes(props.kind));
const verb = computed(
    () =>
        ({ points: 'reçoit', stores: 'récupère', card: 'vole une carte', spy: 'est espionnée', shield: 'se protège', power: 'subit le pouvoir' })[
            props.kind
        ],
);
</script>

<template>
    <div
        class="transfer"
        :class="[`transfer--${size}`, `transfer--${kind}`, { 'transfer--blocked': blocked, 'transfer--taken': taken }]"
        :style="{ '--from': from.color ?? '#a78bfa', '--to': to.color ?? '#fbbf24' }"
        role="img"
        :aria-label="label ?? `${from.name} → ${to.name}${amount ? ` : ${amount}` : ''}`"
    >
        <div class="transfer__team transfer__team--source">
            <span class="transfer__ring"><TeamAvatar :avatar="from.avatar" :color="from.color" :size="size === 'lg' ? 'lg' : 'sm'" /></span>
            <strong>{{ from.name }}</strong>
        </div>
        <div class="transfer__lane" aria-hidden="true">
            <svg class="transfer__path" viewBox="0 0 100 40" preserveAspectRatio="none">
                <path d="M2 34 Q50 -6 98 34" />
            </svg>
            <span v-if="blocked" class="transfer__wall">🛡️</span>
            <span v-for="index in 5" :key="index" class="transfer__x" :style="{ animationDelay: `${(index - 1) * 0.32}s` }">
                <span class="transfer__y" :style="{ animationDelay: `${(index - 1) * 0.32}s` }">{{ item }}</span>
            </span>
        </div>
        <div class="transfer__team transfer__team--target">
            <span v-if="amount" class="transfer__amount">{{ amount }}</span>
            <span class="transfer__ring"><TeamAvatar :avatar="to.avatar" :color="to.color" :size="size === 'lg' ? 'lg' : 'sm'" /></span>
            <strong>{{ to.name }}</strong>
            <small v-if="size === 'lg'" class="transfer__verb">{{ verb }}</small>
        </div>
    </div>
</template>

<style scoped>
.transfer {
    --period: 1.6s;
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
    gap: 12px;
}
.transfer__team {
    position: relative;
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
.transfer__verb {
    color: rgba(237, 233, 254, 0.55);
    font-size: 0.75rem;
    font-weight: 700;
}
.transfer__ring {
    display: grid;
    place-items: center;
    border-radius: 1.4rem;
    padding: 4px;
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--c) 70%, transparent);
}
.transfer__team--source .transfer__ring {
    --c: var(--from);
}
.transfer__team--target .transfer__ring {
    --c: var(--to);
    animation: transfer-absorb calc(var(--period) / 5) ease-out infinite;
    animation-delay: calc(var(--period) * 0.8);
}
/* Something is taken: the source shakes and dims. */
.transfer--taken .transfer__team--source .transfer__ring {
    animation: transfer-drain var(--period) ease-in-out infinite;
}
.transfer__amount {
    position: absolute;
    bottom: 100%;
    z-index: 2;
    margin-bottom: 4px;
    border-radius: 999px;
    background: color-mix(in srgb, var(--to) 35%, #10071c);
    box-shadow: 0 0 18px color-mix(in srgb, var(--to) 60%, transparent);
    padding: 2px 10px;
    color: #fff;
    font-size: 0.85rem;
    font-weight: 900;
    white-space: nowrap;
    animation: transfer-amount 0.6s cubic-bezier(0.34, 1.56, 0.64, 1) both;
    animation-delay: 0.9s;
}
.transfer--lg .transfer__amount {
    font-size: 1.05rem;
}
.transfer__lane {
    position: relative;
    height: 64px;
}
.transfer--sm .transfer__lane {
    height: 44px;
}
.transfer__path {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    overflow: visible;
}
.transfer__path path {
    fill: none;
    stroke: color-mix(in srgb, var(--to) 70%, #fde68a);
    stroke-width: 2;
    stroke-dasharray: 4 5;
    stroke-linecap: round;
    vector-effect: non-scaling-stroke;
    opacity: 0.55;
    animation: transfer-dash 0.8s linear infinite;
}
/* The arc: the outer span moves across, the inner one goes up then down. */
.transfer__x {
    position: absolute;
    bottom: 6px;
    left: 0;
    width: 100%;
    animation: transfer-x var(--period) linear infinite;
}
.transfer__y {
    position: absolute;
    left: 0;
    display: inline-block;
    font-size: 1.6rem;
    line-height: 1;
    filter: drop-shadow(0 0 6px color-mix(in srgb, var(--to) 80%, transparent));
    animation: transfer-y var(--period) ease-in-out infinite;
}
.transfer--sm .transfer__y {
    font-size: 1.1rem;
}
/* Blocked: the items hit the shield in the middle and fall back. */
.transfer__wall {
    position: absolute;
    top: 50%;
    left: 58%;
    z-index: 1;
    font-size: 1.8rem;
    transform: translate(-50%, -50%);
    filter: drop-shadow(0 0 12px rgba(103, 232, 249, 0.9));
    animation: transfer-wall calc(var(--period) / 5) ease-out infinite;
}
.transfer--blocked .transfer__x {
    animation-name: transfer-x-blocked;
}
.transfer--blocked .transfer__y {
    animation-name: transfer-y-blocked;
}
.transfer--blocked .transfer__team--target .transfer__ring {
    animation: transfer-shield var(--period) ease-in-out infinite;
}
@keyframes transfer-x {
    0% {
        transform: translateX(0);
        opacity: 0;
    }
    12%,
    85% {
        opacity: 1;
    }
    100% {
        transform: translateX(calc(100% - 1.6rem));
        opacity: 0;
    }
}
@keyframes transfer-y {
    0%,
    100% {
        transform: translateY(0) scale(0.7) rotate(-10deg);
    }
    50% {
        transform: translateY(-34px) scale(1.2) rotate(10deg);
    }
}
@keyframes transfer-x-blocked {
    0% {
        transform: translateX(0);
        opacity: 0;
    }
    12% {
        opacity: 1;
    }
    55% {
        transform: translateX(48%);
        opacity: 1;
    }
    100% {
        transform: translateX(20%);
        opacity: 0;
    }
}
@keyframes transfer-y-blocked {
    0% {
        transform: translateY(0) scale(0.7);
    }
    55% {
        transform: translateY(-28px) scale(1.1) rotate(0);
    }
    100% {
        transform: translateY(14px) scale(0.6) rotate(-120deg);
    }
}
@keyframes transfer-dash {
    to {
        stroke-dashoffset: -9;
    }
}
@keyframes transfer-absorb {
    0% {
        transform: scale(1);
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--c) 70%, transparent);
    }
    40% {
        transform: scale(1.08);
        box-shadow:
            0 0 0 3px var(--c),
            0 0 26px var(--c);
    }
    100% {
        transform: scale(1);
    }
}
@keyframes transfer-drain {
    0%,
    100% {
        transform: translateX(0);
        opacity: 1;
    }
    10% {
        transform: translateX(-3px);
    }
    20% {
        transform: translateX(3px);
        opacity: 0.75;
    }
    30% {
        transform: translateX(0);
    }
}
@keyframes transfer-amount {
    from {
        opacity: 0;
        transform: translateY(10px) scale(0.6);
    }
}
@keyframes transfer-wall {
    40% {
        transform: translate(-50%, -50%) scale(1.15);
    }
}
@keyframes transfer-shield {
    0%,
    100% {
        box-shadow: 0 0 0 2px rgba(103, 232, 249, 0.5);
    }
    55% {
        box-shadow:
            0 0 0 3px rgba(103, 232, 249, 0.9),
            0 0 28px rgba(103, 232, 249, 0.8);
    }
}
@media (prefers-reduced-motion: reduce) {
    .transfer__x,
    .transfer__y,
    .transfer__ring,
    .transfer__path path,
    .transfer__wall,
    .transfer__amount {
        animation: none !important;
    }
    .transfer__x {
        transform: translateX(45%);
    }
    .transfer__y {
        transform: translateY(-20px);
    }
    .transfer__x ~ .transfer__x {
        display: none;
    }
}
</style>
