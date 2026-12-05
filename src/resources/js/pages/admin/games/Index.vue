<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Crown, Gamepad2, Play, ShieldCheck, UserRound, Users } from 'lucide-vue-next';

type Game = {
    id: number;
    code: string;
    name: string;
    status: string;
    current_round: number;
    current_phase: { value: string; label: string } | null;
    participants_count: number;
    teams_count: number;
    organizer: { id: number; name: string; email: string } | null;
    created_at: string | null;
};

defineProps<{ games: Game[] }>();

const statusLabels: Record<string, string> = {
    draft: 'Brouillon',
    lobby: 'Lobby',
    in_progress: 'En cours',
    paused: 'En pause',
    completed: 'Terminée',
    cancelled: 'Annulée',
};

const statusClasses: Record<string, string> = {
    lobby: 'bg-cyan-300/15 text-cyan-200',
    in_progress: 'bg-emerald-400/15 text-emerald-300',
    paused: 'bg-amber-300/15 text-amber-200',
    completed: 'bg-violet-300/15 text-violet-200',
    cancelled: 'bg-rose-400/15 text-rose-300',
};

const gameRoute = (game: Game) =>
    game.status === 'lobby' || game.status === 'draft' ? route('games.lobby', { game: game.code }) : route('games.play', { game: game.code });

const formatDate = (date: string | null) =>
    date
        ? new Intl.DateTimeFormat('fr-FR', {
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(new Date(date))
        : '—';
</script>

<template>
    <Head title="Tous les jeux" />
    <main class="royal-shell min-h-screen px-4 py-6 text-white sm:px-7">
        <div class="mx-auto max-w-7xl">
            <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
                <Link :href="route('dashboard')" class="flex items-center gap-2 font-black tracking-wider text-amber-200">
                    <Crown class="h-5 w-5" /> ROYAL SHOPPING ARENA
                </Link>
                <nav class="flex flex-wrap gap-3" aria-label="Administration">
                    <Link :href="route('dashboard')" class="royal-button royal-button--ghost">Tableau de bord</Link>
                    <Link :href="route('admin.mini-games.index')" class="royal-button royal-button--ghost">Jeux du système</Link>
                    <Link :href="route('cards.index')" class="royal-button royal-button--ghost">Pouvoirs</Link>
                    <Link :href="route('admin.showcase.animations')" class="royal-button royal-button--ghost">Démo des animations</Link>
                    <Link :href="route('admin.showcase.characters')" class="royal-button royal-button--ghost">Démo des personnages</Link>
                    <Link :href="route('games.create')" class="royal-button royal-button--gold">Nouvelle partie</Link>
                </nav>
            </header>

            <section class="mb-8">
                <p class="flex items-center gap-2 text-sm font-black uppercase tracking-[0.2em] text-amber-300">
                    <ShieldCheck class="h-4 w-4" /> Administration
                </p>
                <h1 class="mt-2 text-4xl font-black sm:text-5xl">Tous les jeux</h1>
                <p class="mt-3 max-w-3xl text-violet-100/65">
                    Ouvrez n’importe quelle partie avec les droits administrateur. Pour tester le parcours d’un joueur, rejoignez un lobby avec un nom
                    et une équipe de test.
                </p>
            </section>

            <div v-if="games.length" class="grid gap-4 lg:grid-cols-2">
                <article v-for="game in games" :key="game.id" class="royal-glass flex flex-col p-6">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-bold uppercase tracking-widest text-violet-200/55">Code {{ game.code }}</p>
                            <h2 class="mt-1 text-2xl font-black">{{ game.name }}</h2>
                            <p class="mt-2 text-sm text-violet-100/60">
                                {{ game.organizer?.name ?? 'Organisateur inconnu' }}
                                <span v-if="game.organizer?.email">· {{ game.organizer.email }}</span>
                            </p>
                        </div>
                        <span class="rounded-full px-3 py-1 text-sm font-bold" :class="statusClasses[game.status] ?? 'bg-white/10 text-white/70'">
                            {{ statusLabels[game.status] ?? game.status }}
                        </span>
                    </div>

                    <dl class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div class="rounded-2xl bg-white/5 p-3">
                            <dt class="text-xs uppercase tracking-wider text-violet-200/50">Joueurs</dt>
                            <dd class="mt-1 flex items-center gap-2 font-black">
                                <Users class="h-4 w-4 text-cyan-300" /> {{ game.participants_count }}
                            </dd>
                        </div>
                        <div class="rounded-2xl bg-white/5 p-3">
                            <dt class="text-xs uppercase tracking-wider text-violet-200/50">Équipes</dt>
                            <dd class="mt-1 flex items-center gap-2 font-black">
                                <UserRound class="h-4 w-4 text-violet-300" /> {{ game.teams_count }}
                            </dd>
                        </div>
                        <div class="rounded-2xl bg-white/5 p-3">
                            <dt class="text-xs uppercase tracking-wider text-violet-200/50">Manche</dt>
                            <dd class="mt-1 font-black">{{ game.current_round }}</dd>
                        </div>
                        <div class="rounded-2xl bg-white/5 p-3">
                            <dt class="text-xs uppercase tracking-wider text-violet-200/50">Créée</dt>
                            <dd class="mt-1 text-sm font-bold">{{ formatDate(game.created_at) }}</dd>
                        </div>
                    </dl>

                    <p v-if="game.current_phase" class="mt-4 flex items-center gap-2 text-sm font-semibold text-amber-200">
                        <Gamepad2 class="h-4 w-4" /> {{ game.current_phase.label }}
                    </p>

                    <div class="mt-auto flex flex-wrap gap-3 pt-6">
                        <Link :href="gameRoute(game)" class="royal-button royal-button--gold"> <Play class="h-4 w-4" /> Ouvrir en admin </Link>
                        <Link
                            v-if="game.status === 'lobby'"
                            :href="route('join.create', { code: game.code })"
                            class="royal-button royal-button--ghost"
                        >
                            <UserRound class="h-4 w-4" /> Tester comme joueur
                        </Link>
                    </div>
                </article>
            </div>

            <div v-else class="royal-glass p-10 text-center">
                <Gamepad2 class="mx-auto h-12 w-12 text-violet-200/50" />
                <h2 class="mt-4 text-2xl font-black">Aucun jeu créé</h2>
                <p class="mt-2 text-violet-100/60">Créez une partie pour commencer les tests administrateur.</p>
                <Link :href="route('games.create')" class="royal-button royal-button--gold mt-6">Créer une partie</Link>
            </div>
        </div>
    </main>
</template>
