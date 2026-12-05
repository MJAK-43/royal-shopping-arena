<script setup lang="ts">
import { computed } from 'vue';
import { avatarOf, photoUrl } from '@/lib/avatars';

const props = withDefaults(defineProps<{ avatar?: string | null; size?: 'xs' | 'sm' | 'md' | 'lg'; selected?: boolean }>(), {
    avatar: 'crown-fox',
    size: 'md',
    selected: false,
});
const photo = computed(() => photoUrl(props.avatar));
const current = computed(() => avatarOf(props.avatar));
const sizes = { xs: 'h-7 w-7 text-base', sm: 'h-10 w-10 text-xl', md: 'h-14 w-14 text-3xl', lg: 'h-20 w-20 text-5xl' };
</script>

<template>
    <span
        class="relative inline-grid shrink-0 place-items-center rounded-[35%] bg-gradient-to-br shadow-lg ring-offset-2 ring-offset-[#170825]"
        :class="[
            photo ? 'from-violet-300 to-violet-800' : current.gradient,
            sizes[size],
            selected ? 'ring-2 ring-amber-300' : 'ring-1 ring-white/20',
        ]"
        :title="photo ? 'Photo du joueur' : current.label"
        role="img"
        :aria-label="photo ? 'Photo du joueur' : current.label"
    >
        <img v-if="photo" :src="photo" alt="" class="h-full w-full rounded-[35%] object-cover" draggable="false" loading="lazy" />
        <span v-else class="drop-shadow-md">{{ current.emoji }}</span
        ><span v-if="size !== 'xs'" class="absolute -right-1 -top-1 text-sm">♛</span>
    </span>
</template>
