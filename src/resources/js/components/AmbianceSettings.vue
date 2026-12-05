<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Mountain, Plus, Trash2 } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import LandscapeBackdrop from '@/components/LandscapeBackdrop.vue';

export type Ambiance = {
    landscapes: string[];
    character_style: string;
    landscape_options: { key: string; name: string }[];
    character_style_options: { key: string; name: string }[];
};

/**
 * The organiser sets the scene, before or during the game: one landscape per round (the list starts again after
 * its last round; an empty list follows every landscape in turn) and the style of the players' characters.
 */
const props = defineProps<{ gameCode: string; ambiance: Ambiance; currentRound?: number | null }>();

const landscapes = ref<string[]>([...props.ambiance.landscapes]);
const characterStyle = ref(props.ambiance.character_style);
const busy = ref(false);
const saved = ref(false);
watch(
    () => props.ambiance,
    (ambiance) => {
        landscapes.value = [...ambiance.landscapes];
        characterStyle.value = ambiance.character_style;
    },
);

const nameOf = (key: string) => props.ambiance.landscape_options.find((option) => option.key === key)?.name ?? key;
const addRound = () => {
    const used = new Set(landscapes.value);
    landscapes.value.push(props.ambiance.landscape_options.find((option) => !used.has(option.key))?.key ?? props.ambiance.landscape_options[0].key);
};
const save = () => {
    busy.value = true;
    saved.value = false;
    router.post(
        route('games.ambiance.update', { game: props.gameCode }),
        { landscapes: landscapes.value, character_style: characterStyle.value },
        {
            preserveScroll: true,
            onSuccess: () => (saved.value = true),
            onFinish: () => (busy.value = false),
        },
    );
};
</script>

<template>
    <div>
        <p class="flex items-center gap-2 text-sm font-black text-amber-200"><Mountain class="h-4 w-4" /> Ambiance de la partie</p>
        <p class="mt-1 text-sm text-violet-100/55">
            Un paysage par manche, avec son décor et ses sons. Après la dernière manche de la liste, la liste recommence.
        </p>

        <label class="mt-4 block text-xs font-black uppercase tracking-wider text-violet-200/60" for="character-style">Personnages</label>
        <select
            id="character-style"
            v-model="characterStyle"
            class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950 px-3 py-2.5 font-bold text-white outline-none focus:border-amber-300"
        >
            <option v-for="option in ambiance.character_style_options" :key="option.key" :value="option.key">{{ option.name }}</option>
        </select>

        <p class="mt-4 text-xs font-black uppercase tracking-wider text-violet-200/60">Paysages par manche</p>
        <p v-if="!landscapes.length" class="mt-1 text-sm text-violet-100/55">Automatique : tous les paysages se succèdent.</p>
        <div class="mt-2 space-y-2">
            <div v-for="(key, index) in landscapes" :key="index" class="flex items-center gap-2">
                <span class="relative h-10 w-14 shrink-0 overflow-hidden rounded-lg border border-white/10">
                    <LandscapeBackdrop :landscape="key" contained />
                </span>
                <span class="w-20 shrink-0 text-sm font-bold" :class="currentRound === index + 1 ? 'text-amber-200' : 'text-violet-100/70'">
                    Manche {{ index + 1 }}
                </span>
                <select
                    v-model="landscapes[index]"
                    class="min-w-0 flex-1 rounded-xl border border-white/10 bg-slate-950 px-3 py-2 font-bold text-white outline-none focus:border-amber-300"
                    :aria-label="`Paysage de la manche ${index + 1}`"
                >
                    <option v-for="option in ambiance.landscape_options" :key="option.key" :value="option.key">{{ option.name }}</option>
                </select>
                <button
                    type="button"
                    class="grid h-10 w-10 shrink-0 place-items-center rounded-lg text-violet-100/50 hover:bg-white/10 hover:text-rose-300"
                    :aria-label="`Retirer ${nameOf(key)} de la manche ${index + 1}`"
                    @click="landscapes.splice(index, 1)"
                >
                    <Trash2 class="h-4 w-4" />
                </button>
            </div>
        </div>
        <div class="mt-3 flex flex-wrap gap-2">
            <button type="button" class="royal-button royal-button--ghost" :disabled="landscapes.length >= 12" @click="addRound">
                <Plus class="h-4 w-4" /> Ajouter une manche
            </button>
            <button v-if="landscapes.length" type="button" class="royal-button royal-button--ghost" @click="landscapes = []">Automatique</button>
            <button type="button" class="royal-button royal-button--gold" :disabled="busy" @click="save">Enregistrer l’ambiance</button>
        </div>
        <p v-if="saved" class="mt-2 text-sm font-bold text-emerald-300" role="status">Ambiance enregistrée.</p>
    </div>
</template>
