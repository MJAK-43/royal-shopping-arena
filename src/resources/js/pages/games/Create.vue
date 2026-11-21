<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Crown, Settings2, Sparkles } from 'lucide-vue-next';

const form = useForm({
    name: 'Soirée Royale',
    team_count: 4,
    max_participants: 20,
    store_count: 25,
    stores_per_inauguration: 3,
    phase_duration_seconds: 60,
    question_duration_seconds: 30,
    destiny_gift_enabled: true,
    last_place_revenge_enabled: true,
    mystery_box_price: 600,
    card_inventory_limit: 3,
});

const submit = () => form.post(route('games.store'));
</script>

<template>
    <Head title="Créer une partie" />
    <main class="royal-shell min-h-screen px-5 py-6 text-white lg:px-8">
        <div class="mx-auto max-w-4xl">
            <header class="mb-8 flex items-center justify-between"><Link :href="route('dashboard')" class="text-sm font-semibold text-violet-200 hover:text-white">‹ Retour aux parties</Link><span class="flex items-center gap-2 font-black tracking-wider text-amber-200"><Crown class="h-5 w-5" /> ROYAL SHOPPING ARENA</span></header>
            <div class="mb-8"><p class="flex items-center gap-2 text-sm font-bold uppercase tracking-[0.2em] text-amber-300"><Settings2 class="h-5 w-5" /> Nouvelle arène</p><h1 class="mt-2 text-4xl font-black sm:text-5xl">Préparez le royaume</h1><p class="mt-3 text-violet-100/65">Les paramètres seront figés au lancement de la partie.</p></div>

            <form class="royal-glass grid gap-6 p-6 sm:grid-cols-2 sm:p-8" @submit.prevent="submit">
                <label class="royal-field sm:col-span-2"><span>Nom de la partie</span><input v-model="form.name" type="text" required maxlength="100" /><small v-if="form.errors.name">{{ form.errors.name }}</small></label>
                <label class="royal-field"><span>Nombre d’équipes</span><input v-model.number="form.team_count" type="number" min="2" max="8" required /><small v-if="form.errors.team_count">{{ form.errors.team_count }}</small></label>
                <label class="royal-field"><span>Participants maximum</span><input v-model.number="form.max_participants" type="number" min="2" max="80" required /><small v-if="form.errors.max_participants">{{ form.errors.max_participants }}</small></label>
                <label class="royal-field"><span>Magasins du centre</span><input v-model.number="form.store_count" type="number" min="4" max="100" required /><small v-if="form.errors.store_count">{{ form.errors.store_count }}</small></label>
                <label class="royal-field"><span>Magasins par inauguration</span><input v-model.number="form.stores_per_inauguration" type="number" min="1" max="20" required /><small v-if="form.errors.stores_per_inauguration">{{ form.errors.stores_per_inauguration }}</small></label>
                <label class="royal-field"><span>Durée standard d’une phase (s)</span><input v-model.number="form.phase_duration_seconds" type="number" min="15" max="600" required /></label>
                <label class="royal-field"><span>Prix de la Boîte Mystère</span><input v-model.number="form.mystery_box_price" type="number" min="0" max="100000" required /></label>
                <label class="royal-field"><span>Cartes maximum par équipe</span><input v-model.number="form.card_inventory_limit" type="number" min="1" max="10" required /></label>
                <label class="royal-field"><span>Chrono par question (s)</span><input v-model.number="form.question_duration_seconds" type="number" min="10" max="300" required /><small v-if="form.errors.question_duration_seconds">{{ form.errors.question_duration_seconds }}</small><small v-else>Applique aux inaugurations et aux duels de liquidation.</small></label>
                <div class="sm:col-span-2 grid gap-3 sm:grid-cols-2">
                    <label class="royal-toggle"><input v-model="form.destiny_gift_enabled" type="checkbox" /><span><strong>Cadeau du Destin</strong><small>Votes surprises à 5 et 3 équipes</small></span></label>
                    <label class="royal-toggle"><input v-model="form.last_place_revenge_enabled" type="checkbox" /><span><strong>Revanche du Dernier</strong><small>Carte gratuite une fois par partie</small></span></label>
                </div>
                <div class="sm:col-span-2 flex justify-end"><button type="submit" class="royal-button royal-button--gold w-full gap-2 sm:w-auto" :disabled="form.processing"><Sparkles class="h-5 w-5" /> {{ form.processing ? 'Ouverture…' : 'Ouvrir le lobby' }}</button></div>
            </form>
        </div>
    </main>
</template>
