<script setup lang="ts">
import { computed } from 'vue';

/**
 * On the phone: a short personal message when the team's points or stores change ("Votre équipe gagne +300 pts",
 * "Votre équipe récupère 2 boutiques"), with coins or store signs bursting from it.
 */
const props = withDefaults(defineProps<{ delta?: number | null; stores?: number | null }>(), { delta: null, stores: null });

const message = computed(() => {
    if (props.stores) {
        const count = Math.abs(props.stores);
        const noun = `boutique${count > 1 ? 's' : ''}`;
        return { gain: props.stores > 0, icon: '🏬', text: props.stores > 0 ? `récupère ${count} ${noun}` : `perd ${count} ${noun}` };
    }
    if (props.delta) {
        return { gain: props.delta > 0, icon: '🪙', text: `${props.delta > 0 ? 'gagne +' : 'perd −'}${Math.abs(props.delta)} pts` };
    }
    return null;
});
</script>

<template>
    <Teleport to="body">
        <Transition name="points-toast">
            <div
                v-if="message"
                :key="`${message.icon}-${message.text}`"
                class="toast fixed inset-x-4 bottom-6 z-[65] mx-auto max-w-sm overflow-hidden rounded-3xl border-2 px-5 py-4 shadow-2xl backdrop-blur"
                :class="message.gain ? 'border-emerald-300/60 bg-emerald-950/90 text-emerald-50' : 'border-rose-300/60 bg-rose-950/90 text-rose-50'"
                role="status"
                aria-live="polite"
            >
                <span v-if="message.gain" class="toast__burst" aria-hidden="true">
                    <i v-for="index in 6" :key="index" :style="{ '--angle': `${index * 60 - 30}deg` }">{{ message.icon }}</i>
                </span>
                <div class="relative flex items-center gap-4">
                    <span class="toast__icon grid h-12 w-12 shrink-0 place-items-center rounded-2xl text-2xl" aria-hidden="true">{{
                        message.gain ? message.icon : '💸'
                    }}</span>
                    <div class="min-w-0">
                        <p class="text-[11px] font-black uppercase tracking-[0.25em] opacity-70">{{ message.gain ? 'Bonne nouvelle' : 'Aïe' }}</p>
                        <p class="text-xl font-black leading-tight">Votre équipe {{ message.text }}</p>
                    </div>
                </div>
                <span class="toast__life" aria-hidden="true" />
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.toast__icon {
    background: rgba(255, 255, 255, 0.1);
    animation: toast-icon 0.6s cubic-bezier(0.34, 1.56, 0.64, 1) both;
}
.toast__burst {
    position: absolute;
    top: 50%;
    left: 2.6rem;
    pointer-events: none;
}
.toast__burst i {
    position: absolute;
    font-size: 1rem;
    font-style: normal;
    opacity: 0;
    animation: toast-burst 0.9s ease-out 0.15s both;
}
.toast__life {
    position: absolute;
    bottom: 0;
    left: 0;
    height: 3px;
    width: 100%;
    background: currentColor;
    opacity: 0.4;
    transform-origin: left;
    animation: toast-life 2.6s linear both;
}
@keyframes toast-icon {
    from {
        transform: scale(0.3) rotate(-30deg);
    }
}
@keyframes toast-burst {
    0% {
        opacity: 1;
        transform: rotate(var(--angle)) translateY(0) scale(0.6);
    }
    100% {
        opacity: 0;
        transform: rotate(var(--angle)) translateY(-46px) scale(1);
    }
}
@keyframes toast-life {
    to {
        transform: scaleX(0);
    }
}
.points-toast-enter-active {
    transition:
        transform 0.4s cubic-bezier(0.34, 1.56, 0.64, 1),
        opacity 0.3s;
}
.points-toast-leave-active {
    transition:
        transform 0.3s,
        opacity 0.3s;
}
.points-toast-enter-from {
    opacity: 0;
    transform: translateY(50px) scale(0.9);
}
.points-toast-leave-to {
    opacity: 0;
    transform: translateY(20px);
}
@media (prefers-reduced-motion: reduce) {
    .toast__icon,
    .toast__burst i,
    .toast__life {
        animation: none;
    }
    .points-toast-enter-active,
    .points-toast-leave-active {
        transition: opacity 0.2s;
    }
    .points-toast-enter-from,
    .points-toast-leave-to {
        transform: none;
    }
}
</style>
