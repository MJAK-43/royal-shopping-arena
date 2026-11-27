<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { BrainCircuit, CheckCircle2, Crown, Gamepad2, Play, ShieldCheck } from 'lucide-vue-next';

type MiniGame = {
    id: number;
    slug: string;
    name: string;
    input_type: 'choice' | 'text' | 'number';
    mechanic: string;
    gameplay_scope: 'inauguration' | 'liquidation' | 'both' | 'special';
    cover_image: string | null;
    instructions: string;
    active: boolean;
    contents_count: number;
    active_contents_count: number;
};

defineProps<{
    mini_games: MiniGame[];
    totals: { games: number; questions: number };
}>();

const inputLabels: Record<MiniGame['input_type'], string> = {
    choice: 'Choix multiple',
    text: 'Réponse texte',
    number: 'Réponse numérique',
};
</script>

<template>
    <Head title="Jeux du système" />
    <main class="royal-shell min-h-screen px-4 py-6 text-white sm:px-7">
        <div class="mx-auto max-w-7xl">
            <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
                <Link :href="route('dashboard')" class="flex items-center gap-2 font-black tracking-wider text-amber-200">
                    <Crown class="h-5 w-5" /> ROYAL SHOPPING ARENA
                </Link>
                <nav class="flex flex-wrap gap-3" aria-label="Administration">
                    <Link :href="route('dashboard')" class="royal-button royal-button--ghost">Tableau de bord</Link>
                    <Link :href="route('admin.games.index')" class="royal-button royal-button--ghost">Parties créées</Link>
                    <Link :href="route('cards.index')" class="royal-button royal-button--ghost">Pouvoirs</Link>
                </nav>
            </header>

            <section class="mb-8 grid gap-5 lg:grid-cols-[1fr_auto] lg:items-end">
                <div>
                    <p class="flex items-center gap-2 text-sm font-black uppercase tracking-[0.2em] text-amber-300">
                        <ShieldCheck class="h-4 w-4" /> Administration
                    </p>
                    <h1 class="mt-2 text-4xl font-black sm:text-5xl">Jeux du système</h1>
                    <p class="mt-3 max-w-3xl text-violet-100/65">
                        Consultez les règles de chaque mini-jeu et testez les questions sans créer ni modifier une partie réelle.
                    </p>
                </div>
                <div class="royal-glass flex gap-6 px-6 py-4">
                    <div>
                        <strong class="text-3xl text-amber-200">{{ totals.games }}</strong>
                        <p class="text-sm text-violet-100/55">mini-jeux</p>
                    </div>
                    <div>
                        <strong class="text-3xl text-cyan-200">{{ totals.questions }}</strong>
                        <p class="text-sm text-violet-100/55">questions actives</p>
                    </div>
                </div>
            </section>

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <article v-for="miniGame in mini_games" :key="miniGame.id" class="royal-glass flex flex-col overflow-hidden p-6">
                    <img
                        v-if="miniGame.cover_image"
                        :src="miniGame.cover_image"
                        :alt="miniGame.name"
                        class="-mx-6 -mt-6 mb-5 h-40 w-[calc(100%+3rem)] max-w-none object-cover object-center"
                    />
                    <div class="flex items-start justify-between gap-3">
                        <div class="grid h-12 w-12 place-items-center rounded-2xl bg-violet-300/10 text-violet-200">
                            <BrainCircuit class="h-6 w-6" />
                        </div>
                        <span
                            class="rounded-full px-3 py-1 text-sm font-bold"
                            :class="miniGame.active ? 'bg-emerald-400/15 text-emerald-300' : 'bg-white/10 text-white/55'"
                        >
                            {{ miniGame.active ? 'Actif' : 'Inactif' }}
                        </span>
                    </div>
                    <h2 class="mt-5 text-2xl font-black">{{ miniGame.name }}</h2>
                    <p class="mt-2 text-xs font-black uppercase tracking-widest text-cyan-300">
                        {{ miniGame.mechanic }} · {{ miniGame.gameplay_scope === 'special' ? 'événement spécial' : miniGame.gameplay_scope }}
                    </p>
                    <p class="mt-2 min-h-12 text-violet-100/65">{{ miniGame.instructions }}</p>
                    <div class="mt-5 space-y-2 text-sm text-violet-100/70">
                        <p class="flex items-center gap-2"><Gamepad2 class="h-4 w-4 text-amber-300" /> {{ inputLabels[miniGame.input_type] }}</p>
                        <p class="flex items-center gap-2">
                            <CheckCircle2 class="h-4 w-4 text-cyan-300" /> {{ miniGame.active_contents_count }} question(s) active(s)
                        </p>
                    </div>
                    <Link :href="route('admin.mini-games.show', { miniGame: miniGame.slug })" class="royal-button royal-button--gold mt-6 w-full">
                        <Play class="h-4 w-4" /> Tester ce jeu
                    </Link>
                </article>
            </div>
        </div>
    </main>
</template>
