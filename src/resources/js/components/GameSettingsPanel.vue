<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Check, Coins, Gift, Settings2, Skull, Store, Timer, Users } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

export type EditableSettings = {
    team_count: number;
    max_participants: number;
    store_count: number;
    stores_per_inauguration: number;
    phase_duration_seconds: number;
    question_duration_seconds: number;
    destiny_gift_enabled: boolean;
    destiny_gift_interval: number;
    last_place_revenge_enabled: boolean;
    mystery_box_price: number;
    card_inventory_limit: number;
    liquidation_mode: 'elimination' | 'bankruptcy';
    stores_to_win: number | null;
    game_mode?: 'stores' | 'players';
    round_limit?: number | null;
    owned_store_count?: number;
};

/**
 * The rules of a game, which the organiser can change in the lobby and while the game is played: the liquidation
 * mode and its store target, the mall, the durations, the shop and the surprises. During a game the changes apply
 * from the next phase; new stores open as neutral stores.
 */
const props = defineProps<{ gameCode: string; gameName: string; settings: EditableSettings; started?: boolean }>();

const values = () => ({
    name: props.gameName,
    max_participants: props.settings.max_participants,
    store_count: props.settings.store_count,
    stores_per_inauguration: props.settings.stores_per_inauguration,
    phase_duration_seconds: props.settings.phase_duration_seconds,
    question_duration_seconds: props.settings.question_duration_seconds,
    destiny_gift_enabled: props.settings.destiny_gift_enabled,
    destiny_gift_interval: props.settings.destiny_gift_interval,
    last_place_revenge_enabled: props.settings.last_place_revenge_enabled,
    mystery_box_price: props.settings.mystery_box_price,
    card_inventory_limit: props.settings.card_inventory_limit,
    liquidation_mode: props.settings.liquidation_mode,
    stores_to_win: props.settings.stores_to_win ?? Math.min(props.settings.store_count, Math.max(2, Math.ceil(props.settings.store_count / 2))),
    round_limit: props.settings.round_limit ?? 5,
});
const form = useForm(values());
const saved = ref(false);
// Another screen saved the settings: the form follows, unless the organiser is editing it here.
watch(
    () => [props.settings, props.gameName],
    () => {
        if (form.isDirty) return;
        form.defaults(values());
        form.reset();
    },
    { deep: true },
);
watch(
    () => form.data(),
    () => (saved.value = false),
    { deep: true },
);

// Errors that belong to no field (the game is over, for example).
const otherErrors = computed(() => form.errors as Record<string, string | undefined>);
const bankruptcy = computed(() => form.liquidation_mode === 'bankruptcy');
// Players mode: no mall and no liquidation mode, but a number of rounds; the Destiny gift comes back every few rounds.
const playersMode = computed(() => props.settings.game_mode === 'players');
const everyRound = computed(() => playersMode.value || bankruptcy.value);
const minStores = computed(() => Math.max(4, props.settings.owned_store_count ?? 0));
const destinyRounds = computed(() => [1, 2, 3].map((n) => n * Math.max(1, form.destiny_gift_interval || 1)).join(', '));
const submit = () =>
    form
        .transform((data) => {
            // Only the settings of the game's mode are sent: the stores in a conquest, the number of rounds in Players mode.
            const omitted: string[] = playersMode.value
                ? ['liquidation_mode', 'stores_to_win', 'store_count', 'stores_per_inauguration']
                : ['round_limit'];
            return Object.fromEntries(Object.entries(data).filter(([field]) => !omitted.includes(field)));
        })
        .post(route('games.settings.update', { game: props.gameCode }), {
            preserveScroll: true,
            onSuccess: () => {
                form.defaults(values());
                saved.value = true;
            },
        });
</script>

<template>
    <form class="space-y-5" @submit.prevent="submit">
        <p v-if="started" class="rounded-2xl border border-amber-300/25 bg-amber-300/10 p-3 text-sm text-amber-100">
            La partie est en cours : les changements s’appliquent dès la phase suivante.
            <template v-if="!playersMode"
                >Les nouvelles boutiques ouvrent neutres ; l’objectif est vérifié au prochain contrôle de victoire.</template
            >
        </p>

        <fieldset v-if="playersMode" class="rounded-2xl border border-white/10 bg-black/20 p-4">
            <legend class="flex items-center gap-2 px-2 font-black text-amber-200"><Users class="h-5 w-5" /> Mode Joueurs</legend>
            <p class="text-sm text-violet-100/60">
                Chaque joueur marque des points pour son équipe. Après la dernière manche, l’équipe qui a le plus de points gagne.
            </p>
            <label class="royal-field mt-4"
                ><span>Nombre de manches d’inauguration</span
                ><input v-model.number="form.round_limit" type="number" min="1" max="30" required /><small v-if="form.errors.round_limit">{{
                    form.errors.round_limit
                }}</small></label
            >
        </fieldset>

        <fieldset v-else class="rounded-2xl border border-white/10 bg-black/20 p-4">
            <legend class="flex items-center gap-2 px-2 font-black text-amber-200"><Skull class="h-5 w-5" /> Mode de liquidation</legend>
            <div class="grid gap-3 sm:grid-cols-2">
                <label
                    class="cursor-pointer rounded-2xl border p-4 transition"
                    :class="form.liquidation_mode === 'elimination' ? 'border-amber-300 bg-amber-300/10' : 'border-white/10 bg-white/5'"
                >
                    <input v-model="form.liquidation_mode" type="radio" value="elimination" class="sr-only" />
                    <strong class="flex items-center gap-2"><Skull class="h-5 w-5 text-rose-300" /> Élimination</strong>
                    <small class="mt-1 block text-violet-100/60"
                        >Le perdant donne tous ses biens au vainqueur puis quitte la partie. La dernière équipe en jeu gagne.</small
                    >
                </label>
                <label
                    class="cursor-pointer rounded-2xl border p-4 transition"
                    :class="bankruptcy ? 'border-amber-300 bg-amber-300/10' : 'border-white/10 bg-white/5'"
                >
                    <input v-model="form.liquidation_mode" type="radio" value="bankruptcy" class="sr-only" />
                    <strong class="flex items-center gap-2"><Coins class="h-5 w-5 text-amber-300" /> Faillite</strong>
                    <small class="mt-1 block text-violet-100/60"
                        >Le perdant donne tous ses biens au vainqueur mais reste en jeu. La première équipe qui atteint l’objectif gagne.</small
                    >
                </label>
            </div>
            <label v-if="bankruptcy" class="royal-field mt-4"
                ><span>Boutiques à posséder pour gagner</span
                ><input v-model.number="form.stores_to_win" type="number" min="2" :max="form.store_count" required /><small
                    v-if="form.errors.stores_to_win"
                    >{{ form.errors.stores_to_win }}</small
                ><small v-else class="!text-violet-100/50">Sur {{ form.store_count }} boutiques dans le centre.</small></label
            >
            <p v-if="form.errors.liquidation_mode" class="mt-2 text-sm text-rose-300">{{ form.errors.liquidation_mode }}</p>
        </fieldset>

        <fieldset class="grid gap-4 rounded-2xl border border-white/10 bg-black/20 p-4 sm:grid-cols-2">
            <legend class="flex items-center gap-2 px-2 font-black text-amber-200">
                <Store class="h-5 w-5" /> {{ playersMode ? 'Partie' : 'Centre commercial' }}
            </legend>
            <label class="royal-field sm:col-span-2"
                ><span>Nom de la partie</span><input v-model="form.name" type="text" maxlength="100" required /><small v-if="form.errors.name">{{
                    form.errors.name
                }}</small></label
            >
            <label v-if="!playersMode" class="royal-field"
                ><span>Magasins du centre</span><input v-model.number="form.store_count" type="number" :min="minStores" max="100" required /><small
                    v-if="form.errors.store_count"
                    >{{ form.errors.store_count }}</small
                ><small v-else-if="started" class="!text-violet-100/50"
                    >{{ settings.owned_store_count ?? 0 }} déjà attribué(s) : minimum {{ minStores }}.</small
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
                ><span>Participants maximum</span
                ><input v-model.number="form.max_participants" type="number" :min="settings.team_count" max="80" required /><small
                    v-if="form.errors.max_participants"
                    >{{ form.errors.max_participants }}</small
                ></label
            >
            <label class="royal-field"
                ><span>Prix de la Boîte Mystère</span
                ><input v-model.number="form.mystery_box_price" type="number" min="0" max="100000" required /><small
                    v-if="form.errors.mystery_box_price"
                    >{{ form.errors.mystery_box_price }}</small
                ></label
            >
            <label class="royal-field"
                ><span>Cartes maximum par équipe</span
                ><input v-model.number="form.card_inventory_limit" type="number" min="1" max="10" required /><small
                    v-if="form.errors.card_inventory_limit"
                    >{{ form.errors.card_inventory_limit }}</small
                ></label
            >
        </fieldset>

        <fieldset class="grid gap-4 rounded-2xl border border-white/10 bg-black/20 p-4 sm:grid-cols-2">
            <legend class="flex items-center gap-2 px-2 font-black text-amber-200"><Timer class="h-5 w-5" /> Rythme</legend>
            <label class="royal-field"
                ><span>Durée d’une phase (s)</span
                ><input v-model.number="form.phase_duration_seconds" type="number" min="15" max="600" required /><small
                    v-if="form.errors.phase_duration_seconds"
                    >{{ form.errors.phase_duration_seconds }}</small
                ></label
            >
            <label class="royal-field"
                ><span>Chrono par question (s)</span
                ><input v-model.number="form.question_duration_seconds" type="number" min="10" max="300" required /><small
                    v-if="form.errors.question_duration_seconds"
                    >{{ form.errors.question_duration_seconds }}</small
                ></label
            >
        </fieldset>

        <fieldset class="grid gap-3 rounded-2xl border border-white/10 bg-black/20 p-4 sm:grid-cols-2">
            <legend class="flex items-center gap-2 px-2 font-black text-amber-200"><Gift class="h-5 w-5" /> Surprises</legend>
            <label class="royal-toggle"
                ><input v-model="form.destiny_gift_enabled" type="checkbox" /><span
                    ><strong>Cadeau du Destin</strong
                    ><small>{{ everyRound ? `Toutes les ${form.destiny_gift_interval} manches` : 'Quand il reste 5 puis 3 équipes' }}</small></span
                ></label
            >
            <label class="royal-toggle"
                ><input v-model="form.last_place_revenge_enabled" type="checkbox" /><span
                    ><strong>Revanche du Dernier</strong><small>Carte gratuite une fois par partie</small></span
                ></label
            >
            <label v-if="everyRound && form.destiny_gift_enabled" class="royal-field sm:col-span-2"
                ><span>Cadeau du Destin toutes les … manches</span
                ><input v-model.number="form.destiny_gift_interval" type="number" min="1" max="20" required /><small
                    v-if="form.errors.destiny_gift_interval"
                    >{{ form.errors.destiny_gift_interval }}</small
                ><small v-else class="!text-violet-100/50">Aux manches {{ destinyRounds }}…</small></label
            >
        </fieldset>

        <p v-if="otherErrors.settings" class="rounded-xl border border-rose-300/30 bg-rose-300/10 p-3 text-sm font-bold text-rose-100">
            {{ otherErrors.settings }}
        </p>
        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="royal-button royal-button--gold" :disabled="form.processing || !form.isDirty">
                <Settings2 class="mr-2 inline h-4 w-4" /> Enregistrer les réglages
            </button>
            <span v-if="saved" class="flex items-center gap-1 text-sm font-bold text-emerald-300" role="status"
                ><Check class="h-4 w-4" /> Réglages enregistrés</span
            >
        </div>
    </form>
</template>
