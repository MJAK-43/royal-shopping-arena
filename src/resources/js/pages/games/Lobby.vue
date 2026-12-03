<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Camera,
    Volume2,
    VolumeX,
    ArrowLeftRight,
    CheckCircle2,
    Crown,
    Download,
    Gamepad2,
    Pencil,
    Bot,
    UserMinus,
    Image as ImageIcon,
    Link as LinkIcon,
    Maximize2,
    Pause,
    Play,
    QrCode,
    SkipForward,
    XCircle,
} from 'lucide-vue-next';
import QRCode from 'qrcode';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { echo } from '@/lib/echo';
import { useGameExperience } from '@/composables/useGameExperience';
import PlayerAvatar from '@/components/PlayerAvatar.vue';
import TeamAvatar from '@/components/TeamAvatar.vue';

type Participant = {
    id: number;
    nickname: string;
    avatar: string;
    is_captain: boolean;
    is_ready: boolean;
    is_bot: boolean;
    bot_level: 'easy' | 'medium' | 'hard' | null;
    last_seen_at: string | null;
};
type Team = { id: number; name: string; color: string; emblem: string; participants: Participant[] };
const props = defineProps<{
    game: {
        code: string;
        name: string;
        status: string;
        current_round: number;
        current_phase: { value: string; label: string } | null;
        state_version: number;
        phase_deadline_at: string | null;
        participant_count: number;
        max_participants: number;
        teams: Team[];
        selected_mini_game_type_ids: number[] | null;
    };
    viewer: { is_staff: boolean; can_switch_view?: boolean; participant_id: number | null; can_start: boolean };
    mini_games: { id: number; slug: string; name: string; cover_image: string | null }[];
}>();

// Organiser settings that stay editable until the game starts.
const teamLeader = (team: Team) => team.participants.find((participant) => participant.is_captain) ?? team.participants[0] ?? null;
const editingTeamId = ref<number | null>(null);
const teamName = ref('');
const settingsError = ref('');
const selectedGames = ref<number[]>([]);
const syncSelection = () => (selectedGames.value = props.game.selected_mini_game_type_ids ?? props.mini_games.map((miniGame) => miniGame.id));
syncSelection();
const selectionChanged = computed(
    () =>
        JSON.stringify([...selectedGames.value].sort((a, b) => a - b)) !==
        JSON.stringify([...(props.game.selected_mini_game_type_ids ?? props.mini_games.map((miniGame) => miniGame.id))].sort((a, b) => a - b)),
);
const startRename = (team: Team) => {
    editingTeamId.value = team.id;
    teamName.value = team.name;
    settingsError.value = '';
};
const saveTeamName = (team: Team) => {
    if (!teamName.value.trim()) return;
    router.post(
        route('games.teams.rename', { game: props.game.code, team: team.id }),
        { name: teamName.value.trim() },
        {
            preserveScroll: true,
            onSuccess: () => (editingTeamId.value = null),
            onError: (errors) => (settingsError.value = errors.name ?? errors.game ?? 'Le nom n’a pas pu être enregistré.'),
        },
    );
};
// Computer players fill the empty teams, so that a single person can play a full game.
const botLevels = { easy: 'Facile', medium: 'Moyen', hard: 'Difficile' } as const;
const botLevel = ref<keyof typeof botLevels>('medium');
const emptyTeamCount = computed(() => props.game.teams.filter((team) => team.participants.length === 0).length);
const botCount = computed(() => props.game.teams.flatMap((team) => team.participants).filter((participant) => participant.is_bot).length);
const addBots = () => {
    settingsError.value = '';
    router.post(
        route('games.bots.add', { game: props.game.code }),
        { level: botLevel.value },
        {
            preserveScroll: true,
            onError: (errors) =>
                (settingsError.value = errors.bots ?? errors.level ?? errors.game ?? 'Les joueurs ordinateurs n’ont pas pu être ajoutés.'),
        },
    );
};
const removeBots = () => {
    settingsError.value = '';
    router.post(
        route('games.bots.remove', { game: props.game.code }),
        {},
        {
            preserveScroll: true,
            onError: (errors) => (settingsError.value = errors.bots ?? errors.game ?? 'Les joueurs ordinateurs n’ont pas pu être retirés.'),
        },
    );
};
const saveGameSelection = () => {
    settingsError.value = '';
    router.post(
        route('games.mini-games.select', { game: props.game.code }),
        { mini_game_type_ids: selectedGames.value },
        {
            preserveScroll: true,
            onError: (errors) => (settingsError.value = errors.mini_game_type_ids ?? errors.game ?? 'La sélection n’a pas pu être enregistrée.'),
        },
    );
};

const qrCode = ref('');
const copied = ref(false);
const copiedJoinLink = ref(false);
const qrOpen = ref(false);
const busy = ref(false);
const teamError = ref('');
const photoError = ref('');
// The lobby has its own calm music, started on the first touch.
const { soundEnabled, toggleSound, music } = useGameExperience();
watch(
    () => props.game.status,
    (status) => music(status === 'lobby' ? 'lobby' : null, props.viewer.is_staff ? 0.1 : 0.05),
    { immediate: true },
);
onBeforeUnmount(() => music(null));
const photoBusy = ref(false);
const hasPhoto = (avatar: string | null | undefined) => (avatar ?? '').startsWith('photo:');

/** Crops the chosen picture to a centred square and reduces it on the phone before sending it. */
const reducePhoto = (file: File): Promise<Blob> =>
    new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const image = new Image();
        image.onload = () => {
            const side = Math.min(image.naturalWidth, image.naturalHeight);
            const canvas = document.createElement('canvas');
            canvas.width = 512;
            canvas.height = 512;
            canvas.getContext('2d')?.drawImage(image, (image.naturalWidth - side) / 2, (image.naturalHeight - side) / 2, side, side, 0, 0, 512, 512);
            URL.revokeObjectURL(url);
            canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('photo'))), 'image/jpeg', 0.86);
        };
        image.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('photo'));
        };
        image.src = url;
    });

const uploadPhoto = async (event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;
    photoError.value = '';
    photoBusy.value = true;
    try {
        const blob = await reducePhoto(file);
        router.post(
            route('games.photo.store', { game: props.game.code }),
            { photo: new File([blob], 'photo.jpg', { type: 'image/jpeg' }) },
            {
                forceFormData: true,
                preserveScroll: true,
                onError: (errors) => (photoError.value = errors.photo ?? Object.values(errors)[0] ?? "La photo n'a pas pu être envoyée."),
                onFinish: () => (photoBusy.value = false),
            },
        );
    } catch {
        photoError.value = "Cette image n'a pas pu être lue sur ce téléphone. Essayez « Prendre une photo » ou une image JPEG.";
        photoBusy.value = false;
    }
};

const removePhoto = () => {
    photoBusy.value = true;
    router.post(route('games.photo.destroy', { game: props.game.code }), {}, { preserveScroll: true, onFinish: () => (photoBusy.value = false) });
};

const moderatePhoto = (participantId: number) => {
    if (!window.confirm('Retirer la photo de ce joueur ?')) return;
    router.post(route('games.photo.moderate', { game: props.game.code, participant: participantId }), {}, { preserveScroll: true });
};
const now = ref(Date.now());
const joinUrl = computed(() => route('join.create', { code: props.game.code }));
const me = computed(() =>
    props.game.teams.flatMap((team) => team.participants).find((participant) => participant.id === props.viewer.participant_id),
);
const currentTeam = computed(() =>
    props.game.teams.find((team) => team.participants.some((participant) => participant.id === props.viewer.participant_id)),
);
const selectedTeamId = ref<number | null>(currentTeam.value?.id ?? null);
const remainingSeconds = computed(() =>
    props.game.phase_deadline_at ? Math.max(0, Math.ceil((new Date(props.game.phase_deadline_at).getTime() - now.value) / 1000)) : null,
);
let refreshTimer: ReturnType<typeof setInterval>;
let presenceTimer: ReturnType<typeof setInterval>;
let clockTimer: ReturnType<typeof setInterval>;

const refresh = () => router.reload({ only: ['game', 'viewer'] });
watch(() => props.game.selected_mini_game_type_ids, syncSelection);
const toggleReady = () => router.post(route('games.ready', { game: props.game.code }), {}, { preserveScroll: true });
const changeTeam = () => {
    if (!selectedTeamId.value || selectedTeamId.value === currentTeam.value?.id) return;
    teamError.value = '';
    busy.value = true;
    router.post(
        route('games.team', { game: props.game.code }),
        { team_id: selectedTeamId.value },
        {
            preserveScroll: true,
            onError: (errors) => (teamError.value = errors.team_id ?? "L'équipe n'a pas pu être modifiée."),
            onFinish: () => (busy.value = false),
        },
    );
};
const control = (action: 'start' | 'pause' | 'resume' | 'cancel' | 'advance') => {
    busy.value = true;
    router.post(
        route(`games.${action}`, { game: props.game.code }),
        {
            expected_version: props.game.state_version,
            idempotency_key: crypto.randomUUID(),
        },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};
const copyCode = async () => {
    await navigator.clipboard.writeText(props.game.code);
    copied.value = true;
    window.setTimeout(() => (copied.value = false), 1500);
};
const copyJoinLink = async () => {
    await navigator.clipboard.writeText(joinUrl.value);
    copiedJoinLink.value = true;
    window.setTimeout(() => (copiedJoinLink.value = false), 1500);
};
const downloadQrCode = () => {
    if (!qrCode.value) return;

    const link = document.createElement('a');
    link.href = qrCode.value;
    link.download = `royal-shopping-arena-${props.game.code}.png`;
    link.click();
};
const closeQrOnEscape = (event: KeyboardEvent) => {
    if (event.key === 'Escape') qrOpen.value = false;
};
const isOnline = (participant: Participant) =>
    participant.is_bot || (participant.last_seen_at && Date.now() - new Date(participant.last_seen_at).getTime() < 45000);

watch(
    () => currentTeam.value?.id,
    (teamId) => {
        selectedTeamId.value = teamId ?? null;
        teamError.value = '';
    },
);

onMounted(async () => {
    qrCode.value = await QRCode.toDataURL(joinUrl.value, {
        width: 640,
        margin: 2,
        errorCorrectionLevel: 'H',
        color: { dark: '#24103d', light: '#ffffff' },
    });
    refreshTimer = setInterval(refresh, 10000);
    clockTimer = setInterval(() => (now.value = Date.now()), 1000);
    window.addEventListener('keydown', closeQrOnEscape);
    echo?.channel(`games.${props.game.code}`).listen('.game.state.changed', refresh);
    if (!props.viewer.is_staff)
        presenceTimer = setInterval(
            () => router.post(route('games.presence', { game: props.game.code }), {}, { preserveState: true, preserveScroll: true, only: [] }),
            15000,
        );
});

onBeforeUnmount(() => {
    clearInterval(refreshTimer);
    clearInterval(presenceTimer);
    clearInterval(clockTimer);
    window.removeEventListener('keydown', closeQrOnEscape);
    echo?.leave(`games.${props.game.code}`);
});
</script>

<template>
    <Head :title="`Lobby · ${game.name}`" />
    <main class="royal-shell min-h-screen px-5 py-6 text-white lg:px-8">
        <div class="mx-auto max-w-7xl">
            <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
                <Link
                    :href="viewer.is_staff ? route('dashboard') : route('home')"
                    class="flex items-center gap-2 font-black tracking-wider text-amber-200"
                >
                    <Crown class="h-5 w-5" /> ROYAL SHOPPING ARENA
                </Link>
                <Link
                    v-if="viewer.can_switch_view"
                    :href="`${route('games.lobby', { game: game.code })}?vue=${viewer.is_staff ? 'joueur' : 'organisateur'}`"
                    class="rounded-full border border-white/10 bg-white/5 px-3 py-2 text-sm font-bold text-violet-100/80 hover:border-amber-300/40 hover:text-amber-200"
                >
                    {{ viewer.is_staff ? 'Jouer sur cet appareil' : 'Vue organisateur' }}
                </Link>
                <button
                    type="button"
                    class="grid h-10 w-10 place-items-center rounded-full border border-white/10 bg-white/5 text-violet-100 hover:bg-white/10"
                    :aria-label="soundEnabled ? 'Couper la musique et les sons' : 'Activer la musique et les sons'"
                    :aria-pressed="soundEnabled"
                    @click="toggleSound"
                >
                    <Volume2 v-if="soundEnabled" class="h-5 w-5" />
                    <VolumeX v-else class="h-5 w-5" />
                </button>
                <span class="rounded-full border border-emerald-300/20 bg-emerald-400/10 px-4 py-2 text-sm font-semibold text-emerald-300"
                    ><span class="mr-2 inline-block h-2 w-2 animate-pulse rounded-full bg-emerald-300" />{{
                        game.status === 'lobby'
                            ? 'Lobby ouvert'
                            : game.status === 'in_progress'
                              ? 'Partie en cours'
                              : game.status === 'paused'
                                ? 'Partie en pause'
                                : 'Partie terminée'
                    }}</span
                >
            </header>

            <section class="grid gap-5 lg:grid-cols-[340px_1fr]">
                <aside class="royal-glass p-6 text-center lg:sticky lg:top-6 lg:self-start">
                    <p class="text-sm font-bold uppercase tracking-[0.2em] text-amber-300">Code de partie</p>
                    <button class="mt-3 text-5xl font-black tracking-[0.14em] text-white transition hover:text-amber-200" @click="copyCode">
                        {{ game.code }}
                    </button>
                    <p class="mt-2 text-sm text-violet-100/55">{{ copied ? 'Code copié !' : 'Touchez le code pour le copier' }}</p>
                    <div class="mt-6 rounded-3xl border border-amber-300/20 bg-white/[0.06] p-4">
                        <p class="flex items-center justify-center gap-2 font-black text-amber-200">
                            <QrCode class="h-5 w-5" /> Scannez pour rejoindre
                        </p>
                        <p class="mt-1 text-xs text-violet-100/55">Le code de la partie sera rempli automatiquement.</p>
                        <button
                            v-if="qrCode"
                            type="button"
                            class="group mx-auto mt-4 block rounded-2xl bg-white p-2 shadow-xl shadow-black/20 transition hover:scale-[1.02] focus:outline-none focus:ring-4 focus:ring-amber-300/40"
                            aria-label="Afficher le QR code en plein écran"
                            @click="qrOpen = true"
                        >
                            <img :src="qrCode" alt="QR code pour rejoindre la partie" class="w-48 rounded-xl" />
                        </button>
                        <div class="mt-4 grid grid-cols-2 gap-2 text-xs font-bold">
                            <button
                                type="button"
                                class="flex items-center justify-center gap-1.5 rounded-xl bg-white/10 px-3 py-2.5 hover:bg-white/15"
                                @click="qrOpen = true"
                            >
                                <Maximize2 class="h-4 w-4" /> Plein écran
                            </button>
                            <button
                                type="button"
                                class="flex items-center justify-center gap-1.5 rounded-xl bg-white/10 px-3 py-2.5 hover:bg-white/15"
                                @click="copyJoinLink"
                            >
                                <LinkIcon class="h-4 w-4" /> {{ copiedJoinLink ? 'Lien copié !' : 'Copier le lien' }}
                            </button>
                        </div>
                        <button
                            type="button"
                            class="mt-3 inline-flex items-center gap-1.5 text-xs font-semibold text-violet-200/60 hover:text-white"
                            @click="downloadQrCode"
                        >
                            <Download class="h-4 w-4" /> Télécharger le QR code
                        </button>
                    </div>
                    <h1 class="mt-6 text-2xl font-black">{{ game.name }}</h1>
                    <p class="mt-2 text-violet-100/60">{{ game.participant_count }} / {{ game.max_participants }} joueurs connectés</p>
                    <div class="mt-5 h-2 overflow-hidden rounded-full bg-white/10">
                        <div
                            class="h-full rounded-full bg-gradient-to-r from-violet-400 to-amber-300 transition-all"
                            :style="{ width: `${Math.min(100, (game.participant_count / game.max_participants) * 100)}%` }"
                        />
                    </div>
                    <div v-if="!viewer.is_staff && me" class="mt-6 rounded-2xl border border-white/10 bg-black/15 p-4 text-left">
                        <p class="flex items-center gap-2 text-sm font-black text-amber-200"><Camera class="h-4 w-4" /> Votre photo</p>
                        <p class="mt-1 text-sm text-violet-100/55">
                            Elle remplace votre avatar partout{{ me.is_captain ? ' et devient l’image de votre équipe' : '' }}.
                        </p>
                        <div class="mt-3 flex items-center gap-3">
                            <PlayerAvatar :avatar="me.avatar" size="lg" />
                            <div class="flex flex-1 flex-col gap-2">
                                <label
                                    class="royal-button royal-button--gold cursor-pointer"
                                    :class="{ 'pointer-events-none opacity-50': photoBusy }"
                                >
                                    <Camera class="h-4 w-4" /> Prendre une photo
                                    <input type="file" accept="image/*" capture="user" class="sr-only" :disabled="photoBusy" @change="uploadPhoto" />
                                </label>
                                <!-- Without "capture", the phone offers its gallery and files as well as the camera. -->
                                <label
                                    class="royal-button royal-button--ghost cursor-pointer"
                                    :class="{ 'pointer-events-none opacity-50': photoBusy }"
                                >
                                    <ImageIcon class="h-4 w-4" /> Choisir dans la galerie
                                    <input type="file" accept="image/*" class="sr-only" :disabled="photoBusy" @change="uploadPhoto" />
                                </label>
                                <button
                                    v-if="hasPhoto(me.avatar)"
                                    type="button"
                                    class="text-sm font-bold text-violet-100/60 hover:text-white"
                                    :disabled="photoBusy"
                                    @click="removePhoto"
                                >
                                    Retirer ma photo
                                </button>
                            </div>
                        </div>
                        <p v-if="photoBusy" class="mt-2 text-sm text-violet-100/60">Envoi de la photo…</p>
                        <p v-if="photoError" class="mt-2 text-sm font-bold text-rose-300">{{ photoError }}</p>
                    </div>
                    <div v-if="!viewer.is_staff && game.status === 'lobby'" class="mt-6 rounded-2xl border border-white/10 bg-black/15 p-4 text-left">
                        <label for="team-choice" class="flex items-center gap-2 text-sm font-black text-amber-200">
                            <ArrowLeftRight class="h-4 w-4" /> Changer d'équipe
                        </label>
                        <p class="mt-1 text-sm text-violet-100/55">Vous pouvez corriger votre choix avant le lancement.</p>
                        <select
                            id="team-choice"
                            v-model.number="selectedTeamId"
                            class="mt-3 w-full rounded-xl border border-white/10 bg-slate-950 px-4 py-3 font-bold text-white outline-none focus:border-amber-300"
                        >
                            <option v-for="team in game.teams" :key="team.id" :value="team.id">
                                {{ team.name }}{{ team.id === currentTeam?.id ? ' · équipe actuelle' : '' }}
                            </option>
                        </select>
                        <button
                            type="button"
                            class="royal-button royal-button--gold mt-3 w-full"
                            :disabled="busy || !selectedTeamId || selectedTeamId === currentTeam?.id"
                            @click="changeTeam"
                        >
                            <ArrowLeftRight class="h-4 w-4" /> Confirmer le changement
                        </button>
                        <p v-if="teamError" class="mt-3 text-sm font-bold text-rose-300">{{ teamError }}</p>
                    </div>
                    <button
                        v-if="!viewer.is_staff && game.status === 'lobby'"
                        class="royal-button mt-6 w-full"
                        :class="me?.is_ready ? 'bg-emerald-400 text-emerald-950' : 'royal-button--gold'"
                        @click="toggleReady"
                    >
                        <CheckCircle2 class="h-5 w-5" /> {{ me?.is_ready ? 'Vous êtes prêt' : 'Je suis prêt' }}
                    </button>
                    <div v-if="game.current_phase" class="mt-6 rounded-xl border border-amber-300/20 bg-amber-300/10 p-4 text-left">
                        <p class="text-xs font-bold uppercase tracking-[0.18em] text-amber-300">Manche {{ game.current_round }}</p>
                        <p class="mt-1 text-lg font-black">{{ game.current_phase.label }}</p>
                        <p v-if="remainingSeconds !== null" class="mt-1 text-sm text-violet-100/60">{{ remainingSeconds }} seconde(s) restantes</p>
                    </div>
                    <div v-if="viewer.is_staff" class="mt-6 grid gap-2">
                        <button
                            v-if="game.status === 'lobby'"
                            class="royal-button royal-button--gold w-full disabled:cursor-not-allowed disabled:opacity-40"
                            :disabled="busy || !viewer.can_start"
                            @click="control('start')"
                        >
                            <Play class="h-5 w-5" /> Lancer la partie
                        </button>
                        <button
                            v-if="game.status === 'in_progress'"
                            class="royal-button royal-button--gold w-full"
                            :disabled="busy"
                            @click="control('advance')"
                        >
                            <SkipForward class="h-5 w-5" /> Phase suivante
                        </button>
                        <button
                            v-if="game.status === 'in_progress'"
                            class="royal-button w-full border border-white/10 bg-white/10"
                            :disabled="busy"
                            @click="control('pause')"
                        >
                            <Pause class="h-5 w-5" /> Mettre en pause
                        </button>
                        <button
                            v-if="game.status === 'paused'"
                            class="royal-button royal-button--gold w-full"
                            :disabled="busy"
                            @click="control('resume')"
                        >
                            <Play class="h-5 w-5" /> Reprendre
                        </button>
                        <button
                            v-if="!['cancelled', 'completed'].includes(game.status)"
                            class="mt-2 inline-flex items-center justify-center gap-2 text-sm font-semibold text-rose-300 disabled:opacity-40"
                            :disabled="busy"
                            @click="control('cancel')"
                        >
                            <XCircle class="h-4 w-4" /> Annuler la partie
                        </button>
                        <p v-if="game.status === 'lobby' && !viewer.can_start" class="text-xs text-violet-100/50">
                            Deux équipes doivent être représentées et tous les joueurs prêts.
                        </p>
                    </div>
                </aside>

                <div>
                    <div class="mb-5">
                        <p class="text-sm font-bold uppercase tracking-[0.2em] text-amber-300">Composition</p>
                        <h2 class="mt-2 text-4xl font-black">Les équipes se rassemblent</h2>
                        <p v-if="viewer.is_staff && game.status === 'lobby'" class="mt-2 text-sm text-violet-100/55">
                            Cliquez sur le crayon pour renommer une équipe avant le lancement.
                        </p>
                        <p v-if="settingsError" class="mt-2 rounded-xl border border-rose-300/30 bg-rose-300/10 p-3 text-sm font-bold text-rose-200">
                            {{ settingsError }}
                        </p>
                    </div>
                    <section v-if="viewer.is_staff && game.status === 'lobby'" class="royal-glass mb-5 p-5">
                        <h3 class="flex items-center gap-2 text-xl font-black"><Bot class="h-5 w-5 text-amber-300" /> Joueurs ordinateurs</h3>
                        <p class="mt-1 text-sm text-violet-100/55">
                            Seul ou à peu de joueurs ? Les équipes vides sont jouées par l’ordinateur : enchères, mini-jeux, boutique, duels et
                            liquidations.
                        </p>
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <div class="flex rounded-xl border border-white/10 bg-white/5 p-1" role="radiogroup" aria-label="Niveau des ordinateurs">
                                <button
                                    v-for="(label, level) in botLevels"
                                    :key="level"
                                    type="button"
                                    role="radio"
                                    :aria-checked="botLevel === level"
                                    class="rounded-lg px-3 py-1.5 text-sm font-bold"
                                    :class="botLevel === level ? 'bg-amber-300 text-slate-950' : 'text-violet-100/70'"
                                    @click="botLevel = level"
                                >
                                    {{ label }}
                                </button>
                            </div>
                            <button
                                type="button"
                                class="royal-button royal-button--gold !py-2 text-sm"
                                :disabled="emptyTeamCount === 0"
                                @click="addBots"
                            >
                                <Bot class="h-4 w-4" /> Compléter {{ emptyTeamCount }} équipe(s) vide(s)
                            </button>
                            <button v-if="botCount" type="button" class="royal-button royal-button--ghost !py-2 text-sm" @click="removeBots">
                                <UserMinus class="h-4 w-4" /> Retirer les ordinateurs
                            </button>
                        </div>
                        <p v-if="emptyTeamCount === 0 && !botCount" class="mt-2 text-xs text-violet-100/45">Toutes les équipes ont déjà un joueur.</p>
                    </section>
                    <section v-if="viewer.is_staff && game.status === 'lobby' && mini_games.length" class="royal-glass mb-5 p-5">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <h3 class="flex items-center gap-2 text-xl font-black"><Gamepad2 class="h-5 w-5 text-amber-300" /> Jeux de la partie</h3>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="royal-button royal-button--ghost !px-3 !py-1.5 text-sm"
                                    @click="selectedGames = mini_games.map((miniGame) => miniGame.id)"
                                >
                                    Tout sélectionner
                                </button>
                                <button type="button" class="royal-button royal-button--ghost !px-3 !py-1.5 text-sm" @click="selectedGames = []">
                                    Tout désélectionner
                                </button>
                            </div>
                        </div>
                        <p class="mt-1 text-sm text-violet-100/55">
                            {{ selectedGames.length }} / {{ mini_games.length }} jeux sélectionnés · seuls ces jeux seront tirés au sort.
                        </p>
                        <div class="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                            <label
                                v-for="miniGame in mini_games"
                                :key="miniGame.id"
                                class="flex cursor-pointer items-center gap-2 rounded-xl border border-white/10 bg-white/5 p-2"
                            >
                                <input v-model="selectedGames" type="checkbox" :value="miniGame.id" class="h-5 w-5 accent-amber-400" />
                                <img v-if="miniGame.cover_image" :src="miniGame.cover_image" alt="" class="h-8 w-11 rounded-lg object-cover" />
                                <span class="text-sm font-bold">{{ miniGame.name }}</span>
                            </label>
                        </div>
                        <button
                            type="button"
                            class="royal-button royal-button--gold mt-3"
                            :disabled="!selectionChanged || selectedGames.length === 0"
                            @click="saveGameSelection"
                        >
                            Enregistrer la sélection
                        </button>
                    </section>
                    <div class="grid gap-4 md:grid-cols-2">
                        <article
                            v-for="team in game.teams"
                            :key="team.id"
                            class="royal-glass overflow-hidden p-5"
                            :style="{ borderColor: `${team.color}55` }"
                        >
                            <header class="mb-4 flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <TeamAvatar :avatar="teamLeader(team)?.avatar" :color="team.color" size="sm" />
                                    <div>
                                        <form v-if="editingTeamId === team.id" class="flex items-center gap-2" @submit.prevent="saveTeamName(team)">
                                            <input
                                                v-model="teamName"
                                                type="text"
                                                maxlength="40"
                                                class="w-40 rounded-xl border border-white/15 bg-slate-950 px-3 py-1.5 font-bold text-white"
                                                aria-label="Nouveau nom de l’équipe"
                                            />
                                            <button type="submit" class="royal-button royal-button--gold !px-3 !py-1.5 text-sm">OK</button>
                                            <button type="button" class="text-sm text-violet-100/60" @click="editingTeamId = null">Annuler</button>
                                        </form>
                                        <h3 v-else class="flex items-center gap-2 text-xl font-black">
                                            {{ team.name }}
                                            <button
                                                v-if="viewer.is_staff && game.status === 'lobby'"
                                                type="button"
                                                class="text-violet-200/60 hover:text-amber-200"
                                                :aria-label="`Renommer ${team.name}`"
                                                @click="startRename(team)"
                                            >
                                                <Pencil class="h-4 w-4" />
                                            </button>
                                        </h3>
                                        <p class="text-sm text-violet-100/50">{{ team.participants.length }} membre(s)</p>
                                    </div>
                                </div>
                                <span class="h-3 w-3 rounded-full" :style="{ backgroundColor: team.color }" />
                            </header>
                            <div v-if="team.participants.length" class="space-y-2">
                                <div
                                    v-for="participant in team.participants"
                                    :key="participant.id"
                                    class="flex items-center justify-between rounded-xl border border-white/5 bg-white/[0.04] p-3"
                                >
                                    <div class="flex items-center gap-3">
                                        <span class="relative"
                                            ><PlayerAvatar :avatar="participant.avatar" size="sm" /><i
                                                class="absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full border-2 border-[#170825]"
                                                :class="isOnline(participant) ? 'bg-emerald-400' : 'bg-slate-500'" /></span
                                        ><span
                                            ><strong class="block">{{ participant.nickname }}</strong
                                            ><small v-if="participant.is_bot" class="text-cyan-300"
                                                >Ordinateur · {{ botLevels[participant.bot_level ?? 'medium'] }}</small
                                            ><small v-else-if="participant.is_captain" class="text-amber-300">Capitaine</small></span
                                        >
                                    </div>
                                    <span class="flex flex-col items-end gap-1">
                                        <span class="text-sm" :class="participant.is_ready ? 'text-emerald-300' : 'text-violet-200/40'">{{
                                            participant.is_ready ? 'Prêt' : 'En attente'
                                        }}</span>
                                        <button
                                            v-if="viewer.is_staff && hasPhoto(participant.avatar)"
                                            type="button"
                                            class="text-xs font-bold text-rose-300 hover:text-rose-200"
                                            @click="moderatePhoto(participant.id)"
                                        >
                                            Retirer la photo
                                        </button>
                                    </span>
                                </div>
                            </div>
                            <div v-else class="rounded-xl border border-dashed border-white/10 p-6 text-center text-sm text-violet-100/40">
                                En attente de joueurs…
                            </div>
                        </article>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <Teleport to="body">
        <div
            v-if="qrOpen"
            class="fixed inset-0 z-[100] grid place-items-center bg-[#0d0418]/95 p-5 text-white backdrop-blur-xl"
            role="dialog"
            aria-modal="true"
            aria-labelledby="join-qr-title"
            @click.self="qrOpen = false"
        >
            <section class="w-full max-w-2xl text-center">
                <button
                    type="button"
                    class="absolute right-5 top-5 grid h-12 w-12 place-items-center rounded-full border border-white/15 bg-white/10 text-2xl hover:bg-white/20"
                    aria-label="Fermer le QR code"
                    @click="qrOpen = false"
                >
                    ×
                </button>
                <p class="text-sm font-bold uppercase tracking-[0.24em] text-amber-300">Royal Shopping Arena</p>
                <h2 id="join-qr-title" class="mt-3 text-3xl font-black sm:text-5xl">Scannez pour rejoindre</h2>
                <p class="mt-3 text-lg text-violet-100/65">Ouvrez l’appareil photo de votre téléphone et visez ce QR code.</p>
                <div class="mx-auto mt-8 w-fit rounded-[2rem] bg-white p-4 shadow-2xl shadow-violet-950/60 sm:p-6">
                    <img :src="qrCode" alt="QR code de participation" class="w-[min(70vw,28rem)] rounded-2xl" />
                </div>
                <p class="mt-6 text-sm text-violet-100/60">Code de secours</p>
                <p class="mt-1 text-4xl font-black tracking-[0.2em] text-amber-200 sm:text-6xl">{{ game.code }}</p>
                <button type="button" class="royal-button royal-button--gold mt-7" @click="downloadQrCode">Télécharger le QR code</button>
            </section>
        </div>
    </Teleport>
</template>
