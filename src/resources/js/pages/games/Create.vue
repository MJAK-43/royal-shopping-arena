<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Coins, Crown, Gamepad2, Settings2, Skull, Sparkles, Store, Swords, Users } from 'lucide-vue-next';

const props = defineProps<{ mini_games: { id: number; slug: string; name: string; cover_image: string | null }[] }>();

const form = useForm({
    name: 'Soirée Royale',
    team_count: 4,
    max_participants: 20,
    store_count: 25,
    stores_per_inauguration: 3,
    phase_duration_seconds: 60,
    question_duration_seconds: 30,
    destiny_gift_enabled: true,
    destiny_gift_interval: 3,
    last_place_revenge_enabled: true,
    mystery_box_price: 600,
    card_inventory_limit: 3,
    // What a liquidation does to the losing team, and the number of stores that wins in bankruptcy mode.
    liquidation_mode: 'elimination' as 'elimination' | 'bankruptcy',
    stores_to_win: 10,
    // The conquest of the mall, or the Players mode: no stores, every player ranked on their own, a fixed number of rounds.
    game_mode: 'stores' as 'stores' | 'players',
    round_limit: 5,
    // Every game is selected by default; the organiser unticks the ones to exclude.
    mini_game_type_ids: props.mini_games.map((game) => game.id),
});
const destinyRounds = computed(() => [1, 2, 3].map((n) => n * Math.max(1, form.destiny_gift_interval || 1)).join(', '));
const toggleAll = (selected: boolean) => (form.mini_game_type_ids = selected ? props.mini_games.map((game) => game.id) : []);

// Games played by captains, by whole teams or on a shared board cannot rank players one by one.
const TEAM_GAMES = ['rock_paper_scissors', 'royal_duel', 'royal_coin_flip', 'color_war', 'royal_minefield', 'royal_sequence', 'royal_secret_code'];
const playersMode = computed(() => form.game_mode === 'players');
const playable = (game: { slug: string }) => !playersMode.value || !TEAM_GAMES.includes(game.slug);
const selectedCount = computed(() => props.mini_games.filter((game) => playable(game) && form.mini_game_type_ids.includes(game.id)).length);
const playableCount = computed(() => props.mini_games.filter(playable).length);
// Nobody is eliminated in bankruptcy and Players modes: the Destiny gift comes back every few rounds.
const everyRound = computed(() => playersMode.value || form.liquidation_mode === 'bankruptcy');

const submit = () =>
    form
        .transform((data) => ({
            ...data,
            mini_game_type_ids: data.mini_game_type_ids.filter((id) => props.mini_games.some((game) => game.id === id && playable(game))),
        }))
        .post(route('games.store'));
</script>

<template>
    <Head title="Créer une partie" />
    <main class="royal-shell min-h-screen px-5 py-6 text-white lg:px-8">
        <div class="mx-auto max-w-4xl">
            <header class="mb-8 flex items-center justify-between">
                <Link :href="route('dashboard')" class="text-sm font-semibold text-violet-200 hover:text-white">‹ Retour aux parties</Link
                ><span class="flex items-center gap-2 font-black tracking-wider text-amber-200"><Crown class="h-5 w-5" /> ROYAL SHOPPING ARENA</span>
            </header>
            <div class="mb-8">
                <p class="flex items-center gap-2 text-sm font-bold uppercase tracking-[0.2em] text-amber-300">
                    <Settings2 class="h-5 w-5" /> Nouvelle arène
                </p>
                <h1 class="mt-2 text-4xl font-black sm:text-5xl">Préparez le royaume</h1>
                <p class="mt-3 text-violet-100/65">Les paramètres seront figés au lancement de la partie.</p>
            </div>

            <form class="royal-glass grid gap-6 p-6 sm:grid-cols-2 sm:p-8" @submit.prevent="submit">
                <fieldset class="rounded-2xl border border-white/10 bg-black/20 p-4 sm:col-span-2">
                    <legend class="flex items-center gap-2 px-2 font-black text-amber-200"><Crown class="h-5 w-5" /> Mode de jeu</legend>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label
                            class="cursor-pointer rounded-2xl border p-4 transition"
                            :class="form.game_mode === 'stores' ? 'border-amber-300 bg-amber-300/10' : 'border-white/10 bg-white/5'"
                        >
                            <input v-model="form.game_mode" type="radio" value="stores" class="sr-only" />
                            <strong class="flex items-center gap-2"><Store class="h-5 w-5 text-amber-300" /> Conquête des boutiques</strong>
                            <small class="mt-1 block text-violet-100/60"
                                >Les équipes se disputent les boutiques du centre commercial, jusqu’à l’élimination ou la faillite.</small
                            >
                        </label>
                        <label
                            class="cursor-pointer rounded-2xl border p-4 transition"
                            :class="form.game_mode === 'players' ? 'border-amber-300 bg-amber-300/10' : 'border-white/10 bg-white/5'"
                        >
                            <input v-model="form.game_mode" type="radio" value="players" class="sr-only" />
                            <strong class="flex items-center gap-2"><Users class="h-5 w-5 text-sky-300" /> Mode Joueurs</strong>
                            <small class="mt-1 block text-violet-100/60"
                                >Chacun joue sur son téléphone et marque des points pour son équipe. L’équipe en tête envoie un joueur adverse en duel
                                : le gagnant prend les points que le perdant a marqués dans la manche. Après la dernière manche, l’équipe qui a le
                                plus de points gagne.</small
                            >
                        </label>
                    </div>
                    <label v-if="playersMode" class="royal-field mt-4"
                        ><span>Nombre de manches d’inauguration</span
                        ><input v-model.number="form.round_limit" type="number" min="1" max="30" required /><small
                            v-if="form.errors.round_limit"
                            class="!text-rose-300"
                            >{{ form.errors.round_limit }}</small
                        ><small v-else>En cas d’égalité à la fin, une épreuve décisive départage les équipes à égalité.</small></label
                    >
                </fieldset>
                <label class="royal-field sm:col-span-2"
                    ><span>Nom de la partie</span><input v-model="form.name" type="text" required maxlength="100" /><small v-if="form.errors.name">{{
                        form.errors.name
                    }}</small></label
                >
                <label class="royal-field"
                    ><span>Nombre d’équipes</span><input v-model.number="form.team_count" type="number" min="2" max="8" required /><small
                        v-if="form.errors.team_count"
                        >{{ form.errors.team_count }}</small
                    ></label
                >
                <label class="royal-field"
                    ><span>Participants maximum</span><input v-model.number="form.max_participants" type="number" min="2" max="80" required /><small
                        v-if="form.errors.max_participants"
                        >{{ form.errors.max_participants }}</small
                    ></label
                >
                <label v-if="!playersMode" class="royal-field"
                    ><span>Magasins du centre</span><input v-model.number="form.store_count" type="number" min="4" max="100" required /><small
                        v-if="form.errors.store_count"
                        >{{ form.errors.store_count }}</small
                    ></label
                >
                <label v-if="!playersMode" class="royal-field"
                    ><span>Magasins par inauguration</span
                    ><input v-model.number="form.stores_per_inauguration" type="number" min="1" max="20" required /><small
                        v-if="form.errors.stores_per_inauguration"
                        >{{ form.errors.stores_per_inauguration }}</small
                    ></label
                >
                <label class="royal-field"
                    ><span>Durée standard d’une phase (s)</span
                    ><input v-model.number="form.phase_duration_seconds" type="number" min="15" max="600" required
                /></label>
                <label class="royal-field"
                    ><span>Prix de la Boîte Mystère</span><input v-model.number="form.mystery_box_price" type="number" min="0" max="100000" required
                /></label>
                <label class="royal-field"
                    ><span>Cartes maximum par équipe</span><input v-model.number="form.card_inventory_limit" type="number" min="1" max="10" required
                /></label>
                <label class="royal-field"
                    ><span>Chrono par question (s)</span
                    ><input v-model.number="form.question_duration_seconds" type="number" min="10" max="300" required /><small
                        v-if="form.errors.question_duration_seconds"
                        >{{ form.errors.question_duration_seconds }}</small
                    ><small v-else>Applique aux inaugurations et aux duels de liquidation.</small></label
                >
                <div class="grid gap-3 sm:col-span-2 sm:grid-cols-2">
                    <label class="royal-toggle"
                        ><input v-model="form.destiny_gift_enabled" type="checkbox" /><span
                            ><strong>Cadeau du Destin</strong
                            ><small>{{
                                everyRound ? `Vote surprise toutes les ${form.destiny_gift_interval} manches` : 'Votes surprises à 5 et 3 équipes'
                            }}</small></span
                        ></label
                    >
                    <label class="royal-toggle"
                        ><input v-model="form.last_place_revenge_enabled" type="checkbox" /><span
                            ><strong>Revanche du Dernier</strong><small>Carte gratuite une fois par partie</small></span
                        ></label
                    >
                </div>
                <label v-if="playersMode && form.destiny_gift_enabled" class="royal-field sm:col-span-2"
                    ><span>Cadeau du Destin toutes les … manches</span
                    ><input v-model.number="form.destiny_gift_interval" type="number" min="1" max="20" required /><small
                        >Le cadeau revient aux manches {{ destinyRounds }}…</small
                    ></label
                >
                <fieldset v-if="!playersMode" class="rounded-2xl border border-white/10 bg-black/20 p-4 sm:col-span-2">
                    <legend class="flex items-center gap-2 px-2 font-black text-amber-200"><Swords class="h-5 w-5" /> Liquidation</legend>
                    <p class="text-sm text-violet-100/60">Ce qui arrive à l’équipe qui perd un duel de liquidation.</p>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <label
                            class="cursor-pointer rounded-2xl border p-4 transition"
                            :class="form.liquidation_mode === 'elimination' ? 'border-amber-300 bg-amber-300/10' : 'border-white/10 bg-white/5'"
                        >
                            <input v-model="form.liquidation_mode" type="radio" value="elimination" class="sr-only" />
                            <strong class="flex items-center gap-2"><Skull class="h-5 w-5 text-rose-300" /> Élimination</strong>
                            <small class="mt-1 block text-violet-100/60"
                                >Le perdant quitte la partie et ses biens passent au vainqueur. La dernière équipe en jeu gagne.</small
                            >
                        </label>
                        <label
                            class="cursor-pointer rounded-2xl border p-4 transition"
                            :class="form.liquidation_mode === 'bankruptcy' ? 'border-amber-300 bg-amber-300/10' : 'border-white/10 bg-white/5'"
                        >
                            <input v-model="form.liquidation_mode" type="radio" value="bankruptcy" class="sr-only" />
                            <strong class="flex items-center gap-2"><Coins class="h-5 w-5 text-amber-300" /> Faillite</strong>
                            <small class="mt-1 block text-violet-100/60"
                                >Le perdant reste en jeu mais perd tout : points et boutiques passent au vainqueur. La première équipe qui atteint
                                l’objectif de boutiques gagne.</small
                            >
                        </label>
                    </div>
                    <label v-if="form.liquidation_mode === 'bankruptcy'" class="royal-field mt-4"
                        ><span>Boutiques à posséder pour gagner</span
                        ><input v-model.number="form.stores_to_win" type="number" min="2" :max="form.store_count" required /><small
                            v-if="form.errors.stores_to_win"
                            class="!text-rose-300"
                            >{{ form.errors.stores_to_win }}</small
                        ><small v-else>Sur {{ form.store_count }} boutiques dans le centre.</small></label
                    >
                    <label v-if="form.liquidation_mode === 'bankruptcy' && form.destiny_gift_enabled" class="royal-field mt-4"
                        ><span>Cadeau du Destin toutes les … manches</span
                        ><input v-model.number="form.destiny_gift_interval" type="number" min="1" max="20" required /><small
                            v-if="form.errors.destiny_gift_interval"
                            class="!text-rose-300"
                            >{{ form.errors.destiny_gift_interval }}</small
                        ><small v-else>Personne n’est éliminé : le cadeau revient aux manches {{ destinyRounds }}…</small></label
                    >
                </fieldset>
                <fieldset class="rounded-2xl border border-white/10 bg-black/20 p-4 sm:col-span-2">
                    <legend class="flex items-center gap-2 px-2 font-black text-amber-200"><Gamepad2 class="h-5 w-5" /> Jeux de la partie</legend>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm text-violet-100/60">
                            {{ selectedCount }} / {{ playableCount }} jeux sélectionnés · seuls ces jeux seront tirés au sort.
                            <template v-if="playersMode"> Les jeux d’équipe ou de capitaines ne sont pas proposés en mode Joueurs.</template>
                        </p>
                        <div class="flex gap-2">
                            <button type="button" class="royal-button royal-button--ghost !px-3 !py-1.5 text-sm" @click="toggleAll(true)">
                                Tout sélectionner
                            </button>
                            <button type="button" class="royal-button royal-button--ghost !px-3 !py-1.5 text-sm" @click="toggleAll(false)">
                                Tout désélectionner
                            </button>
                        </div>
                    </div>
                    <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        <label
                            v-for="game in mini_games"
                            :key="game.id"
                            class="flex items-center gap-3 rounded-xl border border-white/10 bg-white/5 p-2.5"
                            :class="playable(game) ? 'cursor-pointer' : 'cursor-not-allowed opacity-40'"
                        >
                            <input
                                v-model="form.mini_game_type_ids"
                                type="checkbox"
                                :value="game.id"
                                :disabled="!playable(game)"
                                class="h-5 w-5 accent-amber-400"
                            />
                            <img v-if="game.cover_image" :src="game.cover_image" alt="" class="h-9 w-12 rounded-lg object-cover" />
                            <span class="text-sm font-bold">{{ game.name }}</span>
                        </label>
                    </div>
                    <small v-if="form.errors.mini_game_type_ids" class="mt-2 block font-bold text-rose-300">{{
                        form.errors.mini_game_type_ids
                    }}</small>
                </fieldset>
                <div class="flex justify-end sm:col-span-2">
                    <button
                        type="submit"
                        class="royal-button royal-button--gold w-full gap-2 sm:w-auto"
                        :disabled="form.processing || selectedCount === 0"
                    >
                        <Sparkles class="h-5 w-5" /> {{ form.processing ? 'Ouverture…' : 'Ouvrir le lobby' }}
                    </button>
                </div>
            </form>
        </div>
    </main>
</template>
