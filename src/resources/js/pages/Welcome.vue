<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import type { SharedData } from '@/types';

const page = usePage<SharedData>();

const phases = [
    { number: '01', title: 'Enchère secrète', text: 'Les capitaines misent des points. Seul le gagnant paie et reçoit un avantage.' },
    { number: '02', title: 'Inauguration', text: 'Tous les joueurs répondent aux défis avant la fin du chrono. La majorité décide pour l’équipe.' },
    { number: '03', title: 'Magasins et pouvoirs', text: 'Le vainqueur visite la boutique des pouvoirs puis répartit les magasins gagnés.' },
    { number: '04', title: 'Immunité', text: 'Un magasin devient immunisé. Son bénéficiaire est protégé et désigne l’équipe envoyée en liquidation.' },
    { number: '05', title: 'Liquidation', text: 'L’équipe désignée choisit son adversaire. Les deux équipes s’affrontent dans un duel chronométré.' },
    { number: '06', title: 'Conquête', text: 'Le vainqueur récupère les points et magasins du perdant. La dernière équipe active remporte la couronne.' },
];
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

        <section id="regles" class="relative z-10 border-t border-white/10 bg-slate-950/35 px-5 py-20 lg:px-8 lg:py-28">
            <div class="mx-auto max-w-7xl">
                <div class="max-w-3xl">
                    <p class="text-sm font-black uppercase tracking-[0.22em] text-amber-300">Règles du jeu</p>
                    <h2 class="mt-3 text-4xl font-black sm:text-6xl">Comment conquérir la Galerie Royale ?</h2>
                    <p class="mt-5 text-lg leading-relaxed text-violet-100/65">
                        Rejoignez une équipe depuis votre téléphone. Les joueurs répondent aux défis ; le capitaine prend les décisions stratégiques.
                        Le but est de contrôler tous les magasins ou de rester la dernière équipe active.
                    </p>
                </div>

                <div class="mt-12 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    <article v-for="phase in phases" :key="phase.number" class="royal-glass p-6">
                        <span class="text-sm font-black tracking-[0.2em] text-amber-300">{{ phase.number }}</span>
                        <h3 class="mt-4 text-2xl font-black">{{ phase.title }}</h3>
                        <p class="mt-3 leading-relaxed text-violet-100/60">{{ phase.text }}</p>
                    </article>
                </div>

                <div class="mt-10 grid gap-5 lg:grid-cols-3">
                    <div class="rounded-3xl border border-sky-300/20 bg-sky-400/10 p-6">
                        <p class="text-sm font-black uppercase tracking-wider text-sky-200">Qui agit ?</p>
                        <p class="mt-3 text-violet-100/70">À chaque étape, l’écran indique clairement l’équipe ou le capitaine attendu et rappelle la règle avant l’action.</p>
                    </div>
                    <div class="rounded-3xl border border-amber-300/20 bg-amber-300/10 p-6">
                        <p class="text-sm font-black uppercase tracking-wider text-amber-200">Réponses chronométrées</p>
                        <p class="mt-3 text-violet-100/70">Chaque question possède un chrono défini par l’organisateur. Une réponse verrouillée ne peut plus être modifiée.</p>
                    </div>
                    <div class="rounded-3xl border border-rose-300/20 bg-rose-400/10 p-6">
                        <p class="text-sm font-black uppercase tracking-wider text-rose-200">Duel de liquidation</p>
                        <p class="mt-3 text-violet-100/70">Le bénéficiaire du magasin immunisé envoie une équipe en liquidation ; cette équipe choisit elle-même l’adversaire qu’elle affrontera.</p>
                    </div>
                </div>

                <div class="mt-12 flex flex-col items-center justify-between gap-6 rounded-3xl border border-white/10 bg-white/5 p-7 text-center sm:flex-row sm:text-left">
                    <div><h3 class="text-2xl font-black">Prêt à entrer dans l’arène ?</h3><p class="mt-1 text-violet-100/55">Scannez le QR code de la partie ou saisissez son code à six chiffres.</p></div>
                    <Link :href="route('join.create')" class="royal-button royal-button--gold shrink-0">Rejoindre une partie</Link>
                </div>
            </div>
        </section>
    </main>
</template>
