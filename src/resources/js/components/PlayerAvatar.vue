<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(defineProps<{ avatar?: string | null; size?: 'xs' | 'sm' | 'md' | 'lg'; selected?: boolean }>(), {
    avatar: 'crown-fox',
    size: 'md',
    selected: false,
});
const avatars: Record<string, { emoji: string; gradient: string; label: string }> = {
    'crown-fox': { emoji: '🦊', gradient: 'from-amber-400 to-orange-600', label: 'Renard couronné' },
    'royal-lion': { emoji: '🦁', gradient: 'from-yellow-300 to-amber-700', label: 'Lion royal' },
    'star-panda': { emoji: '🐼', gradient: 'from-cyan-300 to-indigo-600', label: 'Panda étoilé' },
    'magic-cat': { emoji: '🐱', gradient: 'from-fuchsia-300 to-violet-700', label: 'Chat magique' },
    'cosmic-wolf': { emoji: '🐺', gradient: 'from-slate-300 to-blue-800', label: 'Loup cosmique' },
    'gold-owl': { emoji: '🦉', gradient: 'from-amber-200 to-yellow-700', label: 'Hibou doré' },
    'neon-bunny': { emoji: '🐰', gradient: 'from-pink-300 to-fuchsia-700', label: 'Lapin néon' },
    'brave-bear': { emoji: '🐻', gradient: 'from-orange-300 to-rose-800', label: 'Ours brave' },
    'ruby-dragon': { emoji: '🐲', gradient: 'from-rose-400 to-red-900', label: 'Dragon rubis' },
    'moon-koala': { emoji: '🐨', gradient: 'from-slate-300 to-violet-700', label: 'Koala lunaire' },
    'spark-tiger': { emoji: '🐯', gradient: 'from-yellow-300 to-red-600', label: 'Tigre étincelle' },
    'velvet-deer': { emoji: '🦌', gradient: 'from-emerald-300 to-teal-800', label: 'Cerf velours' },
    robot: { emoji: '🤖', gradient: 'from-cyan-300 to-slate-700', label: 'Joueur ordinateur' },
};
/** A player's photo reads "photo:{participant}:{version}" and is served at /photos/{participant}-{version}.webp. */
const photo = computed(() => {
    const match = /^photo:(\d+):([0-9a-f]{12})$/.exec(props.avatar ?? '');
    return match ? `/photos/${match[1]}-${match[2]}.webp` : null;
});
const current = computed(() => avatars[props.avatar ?? ''] ?? avatars['crown-fox']);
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
