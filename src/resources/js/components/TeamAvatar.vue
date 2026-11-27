<script setup lang="ts">
import PlayerAvatar from '@/components/PlayerAvatar.vue';

/** A team's avatar: its captain's avatar, ringed with the team colour; a colour badge when the team has no player. */
withDefaults(defineProps<{ avatar?: string | null; color?: string | null; size?: 'xs' | 'sm' | 'md' | 'lg' }>(), {
    avatar: null,
    color: null,
    size: 'xs',
});
</script>

<template>
    <span class="inline-flex shrink-0 rounded-[38%] p-[2px]" :style="{ backgroundColor: color ?? '#a78bfa' }">
        <PlayerAvatar v-if="avatar" :avatar="avatar" :size="size" />
        <span
            v-else
            class="inline-grid place-items-center rounded-[35%] bg-black/30 font-black text-white"
            :class="{ xs: 'h-7 w-7 text-sm', sm: 'h-10 w-10 text-lg', md: 'h-14 w-14 text-2xl', lg: 'h-20 w-20 text-4xl' }[size]"
            role="img"
            aria-label="Équipe sans joueur"
            >♛</span
        >
    </span>
</template>
