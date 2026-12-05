<script setup lang="ts">
import { computed } from 'vue';
import { avatarOf, photoUrl } from '@/lib/avatars';

export type CharacterMood = 'idle' | 'happy' | 'sad' | 'attack' | 'hit' | 'shield' | 'eliminated' | 'cheer' | 'think' | 'emote';
export type CharacterStyle = 'expressive' | 'illustrated' | 'relief';

/**
 * A player's (or a team's) animated character. Its head is the avatar or the photo; its mood plays an animation:
 * idle breathing, a jump with a crown for a victory, a grey cloud for a defeat, a card thrown for an attack, a recoil
 * and stars when hit, a shield, a fall when eliminated, cheering, thinking, or an emote sent by the player.
 *
 * Three styles: "expressive" (the avatar itself comes alive), "illustrated" (a small drawn body under the head)
 * and "relief" (a 3D token). Changing `moodKey` replays the same mood. CSS animations only (transform, opacity),
 * stopped when the device asks for reduced motion.
 */
const props = withDefaults(
    defineProps<{
        avatar?: string | null;
        color?: string | null;
        name?: string | null;
        mood?: CharacterMood;
        emote?: string | null;
        characterStyle?: CharacterStyle | string;
        size?: 'sm' | 'md' | 'lg';
        /** Faces left (for the second duellist): the attack goes the other way. */
        flip?: boolean;
        moodKey?: string | number;
        /** A picture shown as the head instead of the avatar (the admin preview of a photo that is not uploaded). */
        photoSrc?: string | null;
    }>(),
    {
        avatar: null,
        color: null,
        name: null,
        mood: 'idle',
        emote: null,
        characterStyle: 'expressive',
        size: 'md',
        flip: false,
        moodKey: 0,
        photoSrc: null,
    },
);

const photo = computed(() => props.photoSrc ?? photoUrl(props.avatar));
const look = computed(() => avatarOf(props.avatar));
const styleKey = computed<CharacterStyle>(() =>
    ['expressive', 'illustrated', 'relief'].includes(props.characterStyle) ? (props.characterStyle as CharacterStyle) : 'expressive',
);
const label = computed(() => {
    const moods: Record<CharacterMood, string> = {
        idle: 'attend',
        happy: 'célèbre une victoire',
        sad: 'est déçu',
        attack: 'joue une carte',
        hit: 'subit une carte',
        shield: 'se protège',
        eliminated: 'est éliminé',
        cheer: 'encourage',
        think: 'réfléchit',
        emote: `réagit ${props.emote ?? ''}`,
    };
    return `${props.name ?? look.value.label} ${moods[props.mood]}`;
});
</script>

<template>
    <div
        class="character"
        :class="[`character--${styleKey}`, `character--${mood}`, `character--${size}`, { 'character--flip': flip }]"
        :style="{ '--team': color ?? '#a78bfa' }"
        role="img"
        :aria-label="label"
    >
        <div :key="`${mood}-${moodKey}`" class="character__stage">
            <!-- Effects around the character, depending on its mood. -->
            <span v-if="mood === 'happy'" class="character__crown" aria-hidden="true">👑</span>
            <span v-if="mood === 'sad'" class="character__cloud" aria-hidden="true">☁️<i>💧</i><i>💧</i></span>
            <span v-if="mood === 'attack'" class="character__card" aria-hidden="true">🃏</span>
            <span v-if="mood === 'hit'" class="character__stars" aria-hidden="true"><i>✨</i><i>💥</i><i>✨</i></span>
            <span v-if="mood === 'shield'" class="character__shield" aria-hidden="true" />
            <span v-if="mood === 'cheer'" class="character__sparkles" aria-hidden="true"><i>✨</i><i>🎉</i><i>✨</i></span>
            <span v-if="mood === 'think'" class="character__bubble character__bubble--think" aria-hidden="true">💭</span>
            <span v-if="mood === 'emote' && emote" class="character__bubble" aria-hidden="true">{{ emote }}</span>

            <div class="character__body">
                <!-- Expressive: the avatar itself, with little feet. -->
                <template v-if="styleKey === 'expressive'">
                    <div class="character__head bg-gradient-to-br" :class="photo ? 'from-violet-300 to-violet-800' : look.gradient">
                        <img v-if="photo" :src="photo" alt="" draggable="false" />
                        <span v-else>{{ look.emoji }}</span>
                    </div>
                    <div class="character__feet"><i /><i /></div>
                </template>

                <!-- Illustrated: a drawn body in the team colour, with the avatar or photo as its head. -->
                <template v-else-if="styleKey === 'illustrated'">
                    <div
                        class="character__head character__head--small bg-gradient-to-br"
                        :class="photo ? 'from-violet-300 to-violet-800' : look.gradient"
                    >
                        <img v-if="photo" :src="photo" alt="" draggable="false" />
                        <span v-else>{{ look.emoji }}</span>
                    </div>
                    <svg class="character__figure" viewBox="0 0 100 90" aria-hidden="true">
                        <g class="character__arm character__arm--left">
                            <path d="M30 18 L12 46" />
                            <circle cx="12" cy="46" r="5" />
                        </g>
                        <g class="character__arm character__arm--right">
                            <path d="M70 18 L88 46" />
                            <circle cx="88" cy="46" r="5" />
                        </g>
                        <path class="character__robe" d="M30 10 Q50 2 70 10 L80 70 Q50 78 20 70 Z" />
                        <path class="character__belt" d="M27 44 Q50 50 73 44" />
                        <g class="character__leg character__leg--left"><path d="M38 72 L36 88" /></g>
                        <g class="character__leg character__leg--right"><path d="M62 72 L64 88" /></g>
                    </svg>
                </template>

                <!-- Relief: a 3D token with a thickness, which turns and flips. -->
                <div v-else class="character__token">
                    <span v-for="layer in 6" :key="layer" class="character__edge" :style="{ transform: `translateZ(${layer * 1.6 - 5}px)` }" />
                    <div class="character__face bg-gradient-to-br" :class="photo ? 'from-violet-300 to-violet-800' : look.gradient">
                        <img v-if="photo" :src="photo" alt="" draggable="false" />
                        <span v-else>{{ look.emoji }}</span>
                    </div>
                    <div class="character__back">♛</div>
                </div>
            </div>
            <div class="character__shadow" />
        </div>
        <span v-if="name" class="character__name">{{ name }}</span>
    </div>
</template>

<style scoped>
.character {
    --size: 84px;
    position: relative;
    display: inline-flex;
    width: calc(var(--size) * 1.5);
    flex-direction: column;
    align-items: center;
    user-select: none;
}
.character--sm {
    --size: 52px;
}
.character--lg {
    --size: 120px;
}
.character__stage {
    position: relative;
    display: flex;
    width: 100%;
    height: calc(var(--size) * 1.75);
    flex-direction: column;
    align-items: center;
    justify-content: flex-end;
}
.character__body {
    position: relative;
    z-index: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    transform-origin: 50% 100%;
    animation: character-breathe 3.2s ease-in-out infinite;
}
.character__head {
    display: grid;
    width: var(--size);
    height: var(--size);
    place-items: center;
    overflow: hidden;
    border: 3px solid var(--team);
    border-radius: 38%;
    box-shadow: 0 6px 18px rgba(0, 0, 0, 0.35);
    font-size: calc(var(--size) * 0.6);
    line-height: 1;
}
.character__head img,
.character__face img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.character__head--small {
    width: calc(var(--size) * 0.72);
    height: calc(var(--size) * 0.72);
    margin-bottom: -6%;
    border-radius: 50%;
    font-size: calc(var(--size) * 0.44);
    z-index: 2;
}
.character__feet {
    display: flex;
    gap: calc(var(--size) * 0.18);
    margin-top: -4px;
}
.character__feet i {
    width: calc(var(--size) * 0.22);
    height: calc(var(--size) * 0.12);
    border-radius: 50% 50% 40% 40%;
    background: var(--team);
    filter: brightness(0.8);
}
.character__figure {
    width: calc(var(--size) * 1.05);
    height: calc(var(--size) * 0.95);
    overflow: visible;
}
.character__robe {
    fill: var(--team);
}
.character__belt {
    fill: none;
    stroke: #fde68a;
    stroke-width: 3;
}
.character__arm path,
.character__leg path {
    stroke: var(--team);
    stroke-width: 9;
    stroke-linecap: round;
    filter: brightness(0.85);
}
.character__arm circle {
    fill: #fcd9b6;
}
.character__arm--left {
    transform-origin: 30px 18px;
}
.character__arm--right {
    transform-origin: 70px 18px;
}
.character__leg--left {
    transform-origin: 38px 72px;
}
.character__leg--right {
    transform-origin: 62px 72px;
}
.character__shadow {
    width: calc(var(--size) * 0.9);
    height: calc(var(--size) * 0.14);
    margin-top: 4px;
    border-radius: 50%;
    background: radial-gradient(rgba(0, 0, 0, 0.45), transparent 70%);
}
.character__name {
    max-width: 100%;
    margin-top: 4px;
    overflow: hidden;
    color: var(--team);
    font-size: 0.85rem;
    font-weight: 900;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.character--lg .character__name {
    font-size: 1.05rem;
}

/* Relief: a 3D token. */
.character--relief .character__body {
    perspective: 500px;
}
.character__token {
    position: relative;
    width: var(--size);
    height: var(--size);
    transform-style: preserve-3d;
    animation: character-turn 5s ease-in-out infinite;
}
.character__edge,
.character__face,
.character__back {
    position: absolute;
    inset: 0;
    border-radius: 50%;
}
.character__edge {
    background: var(--team);
    filter: brightness(0.55);
}
.character__face {
    display: grid;
    place-items: center;
    overflow: hidden;
    border: 4px solid var(--team);
    font-size: calc(var(--size) * 0.55);
    transform: translateZ(5px);
    backface-visibility: hidden;
}
.character__back {
    display: grid;
    place-items: center;
    background: var(--team);
    color: #fde68a;
    font-size: calc(var(--size) * 0.45);
    transform: rotateY(180deg) translateZ(5px);
    backface-visibility: hidden;
}

/* Effects. */
.character__crown,
.character__cloud,
.character__card,
.character__stars,
.character__sparkles,
.character__bubble {
    position: absolute;
    z-index: 3;
    pointer-events: none;
}
.character__crown {
    top: 0;
    font-size: calc(var(--size) * 0.45);
    animation: character-crown 1.4s cubic-bezier(0.3, 1.4, 0.5, 1) both;
}
.character__cloud {
    top: 2%;
    font-size: calc(var(--size) * 0.5);
    filter: grayscale(1);
    animation: character-fade-in 0.5s both;
}
.character__cloud i {
    position: absolute;
    top: 70%;
    font-size: 0.35em;
    font-style: normal;
    animation: character-rain 0.9s linear infinite;
}
.character__cloud i:first-of-type {
    left: 20%;
}
.character__cloud i:last-of-type {
    left: 55%;
    animation-delay: 0.45s;
}
.character__card {
    top: 35%;
    left: 50%;
    font-size: calc(var(--size) * 0.4);
    animation: character-throw 1.2s ease-in both;
}
.character--flip .character__card {
    animation-name: character-throw-left;
}
.character__stars,
.character__sparkles {
    top: 4%;
    display: flex;
    gap: 4px;
    font-size: calc(var(--size) * 0.28);
}
.character__stars i,
.character__sparkles i {
    font-style: normal;
    animation: character-twinkle 0.6s ease-in-out infinite alternate;
}
.character__stars i:nth-child(2),
.character__sparkles i:nth-child(2) {
    animation-delay: 0.2s;
}
.character__shield {
    position: absolute;
    bottom: 6%;
    z-index: 2;
    width: calc(var(--size) * 1.4);
    height: calc(var(--size) * 1.4);
    border: 3px solid rgba(103, 232, 249, 0.9);
    border-radius: 50%;
    background: radial-gradient(circle, rgba(103, 232, 249, 0.05), rgba(103, 232, 249, 0.3));
    box-shadow: 0 0 24px rgba(103, 232, 249, 0.7);
    animation: character-shield 1.6s ease-out both;
}
.character__bubble {
    top: -4%;
    display: grid;
    min-width: calc(var(--size) * 0.55);
    height: calc(var(--size) * 0.55);
    place-items: center;
    padding: 0 6px;
    border-radius: 999px;
    background: #fff;
    box-shadow: 0 6px 16px rgba(0, 0, 0, 0.3);
    font-size: calc(var(--size) * 0.34);
    animation: character-pop 2.6s ease both;
}
.character__bubble::after {
    position: absolute;
    bottom: -6px;
    left: 50%;
    border: 7px solid transparent;
    border-top-color: #fff;
    border-bottom: 0;
    transform: translateX(-50%);
    content: '';
}
.character__bubble--think {
    background: rgba(255, 255, 255, 0.85);
    animation: character-float 2s ease-in-out infinite;
}

/* Moods. */
.character--happy .character__body {
    animation: character-jump 0.7s cubic-bezier(0.3, 0.7, 0.4, 1) 2;
}
.character--happy.character--relief .character__token {
    animation: character-spin 1.2s ease-in-out;
}
.character--happy.character--illustrated .character__arm--left,
.character--cheer.character--illustrated .character__arm--left {
    animation: character-arm-up-left 0.6s ease-in-out infinite alternate;
}
.character--happy.character--illustrated .character__arm--right,
.character--cheer.character--illustrated .character__arm--right {
    animation: character-arm-up-right 0.6s ease-in-out infinite alternate;
}
.character--sad .character__body {
    animation: character-slump 0.9s ease-out both;
}
.character--sad.character--relief .character__token {
    animation: character-slump-token 0.9s ease-out both;
}
.character--attack .character__body {
    animation: character-lunge 0.9s ease-in-out;
}
.character--flip.character--attack .character__body {
    animation-name: character-lunge-left;
}
.character--attack.character--illustrated .character__arm--right {
    animation: character-punch 0.9s ease-in-out;
}
.character--hit .character__body {
    animation: character-recoil 0.8s ease-out;
}
.character--hit .character__head,
.character--hit .character__face {
    animation: character-flash 0.8s ease-out;
}
.character--hit.character--relief .character__token {
    animation: character-wobble 0.8s ease-out;
}
.character--shield .character__body {
    animation: character-brace 1.2s ease-out;
}
.character--eliminated .character__body {
    animation: character-fall 1.1s cubic-bezier(0.5, 0, 0.75, 0) both;
    filter: grayscale(1);
    opacity: 0.55;
}
.character--eliminated.character--relief .character__token {
    animation: character-lie 1.1s ease-in both;
}
.character--eliminated .character__name {
    color: rgba(255, 255, 255, 0.4);
    text-decoration: line-through;
}
.character--cheer .character__body {
    animation: character-hop 0.5s ease-in-out infinite alternate;
}
.character--think .character__body {
    animation: character-sway 2.4s ease-in-out infinite;
}
.character--emote .character__body {
    animation: character-hop 0.35s ease-in-out 2 alternate;
}
.character--illustrated .character__leg--left {
    animation: character-step 3.2s ease-in-out infinite;
}

@keyframes character-breathe {
    0%,
    100% {
        transform: scale(1, 1);
    }
    50% {
        transform: scale(1.03, 0.97);
    }
}
@keyframes character-turn {
    0%,
    100% {
        transform: rotateY(-22deg);
    }
    50% {
        transform: rotateY(22deg);
    }
}
@keyframes character-jump {
    0%,
    100% {
        transform: translateY(0) scale(1, 1);
    }
    20% {
        transform: translateY(0) scale(1.15, 0.85);
    }
    55% {
        transform: translateY(-32%) scale(0.92, 1.1);
    }
}
@keyframes character-spin {
    0% {
        transform: rotateY(0) translateY(0);
    }
    50% {
        transform: rotateY(180deg) translateY(-30%);
    }
    100% {
        transform: rotateY(360deg) translateY(0);
    }
}
@keyframes character-crown {
    from {
        opacity: 0;
        transform: translateY(-120%) rotate(-25deg);
    }
    to {
        opacity: 1;
        transform: translateY(0) rotate(0);
    }
}
@keyframes character-slump {
    to {
        transform: translateY(6%) scale(1.06, 0.88) rotate(-6deg);
    }
}
@keyframes character-slump-token {
    to {
        transform: rotateX(28deg) translateY(8%);
    }
}
@keyframes character-rain {
    from {
        opacity: 1;
        transform: translateY(0);
    }
    to {
        opacity: 0;
        transform: translateY(120%);
    }
}
@keyframes character-lunge {
    0%,
    100% {
        transform: translateX(0);
    }
    35% {
        transform: translateX(-10%) rotate(-6deg);
    }
    60% {
        transform: translateX(22%) rotate(8deg);
    }
}
@keyframes character-lunge-left {
    0%,
    100% {
        transform: translateX(0);
    }
    35% {
        transform: translateX(10%) rotate(6deg);
    }
    60% {
        transform: translateX(-22%) rotate(-8deg);
    }
}
@keyframes character-throw {
    from {
        opacity: 1;
        transform: translate(0, 0) rotate(0);
    }
    to {
        opacity: 0;
        transform: translate(260%, -140%) rotate(540deg);
    }
}
@keyframes character-throw-left {
    from {
        opacity: 1;
        transform: translate(-100%, 0) rotate(0);
    }
    to {
        opacity: 0;
        transform: translate(-360%, -140%) rotate(-540deg);
    }
}
@keyframes character-punch {
    0%,
    100% {
        transform: rotate(0);
    }
    55% {
        transform: rotate(-110deg);
    }
}
@keyframes character-recoil {
    0% {
        transform: translateX(0);
    }
    15% {
        transform: translateX(-14%) rotate(-10deg);
    }
    30% {
        transform: translateX(8%) rotate(6deg);
    }
    45% {
        transform: translateX(-6%) rotate(-3deg);
    }
    100% {
        transform: translateX(0);
    }
}
@keyframes character-flash {
    0%,
    100% {
        filter: none;
    }
    20% {
        filter: brightness(1.8) saturate(0.4) sepia(1) hue-rotate(-40deg);
    }
}
@keyframes character-wobble {
    0% {
        transform: rotateX(0) rotateZ(0);
    }
    25% {
        transform: rotateX(30deg) rotateZ(-12deg);
    }
    60% {
        transform: rotateX(-14deg) rotateZ(6deg);
    }
    100% {
        transform: rotateX(0) rotateZ(0);
    }
}
@keyframes character-shield {
    0% {
        opacity: 0;
        transform: scale(0.4);
    }
    35% {
        opacity: 1;
        transform: scale(1.08);
    }
    100% {
        opacity: 0.85;
        transform: scale(1);
    }
}
@keyframes character-brace {
    0%,
    100% {
        transform: scale(1);
    }
    30% {
        transform: scale(0.92, 1.05);
    }
}
@keyframes character-fall {
    0% {
        transform: rotate(0) translateY(0);
    }
    40% {
        transform: rotate(-12deg) translateY(-8%);
    }
    100% {
        transform: rotate(88deg) translate(20%, 10%);
    }
}
@keyframes character-lie {
    to {
        transform: rotateX(78deg) translateY(30%);
    }
}
@keyframes character-hop {
    from {
        transform: translateY(0);
    }
    to {
        transform: translateY(-12%);
    }
}
@keyframes character-sway {
    0%,
    100% {
        transform: rotate(-4deg);
    }
    50% {
        transform: rotate(4deg);
    }
}
@keyframes character-arm-up-left {
    from {
        transform: rotate(0);
    }
    to {
        transform: rotate(120deg);
    }
}
@keyframes character-arm-up-right {
    from {
        transform: rotate(0);
    }
    to {
        transform: rotate(-120deg);
    }
}
@keyframes character-step {
    0%,
    100% {
        transform: rotate(0);
    }
    50% {
        transform: rotate(6deg);
    }
}
@keyframes character-fade-in {
    from {
        opacity: 0;
        transform: translateY(-20%);
    }
}
@keyframes character-twinkle {
    from {
        opacity: 0.4;
        transform: scale(0.8);
    }
    to {
        opacity: 1;
        transform: scale(1.2);
    }
}
@keyframes character-pop {
    0% {
        opacity: 0;
        transform: scale(0.3) translateY(20%);
    }
    12% {
        opacity: 1;
        transform: scale(1.15) translateY(0);
    }
    20%,
    85% {
        opacity: 1;
        transform: scale(1);
    }
    100% {
        opacity: 0;
        transform: scale(0.9) translateY(-20%);
    }
}
@keyframes character-float {
    0%,
    100% {
        transform: translateY(0);
    }
    50% {
        transform: translateY(-8%);
    }
}
@media (prefers-reduced-motion: reduce) {
    .character *,
    .character *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
    }
}
</style>
