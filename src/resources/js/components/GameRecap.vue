<script setup lang="ts">
import { Crown, Share2, Sparkles, Star, TrendingUp } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import PlayerAvatar from '@/components/PlayerAvatar.vue';

export type RecapPlayer = { id: number; nickname: string; avatar: string | null; is_captain: boolean; is_bot: boolean };
export type Recap = {
    best_player: {
        id: number;
        nickname: string;
        avatar: string | null;
        team: { id: number; name: string; color: string } | null;
        wins: number;
        cards: number;
        points?: number;
    } | null;
    top_card: { key: string; name: string; count: number } | null;
    comeback: { team: { id: number; name: string; display_name: string; color: string }; from: number; to: number; rise: number } | null;
    teams: {
        id: number;
        name: string;
        display_name: string;
        color: string;
        status: string;
        points: number;
        stores_count: number;
        is_winner: boolean;
        players: RecapPlayer[];
    }[];
    games_played: number;
    cards_played: number;
};

/** The souvenir of a finished game: best player, top card, biggest comeback and the teams' photos. */
const props = defineProps<{ recap: Recap; gameName: string; noStores?: boolean }>();

const shared = ref('');
const winner = computed(() => props.recap.teams.find((team) => team.is_winner) ?? null);
const plural = (count: number, word: string) => `${count} ${word}${count > 1 ? 's' : ''}`;

/** The text shared by the phone's share sheet, or copied when there is none. */
const shareText = computed(() =>
    [
        `👑 ${props.gameName} : ${winner.value?.display_name ?? '—'} remporte le ROYAL SHOPPING ARENA !`,
        props.recap.best_player ? `⭐ Meilleur joueur : ${props.recap.best_player.nickname}` : null,
        props.recap.top_card ? `🃏 Carte la plus jouée : ${props.recap.top_card.name} (×${props.recap.top_card.count})` : null,
        props.recap.comeback
            ? `📈 Plus gros retournement : ${props.recap.comeback.team.display_name}, de ${props.recap.comeback.from} à ${props.recap.comeback.to} points`
            : null,
    ]
        .filter(Boolean)
        .join('\n'),
);

const share = async () => {
    try {
        if (navigator.share) {
            await navigator.share({ title: props.gameName, text: shareText.value });
            shared.value = 'Souvenir partagé.';
            return;
        }
        await navigator.clipboard.writeText(shareText.value);
        shared.value = 'Résumé copié : collez-le dans votre conversation.';
    } catch {
        shared.value = '';
    }
};
</script>

<template>
    <div class="recap text-left">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-xs font-black uppercase tracking-[.25em] text-amber-200">Le souvenir de la partie</p>
                <p class="mt-1 text-sm text-violet-100/55">
                    {{ plural(recap.games_played, 'épreuve') }} · {{ plural(recap.cards_played, 'carte jouée') }}
                </p>
            </div>
            <button type="button" class="royal-button royal-button--gold" @click="share"><Share2 class="h-4 w-4" /> Partager le souvenir</button>
        </div>
        <p v-if="shared" class="mt-2 text-sm font-bold text-emerald-300" role="status">{{ shared }}</p>

        <div class="mt-5 grid gap-3 md:grid-cols-3">
            <div class="recap__award rounded-2xl border border-amber-300/25 bg-amber-300/10 p-4" style="--delay: 0s">
                <p class="flex items-center gap-2 text-xs font-black uppercase tracking-wider text-amber-200">
                    <Star class="h-4 w-4" /> Meilleur joueur
                </p>
                <div v-if="recap.best_player" class="mt-3 flex items-center gap-3">
                    <PlayerAvatar :avatar="recap.best_player.avatar" size="lg" />
                    <div class="min-w-0">
                        <strong class="block truncate text-lg">{{ recap.best_player.nickname }}</strong>
                        <small v-if="recap.best_player.points !== undefined" class="text-violet-100/60">
                            {{ recap.best_player.points }} pts gardés pour son équipe<template v-if="recap.best_player.wins">
                                · {{ recap.best_player.wins }} fois 1er</template
                            >
                        </small>
                        <small v-else class="text-violet-100/60">
                            {{ plural(recap.best_player.wins, 'victoire') }} d’épreuve · {{ plural(recap.best_player.cards, 'carte') }}
                        </small>
                    </div>
                </div>
                <p v-else class="mt-3 text-sm text-violet-100/50">Pas assez de jeu pour départager.</p>
            </div>
            <div class="recap__award rounded-2xl border border-fuchsia-300/25 bg-fuchsia-300/10 p-4" style="--delay: 0.15s">
                <p class="flex items-center gap-2 text-xs font-black uppercase tracking-wider text-fuchsia-200">
                    <Sparkles class="h-4 w-4" /> Carte la plus jouée
                </p>
                <template v-if="recap.top_card">
                    <strong class="mt-3 block text-lg">🃏 {{ recap.top_card.name }}</strong>
                    <small class="text-violet-100/60">jouée {{ recap.top_card.count }} fois</small>
                </template>
                <p v-else class="mt-3 text-sm text-violet-100/50">Aucune carte jouée.</p>
            </div>
            <div class="recap__award rounded-2xl border border-emerald-300/25 bg-emerald-300/10 p-4" style="--delay: 0.3s">
                <p class="flex items-center gap-2 text-xs font-black uppercase tracking-wider text-emerald-200">
                    <TrendingUp class="h-4 w-4" /> Plus gros retournement
                </p>
                <template v-if="recap.comeback">
                    <strong class="mt-3 block truncate text-lg" :style="{ color: recap.comeback.team.color }">{{
                        recap.comeback.team.display_name
                    }}</strong>
                    <small class="text-violet-100/60"
                        >de {{ recap.comeback.from }} à {{ recap.comeback.to }} points (+{{ recap.comeback.rise }})</small
                    >
                </template>
                <p v-else class="mt-3 text-sm text-violet-100/50">Aucune remontée cette fois.</p>
            </div>
        </div>

        <p class="mt-6 text-xs font-black uppercase tracking-[.2em] text-violet-200/60">Les équipes</p>
        <div class="mt-3 grid gap-3 sm:grid-cols-2">
            <div
                v-for="(team, index) in recap.teams"
                :key="team.id"
                class="recap__team rounded-2xl border bg-black/15 p-4"
                :style="{ borderColor: `${team.color}66`, '--delay': `${0.4 + index * 0.1}s` }"
            >
                <div class="flex items-center gap-2">
                    <Crown v-if="team.is_winner" class="h-5 w-5 text-amber-300" />
                    <strong class="min-w-0 flex-1 truncate" :style="{ color: team.color }">{{ team.display_name }}</strong>
                    <small class="shrink-0 text-violet-100/50"
                        ><template v-if="!noStores">{{ team.stores_count }} boutiques · </template>{{ team.points }} pts</small
                    >
                </div>
                <div class="mt-3 flex flex-wrap gap-3">
                    <div v-for="player in team.players" :key="player.id" class="flex w-16 flex-col items-center gap-1 text-center">
                        <PlayerAvatar :avatar="player.avatar" size="md" />
                        <small class="w-full truncate text-xs text-violet-100/70">{{ player.nickname }}</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.recap__award,
.recap__team {
    animation: recap-in 0.6s cubic-bezier(0.2, 0.9, 0.3, 1.2) both;
    animation-delay: var(--delay);
}
@keyframes recap-in {
    from {
        opacity: 0;
        transform: translateY(18px) scale(0.96);
    }
    to {
        opacity: 1;
        transform: none;
    }
}
@media (prefers-reduced-motion: reduce) {
    .recap__award,
    .recap__team {
        animation: none;
    }
}
</style>
