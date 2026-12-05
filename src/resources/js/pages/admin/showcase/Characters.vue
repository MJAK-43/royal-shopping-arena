<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Crown, ImagePlus, Play, Sparkles, Trash2 } from 'lucide-vue-next';
import { onBeforeUnmount, ref } from 'vue';
import GameCharacter, { type CharacterMood } from '@/components/GameCharacter.vue';
import { AVATARS } from '@/lib/avatars';

/**
 * Every option of the players' characters: the three styles, every mood, the emotes, the sizes, every avatar and a
 * preview with a photo as the head. The photo stays in this browser: nothing is sent to the server.
 */
defineProps<{ character_styles: { key: string; name: string }[]; emotes: string[] }>();

const MOODS: { key: CharacterMood; name: string }[] = [
    { key: 'idle', name: 'Attente' },
    { key: 'happy', name: 'Victoire' },
    { key: 'sad', name: 'Défaite' },
    { key: 'attack', name: 'Joue une carte' },
    { key: 'hit', name: 'Touché' },
    { key: 'shield', name: 'Bouclier' },
    { key: 'cheer', name: 'Encourage' },
    { key: 'think', name: 'Réfléchit' },
    { key: 'emote', name: 'Emote' },
    { key: 'eliminated', name: 'Éliminé' },
];
const COLORS = ['#f97316', '#eab308', '#06b6d4', '#a855f7', '#e11d48', '#22c55e'];

const avatar = ref('crown-fox');
const color = ref(COLORS[0]);
const emote = ref('🔥');
const replay = ref(0);
const photo = ref<string | null>(null);

const choosePhoto = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file) return;
    if (photo.value) URL.revokeObjectURL(photo.value);
    photo.value = URL.createObjectURL(file);
};
const removePhoto = () => {
    if (photo.value) URL.revokeObjectURL(photo.value);
    photo.value = null;
};
onBeforeUnmount(removePhoto);
</script>

<template>
    <Head title="Démo des personnages" />
    <main class="royal-shell min-h-screen px-4 py-6 text-white sm:px-7">
        <div class="mx-auto max-w-7xl">
            <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
                <Link :href="route('dashboard')" class="flex items-center gap-2 font-black tracking-wider text-amber-200">
                    <Crown class="h-5 w-5" /> ROYAL SHOPPING ARENA
                </Link>
                <nav class="flex flex-wrap gap-3" aria-label="Administration">
                    <Link :href="route('admin.games.index')" class="royal-button royal-button--ghost">Tous les jeux</Link>
                    <Link :href="route('admin.showcase.animations')" class="royal-button royal-button--ghost">Démo des animations</Link>
                </nav>
            </header>

            <section class="mb-8">
                <p class="flex items-center gap-2 text-sm font-black uppercase tracking-[0.2em] text-amber-300">
                    <Sparkles class="h-4 w-4" /> Administration
                </p>
                <h1 class="mt-2 text-4xl font-black sm:text-5xl">Démo des personnages</h1>
                <p class="mt-3 max-w-3xl text-violet-100/65">
                    Les personnages des équipes réagissent au jeu : victoire, défaite, carte jouée, coup reçu, bouclier, élimination, et les emotes
                    envoyées par les joueurs. L’organisateur choisit le style dans l’ambiance de la partie. Le style « Relief 3D » est un jeton en
                    relief dessiné en CSS, léger pour les téléphones.
                </p>
            </section>

            <!-- Settings of the preview -->
            <section class="royal-glass grid gap-5 p-5 lg:grid-cols-4">
                <div>
                    <p class="text-xs font-black uppercase tracking-wider text-violet-200/60">Avatar</p>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        <button
                            v-for="(look, key) in AVATARS"
                            :key="key"
                            type="button"
                            class="grid h-10 w-10 place-items-center rounded-xl border text-xl"
                            :class="avatar === key && !photo ? 'border-amber-300 bg-amber-300/15' : 'border-white/10 bg-white/5'"
                            :title="look.label"
                            :aria-label="look.label"
                            :aria-pressed="avatar === key"
                            @click="avatar = key"
                        >
                            {{ look.emoji }}
                        </button>
                    </div>
                </div>
                <div>
                    <p class="text-xs font-black uppercase tracking-wider text-violet-200/60">Photo comme tête</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <label class="royal-button royal-button--ghost cursor-pointer">
                            <ImagePlus class="h-4 w-4" /> Choisir une photo
                            <input type="file" accept="image/*" class="sr-only" @change="choosePhoto" />
                        </label>
                        <button v-if="photo" type="button" class="royal-button royal-button--ghost" @click="removePhoto">
                            <Trash2 class="h-4 w-4" /> Retirer
                        </button>
                    </div>
                    <p class="mt-2 text-xs text-violet-100/45">Aperçu seulement : la photo n’est pas envoyée.</p>
                </div>
                <div>
                    <p class="text-xs font-black uppercase tracking-wider text-violet-200/60">Couleur d’équipe</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button
                            v-for="item in COLORS"
                            :key="item"
                            type="button"
                            class="h-9 w-9 rounded-full border-2"
                            :class="color === item ? 'border-white' : 'border-transparent'"
                            :style="{ background: item }"
                            :aria-label="`Couleur ${item}`"
                            :aria-pressed="color === item"
                            @click="color = item"
                        />
                    </div>
                </div>
                <div>
                    <p class="text-xs font-black uppercase tracking-wider text-violet-200/60">Emote</p>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        <button
                            v-for="item in emotes"
                            :key="item"
                            type="button"
                            class="grid h-10 w-10 place-items-center rounded-xl border text-xl"
                            :class="emote === item ? 'border-amber-300 bg-amber-300/15' : 'border-white/10 bg-white/5'"
                            :aria-pressed="emote === item"
                            @click="
                                emote = item;
                                replay++;
                            "
                        >
                            {{ item }}
                        </button>
                    </div>
                    <button type="button" class="royal-button royal-button--gold mt-3" @click="replay++">
                        <Play class="h-4 w-4" /> Rejouer tout
                    </button>
                </div>
            </section>

            <!-- Each style with every mood -->
            <section v-for="style in character_styles" :key="style.key" class="royal-glass mt-6 p-5">
                <h2 class="text-2xl font-black text-amber-200">{{ style.name }}</h2>
                <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-5">
                    <div v-for="mood in MOODS" :key="mood.key" class="flex flex-col items-center rounded-2xl border border-white/10 bg-black/15 p-3">
                        <div class="grid h-40 place-items-end">
                            <GameCharacter
                                :avatar="avatar"
                                :photo-src="photo"
                                :color="color"
                                :mood="mood.key"
                                :emote="emote"
                                :mood-key="replay"
                                :character-style="style.key"
                                name="Démo"
                            />
                        </div>
                        <strong class="mt-2 text-sm">{{ mood.name }}</strong>
                    </div>
                </div>
            </section>

            <!-- Sizes -->
            <section class="royal-glass mt-6 p-5">
                <h2 class="text-2xl font-black text-amber-200">Tailles</h2>
                <p class="mt-1 text-sm text-violet-100/55">
                    Petite sur les téléphones et quand il y a beaucoup d’équipes, moyenne et grande sur l’écran principal.
                </p>
                <div class="mt-4 flex flex-wrap items-end gap-8">
                    <div v-for="size in ['sm', 'md', 'lg'] as const" :key="size" class="flex flex-col items-center">
                        <GameCharacter :avatar="avatar" :photo-src="photo" :color="color" mood="cheer" :mood-key="replay" :size="size" />
                        <small class="mt-2 text-violet-100/55">{{ { sm: 'Petite', md: 'Moyenne', lg: 'Grande' }[size] }}</small>
                    </div>
                </div>
            </section>

            <!-- Every avatar -->
            <section class="royal-glass mt-6 p-5">
                <h2 class="text-2xl font-black text-amber-200">Tous les avatars</h2>
                <div class="mt-4 grid grid-cols-3 gap-4 sm:grid-cols-5 lg:grid-cols-7">
                    <div v-for="(look, key) in AVATARS" :key="key" class="flex flex-col items-center">
                        <GameCharacter :avatar="key" :color="color" mood="idle" size="sm" />
                        <small class="mt-2 text-center text-xs text-violet-100/55">{{ look.label }}</small>
                    </div>
                </div>
            </section>
        </div>
    </main>
</template>
