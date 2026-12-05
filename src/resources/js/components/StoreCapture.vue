<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue';
import TeamAvatar from '@/components/TeamAvatar.vue';

type Side = { name: string; color: string; avatar?: string | null };
export type StoreCaptureEvent = { id: number; team: Side; from: Side | null; stores: string[] };

/**
 * A team takes stores, on the main screen: the store signs drop one by one (or leave the team that lost them)
 * and land on the team's banner, which glows in its colour, with "+2 boutiques". Three seconds, it never blocks a
 * click; `done` fires at the end so that the next capture can play.
 */
const props = defineProps<{ capture: StoreCaptureEvent }>();
const emit = defineEmits<{ done: [] }>();

let timer = 0;
onMounted(() => (timer = window.setTimeout(() => emit('done'), 3200)));
onBeforeUnmount(() => clearTimeout(timer));
const shown = props.capture.stores.slice(0, 6);
</script>

<template>
    <Teleport to="body">
        <div class="capture" :style="{ '--team': capture.team.color }" role="status" aria-live="polite">
            <div class="capture__card">
                <div v-if="capture.from" class="capture__from">
                    <TeamAvatar :avatar="capture.from.avatar" :color="capture.from.color" size="sm" />
                    <small>{{ capture.from.name }}</small>
                </div>
                <div class="capture__signs" aria-hidden="true">
                    <span
                        v-for="(name, index) in shown"
                        :key="index"
                        class="capture__sign"
                        :class="{ 'capture__sign--taken': capture.from }"
                        :style="{ animationDelay: `${0.25 + index * 0.22}s`, '--slot': index - (shown.length - 1) / 2 }"
                    >
                        <b>🏬</b><i>{{ name }}</i>
                    </span>
                </div>
                <div class="capture__team">
                    <span class="capture__glow"><TeamAvatar :avatar="capture.team.avatar" :color="capture.team.color" size="lg" /></span>
                    <div class="text-left">
                        <p class="text-xs font-black uppercase tracking-[0.25em] text-amber-200">
                            {{ capture.from ? 'Boutiques conquises' : 'Nouvelles boutiques' }}
                        </p>
                        <p class="text-2xl font-black sm:text-3xl">
                            <span :style="{ color: capture.team.color }">{{ capture.team.name }}</span>
                            +{{ capture.stores.length }} boutique{{ capture.stores.length > 1 ? 's' : '' }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.capture {
    position: fixed;
    right: 0;
    bottom: 4vh;
    left: 0;
    z-index: 66;
    display: flex;
    justify-content: center;
    padding: 0 1rem;
    pointer-events: none;
    animation: capture-life 3.2s ease both;
}
.capture__card {
    position: relative;
    display: flex;
    min-width: min(36rem, 100%);
    flex-direction: column;
    align-items: center;
    border: 2px solid color-mix(in srgb, var(--team) 70%, transparent);
    border-radius: 2rem;
    background: radial-gradient(circle at 50% 120%, color-mix(in srgb, var(--team) 45%, transparent), rgba(16, 7, 28, 0.95) 70%);
    box-shadow: 0 0 60px color-mix(in srgb, var(--team) 45%, transparent);
    padding: 1rem 1.5rem 1.25rem;
    color: white;
}
.capture__from {
    position: absolute;
    top: 0.8rem;
    right: 1rem;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 2px;
    opacity: 0.7;
    filter: grayscale(0.6);
    font-size: 0.7rem;
}
.capture__signs {
    position: relative;
    height: 5.5rem;
    width: 100%;
}
.capture__sign {
    position: absolute;
    top: 0;
    left: 50%;
    display: flex;
    width: 5.2rem;
    flex-direction: column;
    align-items: center;
    border-radius: 0.9rem;
    background: color-mix(in srgb, var(--team) 30%, #1b0b2e);
    box-shadow: 0 6px 18px rgba(0, 0, 0, 0.4);
    padding: 0.35rem;
    transform: translateX(calc(-50% + var(--slot) * 5.8rem));
    animation: capture-drop 0.7s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
.capture__sign b {
    font-size: 1.8rem;
    line-height: 1.1;
}
.capture__sign i {
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 0.65rem;
    font-style: normal;
    font-weight: 800;
}
/* Taken from another team: the signs come from its corner. */
.capture__sign--taken {
    animation-name: capture-steal;
}
.capture__team {
    display: flex;
    align-items: center;
    gap: 1rem;
}
.capture__glow {
    border-radius: 1.6rem;
    animation: capture-glow 0.6s ease-out 1.2s both;
}
@keyframes capture-life {
    0% {
        opacity: 0;
        transform: translateY(40px);
    }
    10%,
    88% {
        opacity: 1;
        transform: translateY(0);
    }
    100% {
        opacity: 0;
        transform: translateY(20px);
    }
}
@keyframes capture-drop {
    from {
        opacity: 0;
        transform: translate(calc(-50% + var(--slot) * 5.8rem), -160px) rotate(-12deg);
    }
}
@keyframes capture-steal {
    from {
        opacity: 0;
        transform: translate(calc(-50% + 16rem), -20px) rotate(18deg) scale(0.5);
    }
}
@keyframes capture-glow {
    0% {
        box-shadow: 0 0 0 0 var(--team);
    }
    50% {
        box-shadow: 0 0 40px 10px var(--team);
    }
    100% {
        box-shadow: 0 0 0 0 transparent;
    }
}
@media (max-width: 640px) {
    .capture__sign:nth-child(n + 4) {
        display: none;
    }
}
@media (prefers-reduced-motion: reduce) {
    .capture,
    .capture__sign,
    .capture__glow {
        animation: none;
    }
}
</style>
