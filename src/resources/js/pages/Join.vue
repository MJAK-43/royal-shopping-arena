<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Crown, LogIn, QrCode, RotateCcw, Search, UsersRound } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import PlayerAvatar from '@/components/PlayerAvatar.vue';

type Team = { id: number; name: string; color: string; emblem: string };
const props = defineProps<{ code: string; game: null | { name: string; code: string; teams: Team[] } }>();
const searchCode = ref(props.code);
const avatarChoices = ['crown-fox', 'royal-lion', 'star-panda', 'magic-cat', 'cosmic-wolf', 'gold-owl', 'neon-bunny', 'brave-bear', 'ruby-dragon', 'moon-koala', 'spark-tiger', 'velvet-deer'];
const form = useForm({ code: props.code, nickname: '', avatar: 'crown-fox', team_id: null as number | null });

watch(
    () => props.code,
    (value) => {
        form.code = value;
        searchCode.value = value;
    },
);
const loadGame = () => router.get(route('join.create'), { code: searchCode.value }, { preserveState: false });
const join = () => form.post(route('join.store'));
</script>

<template>
    <Head title="Rejoindre une partie" />
    <main class="royal-shell grid min-h-screen place-items-center px-5 py-10 text-white">
        <div class="w-full max-w-xl">
            <Link :href="route('home')" class="mb-7 flex items-center justify-center gap-2 text-center font-black tracking-wider text-amber-200">
                <Crown class="h-5 w-5" /> ROYAL SHOPPING ARENA
            </Link>
            <section class="royal-glass p-6 sm:p-9">
                <div class="text-center">
                    <p class="flex items-center justify-center gap-2 text-sm font-bold uppercase tracking-[0.2em] text-amber-300"><QrCode class="h-5 w-5" /> Entrée des joueurs</p>
                    <h1 class="mt-2 text-4xl font-black">Rejoignez l’arène</h1>
                    <p class="mt-2 text-violet-100/60">Scannez le QR code de l’organisateur ou saisissez le code à six chiffres.</p>
                </div>
                <form v-if="!game" class="mt-8" @submit.prevent="loadGame">
                    <label class="royal-field"
                        ><span>Code de partie</span
                        ><input
                            v-model="searchCode"
                            inputmode="numeric"
                            maxlength="6"
                            pattern="[0-9]{6}"
                            class="text-center text-3xl font-black tracking-[0.3em]"
                            placeholder="000000"
                            required
                    /></label>
                    <p v-if="code && !game" class="mt-3 text-sm text-rose-300">Aucune partie ouverte ne correspond à ce code.</p>
                    <button type="submit" class="royal-button royal-button--gold mt-6 w-full gap-2"><Search class="h-5 w-5" /> Continuer</button>
                </form>
                <form v-else class="mt-8 space-y-6" @submit.prevent="join">
                    <div class="rounded-2xl border border-amber-300/20 bg-amber-300/10 p-4 text-center">
                        <p class="text-sm text-amber-100/70">Accès direct · {{ game.code }}</p>
                        <h2 class="text-xl font-black text-amber-100">{{ game.name }}</h2>
                    </div>
                    <label class="royal-field"
                        ><span>Votre pseudo</span
                        ><input
                            v-model="form.nickname"
                            type="text"
                            maxlength="40"
                            autocomplete="nickname"
                            placeholder="Ex. Capitaine Nova"
                            required
                        /><small v-if="form.errors.nickname">{{ form.errors.nickname }}</small></label
                    >
                    <fieldset>
                        <legend class="mb-3 text-sm font-bold text-violet-100">Choisissez votre avatar</legend>
                        <div class="grid grid-cols-6 gap-2 sm:gap-3">
                            <button v-for="avatar in avatarChoices" :key="avatar" type="button" class="rounded-2xl p-1.5 transition hover:-translate-y-1 hover:bg-white/10" :class="form.avatar === avatar ? 'bg-amber-300/15' : 'bg-white/[0.03]'" @click="form.avatar = avatar">
                                <PlayerAvatar :avatar="avatar" size="sm" :selected="form.avatar === avatar" />
                            </button>
                        </div>
                        <small v-if="form.errors.avatar" class="mt-2 block text-rose-300">{{ form.errors.avatar }}</small>
                    </fieldset>
                    <fieldset>
                        <legend class="mb-3 text-sm font-bold text-violet-100">Choisissez votre équipe</legend>
                        <div class="grid grid-cols-2 gap-3">
                            <button
                                v-for="team in game.teams"
                                :key="team.id"
                                type="button"
                                class="rounded-2xl border p-4 text-left transition"
                                :class="
                                    form.team_id === team.id ? 'border-amber-300 bg-amber-300/15' : 'border-white/10 bg-white/5 hover:border-white/25'
                                "
                                @click="form.team_id = team.id"
                            >
                                <span class="mb-3 flex items-center justify-between"><span class="block h-3 w-3 rounded-full" :style="{ backgroundColor: team.color }" /><UsersRound class="h-5 w-5 text-violet-100/40" /></span>
                                <strong>{{ team.name }}</strong>
                            </button>
                        </div>
                        <small v-if="form.errors.team_id" class="mt-2 block text-rose-300">{{ form.errors.team_id }}</small>
                    </fieldset>
                    <button type="submit" class="royal-button royal-button--gold w-full gap-2" :disabled="form.processing || !form.team_id">
                        <LogIn class="h-5 w-5" /> {{ form.processing ? 'Connexion…' : 'Entrer dans le lobby' }}
                    </button>
                    <button type="button" class="flex w-full items-center justify-center gap-2 text-sm text-violet-200/60 hover:text-white" @click="router.get(route('join.create'))">
                        <RotateCcw class="h-4 w-4" /> Changer de code
                    </button>
                </form>
            </section>
        </div>
    </main>
</template>
