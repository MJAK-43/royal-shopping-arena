<script setup lang="ts">
import { ref } from 'vue';

/** The player's emotes: their character plays it on the main screen. A few per minute at most. */
const props = defineProps<{ gameCode: string }>();
const emit = defineEmits<{ sent: [emote: string] }>();

const EMOTES = ['👏', '😂', '😮', '😤', '💪', '🔥', '😭', '🎉'];
const cooling = ref(false);
const send = (emote: string) => {
    if (cooling.value) return;
    cooling.value = true;
    emit('sent', emote);
    const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');
    void fetch(route('games.emote', { game: props.gameCode }), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ emote }),
        credentials: 'same-origin',
    }).catch(() => undefined);
    // A short pause between two emotes keeps the main screen readable.
    setTimeout(() => (cooling.value = false), 2500);
};
</script>

<template>
    <div
        class="flex items-center gap-1 overflow-x-auto rounded-full border border-white/10 bg-black/20 p-1"
        role="group"
        aria-label="Réagir sur l’écran principal"
    >
        <button
            v-for="emote in EMOTES"
            :key="emote"
            type="button"
            class="grid h-10 w-10 shrink-0 place-items-center rounded-full text-xl transition hover:scale-110 hover:bg-white/10 active:scale-95 disabled:opacity-40"
            :disabled="cooling"
            :aria-label="`Réagir ${emote}`"
            @click="send(emote)"
        >
            {{ emote }}
        </button>
    </div>
</template>
