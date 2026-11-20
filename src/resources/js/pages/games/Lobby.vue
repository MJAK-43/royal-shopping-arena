<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import QRCode from 'qrcode';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

type Participant = { id: number; nickname: string; is_captain: boolean; is_ready: boolean; last_seen_at: string | null };
type Team = { id: number; name: string; color: string; emblem: string; participants: Participant[] };
const props = defineProps<{
    game: { code: string; name: string; status: string; participant_count: number; max_participants: number; teams: Team[] };
    viewer: { is_staff: boolean; participant_id: number | null };
}>();

const qrCode = ref('');
const copied = ref(false);
const me = computed(() => props.game.teams.flatMap((team) => team.participants).find((participant) => participant.id === props.viewer.participant_id));
let refreshTimer: ReturnType<typeof setInterval>;
let presenceTimer: ReturnType<typeof setInterval>;

const refresh = () => router.reload({ only: ['game', 'viewer'] });
const toggleReady = () => router.post(route('games.ready', { game: props.game.code }), {}, { preserveScroll: true });
const copyCode = async () => { await navigator.clipboard.writeText(props.game.code); copied.value = true; window.setTimeout(() => copied.value = false, 1500); };
const isOnline = (participant: Participant) => participant.last_seen_at && Date.now() - new Date(participant.last_seen_at).getTime() < 45000;

onMounted(async () => {
    const joinUrl = `${window.location.origin}/join?code=${props.game.code}`;
    qrCode.value = await QRCode.toDataURL(joinUrl, { width: 240, margin: 1, color: { dark: '#24103d', light: '#ffffff' } });
    refreshTimer = setInterval(refresh, 3000);
    if (!props.viewer.is_staff) presenceTimer = setInterval(() => router.post(route('games.presence', { game: props.game.code }), {}, { preserveState: true, preserveScroll: true, only: [] }), 15000);
});

onBeforeUnmount(() => { clearInterval(refreshTimer); clearInterval(presenceTimer); });
</script>

<template>
    <Head :title="`Lobby · ${game.name}`" />
    <main class="royal-shell min-h-screen px-5 py-6 text-white lg:px-8">
        <div class="mx-auto max-w-7xl">
            <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
                <Link :href="viewer.is_staff ? route('dashboard') : route('home')" class="font-black tracking-wider text-amber-200">♛ ROYAL SHOPPING ARENA</Link>
                <span class="rounded-full border border-emerald-300/20 bg-emerald-400/10 px-4 py-2 text-sm font-semibold text-emerald-300"><span class="mr-2 inline-block h-2 w-2 animate-pulse rounded-full bg-emerald-300" />Lobby ouvert</span>
            </header>

            <section class="grid gap-5 lg:grid-cols-[340px_1fr]">
                <aside class="royal-glass p-6 text-center lg:sticky lg:top-6 lg:self-start">
                    <p class="text-sm font-bold uppercase tracking-[0.2em] text-amber-300">Code de partie</p>
                    <button class="mt-3 text-5xl font-black tracking-[0.14em] text-white transition hover:text-amber-200" @click="copyCode">{{ game.code }}</button>
                    <p class="mt-2 text-sm text-violet-100/55">{{ copied ? 'Code copié !' : 'Touchez le code pour le copier' }}</p>
                    <img v-if="qrCode" :src="qrCode" alt="QR code pour rejoindre la partie" class="mx-auto mt-6 w-48 rounded-2xl bg-white p-2" />
                    <h1 class="mt-6 text-2xl font-black">{{ game.name }}</h1>
                    <p class="mt-2 text-violet-100/60">{{ game.participant_count }} / {{ game.max_participants }} joueurs connectés</p>
                    <div class="mt-5 h-2 overflow-hidden rounded-full bg-white/10"><div class="h-full rounded-full bg-gradient-to-r from-violet-400 to-amber-300 transition-all" :style="{ width: `${Math.min(100, (game.participant_count / game.max_participants) * 100)}%` }" /></div>
                    <button v-if="!viewer.is_staff" class="royal-button mt-6 w-full" :class="me?.is_ready ? 'bg-emerald-400 text-emerald-950' : 'royal-button--gold'" @click="toggleReady">{{ me?.is_ready ? '✓ Vous êtes prêt' : 'Je suis prêt' }}</button>
                    <p v-else class="mt-6 rounded-xl border border-white/10 bg-white/5 p-3 text-sm text-violet-100/60">Le lancement de partie sera activé avec le moteur de jeu en Phase 2.</p>
                </aside>

                <div>
                    <div class="mb-5"><p class="text-sm font-bold uppercase tracking-[0.2em] text-amber-300">Composition</p><h2 class="mt-2 text-4xl font-black">Les équipes se rassemblent</h2></div>
                    <div class="grid gap-4 md:grid-cols-2">
                        <article v-for="team in game.teams" :key="team.id" class="royal-glass overflow-hidden p-5" :style="{ borderColor: `${team.color}55` }">
                            <header class="mb-4 flex items-center justify-between"><div class="flex items-center gap-3"><span class="grid h-11 w-11 place-items-center rounded-2xl text-xl" :style="{ backgroundColor: `${team.color}2a`, color: team.color }">♛</span><div><h3 class="text-xl font-black">{{ team.name }}</h3><p class="text-sm text-violet-100/50">{{ team.participants.length }} membre(s)</p></div></div><span class="h-3 w-3 rounded-full" :style="{ backgroundColor: team.color }" /></header>
                            <div v-if="team.participants.length" class="space-y-2">
                                <div v-for="participant in team.participants" :key="participant.id" class="flex items-center justify-between rounded-xl border border-white/5 bg-white/[0.04] p-3">
                                    <div class="flex items-center gap-3"><span class="relative grid h-9 w-9 place-items-center rounded-full bg-white/10 font-bold">{{ participant.nickname.slice(0, 1).toUpperCase() }}<i class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2 border-[#170825]" :class="isOnline(participant) ? 'bg-emerald-400' : 'bg-slate-500'" /></span><span><strong class="block">{{ participant.nickname }}</strong><small v-if="participant.is_captain" class="text-amber-300">Capitaine</small></span></div>
                                    <span class="text-sm" :class="participant.is_ready ? 'text-emerald-300' : 'text-violet-200/40'">{{ participant.is_ready ? 'Prêt' : 'En attente' }}</span>
                                </div>
                            </div>
                            <div v-else class="rounded-xl border border-dashed border-white/10 p-6 text-center text-sm text-violet-100/40">En attente de joueurs…</div>
                        </article>
                    </div>
                </div>
            </section>
        </div>
    </main>
</template>
