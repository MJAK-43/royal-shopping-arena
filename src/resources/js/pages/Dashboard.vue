<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';

defineProps<{
    games: Array<{ id: number; code: string; name: string; status: string; participants_count: number; created_at: string }>;
    can_manage_cards: boolean;
}>();
</script>

<template>
    <Head title="Parties organisées" />
    <main class="royal-shell min-h-screen px-5 py-6 text-white lg:px-8">
        <div class="mx-auto max-w-6xl">
            <header class="mb-10 flex flex-wrap items-center justify-between gap-4">
                <Link :href="route('home')" class="text-lg font-black tracking-wider text-amber-200">♛ ROYAL SHOPPING ARENA</Link>
                <div class="flex flex-wrap gap-3">
                    <Link v-if="can_manage_cards" :href="route('admin.games.index')" class="royal-button royal-button--ghost">Tous les jeux</Link
                    ><Link v-if="can_manage_cards" :href="route('admin.mini-games.index')" class="royal-button royal-button--ghost"
                        >Jeux du système</Link
                    ><Link v-if="can_manage_cards" :href="route('cards.index')" class="royal-button royal-button--ghost">Catalogue des pouvoirs</Link
                    ><Link v-if="can_manage_cards" :href="route('admin.showcase.animations')" class="royal-button royal-button--ghost"
                        >Démo des animations</Link
                    ><Link v-if="can_manage_cards" :href="route('admin.showcase.characters')" class="royal-button royal-button--ghost"
                        >Démo des personnages</Link
                    ><Link :href="route('games.create')" class="royal-button royal-button--gold">Nouvelle partie</Link
                    ><button class="royal-button royal-button--ghost" @click="router.post(route('logout'))">Déconnexion</button>
                </div>
            </header>
            <div class="mb-8">
                <p class="text-sm font-bold uppercase tracking-[0.2em] text-amber-300">Console organisateur</p>
                <h1 class="mt-2 text-4xl font-black sm:text-5xl">Vos arènes</h1>
                <p class="mt-3 text-violet-100/65">Créez une partie, partagez son code et suivez l’arrivée des équipes.</p>
            </div>
            <div v-if="games.length" class="grid gap-4 md:grid-cols-2">
                <Link
                    v-for="game in games"
                    :key="game.id"
                    :href="route('games.lobby', { game: game.code })"
                    class="royal-glass group p-6 transition hover:-translate-y-1 hover:border-amber-300/30"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-sm text-violet-200/60">Code {{ game.code }}</p>
                            <h2 class="mt-1 text-2xl font-black">{{ game.name }}</h2>
                        </div>
                        <span class="rounded-full bg-emerald-400/15 px-3 py-1 text-sm font-semibold text-emerald-300">{{ game.status }}</span>
                    </div>
                    <p class="mt-8 text-sm text-violet-100/65">
                        <strong class="text-white">{{ game.participants_count }}</strong> participant(s)
                    </p>
                </Link>
            </div>
            <div v-else class="royal-glass p-10 text-center">
                <div class="text-5xl">♜</div>
                <h2 class="mt-4 text-2xl font-black">Aucune arène ouverte</h2>
                <p class="mt-2 text-violet-100/60">Votre première partie ne prend qu’une minute à configurer.</p>
                <Link :href="route('games.create')" class="royal-button royal-button--gold mt-6">Créer la première partie</Link>
            </div>
        </div>
    </main>
</template>
