<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import type { SharedData } from '@/types';

const page = usePage<SharedData>();
</script>

<template>
    <Head title="L’arène ouvre ses portes" />
    <main class="royal-shell min-h-screen overflow-hidden text-white">
        <div class="royal-orb royal-orb--one" />
        <div class="royal-orb royal-orb--two" />
        <nav class="relative z-10 mx-auto flex max-w-7xl items-center justify-between px-5 py-6 lg:px-8">
            <Link :href="route('home')" class="flex items-center gap-3" aria-label="Royal Shopping Arena">
                <span class="grid h-11 w-11 place-items-center rounded-2xl border border-amber-300/40 bg-amber-300/10 text-2xl">♛</span>
                <span class="text-sm font-black tracking-[0.18em] text-amber-100">ROYAL SHOPPING<br />ARENA</span>
            </Link>
            <Link :href="page.props.auth.user ? route('dashboard') : route('login')" class="rounded-full border border-white/15 bg-white/5 px-5 py-2.5 text-sm font-semibold backdrop-blur transition hover:bg-white/10">
                {{ page.props.auth.user ? 'Mes parties' : 'Espace organisateur' }}
            </Link>
        </nav>

        <section class="relative z-10 mx-auto grid max-w-7xl items-center gap-12 px-5 pb-20 pt-10 lg:grid-cols-[1.1fr_0.9fr] lg:px-8 lg:pb-28 lg:pt-20">
            <div>
                <p class="mb-5 inline-flex rounded-full border border-amber-300/30 bg-amber-300/10 px-4 py-2 text-sm font-bold text-amber-200">Le centre commercial devient une arène</p>
                <h1 class="max-w-4xl text-5xl font-black leading-[0.98] tracking-tight sm:text-6xl lg:text-8xl">Conquérez.<br /><span class="royal-gold-text">Déjouez.</span><br />Régnez.</h1>
                <p class="mt-7 max-w-2xl text-lg leading-relaxed text-violet-100/75 sm:text-xl">Formez votre équipe, remportez des défis et prenez le contrôle de chaque boutique. Une compétition royale pensée pour être jouée sur téléphone.</p>
                <div class="mt-9 flex flex-col gap-3 sm:flex-row">
                    <Link :href="route('join.create')" class="royal-button royal-button--gold">Rejoindre avec un code</Link>
                    <Link :href="page.props.auth.user ? route('games.create') : route('login')" class="royal-button royal-button--ghost">Organiser une partie</Link>
                </div>
            </div>

            <div class="royal-glass relative mx-auto w-full max-w-lg p-5 sm:p-7">
                <div class="mb-5 flex items-center justify-between">
                    <div><p class="text-xs font-bold uppercase tracking-[0.2em] text-amber-300">Aperçu du centre</p><h2 class="mt-1 text-2xl font-black">La Galerie Royale</h2></div>
                    <span class="rounded-full bg-emerald-400/15 px-3 py-1 text-sm font-semibold text-emerald-300">En direct</span>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    <div v-for="shop in ['Étoile', 'Velours', 'Prisme', 'Opale', 'Éclair', 'Couronne']" :key="shop" class="group rounded-2xl border border-white/10 bg-white/[0.06] p-4 transition hover:-translate-y-1 hover:border-amber-300/40">
                        <span class="mb-8 block text-2xl">◆</span><p class="font-bold">{{ shop }}</p><p class="mt-1 text-xs text-violet-200/55">Boutique neutre</p>
                    </div>
                </div>
                <div class="mt-4 grid grid-cols-3 gap-3 text-center text-sm">
                    <div class="rounded-xl bg-violet-500/15 p-3"><strong class="block text-xl">12</strong><span class="text-violet-200/60">défis</span></div>
                    <div class="rounded-xl bg-amber-400/15 p-3"><strong class="block text-xl">25</strong><span class="text-violet-200/60">pouvoirs</span></div>
                    <div class="rounded-xl bg-sky-400/15 p-3"><strong class="block text-xl">1</strong><span class="text-violet-200/60">couronne</span></div>
                </div>
            </div>
        </section>
    </main>
</template>
