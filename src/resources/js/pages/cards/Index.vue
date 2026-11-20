<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

type Card = { id: number; key: string; name: string; description: string; base_price: number; default_stock: number; active: boolean; counter_card: boolean };
const props = defineProps<{ cards: Card[] }>();
const drafts = ref(Object.fromEntries(props.cards.map((card) => [card.id, { base_price: card.base_price, default_stock: card.default_stock, active: card.active }])));
const save = (card: Card) => router.patch(route('cards.update', { card: card.id }), drafts.value[card.id], { preserveScroll: true });
</script>

<template>
    <Head title="Catalogue des pouvoirs" />
    <main class="royal-shell min-h-screen px-4 py-6 text-white sm:px-7">
        <div class="mx-auto max-w-6xl">
            <header class="mb-7 flex flex-wrap items-center justify-between gap-4">
                <div><p class="text-sm font-black uppercase tracking-widest text-amber-300">Administration</p><h1 class="mt-2 text-4xl font-black">Catalogue des pouvoirs</h1></div>
                <Link :href="route('dashboard')" class="font-bold text-violet-200">Retour au tableau de bord</Link>
            </header>
            <p class="mb-6 text-violet-100/60">Ces valeurs seront copiées et figées au lancement de chaque nouvelle partie.</p>
            <div class="grid gap-4 lg:grid-cols-2">
                <article v-for="card in cards" :key="card.id" class="royal-glass p-5">
                    <div class="flex items-start justify-between gap-3"><div><h2 class="text-xl font-black">{{ card.name }}</h2><p class="mt-2 text-sm text-violet-100/55">{{ card.description }}</p></div><span v-if="card.counter_card" class="rounded-full bg-cyan-300/10 px-3 py-1 text-xs font-bold text-cyan-200">Contre</span></div>
                    <div class="mt-5 grid grid-cols-2 gap-3">
                        <label class="royal-field"><span>Prix</span><input v-model.number="drafts[card.id].base_price" type="number" min="0" max="100000" /></label>
                        <label class="royal-field"><span>Stock</span><input v-model.number="drafts[card.id].default_stock" type="number" min="0" max="10" /></label>
                    </div>
                    <div class="mt-4 flex items-center justify-between gap-4"><label class="flex items-center gap-2 font-bold"><input v-model="drafts[card.id].active" type="checkbox" /> Active</label><button class="royal-button royal-button--gold" @click="save(card)">Enregistrer</button></div>
                </article>
            </div>
        </div>
    </main>
</template>
