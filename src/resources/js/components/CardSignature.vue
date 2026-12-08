<script setup lang="ts">
import { computed } from 'vue';
import { SIGNATURES, signatureOf } from '@/lib/cardSignatures';

/**
 * The signature animation of a power card: a hand grabbing coins for a robbery, a dome for a shield, a scanning
 * beam for the spy, a crossed-out price tag for Black Friday… It plays once (under 3 s) and holds its last image.
 * Original drawings made of emoji and CSS shapes. With reduced motion, only the last image is shown.
 */
const props = withDefaults(defineProps<{ cardKey: string | null | undefined; size?: 'sm' | 'md' | 'lg' }>(), { size: 'lg' });
const signature = computed(() => signatureOf(props.cardKey));
</script>

<template>
    <div class="sig" :class="[`sig--${signature}`, `sig--${size}`]" role="img" :aria-label="SIGNATURES[signature].name">
        <template v-if="signature === 'grab'">
            <span class="sig__coins">🪙🪙🪙</span>
            <span class="sig__hand sig__hand--open">✋</span>
            <span class="sig__hand sig__hand--closed">✊</span>
        </template>
        <template v-else-if="signature === 'swap'">
            <span class="sig__left">🪙</span>
            <span class="sig__right">💎</span>
        </template>
        <template v-else-if="signature === 'heist'">
            <span class="sig__rope" />
            <span class="sig__store">🏬</span>
        </template>
        <template v-else-if="signature === 'pact'">
            <span class="sig__scroll">📜</span>
            <span class="sig__flame">🔥</span>
            <span class="sig__devil">😈</span>
        </template>
        <template v-else-if="signature === 'gift'">
            <span class="sig__gift">🎁</span>
            <span class="sig__smoke">☠️</span>
        </template>
        <template v-else-if="signature === 'dome'">
            <span class="sig__bolt">⚡</span>
            <span class="sig__dome" />
            <span class="sig__shield">🛡️</span>
        </template>
        <template v-else-if="signature === 'halo'">
            <span class="sig__ring" />
            <span class="sig__angel">😇</span>
        </template>
        <template v-else-if="signature === 'boomerang'">
            <span class="sig__boomerang">🪃</span>
        </template>
        <template v-else-if="signature === 'scan'">
            <span class="sig__boxes">📦🃏🪙</span>
            <span class="sig__beam" />
            <span class="sig__lens">🔍</span>
        </template>
        <template v-else-if="signature === 'tag'">
            <span class="sig__tag">🏷️</span>
            <span class="sig__strike" />
            <span class="sig__sale">−50%</span>
        </template>
        <template v-else-if="signature === 'cloak'">
            <span class="sig__card">🃏</span>
            <span class="sig__hat">🎩</span>
        </template>
        <template v-else-if="signature === 'multiply'">
            <span class="sig__times">{{ cardKey === 'multiplier_x2' ? '×2' : '×5' }}</span>
            <span v-for="index in 6" :key="index" class="sig__spark" :style="{ '--angle': `${index * 60}deg` }">🪙</span>
        </template>
        <template v-else-if="signature === 'crown'">
            <span class="sig__crown">👑</span>
            <span class="sig__glow" />
        </template>
        <template v-else-if="signature === 'veto'">
            <span class="sig__stamp">{{ cardKey === 'red_card' ? 'CARTON' : 'VETO' }}</span>
        </template>
        <template v-else-if="signature === 'reversal'">
            <span class="sig__turn">🔄</span>
        </template>
        <template v-else-if="signature === 'rps'">
            <span class="sig__rps sig__rps--1">✊</span>
            <span class="sig__rps sig__rps--2">✋</span>
            <span class="sig__rps sig__rps--3">✌️</span>
        </template>
        <template v-else-if="signature === 'rewind'">
            <span class="sig__clock">🕰️</span>
            <span class="sig__arrow">⟲</span>
        </template>
        <template v-else>
            <span class="sig__wand">🪄</span>
            <span v-for="index in 5" :key="index" class="sig__spark sig__spark--magic" :style="{ '--angle': `${index * 72}deg` }">✨</span>
        </template>
    </div>
</template>

<style scoped>
.sig {
    position: relative;
    display: grid;
    width: 9rem;
    height: 9rem;
    place-items: center;
    overflow: hidden;
    border-radius: 1.75rem;
    background: radial-gradient(circle at 50% 40%, #fde68a, #f59e0b 70%);
    box-shadow:
        0 0 40px rgba(251, 191, 36, 0.45),
        inset 0 -8px 20px rgba(120, 53, 15, 0.35);
    font-size: 3.4rem;
    line-height: 1;
}
.sig--sm {
    width: 3.6rem;
    height: 3.6rem;
    border-radius: 0.9rem;
    font-size: 1.35rem;
}
.sig--md {
    width: 6rem;
    height: 6rem;
    border-radius: 1.25rem;
    font-size: 2.2rem;
}
.sig > * {
    position: absolute;
    animation-duration: 2.4s;
    animation-fill-mode: both;
    animation-timing-function: ease-in-out;
}
/* Grab: the open hand comes down, closes on the coins and takes them away. */
.sig__coins {
    bottom: 14%;
    font-size: 0.55em;
    animation-name: sig-coins-taken;
}
.sig__hand--open {
    animation-name: sig-hand-open;
}
.sig__hand--closed {
    animation-name: sig-hand-closed;
}
@keyframes sig-hand-open {
    0% {
        opacity: 1;
        transform: translateY(-120%);
    }
    40% {
        opacity: 1;
        transform: translateY(10%);
    }
    45%,
    100% {
        opacity: 0;
        transform: translateY(10%);
    }
}
@keyframes sig-hand-closed {
    0%,
    42% {
        opacity: 0;
        transform: translateY(10%);
    }
    48% {
        opacity: 1;
        transform: translateY(10%) scale(1.1);
    }
    100% {
        opacity: 1;
        transform: translateY(-20%) rotate(-8deg);
    }
}
@keyframes sig-coins-taken {
    0%,
    45% {
        opacity: 1;
        transform: translateY(0);
    }
    60%,
    100% {
        opacity: 0;
        transform: translateY(-120%) scale(0.5);
    }
}
/* Swap: the two treasures cross over. */
.sig__left {
    animation-name: sig-swap-left;
}
.sig__right {
    animation-name: sig-swap-right;
}
@keyframes sig-swap-left {
    0% {
        transform: translate(-60%, 0);
    }
    50% {
        transform: translate(0, -60%) scale(1.2);
    }
    100% {
        transform: translate(60%, 0);
    }
}
@keyframes sig-swap-right {
    0% {
        transform: translate(60%, 0);
    }
    50% {
        transform: translate(0, 60%) scale(0.8);
    }
    100% {
        transform: translate(-60%, 0);
    }
}
/* Heist: a rope comes down and lifts the store away. */
.sig__rope {
    top: 0;
    width: 3px;
    height: 40%;
    background: #451a03;
    transform-origin: top;
    animation-name: sig-rope;
}
.sig__store {
    animation-name: sig-store;
}
@keyframes sig-rope {
    0% {
        transform: scaleY(0);
    }
    40%,
    55% {
        transform: scaleY(1);
    }
    100% {
        transform: scaleY(0.55);
    }
}
@keyframes sig-store {
    0%,
    45% {
        transform: translate(0, 10%);
    }
    55% {
        transform: translate(0, 5%) rotate(-6deg);
    }
    80% {
        transform: translate(0, -22%) rotate(6deg);
    }
    100% {
        transform: translate(0, -18%) rotate(-4deg);
    }
}
/* Pact: the contract burns and the devil grins. */
.sig__scroll {
    animation-name: sig-burn;
}
.sig__flame {
    bottom: 10%;
    font-size: 0.7em;
    animation-name: sig-flame;
}
.sig__devil {
    animation-name: sig-appear;
}
@keyframes sig-burn {
    0%,
    30% {
        opacity: 1;
        transform: scale(1);
    }
    70%,
    100% {
        opacity: 0;
        transform: scale(0.6) translateY(20%);
    }
}
@keyframes sig-flame {
    0% {
        opacity: 0;
        transform: scale(0.3);
    }
    30%,
    70% {
        opacity: 1;
        transform: scale(1.5);
    }
    100% {
        opacity: 0;
        transform: scale(1);
    }
}
@keyframes sig-appear {
    0%,
    60% {
        opacity: 0;
        transform: scale(0.3);
    }
    80% {
        opacity: 1;
        transform: scale(1.2);
    }
    100% {
        opacity: 1;
        transform: scale(1);
    }
}
/* Poisoned gift: the box shakes and smokes. */
.sig__gift {
    animation-name: sig-shake;
}
.sig__smoke {
    top: 4%;
    font-size: 0.5em;
    animation-name: sig-smoke;
}
@keyframes sig-shake {
    0%,
    100% {
        transform: rotate(0);
    }
    10%,
    30%,
    50% {
        transform: rotate(-12deg);
    }
    20%,
    40%,
    60% {
        transform: rotate(12deg);
    }
    70% {
        transform: rotate(0);
    }
}
@keyframes sig-smoke {
    0%,
    55% {
        opacity: 0;
        transform: translateY(40%) scale(0.5);
    }
    80%,
    100% {
        opacity: 1;
        transform: translateY(0) scale(1);
        filter: drop-shadow(0 0 8px #4ade80);
    }
}
/* Dome: a bolt strikes and bounces off the dome. */
.sig__dome {
    inset: 18% 12% 14%;
    border: 4px solid rgba(255, 255, 255, 0.9);
    border-bottom: none;
    border-radius: 999px 999px 0 0;
    background: radial-gradient(circle at 50% 90%, rgba(125, 211, 252, 0.15), rgba(125, 211, 252, 0.55));
    animation-name: sig-dome;
}
.sig__shield {
    bottom: 14%;
    font-size: 0.75em;
}
.sig__bolt {
    font-size: 0.6em;
    animation-name: sig-bolt;
}
@keyframes sig-dome {
    0% {
        opacity: 0;
        transform: scale(0.2);
    }
    30% {
        opacity: 1;
        transform: scale(1.05);
    }
    55% {
        box-shadow: 0 0 30px #7dd3fc;
        transform: scale(1);
    }
    100% {
        opacity: 1;
        transform: scale(1);
    }
}
@keyframes sig-bolt {
    0%,
    30% {
        opacity: 0;
        transform: translate(-90%, -170%);
    }
    45% {
        opacity: 1;
        transform: translate(-20%, -80%);
    }
    100% {
        opacity: 0;
        transform: translate(-150%, -200%) rotate(-90deg);
    }
}
/* Halo: the ring comes down on the angel. */
.sig__ring {
    top: 14%;
    width: 46%;
    height: 12%;
    border: 5px solid #fff7d6;
    border-radius: 50%;
    box-shadow: 0 0 18px #fff;
    animation-name: sig-ring;
}
.sig__angel {
    animation-name: sig-appear;
    animation-duration: 1.6s;
}
@keyframes sig-ring {
    0% {
        opacity: 0;
        transform: translateY(-200%);
    }
    60%,
    100% {
        opacity: 1;
        transform: translateY(0);
    }
}
/* Boomerang: it goes and comes back. */
.sig__boomerang {
    animation-name: sig-boomerang;
}
@keyframes sig-boomerang {
    0% {
        transform: translate(0, 0) rotate(0);
    }
    50% {
        transform: translate(150%, -40%) rotate(720deg) scale(0.6);
    }
    100% {
        transform: translate(0, 0) rotate(1440deg);
    }
}
/* Scan: a beam goes over the inventory. */
.sig__boxes {
    bottom: 18%;
    font-size: 0.5em;
}
.sig__beam {
    top: 0;
    bottom: 0;
    left: 0;
    width: 18%;
    background: linear-gradient(90deg, transparent, rgba(34, 211, 238, 0.85), transparent);
    animation-name: sig-beam;
    animation-iteration-count: 2;
    animation-duration: 1.2s;
}
.sig__lens {
    top: 8%;
    right: 8%;
    font-size: 0.6em;
}
@keyframes sig-beam {
    from {
        transform: translateX(-100%);
    }
    to {
        transform: translateX(600%);
    }
}
/* Tag: the price is struck out and halved. */
.sig__strike {
    width: 70%;
    height: 6px;
    border-radius: 3px;
    background: #e11d48;
    transform-origin: left;
    animation-name: sig-strike;
}
.sig__sale {
    right: 6%;
    bottom: 8%;
    rotate: -12deg;
    border-radius: 0.5rem;
    background: #e11d48;
    padding: 0.1em 0.3em;
    color: white;
    font-size: 0.35em;
    font-weight: 900;
    animation-name: sig-appear;
}
@keyframes sig-strike {
    0%,
    30% {
        transform: rotate(-25deg) scaleX(0);
    }
    60%,
    100% {
        transform: rotate(-25deg) scaleX(1);
    }
}
/* Cloak: the card slides into the hat. */
.sig__card {
    animation-name: sig-card-hide;
}
.sig__hat {
    bottom: 6%;
    font-size: 0.8em;
}
@keyframes sig-card-hide {
    0% {
        transform: translateY(-40%) rotate(-10deg);
        opacity: 1;
    }
    40% {
        transform: translateY(-50%) rotate(10deg);
    }
    100% {
        transform: translateY(45%) scale(0.4);
        opacity: 0;
    }
}
/* Multiply: the ×5 grows and coins burst out. */
.sig__times {
    color: #7c2d12;
    font-weight: 900;
    animation-name: sig-times;
}
.sig__spark {
    font-size: 0.35em;
    animation-name: sig-burst;
}
@keyframes sig-times {
    0% {
        transform: scale(0.2);
    }
    40% {
        transform: scale(1.5);
    }
    100% {
        transform: scale(1.1);
    }
}
@keyframes sig-burst {
    0%,
    30% {
        opacity: 0;
        transform: rotate(var(--angle)) translateY(0);
    }
    60% {
        opacity: 1;
    }
    100% {
        opacity: 0;
        transform: rotate(var(--angle)) translateY(-220%);
    }
}
/* Crown: it comes down with a glow. */
.sig__crown {
    z-index: 1;
    animation-name: sig-crown;
}
.sig__glow {
    inset: 20%;
    border-radius: 50%;
    background: radial-gradient(circle, #fff, transparent 70%);
    animation-name: sig-glow;
}
@keyframes sig-crown {
    0% {
        transform: translateY(-200%) rotate(-20deg);
    }
    55% {
        transform: translateY(8%) rotate(4deg);
    }
    70%,
    100% {
        transform: translateY(0) rotate(0);
    }
}
@keyframes sig-glow {
    0%,
    50% {
        opacity: 0;
        transform: scale(0.4);
    }
    75% {
        opacity: 1;
        transform: scale(1.4);
    }
    100% {
        opacity: 0.5;
        transform: scale(1);
    }
}
/* Veto: the stamp slams down. */
.sig__stamp {
    border: 5px solid #b91c1c;
    border-radius: 0.6rem;
    padding: 0.05em 0.25em;
    color: #b91c1c;
    font-size: 0.5em;
    font-weight: 900;
    letter-spacing: 0.08em;
    rotate: -14deg;
    animation-name: sig-stamp;
}
@keyframes sig-stamp {
    0%,
    25% {
        opacity: 0;
        transform: scale(3);
    }
    45% {
        opacity: 1;
        transform: scale(0.9);
    }
    55%,
    100% {
        opacity: 1;
        transform: scale(1);
    }
}
/* Reversal: everything turns over. */
.sig__turn {
    animation-name: sig-turn;
}
@keyframes sig-turn {
    0% {
        transform: rotate(0) scale(0.8);
    }
    70% {
        transform: rotate(540deg) scale(1.2);
    }
    100% {
        transform: rotate(540deg) scale(1);
    }
}
/* Rock, paper, scissors: the three hands take turns. */
.sig__rps {
    opacity: 0;
    animation-name: sig-rps;
    animation-duration: 0.8s;
    animation-iteration-count: 3;
    animation-fill-mode: none;
}
.sig__rps--2 {
    animation-delay: 0.27s;
}
.sig__rps--3 {
    animation-name: sig-rps-last;
    animation-delay: 0.53s;
    animation-fill-mode: forwards;
}
/* The last hand stays: the duel is on. */
@keyframes sig-rps-last {
    0% {
        opacity: 0;
        transform: scale(0.6);
    }
    15%,
    100% {
        opacity: 1;
        transform: scale(1);
    }
}
@keyframes sig-rps {
    0%,
    100% {
        opacity: 0;
        transform: scale(0.6);
    }
    15%,
    33% {
        opacity: 1;
        transform: scale(1);
    }
}
/* Rewind: the arrow turns back the clock. */
.sig__arrow {
    font-size: 1.6em;
    font-weight: 900;
    color: rgba(124, 45, 18, 0.6);
    animation-name: sig-rewind;
}
.sig__clock {
    font-size: 0.75em;
}
@keyframes sig-rewind {
    from {
        transform: rotate(0);
    }
    to {
        transform: rotate(-720deg);
    }
}
/* Any other card: a wand and its sparkles. */
.sig__wand {
    animation-name: sig-shake;
}
.sig__spark--magic {
    animation-name: sig-burst;
}
@media (prefers-reduced-motion: reduce) {
    .sig > * {
        animation-duration: 1ms !important;
        animation-iteration-count: 1 !important;
        animation-delay: 0s !important;
    }
}
</style>
