<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { Bot, Plus, UserMinus, Users } from 'lucide-vue-next';
import { computed, ref } from 'vue';

type RosterTeam = { id: number; name: string; color: string; status?: string; withdrawn?: boolean; is_bot?: boolean; players?: number };

/**
 * The organiser adds or removes teams, in the lobby or during the game. Added during a game, a team starts with
 * nothing; the computer can play it, or players join it with the game code. Removed during a game, a team leaves like
 * an eliminated team and its stores become neutral again.
 */
const props = defineProps<{ gameCode: string; teams: RosterTeam[]; started?: boolean; maxTeams?: number }>();

const limit = computed(() => props.maxTeams ?? 8);
const playing = computed(() => props.teams.filter((team) => team.status !== 'eliminated'));
const canAdd = computed(() => props.teams.length < limit.value);
const canRemove = computed(() => playing.value.length > 2);

const form = useForm({ name: '', bot_level: '' as '' | 'easy' | 'medium' | 'hard' });
// Errors that belong to no field: the team limit, the computer player.
const otherErrors = computed(() => form.errors as Record<string, string | undefined>);
const add = () =>
    form
        .transform((data) => ({ name: data.name.trim() || null, bot_level: data.bot_level || null }))
        .post(route('games.teams.add', { game: props.gameCode }), { preserveScroll: true, onSuccess: () => form.reset() });

const removing = ref<number | null>(null);
const removeError = ref('');
const remove = (team: RosterTeam) => {
    const warning = props.started
        ? `Retirer ${team.name} de la partie ? Ses boutiques redeviendront neutres et elle ne jouera plus.`
        : `Supprimer ${team.name} ?`;
    if (!window.confirm(warning)) return;
    removing.value = team.id;
    removeError.value = '';
    router.post(
        route('games.teams.remove', { game: props.gameCode, team: team.id }),
        {},
        {
            preserveScroll: true,
            onError: (errors) => (removeError.value = errors.team ?? 'L’équipe n’a pas pu être retirée.'),
            onFinish: () => (removing.value = null),
        },
    );
};
</script>

<template>
    <div class="space-y-4">
        <ul class="grid gap-2 sm:grid-cols-2" aria-label="Équipes de la partie">
            <li
                v-for="team in teams"
                :key="team.id"
                class="flex items-center gap-3 rounded-2xl border border-white/10 bg-black/20 px-3 py-2"
                :class="{ 'opacity-50': team.status === 'eliminated' }"
            >
                <span class="h-4 w-4 shrink-0 rounded-full" :style="{ background: team.color }" aria-hidden="true" />
                <span class="min-w-0 flex-1">
                    <strong class="block truncate">{{ team.name }}</strong>
                    <small class="text-violet-100/55">
                        <template v-if="team.withdrawn">Retirée</template>
                        <template v-else-if="team.status === 'eliminated'">Éliminée</template>
                        <template v-else-if="team.is_bot">Jouée par l’ordinateur</template>
                        <template v-else-if="team.players !== undefined">{{ team.players }} joueur(s)</template>
                        <template v-else>En jeu</template>
                    </small>
                </span>
                <button
                    v-if="team.status !== 'eliminated'"
                    type="button"
                    class="rounded-full p-2 text-rose-200/70 hover:bg-rose-400/15 hover:text-rose-100 disabled:opacity-30"
                    :disabled="!canRemove || removing !== null"
                    :title="canRemove ? `Retirer ${team.name}` : 'Il faut au moins deux équipes en jeu'"
                    :aria-label="`Retirer ${team.name}`"
                    @click="remove(team)"
                >
                    <UserMinus class="h-4 w-4" />
                </button>
            </li>
        </ul>
        <p v-if="removeError" class="rounded-xl border border-rose-300/30 bg-rose-300/10 p-3 text-sm font-bold text-rose-100" role="alert">
            {{ removeError }}
        </p>

        <form v-if="canAdd" class="grid gap-3 rounded-2xl border border-white/10 bg-black/20 p-4 sm:grid-cols-[1fr_auto_auto]" @submit.prevent="add">
            <label class="royal-field !mb-0"
                ><span>Nouvelle équipe</span><input v-model="form.name" type="text" maxlength="60" placeholder="Nom (facultatif)" /><small
                    v-if="form.errors.name"
                    >{{ form.errors.name }}</small
                ></label
            >
            <label class="royal-field !mb-0"
                ><span>Jouée par</span
                ><select v-model="form.bot_level">
                    <option value="">Des joueurs</option>
                    <option value="easy">Ordinateur facile</option>
                    <option value="medium">Ordinateur moyen</option>
                    <option value="hard">Ordinateur difficile</option>
                </select></label
            >
            <button type="submit" class="royal-button royal-button--gold self-end !py-3" :disabled="form.processing">
                <Plus class="mr-1 inline h-4 w-4" /> Ajouter
            </button>
            <p v-if="otherErrors.team || form.errors.bot_level || otherErrors.bots" class="text-sm text-rose-300 sm:col-span-3" role="alert">
                {{ otherErrors.team ?? form.errors.bot_level ?? otherErrors.bots }}
            </p>
            <p class="flex items-start gap-2 text-xs text-violet-100/55 sm:col-span-3">
                <component :is="form.bot_level ? Bot : Users" class="mt-0.5 h-4 w-4 shrink-0" />
                <span v-if="started"
                    >L’équipe arrive sans points ni boutique.
                    {{
                        form.bot_level ? 'L’ordinateur la joue dès la phase en cours.' : 'Les joueurs la rejoignent avec le code de la partie.'
                    }}</span
                >
                <span v-else>{{ form.bot_level ? 'L’ordinateur joue cette équipe.' : 'Les joueurs la choisissent en rejoignant la partie.' }}</span>
            </p>
        </form>
        <p v-else class="text-sm text-violet-100/55">{{ limit }} équipes au maximum.</p>
    </div>
</template>
