<script setup lang="ts">
/** On the phone: a short personal message when the team's points change ("Votre équipe gagne +300"). */
defineProps<{ delta: number | null }>();
</script>

<template>
    <Teleport to="body">
        <Transition name="points-toast">
            <div
                v-if="delta"
                class="fixed inset-x-4 bottom-6 z-[65] mx-auto max-w-sm rounded-2xl border px-5 py-4 text-center shadow-2xl backdrop-blur"
                :class="delta > 0 ? 'border-emerald-300/50 bg-emerald-950/90 text-emerald-100' : 'border-rose-300/50 bg-rose-950/90 text-rose-100'"
                role="status"
                aria-live="polite"
            >
                <p class="text-xs font-black uppercase tracking-[0.25em] opacity-70">{{ delta > 0 ? 'Bonne nouvelle' : 'Aïe' }}</p>
                <p class="mt-1 text-2xl font-black">
                    Votre équipe {{ delta > 0 ? 'gagne' : 'perd' }} {{ delta > 0 ? '+' : '−' }}{{ Math.abs(delta) }} pts
                </p>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.points-toast-enter-active {
    transition:
        transform 0.35s cubic-bezier(0.22, 1, 0.36, 1),
        opacity 0.35s;
}
.points-toast-leave-active {
    transition: opacity 0.3s;
}
.points-toast-enter-from {
    opacity: 0;
    transform: translateY(40px) scale(0.95);
}
.points-toast-leave-to {
    opacity: 0;
}
@media (prefers-reduced-motion: reduce) {
    .points-toast-enter-active {
        transition: opacity 0.2s;
    }
    .points-toast-enter-from {
        transform: none;
    }
}
</style>
