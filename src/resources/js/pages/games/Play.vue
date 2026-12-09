<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    Crown,
    Gavel,
    LockKeyhole,
    Map,
    Megaphone,
    PackageOpen,
    Pause,
    Play,
    RotateCcw,
    Shield,
    Sparkles,
    Store,
    Swords,
    Timer,
    Trophy,
    Volume2,
    VolumeX,
    WandSparkles,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { type LandscapeKey, landscapeOf } from '@/lib/landscapes';
import { useCharacterMoods } from '@/composables/useCharacterMoods';
import { useGameExperience } from '@/composables/useGameExperience';
import type { MusicTheme } from '@/lib/music';
import { echo } from '@/lib/echo';
import LogicPuzzleInteraction, { type LogicPuzzleMetadata } from '@/components/LogicPuzzleInteraction.vue';
import MemoryPairsGame, { type MemoryGameState } from '@/components/MemoryPairsGame.vue';
import MiniGameInteraction from '@/components/MiniGameInteraction.vue';
import PlayerAvatar from '@/components/PlayerAvatar.vue';
import GameRecap, { type Recap } from '@/components/GameRecap.vue';
import AmbianceSettings, { type Ambiance } from '@/components/AmbianceSettings.vue';
import LandscapeBackdrop from '@/components/LandscapeBackdrop.vue';
import CharacterStage, { type StageCharacter } from '@/components/CharacterStage.vue';
import EmoteBar from '@/components/EmoteBar.vue';
import GameCharacter, { type CharacterMood } from '@/components/GameCharacter.vue';
import PlayerPhotoPicker from '@/components/PlayerPhotoPicker.vue';
import ExtremeWheelGame, { type WheelState } from '@/components/ExtremeWheelGame.vue';
import RoyalBaccalaureateGame, { type BaccalaureateMetadata } from '@/components/RoyalBaccalaureateGame.vue';
import RoyalPyramidGame, { type PyramidMetadata } from '@/components/RoyalPyramidGame.vue';
import RpsDuelGame, { type RpsPlayer, type RpsReveal } from '@/components/RpsDuelGame.vue';
import RoyalDuelGame, { type RoyalDuelPlayer, type RoyalDuelReveal } from '@/components/RoyalDuelGame.vue';
import RoyalNumberGame, { type RoyalNumberPlayer, type RoyalNumberReveal } from '@/components/RoyalNumberGame.vue';
import RoyalCoinFlipGame, { type RoyalCoinPlayer, type RoyalCoinReveal } from '@/components/RoyalCoinFlipGame.vue';
import ColorWarGame, { type ColorWarTeam } from '@/components/ColorWarGame.vue';
import RoyalSecretCodeGame, { type SecretCodeState, type SecretImage, type SecretProgress } from '@/components/RoyalSecretCodeGame.vue';
import LettersInFolieGame, { type WordScrambleMetadata, type WordScrambleState } from '@/components/LettersInFolieGame.vue';
import CountWordsRoyalGame, { type CountWordsMetadata, type CountWordsResult } from '@/components/CountWordsRoyalGame.vue';
import MysteryTimerGame, { type MysteryTimerMetadata, type MysteryTimerResult } from '@/components/MysteryTimerGame.vue';
import RoyalPuzzleGame, { type RoyalPuzzleMetadata, type RoyalPuzzleResult } from '@/components/RoyalPuzzleGame.vue';
import ClickRoyalGame, { type ClickRoyalMetadata, type ClickRoyalResult } from '@/components/ClickRoyalGame.vue';
import MysteryImagesGame, { type MysteryImagesMetadata, type MysteryImagesState } from '@/components/MysteryImagesGame.vue';
import RoyalReflexGame, { type RoyalReflexState } from '@/components/RoyalReflexGame.vue';
import RoyalSequenceGame, { type RoyalSequenceState, type SequenceConfig } from '@/components/RoyalSequenceGame.vue';
import RoyalMinefieldGame, { type RoyalMinefieldState } from '@/components/RoyalMinefieldGame.vue';
import TeamAvatar from '@/components/TeamAvatar.vue';
import TransferEffect, { type TransferKind } from '@/components/TransferEffect.vue';
import AnimatedNumber from '@/components/AnimatedNumber.vue';
import LiquidationVictory, { type LiquidationOutcome } from '@/components/LiquidationVictory.vue';
import StoreCapture, { type StoreCaptureEvent, type StoreGain } from '@/components/StoreCapture.vue';
import BidReveal from '@/components/BidReveal.vue';
import CardSignature from '@/components/CardSignature.vue';
import FinalCeremony, { type PodiumTeam } from '@/components/FinalCeremony.vue';
import LiveScoreboard from '@/components/LiveScoreboard.vue';
import PhaseCurtain from '@/components/PhaseCurtain.vue';
import DuelIntro, { type DuelSide } from '@/components/DuelIntro.vue';
import PowerCinematic from '@/components/PowerCinematic.vue';
import GameSettingsPanel, { type EditableSettings } from '@/components/GameSettingsPanel.vue';
import TeamRosterManager from '@/components/TeamRosterManager.vue';
import PhoneJolt, { type Jolt, type JoltKind } from '@/components/PhoneJolt.vue';
import PointsToast from '@/components/PointsToast.vue';
import { SIGNATURES, signatureOf } from '@/lib/cardSignatures';
import { confettiBurst, fireworks } from '@/lib/effects';
import { preloadLottie } from '@/lib/lottie';

type Team = {
    id: number;
    name: string;
    display_name?: string;
    color: string;
    avatar?: string | null;
    points: number | null;
    status?: string;
    withdrawn?: boolean;
    is_immune?: boolean;
    stores_count?: number;
};
// Players mode: a player of a liquidation duel, with the points they brought to their team in the round.
type DuelPlayer = { id: number; nickname: string; avatar: string | null; team_id: number; round_points: number };
type MallStore = { id: number; name: string; category: string; owner: { id: number; name: string; color: string } | null };
type MiniGame = {
    id: number;
    status: 'briefing' | 'active' | 'completed';
    type: {
        slug: string;
        name: string;
        input_type: 'choice' | 'number' | 'text';
        mechanic: string;
        instructions: string;
        cover_image: string | null;
    };
    position: number;
    question_count: number;
    question: {
        id: number;
        prompt: string;
        options: string[] | null;
        metadata?:
            | ({
                  image?: string;
                  min?: number;
                  max?: number;
                  seconds?: number;
                  images?: SecretImage[];
                  segments?: (number | '*2' | '/2')[];
              } & LogicPuzzleMetadata &
                  PyramidMetadata &
                  BaccalaureateMetadata &
                  WordScrambleMetadata &
                  CountWordsMetadata &
                  MysteryTimerMetadata &
                  RoyalPuzzleMetadata &
                  ClickRoyalMetadata)
            | null;
    } | null;
    answer_count: number;
    participant_count: number;
    all_answered: boolean;
    has_answered: boolean;
    own_answer?: string | null;
    wheel?: WheelState | null;
    pyramid_feedback?: Record<string, boolean> | null;
    ready_count: number;
    is_ready: boolean;
    memory?: MemoryGameState | null;
    memory_leaderboard?: {
        participant: { id: number; nickname: string; avatar: string | null };
        matched_pairs: number;
        error_count: number;
        duration_ms: number | null;
        completed: boolean;
    }[];
    word?: WordScrambleState | null;
    rps?: { players: RpsPlayer[]; scores: Record<number, number>; reveal: RpsReveal[] } | null;
    royal_duel?: {
        players: RoyalDuelPlayer[];
        scores: Record<number, number>;
        submitted_participant_ids: number[];
        reveal: RoyalDuelReveal[];
        inventory: Record<number, Record<'Roi' | 'Citoyen' | 'Esclave', number>>;
        game: number;
        games: number;
        confrontation: number;
    } | null;
    royal_number?: {
        players: RoyalNumberPlayer[];
        participant_scores: Record<number, number>;
        eligible: boolean;
        eligible_participant_ids: number[];
        submitted_participant_ids: number[];
        sudden_death: boolean;
        target: number | null;
        reveal: RoyalNumberReveal[];
    } | null;
    royal_coin_flip?: {
        players: RoyalCoinPlayer[];
        scores: Record<number, number>;
        submitted_participant_ids: number[];
        sudden_death: boolean;
        result: 'Pile' | 'Face' | null;
        reveal: RoyalCoinReveal[];
    } | null;
    color_war?: {
        assignments: { red: number[]; blue: number[] };
        teams: ColorWarTeam[];
        red_clicks: number;
        blue_clicks: number;
        personal_clicks: number;
        viewer_color: 'red' | 'blue' | null;
        duration_seconds: number;
    } | null;
    royal_secret_code?: { own: SecretCodeState | null; progress: SecretProgress[] } | null;
    mystery_images?: MysteryImagesState | null;
    royal_reflex?: RoyalReflexState | null;
    royal_sequence?: RoyalSequenceState | null;
    royal_minefield?: RoyalMinefieldState | null;
    presented_at?: string | null;
    count_words?: { correct_count: number | null; results: CountWordsResult[] } | null;
    mystery_timer?: { target_ms: number; countdown_seconds: number; results: MysteryTimerResult[] } | null;
    royal_puzzle?: { results: RoyalPuzzleResult[] } | null;
    click_royal?: { eligible: boolean; eligible_team_ids: number[]; results: ClickRoyalResult[] } | null;
};
type Ranking = {
    id: number;
    team_id: number;
    score: number;
    correct_answers: number;
    error_count: number;
    response_time_ms: number;
    moves_count: number;
    tie_break_score: number;
    team: Team;
};
type PhaseData = {
    bid_count?: number;
    eligible_team_count?: number;
    own_bid?: number | null;
    can_bid?: boolean;
    auction_result?: {
        winner: Team | null;
        amount: number;
        bids?: { team: { id: number; name: string; color: string }; amount: number }[];
        advantage: { key: string; name: string; description: string } | null;
        mini_game_type: { slug: string; name: string };
    } | null;
    mini_game?: MiniGame;
    ranking?: Ranking[];
    // Players mode: every player's rank and points in the round, and each team's total.
    players?: {
        entries: {
            participant_id: number;
            nickname: string;
            avatar: string | null;
            team: Team;
            position: number | null;
            points: number;
            cancelled: boolean;
        }[];
        teams: { team: Team; points: number }[];
    } | null;
    mini_game_name?: string;
    mini_game_slug?: string;
    auction_advantage?: {
        key: string;
        name: string;
        description: string;
        team_id: number;
        team: { id: number; name: string; color: string };
    } | null;
    secret_code_reveal?: { images: SecretImage[]; order: string[] } | null;
    distribution?: {
        id: number;
        status: string;
        type: {
            slug: string;
            name: string;
            input_type: 'choice' | 'number' | 'text';
            mechanic: string;
            instructions: string;
            cover_image: string | null;
        } | null;
        winner: Team;
        immune_store_id: number | null;
        can_distribute: boolean;
        allocations: {
            id: number;
            store_id: number;
            recipient_team_id: number | null;
            store: { id: number; name: string; category: string };
            recipient: Team | null;
        }[];
    } | null;
    liquidation?: {
        id: number;
        status: string;
        type?: {
            slug: string;
            name: string;
            input_type: 'choice' | 'number' | 'text';
            mechanic: string;
            instructions: string;
            cover_image: string | null;
        } | null;
        selector: Team;
        first_team: Team | null;
        second_team: Team | null;
        winner: Team | null;
        loser: Team | null;
        first_score: number;
        second_score: number;
        first_response_time_ms: number;
        second_response_time_ms: number;
        position: number;
        question_count: number;
        question: { id: number; prompt: string; options: string[] | null } | null;
        answer_count: number;
        participant_count: number;
        has_answered: boolean;
        is_duelist: boolean;
        can_play: boolean;
        duel_mode?: string | null;
        rps_players?: RpsPlayer[];
        rps_reveal?: RpsReveal[];
        transfer?: { points: number; stores: number; outcome: LiquidationOutcome; player?: { id: number; nickname: string } | null } | null;
        // Players mode: the two players of the duel, and the players who may be designated.
        players_mode?: boolean;
        first_player?: DuelPlayer | null;
        second_player?: DuelPlayer | null;
        eligible_players?: DuelPlayer[];
        standings?: {
            position: number;
            id: number;
            name: string;
            color: string;
            avatar: string | null;
            points: number;
            stores_count: number;
            status: string;
            is_immune: boolean;
        }[];
        color_war?: {
            assignments: { red: number[]; blue: number[] };
            teams: ColorWarTeam[];
            red_clicks: number;
            blue_clicks: number;
            personal_clicks: number;
            viewer_color: 'red' | 'blue' | null;
            presented_at: string | null;
        } | null;
        can_choose: boolean;
        eligible_teams: Team[];
    };
    shop?: {
        visit_status: string | null;
        selection_order: number | null;
        can_shop: boolean;
        visible_cards: PowerCard[];
        mystery_available: boolean;
        mystery_price: number;
        inventory_count: number;
        inventory_limit: number;
    };
    revenge?: {
        recipient: Team;
        reward_type: string;
        reward_payload: { card_name?: string };
        tie_break: { candidate_team_ids: number[]; nonce: string; selected_index: number } | null;
    } | null;
    surprise?: {
        id: number;
        status: 'voting' | 'ready_to_open' | 'resolved';
        threshold: number;
        vote_count: number;
        eligible_team_count: number;
        own_vote_team_id: number | null;
        can_vote: boolean;
        recipient: Team | null;
        can_open: boolean;
        reward_type: string | null;
        reward_payload: { amount?: number; card_name?: string; store_name?: string } | null;
        tie_break: { candidate_team_ids: number[]; nonce: string; selected_index: number } | null;
    } | null;
};
type CardDefinition = {
    key: string;
    name: string;
    description: string;
    activation_windows?: string[];
    target_mode?: string;
    hostile?: boolean;
    counter_card?: boolean;
};
type PowerCard = { id: number; status?: string; price: number; definition: CardDefinition; can_activate?: boolean; windows_label?: string };
type SpyReport = { activation_id: number; team: string; points: number; stores_count: number; cards: { id: number; name: string }[] };
type CardAnnouncement = {
    id: number;
    card: string;
    card_key?: string;
    description: string;
    hostile: boolean;
    source: string;
    targets: string[];
    status: 'pending_reaction' | 'resolved';
    reaction_deadline_at: string | null;
    result: string | null;
    failed: boolean;
    visible_until: string;
    report?: SpyReport | null;
    source_team?: { id?: number; avatar: string | null; color: string | null };
    target_teams?: { id?: number; name: string; avatar: string | null; color: string | null }[];
    transfer?: {
        kind: TransferKind;
        from: { name: string; avatar: string | null; color: string | null };
        to: { name: string; avatar: string | null; color: string | null };
        amount?: string | null;
    } | null;
};
type RecentActivation = { id: number; card: string; source: string; targets: string[]; result: string; failed: boolean };
type PendingCard = {
    id: number;
    source_team: Team;
    definition: CardDefinition;
    target_team_ids: number[];
    reaction_deadline_at: string;
    has_reacted: boolean;
    can_refuse: boolean;
};

const props = defineProps<{
    game: {
        code: string;
        name: string;
        status: string;
        current_round: number;
        landscape: string;
        ambiance: Ambiance;
        rules?: {
            liquidation_mode: 'elimination' | 'bankruptcy';
            stores_to_win: number | null;
            game_mode?: 'stores' | 'players';
            round_limit?: number | null;
        };
        settings?: EditableSettings | null;
        is_final?: boolean;
        finalists?: { id: number; name: string; color: string; avatar: string | null }[];
        current_phase: { value: string; label: string } | null;
        state_version: number;
        phase_deadline_at: string | null;
        teams: Team[];
        winner: Team | null;
    };
    viewer: {
        is_staff: boolean;
        can_switch_view?: boolean;
        participant_id: number | null;
        nickname: string | null;
        avatar?: string | null;
        team_id: number | null;
        is_captain: boolean;
    };
    phase_data: PhaseData;
    phase_guide: { title: string; description: string; action_required: boolean } | null;
    cards: {
        inventory: PowerCard[];
        targets: Team[];
        stores: { id: number; name: string; owner_team_id: number }[];
        pending_activations: PendingCard[];
        recent_activations?: RecentActivation[];
        announcement?: CardAnnouncement | null;
        latest_reveal: SpyReport | null;
    };
    mall: { stores: MallStore[] };
    finale: null | {
        rounds: number;
        liquidations: { round: number; winner: Team; loser: Team; score: [number, number] }[];
        ranking: { position: number; id: number; name: string; color: string; points: number; stores_count: number; status: string }[];
        distinctions: {
            fortune: { id: number; name: string; color: string; points: number } | null;
            empire: { id: number; name: string; color: string; stores_count: number } | null;
        };
        recap?: Recap;
    };
}>();

const now = ref(Date.now());
const busy = ref(false);
const showMall = ref(false);
const { soundEnabled, toggleSound, cue, unlock, music, fanfare, ambience, sfx, setEffectsLevel, vibrate } = useGameExperience();
setEffectsLevel(props.viewer.is_staff ? 1 : 0.5);
// The illustrated animations, ready before the first cinematic.
if (props.viewer.is_staff) preloadLottie();
// Each round has its landscape, and each landscape its ambient sound (quieter on the phones).
watch(
    () => props.game.landscape,
    (landscape) => ambience((landscape ?? 'palace') as LandscapeKey, props.viewer.is_staff ? 0.45 : 0.18),
    { immediate: true },
);
/** The background music follows the moment of the game; the main screen plays it louder than the phones. */
const musicTheme = computed<MusicTheme | null>(() => {
    if (props.game.status !== 'in_progress') return null;
    if (props.game.is_final) return 'final';
    const phase = props.game.current_phase?.value ?? '';
    if (['auction', 'advantage_reveal'].includes(phase)) return 'auction';
    if (phase === 'inauguration') return 'game';
    if (['power_shop', 'surprise_event'].includes(phase)) return 'shop';
    if (['liquidation', 'resolution', 'first_liquidation_selection', 'opponent_selection'].includes(phase)) return 'liquidation';
    return 'calm';
});
watch(musicTheme, (theme) => music(theme, props.viewer.is_staff ? 0.1 : 0.05), { immediate: true });
watch(
    () => props.game.status,
    (status, previous) => {
        if (status === 'completed' && previous && previous !== 'completed' && !props.viewer.is_staff) void fanfare();
    },
);
onBeforeUnmount(() => {
    music(null);
    ambience(null);
});
// Celebrations: fireworks for the victory, confetti for the moments a team wins something.
watch(
    () => props.game.status,
    (status, previous) => {
        if (status === 'completed' && previous && previous !== 'completed' && !props.viewer.is_staff) fireworks(8);
    },
);
watch(
    () => props.game.current_phase?.value,
    (phase, previous) => {
        if (!phase || phase === previous) return;
        if (phase === 'ranking' || phase === 'advantage_reveal') confettiBurst('small');
        if (phase === 'resolution') confettiBurst('large');
    },
);
watch(
    () => props.game.is_final,
    (isFinal, wasFinal) => {
        if (isFinal && !wasFinal) confettiBurst('large');
    },
);
watch(
    () => props.cards.announcement?.transfer?.kind,
    (kind, previous) => {
        if (kind && kind !== previous && kind !== 'shield') confettiBurst('small');
    },
);
const bidAmount = ref<number | null>(props.phase_data.own_bid ?? null);
const answer = ref<string | number>(props.phase_data.mini_game?.own_answer ?? '');
const actionError = ref('');
/** The player's photo panel, open from the header during the game. */
const showPhoto = ref(false);
const showAmbiance = ref(false);
// The organiser's console: the rules and the teams can change while the game is played.
const showSettings = ref(false);
const rosterTeams = computed(() =>
    props.game.teams.map((team) => ({ id: team.id, name: teamLabel(team), color: team.color, status: team.status, withdrawn: team.withdrawn })),
);
const selectedTeamId = ref<number | null>(null);
const selectedPlayerId = ref<number | null>(null);
// Players mode: no mall, a fixed number of rounds, and players designated one by one for the liquidation.
const playersMode = computed(() => props.game.rules?.game_mode === 'players');
const teamOf = (teamId: number) => props.game.teams.find((team) => team.id === teamId);
/** The player of a duel who plays for this team. */
const duelistOf = (teamId: number | undefined) => {
    const liquidation = props.phase_data.liquidation;
    if (!liquidation || !teamId) return null;
    return liquidation.first_player?.team_id === teamId
        ? liquidation.first_player
        : liquidation.second_player?.team_id === teamId
          ? liquidation.second_player
          : null;
};
const immuneStoreId = ref<number | null>(props.phase_data.distribution?.immune_store_id ?? null);
const activeTeamIds = computed(() => props.game.teams.filter((team) => team.status === 'active').map((team) => team.id));
/** One store per team (the winner included), unless the lot has more stores than there are teams in play. */
const storesPerTeam = computed(() =>
    Math.max(1, Math.ceil((props.phase_data.distribution?.allocations.length ?? 0) / Math.max(1, activeTeamIds.value.length))),
);
/** By default, the winner keeps the first store and each other store goes to a different team. */
const defaultDistribution = () => {
    const recipients = [
        ...new Set(
            [props.viewer.team_id, ...activeTeamIds.value].filter((id): id is number => typeof id === 'number' && activeTeamIds.value.includes(id)),
        ),
    ];
    return Object.fromEntries(
        (props.phase_data.distribution?.allocations ?? []).map((item, index) => [
            item.store_id,
            item.recipient_team_id ?? recipients[index % Math.max(1, recipients.length)] ?? 0,
        ]),
    );
};
const distributionTeams = ref<Record<number, number>>(defaultDistribution());
const distributionError = ref('');
const distributionCount = (teamId: number) => Object.values(distributionTeams.value).filter((id) => id === teamId).length;
const distributionIsValid = computed(() => activeTeamIds.value.every((teamId) => distributionCount(teamId) <= storesPerTeam.value));
const activeCardId = ref<number | null>(null);
const cardTargetTeams = ref<number[]>([]);
const cardTargetStores = ref<number[]>([]);
const cardError = ref('');
/** The power card announcement stays on screen during the reaction window and a few seconds after the result. */
const dismissedAnnouncement = ref('');
const page = usePage();
const conflictMessage = ref('');
watch(
    () => (page.props.errors as Record<string, string> | undefined)?.conflict,
    (message) => {
        if (!message) return;
        conflictMessage.value = message;
        window.setTimeout(() => (conflictMessage.value = ''), 6000);
    },
);
const announcementKey = (announcement: CardAnnouncement) => `${announcement.id}-${announcement.status}`;
const cardAnnouncement = computed(() => {
    const announcement = props.cards.announcement;
    return announcement && new Date(announcement.visible_until).getTime() > now.value && dismissedAnnouncement.value !== announcementKey(announcement)
        ? announcement
        : null;
});
const announcementSeconds = computed(() =>
    cardAnnouncement.value?.reaction_deadline_at
        ? Math.max(0, Math.ceil((new Date(cardAnnouncement.value.reaction_deadline_at).getTime() - now.value) / 1000))
        : 0,
);
/** How many teams and stores a card needs before it can be confirmed. */
const cardTargetNeeds = (card: PowerCard) =>
    ({
        team: { teams: 1, stores: 0 },
        two_teams: { teams: 2, stores: 0 },
        team_store: { teams: 1, stores: 1 },
        two_stores: { teams: 0, stores: 2 },
    })[card.definition.target_mode ?? ''] ?? { teams: 0, stores: 0 };
const cardTargetsReady = (card: PowerCard) =>
    cardTargetTeams.value.length === cardTargetNeeds(card).teams && cardTargetStores.value.length === cardTargetNeeds(card).stores;
/** Stores a card may target: your own for a gift, the others' for a heist. */
const cardStores = (card: PowerCard) =>
    props.cards.stores.filter((storeItem) =>
        card.definition.target_mode === 'team_store'
            ? storeItem.owner_team_id === props.viewer.team_id
            : storeItem.owner_team_id !== props.viewer.team_id,
    );
const toggleCardPanel = (card: PowerCard) => {
    activeCardId.value = activeCardId.value === card.id ? null : card.id;
    cardTargetTeams.value = [];
    cardTargetStores.value = [];
    cardError.value = '';
};
const surpriseTargetId = ref<number | null>(props.phase_data.surprise?.own_vote_team_id ?? null);
const redAssignmentIds = ref<number[]>(props.phase_data.mini_game?.color_war?.assignments.red ?? []);
const colorDurationSeconds = ref(props.phase_data.mini_game?.color_war?.duration_seconds ?? 30);
const reflexConfig = ref({
    ...(props.phase_data.mini_game?.royal_reflex?.config ?? { rounds: 5, first_points: 100, second_points: 50, false_start_penalty: 100 }),
});
const teamAvatar = (team: { id: number } | null | undefined) =>
    team ? (props.game.teams.find((candidate) => candidate.id === team.id)?.avatar ?? null) : null;
const currentTeam = computed(() => props.game.teams.find((team) => team.id === props.viewer.team_id));
const teamLabel = (team: { id: number; name: string; display_name?: string } | null | undefined) =>
    team ? (props.game.teams.find((candidate) => candidate.id === team.id)?.display_name ?? team.display_name ?? team.name) : '—';
/** The ranking bonus shown next to a team, with the Royal bonus advantage of the auction winner. */
const rankingBonus = (index: number, teamId: number) => {
    const bonus = [300, 200, 100][index] ?? 50;
    const advantage = props.phase_data.auction_advantage;
    return advantage?.key === 'royal_bonus' && advantage.team_id === teamId ? Math.round(bonus * 1.5) : bonus;
};
const remainingSeconds = computed(() =>
    props.game.phase_deadline_at ? Math.max(0, Math.ceil((new Date(props.game.phase_deadline_at).getTime() - now.value) / 1000)) : null,
);
const isQuestionPhase = computed(() => ['inauguration', 'liquidation'].includes(props.game.current_phase?.value ?? ''));
const questionExpired = computed(() => isQuestionPhase.value && remainingSeconds.value === 0);
const progress = computed(() => {
    const mini = props.phase_data.mini_game;
    return mini ? Math.round((mini.position / mini.question_count) * 100) : 0;
});

let clockTimer: ReturnType<typeof setInterval>;
let fallbackTimer: ReturnType<typeof setInterval>;
const key = () => crypto.randomUUID();
// Every prop follows the game: a card's window or the phase guide must never stay stale after a phase change.
const refresh = () => router.reload({ only: ['game', 'viewer', 'phase_data', 'phase_guide', 'cards', 'mall', 'finale'] });

watch(
    () => props.phase_data.mini_game?.royal_reflex?.config,
    (config) => {
        if (config && props.phase_data.mini_game?.status === 'briefing') reflexConfig.value = { ...config };
    },
);

watch(
    () => props.phase_data.mini_game?.color_war,
    (war) => {
        if (!war) return;
        redAssignmentIds.value = [...war.assignments.red];
        colorDurationSeconds.value = war.duration_seconds;
    },
);

const submitBid = () => {
    if (!bidAmount.value) return;
    busy.value = true;
    router.post(
        route('games.bid', { game: props.game.code }),
        { amount: bidAmount.value, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const submitAnswer = () => {
    const isBaccalaureate = props.phase_data.mini_game?.type.slug === 'royal_baccalaureate';
    const submission = answer.value === '' && isBaccalaureate ? '||||' : answer.value;
    if (submission === '' || questionExpired.value) return;
    actionError.value = '';
    busy.value = true;
    router.post(
        route('games.answer', { game: props.game.code }),
        { answer: submission, idempotency_key: key() },
        {
            preserveScroll: true,
            onError: (errors) => (actionError.value = errors.answer ?? "La réponse n'a pas pu être validée. Réessayez."),
            onFinish: () => (busy.value = false),
        },
    );
};

const continuePyramid = () => {
    busy.value = true;
    router.post(
        route('games.pyramid.continue', { game: props.game.code }),
        { expected_version: props.game.state_version, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const continueRps = (scope: 'inauguration' | 'liquidation') => {
    busy.value = true;
    router.post(
        route(scope === 'inauguration' ? 'games.rps.continue' : 'games.liquidation.rps.continue', { game: props.game.code }),
        { expected_version: props.game.state_version, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const continueRoyalDuel = () => {
    busy.value = true;
    router.post(
        route('games.royal-duel.continue', { game: props.game.code }),
        { expected_version: props.game.state_version, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

/** La Roue Extrême: the server draws the turn, the wheel then turns to it. */
const spinWheel = () => {
    actionError.value = '';
    busy.value = true;
    router.post(
        route('games.wheel.spin', { game: props.game.code }),
        { idempotency_key: key() },
        {
            preserveScroll: true,
            onError: (errors) => (actionError.value = errors.wheel ?? errors.answer ?? "La roue n'a pas pu tourner. Réessayez."),
            onFinish: () => (busy.value = false),
        },
    );
};

const submitRoyalChoice = (value: string | number) => {
    answer.value = value;
    submitAnswer();
};

const continueRoyalChance = (gameType: 'royal-number' | 'royal-coin-flip') => {
    busy.value = true;
    router.post(
        route(`games.${gameType}.continue`, { game: props.game.code }),
        { expected_version: props.game.state_version, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const submitColorClicks = (count: number) => {
    router.post(
        route('games.color-war.click', { game: props.game.code }),
        { count, idempotency_key: key() },
        { preserveScroll: true, preserveState: true, only: ['game', 'phase_data'] },
    );
};

const saveColorAssignments = () => {
    busy.value = true;
    router.post(
        route('games.color-war.assign', { game: props.game.code }),
        { red_team_ids: redAssignmentIds.value, duration_seconds: colorDurationSeconds.value, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const submitMysteryGuess = (guess: string) => {
    actionError.value = '';
    busy.value = true;
    router.post(
        route('games.mystery-images.guess', { game: props.game.code }),
        { guess, idempotency_key: key() },
        {
            preserveScroll: true,
            onError: (errors) => (actionError.value = errors.mystery_images ?? 'La réponse n’a pas pu être validée.'),
            onFinish: () => (busy.value = false),
        },
    );
};

const pressReflex = (payload: { early: boolean; reaction_ms: number | null }) => {
    actionError.value = '';
    router.post(
        route('games.royal-reflex.press', { game: props.game.code }),
        { ...payload, idempotency_key: key() },
        {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => (actionError.value = errors.reflex ?? 'Le clic n’a pas pu être enregistré.'),
        },
    );
};

const saveReflexConfig = () => {
    busy.value = true;
    router.post(route('games.royal-reflex.configure', { game: props.game.code }), reflexConfig.value, {
        preserveScroll: true,
        onError: (errors) => (actionError.value = errors.rounds ?? 'La configuration n’a pas pu être enregistrée.'),
        onFinish: () => (busy.value = false),
    });
};

const defaultSequenceConfig = (): SequenceConfig => ({
    mode: 'progressive',
    rounds: [
        { length: 5, display_ms: 2000, answer_seconds: 30 },
        { length: 7, display_ms: 1500, answer_seconds: 40 },
        { length: 10, display_ms: 1000, answer_seconds: 50 },
    ],
});
const sequenceConfig = ref<SequenceConfig>(JSON.parse(JSON.stringify(props.phase_data.mini_game?.royal_sequence?.config ?? defaultSequenceConfig())));
const minefieldValues = ref((props.phase_data.mini_game?.royal_minefield?.config?.values ?? [50, 100, 150, 200, 250, 300, 500]).join(', '));
const minefieldTurnSeconds = ref(props.phase_data.mini_game?.royal_minefield?.config?.turn_seconds ?? 20);
const minefieldOrder = ref<number[]>([...(props.phase_data.mini_game?.royal_minefield?.config?.order ?? [])]);

watch(
    () => props.phase_data.mini_game?.royal_sequence?.config,
    (config) => {
        if (config && props.phase_data.mini_game?.status === 'briefing') sequenceConfig.value = JSON.parse(JSON.stringify(config));
    },
);
watch(
    () => props.phase_data.mini_game?.royal_minefield?.config,
    (config) => {
        if (!config || props.phase_data.mini_game?.status !== 'briefing') return;
        minefieldValues.value = config.values.join(', ');
        minefieldTurnSeconds.value = config.turn_seconds;
        minefieldOrder.value = [...config.order];
    },
);

const submitSequence = (sequence: string[]) => {
    actionError.value = '';
    busy.value = true;
    router.post(
        route('games.royal-sequence.submit', { game: props.game.code }),
        { sequence, idempotency_key: key() },
        {
            preserveScroll: true,
            onError: (errors) => (actionError.value = errors.sequence ?? 'La séquence n’a pas pu être validée.'),
            onFinish: () => (busy.value = false),
        },
    );
};

const saveSequenceConfig = () => {
    busy.value = true;
    router.post(route('games.royal-sequence.configure', { game: props.game.code }), sequenceConfig.value, {
        preserveScroll: true,
        onError: () => (actionError.value = 'Vérifiez les réglages : 3 à 12 éléments, 500 à 3000 ms, 15 à 120 s.'),
        onFinish: () => (busy.value = false),
    });
};

const pickMinefieldCell = (cell: number) => {
    actionError.value = '';
    router.post(
        route('games.royal-minefield.pick', { game: props.game.code }),
        { cell, idempotency_key: key() },
        {
            preserveScroll: true,
            onError: (errors) => (actionError.value = errors.minefield ?? 'La case n’a pas pu être ouverte.'),
        },
    );
};

const moveMinefieldTeam = (index: number, direction: -1 | 1) => {
    const order = [...minefieldOrder.value];
    const target = index + direction;
    if (target < 0 || target >= order.length) return;
    [order[index], order[target]] = [order[target], order[index]];
    minefieldOrder.value = order;
};

const saveMinefieldConfig = () => {
    busy.value = true;
    const values = minefieldValues.value
        .split(/[,; ]+/)
        .map((value) => Number(value))
        .filter((value) => Number.isInteger(value) && value > 0);
    router.post(
        route('games.royal-minefield.configure', { game: props.game.code }),
        { values, turn_seconds: minefieldTurnSeconds.value, order: minefieldOrder.value },
        {
            preserveScroll: true,
            onError: (errors) => (actionError.value = errors.order ?? 'Valeurs : 1 à 10 nombres entre 10 et 1000 ; tour : 10 à 60 s.'),
            onFinish: () => (busy.value = false),
        },
    );
};

const submitSecretCode = (order: string[]) => {
    busy.value = true;
    router.post(
        route('games.royal-secret-code.attempt', { game: props.game.code }),
        { order, idempotency_key: key() },
        {
            preserveScroll: true,
            onError: (errors) => (actionError.value = errors.secret_code ?? 'Cette combinaison ne peut pas être validée.'),
            onFinish: () => (busy.value = false),
        },
    );
};

const continueRevealGame = (gameType: 'count-words' | 'mystery-timer' | 'royal-puzzle' | 'click-royal') => {
    busy.value = true;
    router.post(
        route(`games.${gameType}.continue`, { game: props.game.code }),
        { expected_version: props.game.state_version, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const finishRoyalPuzzle = (actions: number[][]) => {
    busy.value = true;
    router.post(
        route('games.royal-puzzle.finish', { game: props.game.code }),
        { actions, idempotency_key: key() },
        {
            preserveScroll: true,
            onError: (errors) => (actionError.value = errors.puzzle ?? 'Le puzzle n’a pas pu être enregistré.'),
            onFinish: () => (busy.value = false),
        },
    );
};

const finishClickRoyal = (clicks: number[]) => {
    busy.value = true;
    router.post(
        route('games.click-royal.finish', { game: props.game.code }),
        { clicks, idempotency_key: key() },
        {
            preserveScroll: true,
            onError: (errors) => (actionError.value = errors.clicks ?? 'La performance n’a pas pu être enregistrée.'),
            onFinish: () => (busy.value = false),
        },
    );
};

const stopMysteryTimer = () => {
    busy.value = true;
    router.post(
        route('games.mystery-timer.stop', { game: props.game.code }),
        { idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const toggleMiniGameReady = () => {
    busy.value = true;
    router.post(route('games.mini-game.ready', { game: props.game.code }), {}, { preserveScroll: true, onFinish: () => (busy.value = false) });
};

const launchMiniGame = () => {
    busy.value = true;
    router.post(
        route('games.mini-game.launch', { game: props.game.code }),
        { expected_version: props.game.state_version, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const submitDistribution = () => {
    const distribution = props.phase_data.distribution;
    if (!distribution || !immuneStoreId.value) return;
    busy.value = true;
    router.post(
        route('games.distribution', { game: props.game.code }),
        {
            allocations: distribution.allocations.map((item) => ({ store_id: item.store_id, team_id: distributionTeams.value[item.store_id] })),
            immune_store_id: immuneStoreId.value,
            idempotency_key: key(),
        },
        {
            preserveScroll: true,
            onSuccess: () => (distributionError.value = ''),
            onError: (errors) =>
                (distributionError.value =
                    errors.allocations ?? errors.distribution ?? Object.values(errors)[0] ?? "La répartition n'a pas pu être validée."),
            onFinish: () => (busy.value = false),
        },
    );
};

const selectLiquidationPlayer = (kind: 'first' | 'opponent') => {
    if (!selectedPlayerId.value) return;
    busy.value = true;
    router.post(
        route(`games.liquidation.${kind}`, { game: props.game.code }),
        { participant_id: selectedPlayerId.value, idempotency_key: key() },
        { preserveScroll: true, onSuccess: () => (selectedPlayerId.value = null), onFinish: () => (busy.value = false) },
    );
};

const selectLiquidationTeam = (kind: 'first' | 'opponent') => {
    if (!selectedTeamId.value) return;
    busy.value = true;
    router.post(
        route(`games.liquidation.${kind}`, { game: props.game.code }),
        { team_id: selectedTeamId.value, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const submitLiquidationAnswer = () => {
    if (answer.value === '' || questionExpired.value) return;
    actionError.value = '';
    busy.value = true;
    router.post(
        route('games.liquidation.answer', { game: props.game.code }),
        { answer: answer.value, idempotency_key: key() },
        {
            preserveScroll: true,
            onError: (errors) => (actionError.value = errors.answer ?? "La réponse n'a pas pu être validée. Réessayez."),
            onFinish: () => (busy.value = false),
        },
    );
};

const buyCard = (cardInstanceId: number | null, mystery = false) => {
    busy.value = true;
    router.post(
        route('games.shop.purchase', { game: props.game.code }),
        { card_instance_id: cardInstanceId, mystery, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const skipShop = () => {
    busy.value = true;
    router.post(
        route('games.shop.skip', { game: props.game.code }),
        { idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const activateCard = (card: PowerCard) => {
    cardError.value = '';
    busy.value = true;
    router.post(
        route('games.cards.activate', { game: props.game.code }),
        { card_instance_id: card.id, target_team_ids: cardTargetTeams.value, target_store_ids: cardTargetStores.value, idempotency_key: key() },
        {
            preserveScroll: true,
            onSuccess: () => {
                activeCardId.value = null;
                cardTargetTeams.value = [];
                cardTargetStores.value = [];
                cardError.value = '';
            },
            onError: (errors) => (cardError.value = errors.card ?? errors.targets ?? Object.values(errors)[0] ?? "La carte n'a pas pu être activée."),
            onFinish: () => (busy.value = false),
        },
    );
};

const reactToCard = (
    activation: PendingCard,
    protectedTeamId: number,
    counterCardId: number | null,
    reactionType: 'cancel' | 'reflect' | 'refuse',
) => {
    busy.value = true;
    router.post(
        route('games.cards.react', { game: props.game.code, activation: activation.id }),
        { counter_card_instance_id: counterCardId, protected_team_id: protectedTeamId, reaction_type: reactionType, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const resolveCard = (activation: PendingCard) => {
    busy.value = true;
    router.post(
        route('games.cards.resolve', { game: props.game.code, activation: activation.id }),
        {},
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const submitSurpriseVote = () => {
    if (!surpriseTargetId.value) return;
    busy.value = true;
    router.post(
        route('games.surprise.vote', { game: props.game.code }),
        { target_team_id: surpriseTargetId.value, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const openDestinyGift = () => {
    void cue('mystery');
    busy.value = true;
    router.post(
        route('games.surprise.open', { game: props.game.code }),
        { idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

const rewardLabel = (type: string | null, payload: { amount?: number; card_name?: string; store_name?: string } | null) => {
    if (type === 'point_penalty') return `${Math.abs(payload?.amount ?? 0)} points perdus`;
    if (type === 'power_card') return `Carte offerte : ${payload?.card_name}`;
    if (type === 'neutral_store') return `Boutique offerte : ${payload?.store_name}`;
    return 'Aucune récompense disponible';
};

const control = (action: 'pause' | 'resume' | 'cancel' | 'advance' | 'restart') => {
    if (
        action === 'restart' &&
        !window.confirm(
            'Relancer la partie depuis le début ? Les scores sont effacés et tous les joueurs (ordinateurs compris) repartent dans un nouveau salon.',
        )
    ) {
        return;
    }
    busy.value = true;
    router.post(
        route(`games.${action}`, { game: props.game.code }),
        { expected_version: props.game.state_version, idempotency_key: key() },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
};

// A new power card is announced with a sound.
watch(
    () => props.cards.announcement?.id,
    (id, previous) => {
        if (id && id !== previous) cue('mystery');
    },
);

watch(
    () => props.phase_data.mini_game?.position,
    () => {
        answer.value = props.phase_data.mini_game?.own_answer ?? '';
        actionError.value = '';
    },
);

watch(
    () => props.game.current_phase?.value,
    (phase, previous) => {
        if (!previous || phase === previous) return;
        void cue(['liquidation', 'resolution'].includes(phase ?? '') ? 'warning' : phase === 'surprise_event' ? 'mystery' : 'phase');
    },
);

watch(
    () => props.game.status,
    (status, previous) => {
        if (status === 'completed' && previous !== 'completed') void cue('victory');
    },
);

watch(
    () => props.phase_data.liquidation?.position,
    () => {
        answer.value = '';
        actionError.value = '';
    },
);

// The teams' characters: a lasting mood (eliminated, winner) and passing moments (cards, victories, emotes).
const { play: playMood, moodOf, stop: stopMoods } = useCharacterMoods();
const lastingMood = (team: Team): CharacterMood => {
    if (team.status === 'eliminated') return 'eliminated';
    // The end: only the winner celebrates.
    if (props.game.status === 'completed') return team.id === props.game.winner?.id ? 'happy' : 'sad';
    return 'idle';
};
const stageCharacters = computed<StageCharacter[]>(() =>
    props.game.teams.map((team) => {
        const moment = moodOf(team.id, lastingMood(team));
        return {
            id: team.id,
            name: teamLabel(team),
            avatar: teamAvatar(team),
            color: team.color,
            mood: moment.mood,
            emote: moment.emote,
            moodKey: moment.key,
        };
    }),
);
const ownCharacter = computed(() => stageCharacters.value.find((character) => character.id === props.viewer.team_id) ?? null);
watch(
    () => (props.cards.announcement ? `${props.cards.announcement.id}-${props.cards.announcement.status}` : null),
    (key, previous) => {
        const announcement = props.cards.announcement;
        if (!key || key === previous || !announcement) return;
        const targets = (announcement.target_teams ?? []).map((team) => team.id);
        if (announcement.status === 'pending_reaction') {
            playMood(announcement.source_team?.id, 'attack', 1600);
            targets.forEach((id) => playMood(id, 'think', 6000));
            return;
        }
        if (announcement.failed) {
            playMood(announcement.source_team?.id, 'sad', 3000);
            return;
        }
        const blocked = announcement.transfer?.kind === 'shield';
        playMood(announcement.source_team?.id, blocked ? 'sad' : 'attack', blocked ? 3000 : 1600);
        setTimeout(() => targets.forEach((id) => playMood(id, blocked ? 'shield' : 'hit', 2400)), blocked ? 0 : 500);
    },
);
watch(
    () => `${props.game.current_round}-${props.game.current_phase?.value}`,
    (key, previous) => {
        if (!previous || key === previous) return;
        const phase = props.game.current_phase?.value;
        const ranking = props.phase_data.ranking;
        if (phase === 'ranking' && ranking?.length) {
            playMood(ranking[0].team_id, 'happy', 6000);
            if (ranking.length > 1) playMood(ranking[ranking.length - 1].team_id, 'sad', 5000);
        }
        if (phase === 'advantage_reveal') playMood(props.phase_data.auction_result?.winner?.id, 'cheer', 5000);
        if (phase === 'resolution') playMood(props.phase_data.liquidation?.winner?.id, 'happy', 6000);
    },
);
/*
 * Animations of the main screen and the phones (lots A, B and C). Each lasts three seconds at most and never
 * blocks the game; the big ones play on the main screen only, the phones get a short message and a vibration.
 */
// The curtain between two phases: "Manche 2 · Enchères".
const curtain = ref<{ title: string; subtitle: string } | null>(null);
let curtainTimer = 0;
watch(
    () => (props.game.status === 'in_progress' ? `${props.game.current_round}-${props.game.current_phase?.value}` : null),
    (key, previous) => {
        if (!key || !previous || key === previous || !props.viewer.is_staff) return;
        curtain.value = {
            title: props.game.is_final ? 'Manche finale' : `Manche ${props.game.current_round}`,
            subtitle: props.game.current_phase?.label ?? '',
        };
        void sfx('whoosh');
        clearTimeout(curtainTimer);
        curtainTimer = window.setTimeout(() => (curtain.value = null), 2000);
    },
);
// The last ten seconds: the timer pulses red and ticks; the phones that must act vibrate at 3, 2, 1.
const timerTense = computed(() => remainingSeconds.value !== null && remainingSeconds.value > 0 && remainingSeconds.value <= 10);
watch(remainingSeconds, (seconds, previous) => {
    if (seconds === null || seconds === previous || seconds <= 0 || seconds > 10 || props.game.status !== 'in_progress') return;
    const mustAct = !props.viewer.is_staff && (props.phase_guide?.action_required ?? false);
    if (props.viewer.is_staff || mustAct) void sfx('tick');
    if (mustAct && seconds <= 3) vibrate(90);
});
// On the phone: what happens to the player's team shakes, glows or flashes the screen (see PhoneJolt).
const jolt = ref<Jolt | null>(null);
let nextJolt = 0;
const joltPhone = (kind: JoltKind) => {
    if (!props.viewer.is_staff) jolt.value = { id: ++nextJolt, kind };
};
// On the phone: "Votre équipe gagne +300", with a vibration.
const pointsDelta = ref<number | null>(null);
let pointsTimer = 0;
watch(
    () => currentTeam.value?.points,
    (points, previous) => {
        if (props.viewer.is_staff || points === null || points === undefined || previous === null || previous === undefined || points === previous)
            return;
        pointsDelta.value = points - previous;
        vibrate(points > previous ? [60, 40, 60] : [220, 60, 120]);
        void sfx(points > previous ? 'coins' : 'hit');
        joltPhone(points > previous ? 'gain' : 'hurt');
        clearTimeout(pointsTimer);
        pointsTimer = window.setTimeout(() => (pointsDelta.value = null), 2600);
    },
);
// The live ranking of the main screen: a short sound when a team overtakes another.
const scoreboardTeams = computed(() => props.game.teams.map((team) => ({ ...team, name: teamLabel(team), avatar: teamAvatar(team) })));
const onOvertake = (teamId: number) => {
    void sfx('pop');
    playMood(teamId, 'cheer', 2000);
};
// The card's signature sound when it is played.
watch(
    () => (props.cards.announcement?.status === 'pending_reaction' || !props.cards.announcement ? props.cards.announcement?.id : null),
    (id, previous) => {
        if (id && id !== previous && props.viewer.is_staff) void sfx(SIGNATURES[signatureOf(props.cards.announcement?.card_key)].sfx);
    },
);
// The auction bids, from the lowest to the highest, with a drum roll.
const revealedBids = computed(() =>
    (props.phase_data.auction_result?.bids ?? []).map((bid) => ({
        id: bid.team.id,
        name: teamLabel(bid.team),
        color: bid.team.color,
        avatar: teamAvatar(bid.team),
        amount: bid.amount,
    })),
);
const onBidsRevealed = () => {
    void sfx('reveal');
    const winner = props.phase_data.auction_result?.winner;
    if (winner && props.viewer.is_staff) confettiBurst('small', [winner.color, '#fde68a', '#ffffff']);
};
// The ranking of a mini-game, revealed from the last to the first.
const rankingStep = computed(() => Math.min(0.45, 2.4 / Math.max(1, props.phase_data.ranking?.length ?? 1)));
watch(
    () => (props.game.current_phase?.value === 'ranking' ? `${props.game.current_round}` : null),
    (round, previous) => {
        if (!round || round === previous) return;
        void sfx('drumroll');
        window.setTimeout(() => void sfx('reveal'), Math.round(rankingStep.value * ((props.phase_data.ranking?.length ?? 1) - 1) * 1000) + 300);
    },
);
// The stores that change hands flip to their new owner's colour; the main screen opens the map to show it.
const flippedStores = ref<number[]>([]);
watch(
    () => props.mall.stores.map((store) => `${store.id}:${store.owner?.id ?? 0}`).join(','),
    (owners, previous) => {
        if (!previous) return;
        const before = Object.fromEntries(previous.split(',').map((item) => item.split(':')));
        const changed = props.mall.stores
            .filter((store) => store.id in before && before[store.id] !== String(store.owner?.id ?? 0))
            .map((store) => store.id);
        if (!changed.length) return;
        flippedStores.value = changed;
        if (props.viewer.is_staff) showMall.value = true;
        void sfx('flip');
        window.setTimeout(() => (flippedStores.value = []), 1400);
    },
);
// The end of the game on the main screen: dark screen, 3-2-1, the podium, confetti and fireworks in the winner's colours.
const showCeremony = ref(false);
watch(
    () => props.game.status,
    (status, previous) => {
        if (status === 'completed' && previous && previous !== 'completed' && props.viewer.is_staff) showCeremony.value = true;
    },
);
const podium = computed<PodiumTeam[]>(() =>
    (props.finale?.ranking ?? []).slice(0, 3).map((team) => ({
        id: team.id,
        name: teamLabel(team),
        color: team.color,
        avatar: teamAvatar(team),
        points: team.points,
        stores_count: team.stores_count,
    })),
);
const onPodium = () => {
    void fanfare();
    // The fireworks crackle for a few seconds.
    [1800, 3400, 5200].forEach((delay) => window.setTimeout(() => void sfx('firework'), delay));
    const colors = [podium.value[0]?.color ?? '#fbbf24', '#fde68a', '#ffffff'];
    confettiBurst('large', colors);
    fireworks(6, colors);
};
// The card popups: louder on the phones of the targeted team, with a bar that shows how long they stay.
const announcementTargetsMe = computed(
    () => !!props.viewer.team_id && !!cardAnnouncement.value?.target_teams?.some((target) => target.id === props.viewer.team_id),
);
const announcementLife = computed(() =>
    cardAnnouncement.value ? Math.max(0, Math.min(100, ((new Date(cardAnnouncement.value.visible_until).getTime() - now.value) / 25000) * 100)) : 0,
);
watch(
    () => (announcementTargetsMe.value && cardAnnouncement.value?.status === 'pending_reaction' ? cardAnnouncement.value.id : null),
    (id, previous) => {
        if (id && id !== previous && !props.viewer.is_staff) {
            vibrate([120, 60, 120, 60, 120]);
            joltPhone('target');
        }
    },
);
// On the targeted team's phones: the shield that blocks the attack.
watch(
    () => (announcementTargetsMe.value && cardAnnouncement.value?.status === 'resolved' ? cardAnnouncement.value : null),
    (announcement, previous) => {
        if (!announcement || announcement.id === previous?.id || props.viewer.is_staff || announcement.transfer?.kind !== 'shield') return;
        vibrate([40, 30, 40]);
        void sfx('shatter');
        joltPhone('shield');
    },
);
// A liquidation won, on the main screen: the duel's end, the loot, and what becomes of the loser.
const liquidationShow = ref<{
    winner: { name: string; color: string; avatar: string | null };
    loser: { name: string; color: string; avatar: string | null };
    points: number;
    stores: number;
    outcome: LiquidationOutcome;
} | null>(null);
watch(
    () => (props.game.current_phase?.value === 'resolution' ? props.phase_data.liquidation?.id : null),
    (id, previous) => {
        const liquidation = props.phase_data.liquidation;
        if (!id || id === previous || !props.viewer.is_staff || !liquidation?.winner || !liquidation.loser) return;
        const side = (team: { id: number; name: string; color: string }) => {
            const player = duelistOf(team.id);
            return player
                ? { name: player.nickname, color: team.color, avatar: player.avatar ?? teamAvatar(team) }
                : { name: teamLabel(team), color: team.color, avatar: teamAvatar(team) };
        };
        liquidationShow.value = {
            winner: side(liquidation.winner),
            loser: side(liquidation.loser),
            points: liquidation.transfer?.points ?? 0,
            stores: liquidation.transfer?.stores ?? 0,
            outcome: liquidation.transfer?.outcome ?? 'eliminated',
        };
    },
    { immediate: true },
);
// The start of a liquidation, on the main screen: the two teams face off and the stakes appear.
const duelIntro = ref<{ first: DuelSide; second: DuelSide; title: string; subtitle: string | null } | null>(null);
watch(
    () => (props.game.current_phase?.value === 'liquidation' ? props.phase_data.liquidation?.id : null),
    (id, previous) => {
        const liquidation = props.phase_data.liquidation;
        if (!id || id === previous || !props.viewer.is_staff || !liquidation?.first_team || !liquidation.second_team) return;
        const side = (team: Team): DuelSide => {
            const current = props.game.teams.find((item) => item.id === team.id) ?? team;
            // Players mode: two players face off, with the points of the round at stake.
            const player = duelistOf(team.id);
            if (player)
                return { name: player.nickname, color: current.color, avatar: player.avatar ?? teamAvatar(current), points: player.round_points };
            return {
                name: teamLabel(current),
                color: current.color,
                avatar: teamAvatar(current),
                points: current.points ?? undefined,
                stores: current.stores_count,
            };
        };
        duelIntro.value = {
            first: side(liquidation.first_team),
            second: side(liquidation.second_team),
            title: props.game.is_final ? 'Le duel final' : 'Le duel commence',
            subtitle: liquidation.type?.name ? `Épreuve : ${liquidation.type.name}` : null,
        };
    },
);
const onDuelBeat = (beat: 'land' | 'slam') => {
    if (beat === 'land') {
        void sfx('whoosh');
        return;
    }
    void sfx('gong');
    void sfx('boom');
};
const onLiquidationBeat = (beat: 'clash' | 'loot' | 'verdict') => {
    void sfx(({ clash: 'boom', loot: 'cash', verdict: 'crowd' } as const)[beat]);
    if (beat === 'loot') void sfx('coins');
    if (beat === 'verdict' && liquidationShow.value) confettiBurst('large', [liquidationShow.value.winner.color, '#fde68a', '#ffffff']);
};
// Stores that change hands: on the main screen, a cinematic per change (a distribution is grouped in one).
// Nothing once the game is over (the ceremony takes the screen), and not the loot of a liquidation (its duel shows it).
const captures = ref<StoreCaptureEvent[]>([]);
let nextCapture = 0;
watch(
    () => props.mall.stores.map((store) => `${store.id}:${store.owner?.id ?? 0}`).join(','),
    (owners, previous) => {
        if (!previous || !props.viewer.is_staff || props.game.status === 'completed') return;
        // Stores taken by a power card: its cinematic already shows them.
        if (cardAnnouncement.value?.status === 'resolved' && cardAnnouncement.value.transfer?.kind === 'stores') return;
        const before = new globalThis.Map(previous.split(',').map((item) => item.split(':') as [string, string]));
        const gained = new globalThis.Map<number, { stores: string[]; from: Set<string> }>();
        props.mall.stores.forEach((store) => {
            const was = before.get(String(store.id));
            if (!store.owner || was === undefined || was === String(store.owner.id)) return;
            const entry = gained.get(store.owner.id) ?? { stores: [], from: new Set<string>() };
            entry.stores.push(store.name);
            entry.from.add(was);
            gained.set(store.owner.id, entry);
        });
        const liquidationWinner = props.game.current_phase?.value === 'resolution' ? props.phase_data.liquidation?.winner?.id : null;
        const side = (team: Team) => ({ name: teamLabel(team), color: team.color, avatar: teamAvatar(team) });
        const gains: StoreGain[] = [];
        gained.forEach((entry, teamId) => {
            const team = props.game.teams.find((item) => item.id === teamId);
            if (!team || teamId === liquidationWinner) return;
            const fromId = entry.from.size === 1 ? Number([...entry.from][0]) : 0;
            const from = fromId ? props.game.teams.find((item) => item.id === fromId) : null;
            gains.push({
                team: side(team),
                from: from ? side(from) : null,
                stores: entry.stores,
                total: props.mall.stores.filter((store) => store.owner?.id === teamId).length,
            });
        });
        if (!gains.length) return;
        const target = props.game.rules?.liquidation_mode === 'bankruptcy' ? props.game.rules.stores_to_win : null;
        // Stores taken from another team get the duel layout, one by one; new stores play together.
        const taken = gains.filter((gain) => gain.from);
        const fresh = gains.filter((gain) => !gain.from);
        taken.forEach((gain) => captures.value.push({ id: ++nextCapture, gains: [gain], target }));
        if (fresh.length) captures.value.push({ id: ++nextCapture, gains: fresh, target });
    },
);
watch(
    () => props.game.status,
    (status) => {
        if (status === 'completed') captures.value = [];
    },
);
const onCaptureDone = () => captures.value.shift();
const onPowerBeat = (beat: 'hit' | 'blocked' | 'effect') => void sfx(({ hit: 'boom', blocked: 'shatter', effect: 'reveal' } as const)[beat]);
const onCrown = () => {
    void sfx('gong');
    void sfx('crowd');
};
// One cinematic at a time: a capture waits for the duel, the card and the ceremony to finish.
const shownCapture = computed(() =>
    liquidationShow.value || cardAnnouncement.value || duelIntro.value || showCeremony.value ? null : (captures.value[0] ?? null),
);
watch(
    () => shownCapture.value?.id,
    (id, previous) => {
        if (id && id !== previous) void sfx('flip');
    },
);
// On the phone: "Votre équipe gagne 2 boutiques".
const storesDelta = ref<number | null>(null);
let storesTimer = 0;
watch(
    () => currentTeam.value?.stores_count,
    (count, previous) => {
        if (props.viewer.is_staff || count === undefined || previous === undefined || count === previous) return;
        storesDelta.value = count - previous;
        vibrate(count > previous ? [80, 50, 80, 50, 160] : [300, 80, 300]);
        void sfx(count > previous ? 'cash' : 'boom');
        joltPhone(count > previous ? 'gain' : 'hurt');
        clearTimeout(storesTimer);
        storesTimer = window.setTimeout(() => (storesDelta.value = null), 2800);
    },
);
/** An emote sent by a player: their team's character plays it. */
const onEmote = (event: { team_id: number | null; emote: string }) => {
    playMood(event.team_id, 'emote', 2600, event.emote);
};

onMounted(() => {
    clockTimer = setInterval(() => (now.value = Date.now()), 1000);
    fallbackTimer = setInterval(refresh, 10000);
    echo?.channel(`games.${props.game.code}`).listen('.game.state.changed', refresh).listen('.player.emoted', onEmote);
    document.addEventListener('pointerdown', unlock, { once: true });
});

onBeforeUnmount(() => {
    clearInterval(clockTimer);
    clearInterval(fallbackTimer);
    stopMoods();
    clearTimeout(curtainTimer);
    clearTimeout(pointsTimer);
    clearTimeout(storesTimer);
    echo?.leave(`games.${props.game.code}`);
});
</script>

<template>
    <Head :title="`${game.name} · Arène`" />
    <main class="royal-shell min-h-screen px-4 py-5 text-white sm:px-6 lg:px-8">
        <LandscapeBackdrop :landscape="game.landscape" />
        <div class="relative z-[1] mx-auto max-w-6xl">
            <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
                <Link
                    :href="viewer.is_staff ? route('dashboard') : route('home')"
                    class="flex items-center gap-2 font-black tracking-wider text-amber-200"
                >
                    <Crown class="h-5 w-5" /> ROYAL SHOPPING ARENA
                </Link>
                <div class="flex flex-wrap items-center gap-3">
                    <Link
                        v-if="viewer.can_switch_view"
                        :href="`${route('games.play', { game: game.code })}?vue=${viewer.is_staff ? 'joueur' : 'organisateur'}`"
                        class="rounded-full border border-white/10 bg-white/5 px-3 py-2 text-sm font-bold text-violet-100/80 hover:border-amber-300/40 hover:text-amber-200"
                    >
                        {{ viewer.is_staff ? 'Jouer sur cet appareil' : 'Vue organisateur' }}
                    </Link>
                    <button
                        v-if="!viewer.is_staff && viewer.participant_id && game.status !== 'completed'"
                        type="button"
                        class="rounded-full border border-white/10 bg-white/5 px-3 py-2 text-sm font-bold text-violet-100/80 hover:border-amber-300/40 hover:text-amber-200"
                        :aria-expanded="showPhoto"
                        @click="showPhoto = !showPhoto"
                    >
                        Ma photo
                    </button>
                    <button
                        type="button"
                        class="grid h-11 w-11 place-items-center rounded-full border border-white/10 bg-white/5 text-violet-100/70 transition hover:border-amber-300/40 hover:text-amber-200"
                        :aria-label="soundEnabled ? 'Couper les sons' : 'Activer les sons'"
                        :aria-pressed="soundEnabled"
                        @click="toggleSound"
                    >
                        <Volume2 v-if="soundEnabled" class="h-5 w-5" />
                        <VolumeX v-else class="h-5 w-5" />
                    </button>
                    <span class="rounded-full border border-white/10 bg-white/5 px-3 py-2 text-sm text-violet-100/70"
                        ><template v-if="playersMode && game.is_final">Épreuve décisive</template
                        ><template v-else
                            >Manche {{ game.current_round
                            }}<template v-if="playersMode && game.rules?.round_limit"> / {{ game.rules.round_limit }}</template></template
                        ></span
                    >
                    <span
                        v-if="remainingSeconds !== null"
                        class="flex items-center gap-2 rounded-full border px-3 py-2 font-bold tabular-nums"
                        :class="
                            timerTense
                                ? 'timer-tense border-rose-300/60 bg-rose-500/20 text-rose-100'
                                : 'border-amber-300/20 bg-amber-300/10 text-amber-200'
                        "
                    >
                        <Timer class="h-4 w-4" /> {{ remainingSeconds }}s
                    </span>
                </div>
            </header>

            <section v-if="showPhoto && !viewer.is_staff && viewer.participant_id" class="royal-glass mb-5 p-5">
                <PlayerPhotoPicker :game-code="game.code" :avatar="viewer.avatar ?? null" :is-captain="viewer.is_captain" />
            </section>

            <section class="royal-glass relative overflow-hidden p-5 sm:p-8">
                <div class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full bg-violet-500/20 blur-3xl" />
                <div class="relative flex flex-wrap items-start justify-between gap-5">
                    <div>
                        <p class="text-xs font-black uppercase tracking-[0.24em] text-amber-300">{{ game.name }} · {{ game.code }}</p>
                        <h1 class="royal-title mt-2 text-4xl font-black sm:text-6xl">
                            {{ game.status === 'completed' ? 'Partie terminée' : (game.current_phase?.label ?? 'Partie terminée') }}
                        </h1>
                    </div>
                    <div v-if="currentTeam" class="flex items-center gap-4 rounded-2xl border border-white/10 bg-black/15 px-4 py-3 text-right">
                        <GameCharacter
                            v-if="ownCharacter"
                            :avatar="ownCharacter.avatar"
                            :color="ownCharacter.color"
                            :mood="ownCharacter.mood"
                            :emote="ownCharacter.emote"
                            :mood-key="ownCharacter.moodKey"
                            :character-style="game.ambiance.character_style"
                            size="sm"
                        />
                        <TeamAvatar v-else :avatar="currentTeam.avatar" :color="currentTeam.color" size="md" />
                        <div>
                            <p class="text-lg font-black" :style="{ color: currentTeam.color }">{{ viewer.nickname ?? teamLabel(currentTeam) }}</p>
                            <p v-if="currentTeam.display_name === currentTeam.name" class="text-xs text-violet-100/45">{{ currentTeam.name }}</p>
                            <p class="text-2xl font-black">
                                <AnimatedNumber :value="currentTeam.points" /> <span class="text-xs text-violet-100/50">pts</span>
                            </p>
                        </div>
                    </div>
                </div>
                <EmoteBar
                    v-if="!viewer.is_staff && viewer.participant_id && game.status !== 'completed'"
                    class="relative mt-4"
                    :game-code="game.code"
                    @sent="(emote) => playMood(viewer.team_id, 'emote', 2600, emote)"
                />
            </section>

            <section
                v-if="game.is_final && game.status !== 'completed' && game.finalists?.length === 2"
                class="final-banner relative mt-5 overflow-hidden rounded-[2rem] border-2 border-amber-300/70 bg-gradient-to-r from-[#3b1405] via-[#2a0d3e] to-[#3b1405] p-5 text-center sm:p-8"
            >
                <p class="text-xs font-black uppercase tracking-[0.35em] text-amber-200">Manche finale</p>
                <h2 class="royal-title royal-gold-text mt-1 text-4xl font-black sm:text-6xl">FINALE</h2>
                <div class="mt-5 flex items-center justify-center gap-4 sm:gap-10">
                    <div class="final-banner__team flex min-w-0 flex-col items-center">
                        <TeamAvatar :avatar="game.finalists[0].avatar" :color="game.finalists[0].color" size="lg" />
                        <strong class="mt-2 max-w-[8rem] truncate sm:max-w-[12rem] sm:text-xl">{{ game.finalists[0].name }}</strong>
                    </div>
                    <span class="final-banner__versus text-3xl font-black text-rose-300 sm:text-5xl">VS</span>
                    <div class="final-banner__team final-banner__team--right flex min-w-0 flex-col items-center">
                        <TeamAvatar :avatar="game.finalists[1].avatar" :color="game.finalists[1].color" size="lg" />
                        <strong class="mt-2 max-w-[8rem] truncate sm:max-w-[12rem] sm:text-xl">{{ game.finalists[1].name }}</strong>
                    </div>
                </div>
                <p class="mt-5 text-sm font-bold text-amber-100/80 sm:text-base">Le vainqueur de ce jeu remporte le ROYAL SHOPPING ARENA.</p>
            </section>

            <CharacterStage v-if="viewer.is_staff" :characters="stageCharacters" :character-style="game.ambiance.character_style" />
            <LiveScoreboard
                v-if="viewer.is_staff && game.status !== 'completed'"
                :teams="scoreboardTeams"
                :stores-to-win="!playersMode && game.rules?.liquidation_mode === 'bankruptcy' ? game.rules.stores_to_win : null"
                :no-stores="playersMode"
                :round-label="
                    playersMode
                        ? game.is_final
                            ? 'Épreuve décisive · les équipes à égalité rejouent'
                            : `Manche ${game.current_round} / ${game.rules?.round_limit} · le plus de points gagne`
                        : null
                "
                @overtake="onOvertake"
            />

            <section
                v-if="phase_guide && game.status !== 'completed'"
                class="mt-5 flex flex-col gap-4 rounded-3xl border p-5 sm:flex-row sm:items-center sm:p-6"
                :class="phase_guide.action_required ? 'border-amber-300/45 bg-amber-300/10' : 'border-violet-300/20 bg-violet-400/10'"
                role="status"
            >
                <span
                    class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl"
                    :class="phase_guide.action_required ? 'bg-amber-300 text-slate-950' : 'bg-violet-300/15 text-violet-200'"
                >
                    <Megaphone class="h-6 w-6" />
                </span>
                <div class="min-w-0 flex-1">
                    <p
                        class="text-xs font-black uppercase tracking-[0.2em]"
                        :class="phase_guide.action_required ? 'text-amber-200' : 'text-violet-200/65'"
                    >
                        {{ phase_guide.action_required ? 'Action attendue maintenant' : 'Qui doit agir ?' }}
                    </p>
                    <h2 class="mt-1 text-xl font-black sm:text-2xl">{{ phase_guide.title }}</h2>
                    <p class="mt-1 text-sm leading-relaxed text-violet-100/65">{{ phase_guide.description }}</p>
                </div>
                <div
                    v-if="isQuestionPhase && remainingSeconds !== null"
                    class="min-w-28 rounded-2xl border px-5 py-3 text-center"
                    :class="
                        timerTense ? 'timer-tense border-rose-300/50 bg-rose-400/15 text-rose-200' : 'border-amber-300/25 bg-black/15 text-amber-200'
                    "
                >
                    <p class="text-xs font-black uppercase tracking-wider">Question</p>
                    <p class="mt-1 text-4xl font-black tabular-nums">{{ remainingSeconds }}<span class="text-base">s</span></p>
                </div>
            </section>

            <section v-if="!playersMode" class="royal-glass mt-5 overflow-hidden">
                <button
                    type="button"
                    class="flex w-full items-center gap-3 p-4 text-left sm:p-5"
                    :aria-expanded="showMall"
                    @click="showMall = !showMall"
                >
                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-sky-400/10 text-sky-200"><Map class="h-5 w-5" /></span>
                    <span class="min-w-0 flex-1"
                        ><strong class="block">Carte de la Galerie Royale</strong
                        ><small class="text-violet-100/50"
                            >{{ mall.stores.filter((item) => item.owner).length }} / {{ mall.stores.length }} boutiques conquises</small
                        ></span
                    >
                    <span class="text-sm font-bold text-amber-200">{{ showMall ? 'Masquer' : 'Explorer' }}</span>
                </button>
                <div v-if="showMall" class="royal-mall grid grid-cols-2 gap-3 border-t border-white/10 p-4 sm:grid-cols-3 lg:grid-cols-4">
                    <article
                        v-for="(storeItem, index) in mall.stores"
                        :key="storeItem.id"
                        class="royal-store rounded-2xl border p-4"
                        :class="{ 'royal-store--flip': flippedStores.includes(storeItem.id) }"
                        :style="{
                            borderColor: storeItem.owner ? `${storeItem.owner.color}66` : 'rgba(255,255,255,.1)',
                            background: storeItem.owner ? `color-mix(in srgb, ${storeItem.owner.color} 16%, rgba(0,0,0,.25))` : 'rgba(0,0,0,.15)',
                            animationDelay: `${Math.min(index * 35, 350)}ms`,
                        }"
                    >
                        <Store class="h-6 w-6" :style="{ color: storeItem.owner?.color ?? '#c4b5fd' }" />
                        <strong class="mt-5 block truncate">{{ storeItem.name }}</strong>
                        <small class="block truncate text-violet-100/45">{{ storeItem.category }}</small>
                        <span class="mt-3 block truncate text-xs font-bold" :style="{ color: storeItem.owner?.color ?? '#a78bfa' }">{{
                            storeItem.owner ? teamLabel(storeItem.owner) : 'Boutique neutre'
                        }}</span>
                    </article>
                </div>
            </section>

            <div :key="`${game.status}-${game.current_phase?.value}-${game.current_round}`" class="royal-stage">
                <section v-if="game.status === 'completed'" class="royal-glass mt-5 overflow-hidden p-8 text-center sm:p-12">
                    <div class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
                        <i
                            v-for="index in 16"
                            :key="index"
                            class="royal-confetti"
                            :style="{
                                left: `${(index * 37) % 100}%`,
                                backgroundColor: index % 2 ? '#fbbf24' : '#a78bfa',
                                animationDelay: `${(index % 7) * 0.23}s`,
                            }"
                        />
                    </div>
                    <Crown class="royal-crown mx-auto h-20 w-20 text-amber-300" />
                    <p class="mt-5 text-sm font-black uppercase tracking-[0.25em] text-amber-200">Victoire royale</p>
                    <TeamAvatar class="mx-auto mt-5" :avatar="teamAvatar(game.winner)" :color="game.winner?.color" size="lg" />
                    <h2 class="royal-title mt-3 text-5xl font-black sm:text-7xl">{{ teamLabel(game.winner) }}</h2>
                    <p class="mx-auto mt-4 max-w-xl text-violet-100/60">
                        <template v-if="!playersMode">{{ game.winner?.stores_count }} boutiques · </template>{{ game.winner?.points }} points ·
                        {{ finale?.rounds }} manches
                    </p>
                    <div v-if="finale" class="relative mx-auto mt-9 grid max-w-4xl gap-5 text-left lg:grid-cols-[1.1fr_.9fr]">
                        <div class="rounded-3xl border border-white/10 bg-black/15 p-5">
                            <p class="text-xs font-black uppercase tracking-[.2em] text-amber-200">Classement final</p>
                            <div class="mt-4 space-y-2">
                                <div v-for="team in finale.ranking" :key="team.id" class="flex items-center gap-3 rounded-xl bg-white/5 p-3">
                                    <b class="w-6 text-center text-amber-200">{{ team.position }}</b
                                    ><TeamAvatar :avatar="teamAvatar(team)" :color="team.color" /><strong class="flex-1 truncate">{{
                                        teamLabel(team)
                                    }}</strong
                                    ><span class="text-sm text-violet-100/55"
                                        ><template v-if="!playersMode">{{ team.stores_count }} boutiques · </template>{{ team.points }} pts</span
                                    >
                                </div>
                            </div>
                        </div>
                        <div class="space-y-3">
                            <div class="rounded-2xl border border-amber-300/15 bg-amber-300/10 p-4">
                                <small class="text-amber-100/60">Plus grande fortune</small
                                ><strong class="mt-1 block"
                                    >{{ teamLabel(finale.distinctions.fortune) }} · {{ finale.distinctions.fortune?.points }} pts</strong
                                >
                            </div>
                            <div v-if="!playersMode" class="rounded-2xl border border-sky-300/15 bg-sky-300/10 p-4">
                                <small class="text-sky-100/60">Plus grand empire</small
                                ><strong class="mt-1 block"
                                    >{{ teamLabel(finale.distinctions.empire) }} · {{ finale.distinctions.empire?.stores_count }} boutiques</strong
                                >
                            </div>
                            <div class="rounded-2xl border border-white/10 bg-white/5 p-4">
                                <small class="text-violet-100/45">Liquidations résolues</small
                                ><strong class="mt-1 block text-2xl">{{ finale.liquidations.length }}</strong>
                            </div>
                        </div>
                    </div>
                    <GameRecap
                        v-if="finale?.recap"
                        class="relative mx-auto mt-9 max-w-4xl"
                        :recap="finale.recap"
                        :game-name="game.name"
                        :no-stores="playersMode"
                    />
                </section>

                <div v-else-if="game.status === 'paused'" class="royal-glass mt-5 flex items-center gap-4 border-amber-300/30 p-5">
                    <Pause class="h-8 w-8 text-amber-300" />
                    <div>
                        <h2 class="font-black">Partie en pause</h2>
                        <p class="text-sm text-violet-100/60">Le chronomètre reprendra exactement là où il s’est arrêté.</p>
                    </div>
                </div>

                <section v-else-if="game.current_phase?.value === 'auction'" class="mt-5 grid gap-5 lg:grid-cols-[1fr_320px]">
                    <article class="royal-glass p-6 sm:p-8">
                        <Gavel class="h-10 w-10 text-amber-300" />
                        <h2 class="mt-4 text-3xl font-black">Enchère royale secrète</h2>
                        <p class="mt-3 max-w-2xl text-violet-100/65">
                            Le meilleur enchérisseur remportera un avantage compatible avec la prochaine épreuve. Seul le gagnant paiera.
                        </p>
                        <div v-if="phase_data.can_bid" class="mt-7 max-w-md">
                            <label for="bid" class="text-sm font-bold text-amber-200">Votre mise confidentielle</label>
                            <div class="mt-2 flex gap-2">
                                <input
                                    id="bid"
                                    v-model.number="bidAmount"
                                    type="number"
                                    min="1"
                                    :max="currentTeam?.points ?? undefined"
                                    class="min-w-0 flex-1 rounded-xl border border-white/10 bg-black/20 px-4 py-3 text-lg font-bold outline-none focus:border-amber-300"
                                />
                                <button class="royal-button royal-button--gold" :disabled="busy" @click="submitBid">
                                    {{ phase_data.own_bid ? 'Modifier' : 'Miser' }}
                                </button>
                            </div>
                            <p v-if="phase_data.own_bid" class="mt-3 flex items-center gap-2 text-sm text-emerald-300">
                                <LockKeyhole class="h-4 w-4" /> Une mise a été enregistrée pour votre équipe.
                            </p>
                        </div>
                        <p
                            v-else-if="!viewer.is_staff && currentTeam?.points === 0"
                            class="mt-7 rounded-xl border border-white/10 bg-white/5 p-4 text-violet-100/60"
                        >
                            Aucune mise positive n’est possible : cette enchère sera automatiquement passée.
                        </p>
                        <p v-else-if="!viewer.is_staff" class="mt-7 rounded-xl border border-white/10 bg-white/5 p-4 text-violet-100/60">
                            Le capitaine de votre équipe prend la décision.
                        </p>
                    </article>
                    <aside class="royal-glass p-6">
                        <p class="text-sm font-bold uppercase tracking-[0.18em] text-violet-200/60">Participation</p>
                        <p class="mt-3 text-4xl font-black">
                            {{ phase_data.bid_count ?? 0 }}
                            <span class="text-lg text-violet-100/40">/ {{ phase_data.eligible_team_count ?? 0 }}</span>
                        </p>
                        <p class="mt-2 text-sm text-violet-100/50">Les montants restent invisibles jusqu’à la clôture.</p>
                    </aside>
                </section>

                <section v-else-if="game.current_phase?.value === 'advantage_reveal'" class="royal-glass mt-5 p-7 text-center sm:p-12">
                    <Sparkles class="mx-auto h-12 w-12 text-amber-300" />
                    <template v-if="phase_data.auction_result?.winner">
                        <p class="mt-5 text-sm font-black uppercase tracking-[0.2em] text-amber-300">Enchère remportée par</p>
                        <TeamAvatar
                            class="mx-auto mt-5"
                            :avatar="teamAvatar(phase_data.auction_result.winner)"
                            :color="phase_data.auction_result.winner.color"
                            size="lg"
                        />
                        <h2 class="mt-2 text-4xl font-black" :style="{ color: phase_data.auction_result.winner.color }">
                            {{ teamLabel(phase_data.auction_result.winner) }}
                        </h2>
                        <p class="mt-2 text-violet-100/60">Mise gagnante : {{ phase_data.auction_result.amount }} points</p>
                        <BidReveal
                            v-if="revealedBids.length > 1"
                            class="mt-6"
                            :bids="revealedBids"
                            :winner-id="phase_data.auction_result.winner.id"
                            @start="sfx('drumroll')"
                            @step="sfx('pop')"
                            @done="onBidsRevealed"
                        />
                        <div class="mx-auto mt-7 max-w-xl rounded-2xl border border-amber-300/20 bg-amber-300/10 p-6">
                            <h3 class="text-2xl font-black text-amber-200">{{ phase_data.auction_result.advantage?.name }}</h3>
                            <p class="mt-2 text-violet-100/70">{{ phase_data.auction_result.advantage?.description }}</p>
                        </div>
                    </template>
                    <template v-else>
                        <h2 class="mt-5 text-3xl font-black">Aucune mise positive</h2>
                        <p class="mt-2 text-violet-100/60">Aucun avantage n’est attribué pour cette manche.</p>
                    </template>
                    <p v-if="phase_data.auction_result" class="mt-6 text-sm text-violet-100/50">
                        Prochaine épreuve : {{ phase_data.auction_result.mini_game_type.name }}
                    </p>
                </section>

                <section
                    v-else-if="game.current_phase?.value === 'inauguration' && phase_data.mini_game"
                    class="mt-5 grid gap-5 lg:grid-cols-[1fr_300px]"
                >
                    <article class="royal-glass p-6 sm:p-8">
                        <div
                            v-if="phase_data.liquidation?.type"
                            class="mb-6 overflow-hidden rounded-2xl border border-rose-300/20 bg-rose-300/[0.07]"
                        >
                            <img
                                v-if="phase_data.liquidation.type.cover_image"
                                :src="phase_data.liquidation.type.cover_image"
                                :alt="phase_data.liquidation.type.name"
                                class="h-28 w-full object-cover opacity-60"
                            />
                            <div class="p-4">
                                <p class="text-xs font-black uppercase tracking-widest text-rose-300">Épreuve de liquidation</p>
                                <h3 class="mt-1 text-xl font-black">{{ phase_data.liquidation.type.name }}</h3>
                                <p class="mt-1 text-sm text-violet-100/60">{{ phase_data.liquidation.type.instructions }}</p>
                            </div>
                        </div>
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <p class="text-sm font-bold text-amber-300">{{ phase_data.mini_game.type.name }}</p>
                                <p class="mt-1 text-sm text-violet-100/50">{{ phase_data.mini_game.type.instructions }}</p>
                            </div>
                            <span class="rounded-full bg-white/5 px-3 py-2 text-sm font-bold"
                                >{{ phase_data.mini_game.position }}/{{ phase_data.mini_game.question_count }}</span
                            >
                        </div>
                        <div
                            v-if="phase_data.mini_game.status === 'briefing'"
                            class="relative mt-7 overflow-hidden rounded-3xl border border-amber-300/20 bg-gradient-to-br from-violet-500/20 to-amber-300/10 p-6 sm:p-8"
                        >
                            <img
                                v-if="phase_data.mini_game.type.cover_image"
                                :src="phase_data.mini_game.type.cover_image"
                                :alt="phase_data.mini_game.type.name"
                                class="absolute inset-0 h-full w-full object-cover opacity-15"
                            />
                            <div class="relative">
                                <p class="text-sm font-black uppercase tracking-[0.2em] text-amber-300">Briefing de l'épreuve</p>
                                <h2 class="mt-2 text-3xl font-black sm:text-5xl">{{ phase_data.mini_game.type.name }}</h2>
                                <p class="mt-4 max-w-2xl text-lg leading-relaxed text-violet-50/80">{{ phase_data.mini_game.type.instructions }}</p>
                                <div class="mt-6 grid gap-3 sm:grid-cols-3">
                                    <div class="rounded-2xl bg-black/20 p-4">
                                        <strong class="text-amber-200">Objectif</strong>
                                        <p class="mt-1 text-sm text-violet-100/65">
                                            {{
                                                phase_data.mini_game.type.slug === 'visual_memory'
                                                    ? 'Retrouver les 8 paires de photos.'
                                                    : phase_data.mini_game.type.slug === 'logic'
                                                      ? 'Résoudre 3 casse-têtes de 3 catégories différentes.'
                                                      : phase_data.mini_game.type.slug === 'royal_pyramid'
                                                        ? 'Classer 10 photos dans les 4 étages, sur 3 niveaux.'
                                                        : phase_data.mini_game.type.slug === 'royal_baccalaureate'
                                                          ? 'Trouver un mot valide dans chacune des 5 catégories.'
                                                          : phase_data.mini_game.type.slug === 'extreme_wheel'
                                                            ? 'Cumuler la valeur la plus élevée en 3 tours.'
                                                            : phase_data.mini_game.type.slug === 'rock_paper_scissors'
                                                              ? 'Être le premier joueur à remporter 3 manches.'
                                                              : phase_data.mini_game.type.slug === 'royal_duel'
                                                                ? 'Remporter le plus de parties sur 5 ; chaque partie se joue avec 5 cartes.'
                                                                : phase_data.mini_game.type.slug === 'royal_number'
                                                                  ? 'Être le plus proche du tirage secret pendant 3 manches.'
                                                                  : phase_data.mini_game.type.slug === 'royal_coin_flip'
                                                                    ? 'Prédire correctement le résultat de 5 lancers.'
                                                                    : phase_data.mini_game.type.slug === 'color_war'
                                                                      ? 'Conquérir plus de 50 % de la jauge en équipe.'
                                                                      : phase_data.mini_game.type.slug === 'royal_secret_code'
                                                                        ? 'Retrouver les cinq images dans leur position exacte.'
                                                                        : phase_data.mini_game.type.slug === 'mystery_images'
                                                                          ? 'Trouver le mot qui relie 4 images, sur 5 manches.'
                                                                          : phase_data.mini_game.type.slug === 'royal_reflex'
                                                                            ? 'Cliquer le plus vite dès que le bouton devient doré.'
                                                                            : phase_data.mini_game.type.slug === 'royal_sequence'
                                                                              ? 'Reconstituer 3 séquences dans l’ordre exact.'
                                                                              : phase_data.mini_game.type.slug === 'royal_minefield'
                                                                                ? 'Cumuler le plus de points sans tomber sur une bombe.'
                                                                                : phase_data.mini_game.type.slug === 'word_scramble'
                                                                                  ? 'Reconstituer 3 mots aux lettres mélangées.'
                                                                                  : phase_data.mini_game.type.slug === 'count_words'
                                                                                    ? 'Compter le mot doré dans 3 textes de difficulté croissante.'
                                                                                    : phase_data.mini_game.type.slug === 'mystery_timer'
                                                                                      ? 'Arrêter le temps invisible au plus près de la cible.'
                                                                                      : phase_data.mini_game.type.slug === 'royal_puzzle'
                                                                                        ? 'Reconstituer une photographie réelle découpée en 16 pièces.'
                                                                                        : phase_data.mini_game.type.slug === 'click_royal'
                                                                                          ? 'Réaliser le plus de clics valides pendant le défi.'
                                                                                          : 'Cumuler le plus de bonnes réponses.'
                                            }}
                                        </p>
                                    </div>
                                    <div class="rounded-2xl bg-black/20 p-4">
                                        <strong class="text-cyan-200">Temps</strong>
                                        <p class="mt-1 text-sm text-violet-100/65">
                                            {{
                                                phase_data.mini_game.type.slug === 'royal_pyramid'
                                                    ? '180 secondes pour les 3 niveaux.'
                                                    : phase_data.mini_game.type.slug === 'royal_baccalaureate'
                                                      ? '60 secondes par manche.'
                                                      : phase_data.mini_game.type.slug === 'rock_paper_scissors'
                                                        ? '10 secondes pour verrouiller chaque choix.'
                                                        : phase_data.mini_game.type.slug === 'royal_duel'
                                                          ? '15 secondes pour déposer chaque carte, puis révélation en 3 secondes.'
                                                          : phase_data.mini_game.type.slug === 'royal_number'
                                                            ? '30 secondes pour choisir un nombre entre 0 et 100.'
                                                            : phase_data.mini_game.type.slug === 'royal_coin_flip'
                                                              ? '15 secondes pour choisir Pile ou Face.'
                                                              : phase_data.mini_game.type.slug === 'color_war'
                                                                ? '3 secondes de départ, puis 30 secondes de clics.'
                                                                : phase_data.mini_game.type.slug === 'royal_secret_code'
                                                                  ? '3 secondes de départ, puis 3 minutes de déduction.'
                                                                  : phase_data.mini_game.type.slug === 'mystery_images'
                                                                    ? '45, 60 puis 75 secondes, avec révélation du mot.'
                                                                    : phase_data.mini_game.type.slug === 'royal_reflex'
                                                                      ? '3 secondes de départ, puis un signal entre 2 et 6 secondes.'
                                                                      : phase_data.mini_game.type.slug === 'royal_sequence'
                                                                        ? '3, 4 puis 5 éléments affichés ; 20, 25 puis 30 s pour répondre.'
                                                                        : phase_data.mini_game.type.slug === 'royal_minefield'
                                                                          ? 'Un tour par équipe, 20 secondes pour choisir une case.'
                                                                          : phase_data.mini_game.type.slug === 'word_scramble'
                                                                            ? '45 secondes par mot.'
                                                                            : phase_data.mini_game.type.slug === 'count_words'
                                                                              ? '45, 60 puis 75 secondes.'
                                                                              : phase_data.mini_game.type.slug === 'mystery_timer'
                                                                                ? '3 secondes de départ, puis aucun temps visible.'
                                                                                : phase_data.mini_game.type.slug === 'royal_puzzle'
                                                                                  ? '5 secondes d’observation, 3 secondes de départ, puis 180 secondes.'
                                                                                  : phase_data.mini_game.type.slug === 'click_royal'
                                                                                    ? '3 secondes de départ, puis 30 secondes de clics.'
                                                                                    : 'Le chrono démarre au lancement de l’épreuve.'
                                            }}
                                        </p>
                                    </div>
                                    <div class="rounded-2xl bg-black/20 p-4">
                                        <strong class="text-fuchsia-200">Départage</strong>
                                        <p class="mt-1 text-sm text-violet-100/65">
                                            {{
                                                phase_data.mini_game.type.slug === 'visual_memory'
                                                    ? 'Paires, puis erreurs, puis temps.'
                                                    : phase_data.mini_game.type.slug === 'logic'
                                                      ? 'Bonnes solutions, puis temps de réponse.'
                                                      : phase_data.mini_game.type.slug === 'royal_pyramid'
                                                        ? 'Placements corrects, puis temps total.'
                                                        : phase_data.mini_game.type.slug === 'royal_baccalaureate'
                                                          ? 'Mots valides, puis rapidité.'
                                                          : phase_data.mini_game.type.slug === 'extreme_wheel'
                                                            ? 'La plus grande valeur totale gagne.'
                                                            : phase_data.mini_game.type.slug === 'rock_paper_scissors'
                                                              ? 'Les égalités sont rejouées et ne donnent aucun point.'
                                                              : phase_data.mini_game.type.slug === 'royal_duel'
                                                                ? 'Même carte : on continue ; mains vides = 1 point chacun ; égalité finale = partie décisive.'
                                                                : phase_data.mini_game.type.slug === 'royal_number'
                                                                  ? '1 point au plus proche ; mort subite entre les premiers ex æquo.'
                                                                  : phase_data.mini_game.type.slug === 'royal_coin_flip'
                                                                    ? '1 point par bonne prédiction ; mort subite après une égalité finale.'
                                                                    : phase_data.mini_game.type.slug === 'color_war'
                                                                      ? 'Le plus de clics nets gagne ; 50/50 relance le duel.'
                                                                      : phase_data.mini_game.type.slug === 'royal_secret_code'
                                                                        ? 'Code complet, puis temps ; sinon positions, puis temps.'
                                                                        : phase_data.mini_game.type.slug === 'mystery_images'
                                                                          ? 'Mots trouvés, puis moins d’erreurs, puis temps cumulé.'
                                                                          : phase_data.mini_game.type.slug === 'royal_reflex'
                                                                            ? 'Points cumulés ; égalité = manche supplémentaire.'
                                                                            : phase_data.mini_game.type.slug === 'royal_sequence'
                                                                              ? 'Positions exactes, séquences parfaites, temps, puis manche de départage.'
                                                                              : phase_data.mini_game.type.slug === 'royal_minefield'
                                                                                ? 'Le plus de points ; égalité = petite grille de départage.'
                                                                                : phase_data.mini_game.type.slug === 'word_scramble'
                                                                                  ? 'Mots, lettres bien placées, erreurs, puis temps.'
                                                                                  : phase_data.mini_game.type.slug === 'count_words'
                                                                                    ? 'Réponses exactes, score, écart cumulé, puis temps.'
                                                                                    : phase_data.mini_game.type.slug === 'mystery_timer'
                                                                                      ? 'Le plus petit écart absolu gagne.'
                                                                                      : phase_data.mini_game.type.slug === 'royal_puzzle'
                                                                                        ? 'Puzzle terminé, pièces placées, temps, puis déplacements.'
                                                                                        : phase_data.mini_game.type.slug === 'click_royal'
                                                                                          ? 'Plus de clics ; égalité départagée par un duel de 10 secondes.'
                                                                                          : "Score, puis rapidité médiane de l'équipe."
                                            }}
                                        </p>
                                    </div>
                                </div>
                                <div
                                    v-if="phase_data.mini_game.type.slug === 'color_war' && phase_data.mini_game.color_war"
                                    class="mt-6 rounded-2xl border border-white/10 bg-black/20 p-4"
                                >
                                    <p class="font-black text-amber-200">Répartition des camps</p>
                                    <div class="mt-3 grid gap-2 sm:grid-cols-2">
                                        <label
                                            v-for="team in phase_data.mini_game.color_war.teams"
                                            :key="team.id"
                                            class="flex cursor-pointer items-center gap-3 rounded-xl border border-white/10 p-3"
                                        >
                                            <input
                                                v-model="redAssignmentIds"
                                                type="checkbox"
                                                :value="team.id"
                                                :disabled="!viewer.is_staff"
                                                class="h-5 w-5 accent-rose-500"
                                            />
                                            <strong>{{ teamLabel(team) }}</strong>
                                            <span
                                                class="ml-auto text-sm"
                                                :class="redAssignmentIds.includes(team.id) ? 'text-rose-300' : 'text-blue-300'"
                                            >
                                                {{ redAssignmentIds.includes(team.id) ? 'Rouge' : 'Bleu' }}
                                            </span>
                                        </label>
                                    </div>
                                    <label v-if="viewer.is_staff" class="mt-4 flex items-center gap-3 text-sm font-bold text-violet-100/70">
                                        Durée du duel
                                        <input
                                            v-model.number="colorDurationSeconds"
                                            type="number"
                                            min="10"
                                            max="120"
                                            class="w-24 rounded-xl border border-white/10 bg-slate-950 px-3 py-2 text-white"
                                        />
                                        secondes
                                    </label>
                                    <button
                                        v-if="viewer.is_staff"
                                        type="button"
                                        class="royal-button royal-button--ghost mt-3"
                                        :disabled="busy || redAssignmentIds.length * 2 !== phase_data.mini_game.color_war.teams.length"
                                        @click="saveColorAssignments"
                                    >
                                        Enregistrer les camps
                                    </button>
                                </div>
                                <div
                                    v-if="phase_data.mini_game.type.slug === 'royal_sequence' && phase_data.mini_game.royal_sequence"
                                    class="mt-6 rounded-2xl border border-white/10 bg-black/20 p-4"
                                >
                                    <p class="font-black text-amber-200">Réglages de la Séquence Royale</p>
                                    <label class="mt-3 block text-sm font-bold text-violet-100/70">
                                        Mode
                                        <select
                                            v-model="sequenceConfig.mode"
                                            :disabled="!viewer.is_staff"
                                            class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950 px-3 py-2 text-white sm:w-72"
                                        >
                                            <option value="progressive">Progressif : couleurs, objets puis mixte</option>
                                            <option value="colors">Couleurs uniquement</option>
                                            <option value="objects">Objets uniquement</option>
                                            <option value="mixed">Mixte</option>
                                        </select>
                                    </label>
                                    <div class="mt-3 space-y-2">
                                        <div
                                            v-for="(round, index) in sequenceConfig.rounds"
                                            :key="index"
                                            class="grid grid-cols-[5rem_repeat(3,minmax(0,1fr))] items-end gap-2 text-xs font-bold text-violet-100/70"
                                        >
                                            <span class="pb-2 text-sm text-amber-100">Manche {{ index + 1 }}</span>
                                            <label>
                                                Éléments
                                                <input
                                                    v-model.number="round.length"
                                                    type="number"
                                                    min="3"
                                                    max="12"
                                                    :disabled="!viewer.is_staff"
                                                    class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950 px-2 py-2 text-white"
                                                />
                                            </label>
                                            <label>
                                                Affichage (ms)
                                                <input
                                                    v-model.number="round.display_ms"
                                                    type="number"
                                                    min="500"
                                                    max="3000"
                                                    step="100"
                                                    :disabled="!viewer.is_staff"
                                                    class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950 px-2 py-2 text-white"
                                                />
                                            </label>
                                            <label>
                                                Réponse (s)
                                                <input
                                                    v-model.number="round.answer_seconds"
                                                    type="number"
                                                    min="15"
                                                    max="120"
                                                    :disabled="!viewer.is_staff"
                                                    class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950 px-2 py-2 text-white"
                                                />
                                            </label>
                                        </div>
                                    </div>
                                    <button
                                        v-if="viewer.is_staff"
                                        type="button"
                                        class="royal-button royal-button--ghost mt-3"
                                        :disabled="busy"
                                        @click="saveSequenceConfig"
                                    >
                                        Enregistrer les réglages
                                    </button>
                                    <p v-if="actionError" class="mt-2 text-sm font-bold text-rose-200">{{ actionError }}</p>
                                </div>
                                <div
                                    v-if="phase_data.mini_game.type.slug === 'royal_minefield' && phase_data.mini_game.royal_minefield"
                                    class="mt-6 rounded-2xl border border-white/10 bg-black/20 p-4"
                                >
                                    <p class="font-black text-amber-200">Réglages du Champ Miné Royal</p>
                                    <p class="mt-1 text-xs text-violet-100/55">
                                        {{ phase_data.mini_game.royal_minefield.teams.length }} équipes :
                                        {{ phase_data.mini_game.royal_minefield.teams.length * 4 }} cases dont
                                        {{ phase_data.mini_game.royal_minefield.teams.length - 1 }} bombe(s).
                                    </p>
                                    <div class="mt-3 grid gap-3 sm:grid-cols-[1fr_9rem]">
                                        <label class="text-sm font-bold text-violet-100/70">
                                            Valeurs des cases à points
                                            <input
                                                v-model="minefieldValues"
                                                type="text"
                                                :disabled="!viewer.is_staff"
                                                class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950 px-3 py-2 text-white"
                                            />
                                        </label>
                                        <label class="text-sm font-bold text-violet-100/70">
                                            Temps par tour (s)
                                            <input
                                                v-model.number="minefieldTurnSeconds"
                                                type="number"
                                                min="10"
                                                max="60"
                                                :disabled="!viewer.is_staff"
                                                class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950 px-3 py-2 text-white"
                                            />
                                        </label>
                                    </div>
                                    <p class="mt-3 text-sm font-bold text-violet-100/70">Ordre de passage</p>
                                    <ol class="mt-2 space-y-1.5">
                                        <li
                                            v-for="(teamId, index) in minefieldOrder"
                                            :key="teamId"
                                            class="flex items-center gap-2 rounded-xl border border-white/10 px-3 py-2"
                                        >
                                            <b class="w-5 text-amber-200">{{ index + 1 }}</b>
                                            <strong class="flex-1">{{
                                                teamLabel(phase_data.mini_game.royal_minefield.teams.find((entry) => entry.team.id === teamId)?.team)
                                            }}</strong>
                                            <template v-if="viewer.is_staff">
                                                <button
                                                    type="button"
                                                    class="px-2 text-violet-100/70"
                                                    :disabled="index === 0"
                                                    @click="moveMinefieldTeam(index, -1)"
                                                >
                                                    ↑
                                                </button>
                                                <button
                                                    type="button"
                                                    class="px-2 text-violet-100/70"
                                                    :disabled="index === minefieldOrder.length - 1"
                                                    @click="moveMinefieldTeam(index, 1)"
                                                >
                                                    ↓
                                                </button>
                                            </template>
                                        </li>
                                    </ol>
                                    <button
                                        v-if="viewer.is_staff"
                                        type="button"
                                        class="royal-button royal-button--ghost mt-3"
                                        :disabled="busy"
                                        @click="saveMinefieldConfig"
                                    >
                                        Enregistrer les réglages
                                    </button>
                                    <p v-if="actionError" class="mt-2 text-sm font-bold text-rose-200">{{ actionError }}</p>
                                </div>
                                <div
                                    v-if="phase_data.mini_game.type.slug === 'royal_reflex' && phase_data.mini_game.royal_reflex"
                                    class="mt-6 rounded-2xl border border-white/10 bg-black/20 p-4"
                                >
                                    <p class="font-black text-amber-200">Réglages des points</p>
                                    <div class="mt-3 grid gap-3 sm:grid-cols-4">
                                        <label
                                            v-for="field in [
                                                { key: 'rounds', label: 'Manches', min: 3, max: 9 },
                                                { key: 'first_points', label: '1er clic', min: 0, max: 1000 },
                                                { key: 'second_points', label: '2e clic', min: 0, max: 1000 },
                                                { key: 'false_start_penalty', label: 'Pénalité', min: 0, max: 1000 },
                                            ] as const"
                                            :key="field.key"
                                            class="text-sm font-bold text-violet-100/70"
                                        >
                                            {{ field.label }}
                                            <input
                                                v-model.number="reflexConfig[field.key]"
                                                type="number"
                                                :min="field.min"
                                                :max="field.max"
                                                :disabled="!viewer.is_staff"
                                                class="mt-1 w-full rounded-xl border border-white/10 bg-slate-950 px-3 py-2 text-white"
                                            />
                                        </label>
                                    </div>
                                    <button
                                        v-if="viewer.is_staff"
                                        type="button"
                                        class="royal-button royal-button--ghost mt-3"
                                        :disabled="busy"
                                        @click="saveReflexConfig"
                                    >
                                        Enregistrer les réglages
                                    </button>
                                    <p v-if="actionError" class="mt-2 text-sm font-bold text-rose-200">{{ actionError }}</p>
                                </div>
                                <button
                                    v-if="!viewer.is_staff"
                                    class="royal-button mt-6 w-full sm:w-auto"
                                    :class="phase_data.mini_game.is_ready ? 'bg-emerald-400 text-emerald-950' : 'royal-button--gold'"
                                    :disabled="busy"
                                    @click="toggleMiniGameReady"
                                >
                                    {{ phase_data.mini_game.is_ready ? '✓ Je suis prêt' : 'Je suis prêt' }}
                                </button>
                                <button
                                    v-if="viewer.is_staff"
                                    class="royal-button royal-button--gold mt-6 w-full sm:w-auto"
                                    :disabled="busy"
                                    @click="launchMiniGame"
                                >
                                    <Play class="h-5 w-5" /> Lancer maintenant
                                </button>
                            </div>
                        </div>
                        <div v-if="phase_data.mini_game.status === 'active'" class="mt-5 h-2 overflow-hidden rounded-full bg-white/10">
                            <div class="h-full rounded-full bg-gradient-to-r from-violet-400 to-amber-300" :style="{ width: `${progress}%` }" />
                        </div>
                        <h2 v-if="phase_data.mini_game.status === 'active'" class="mt-8 text-2xl font-black leading-tight sm:text-4xl">
                            {{
                                phase_data.mini_game.type.slug === 'visual_memory'
                                    ? 'Retrouvez les 8 paires !'
                                    : phase_data.mini_game.type.slug === 'royal_pyramid'
                                      ? 'Classez les 10 objets'
                                      : phase_data.mini_game.type.slug === 'royal_baccalaureate'
                                        ? 'Un mot par catégorie'
                                        : phase_data.mini_game.type.slug === 'extreme_wheel'
                                          ? 'Trois tours pour gagner'
                                          : phase_data.mini_game.type.slug === 'rock_paper_scissors'
                                            ? 'Duel secret · premier à 3'
                                            : phase_data.mini_game.type.slug === 'royal_duel'
                                              ? 'Duel Royal · 5 confrontations secrètes'
                                              : phase_data.mini_game.type.slug === 'word_scramble'
                                                ? 'Remettez les lettres dans le bon ordre !'
                                                : phase_data.mini_game.type.slug === 'mystery_images'
                                                  ? 'Images Mystères · 4 images, un seul mot'
                                                  : phase_data.mini_game.type.slug === 'royal_reflex'
                                                    ? 'Le Bouton Surprise · attendez le signal…'
                                                    : phase_data.mini_game.type.slug === 'royal_sequence'
                                                      ? 'Séquence Royale · observez puis reproduisez !'
                                                      : phase_data.mini_game.type.slug === 'royal_minefield'
                                                        ? 'Champ Miné Royal · gagnez des points ou perdez tout !'
                                                        : phase_data.mini_game.type.slug === 'count_words'
                                                          ? '3 textes · 3 défis · un seul vainqueur !'
                                                          : phase_data.mini_game.type.slug === 'mystery_timer'
                                                            ? 'Arrêtez le temps au plus près !'
                                                            : phase_data.mini_game.type.slug === 'royal_puzzle'
                                                              ? 'Remettez les 16 pièces dans le bon ordre !'
                                                              : phase_data.mini_game.type.slug === 'click_royal'
                                                                ? phase_data.mini_game.position === 2
                                                                    ? 'Duel de départage · 10 secondes !'
                                                                    : '30 secondes pour un maximum de clics !'
                                                                : phase_data.mini_game.question?.prompt
                            }}
                        </h2>

                        <MemoryPairsGame
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'visual_memory' &&
                                phase_data.mini_game.memory
                            "
                            class="mt-7"
                            :state="phase_data.mini_game.memory"
                            :flip-url="route('games.memory.flip', { game: game.code })"
                            :readonly="viewer.is_staff"
                        />

                        <div
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'royal_pyramid' &&
                                phase_data.mini_game.question
                            "
                            class="mt-7"
                        >
                            <RoyalPyramidGame
                                v-model="answer"
                                :metadata="phase_data.mini_game.question.metadata ?? {}"
                                :remaining-seconds="remainingSeconds"
                                :feedback="phase_data.mini_game.pyramid_feedback"
                                :disabled="busy || questionExpired || viewer.is_staff || phase_data.mini_game.has_answered"
                            />
                            <button
                                v-if="!viewer.is_staff && !phase_data.mini_game.has_answered"
                                class="royal-button royal-button--gold mt-5 w-full sm:w-auto"
                                :disabled="busy || String(answer).split('|').filter(Boolean).length !== 10 || questionExpired"
                                @click="submitAnswer"
                            >
                                Valider les 10 placements
                            </button>
                            <div v-else-if="!viewer.is_staff" class="mt-5 rounded-2xl border border-emerald-300/20 bg-emerald-300/10 p-5">
                                <strong class="text-emerald-200">Correction affichée.</strong>
                                <p class="mt-1 text-sm text-violet-100/60">
                                    {{
                                        phase_data.mini_game.all_answered
                                            ? 'Tous les joueurs ont terminé ce niveau.'
                                            : 'En attente des autres joueurs.'
                                    }}
                                </p>
                                <button
                                    v-if="phase_data.mini_game.all_answered"
                                    class="royal-button royal-button--gold mt-4"
                                    :disabled="busy"
                                    @click="continuePyramid"
                                >
                                    {{
                                        phase_data.mini_game.position === phase_data.mini_game.question_count
                                            ? 'Voir le classement'
                                            : 'Niveau suivant'
                                    }}
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'royal_baccalaureate' &&
                                phase_data.mini_game.question
                            "
                            class="mt-7"
                        >
                            <RoyalBaccalaureateGame
                                v-model="answer"
                                :metadata="phase_data.mini_game.question.metadata ?? {}"
                                :remaining-seconds="remainingSeconds"
                                :disabled="busy || viewer.is_staff || phase_data.mini_game.has_answered"
                                @submit="submitAnswer"
                            />
                            <button
                                v-if="!viewer.is_staff && !phase_data.mini_game.has_answered"
                                class="royal-button royal-button--gold mt-5 w-full sm:w-auto"
                                :disabled="busy || questionExpired"
                                @click="submitAnswer"
                            >
                                Valider mes 5 mots
                            </button>
                        </div>

                        <div
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'extreme_wheel' &&
                                phase_data.mini_game.question
                            "
                            class="mt-7"
                        >
                            <ExtremeWheelGame
                                v-model="answer"
                                :segments="phase_data.mini_game.question.metadata?.segments"
                                :state="phase_data.mini_game.wheel ?? null"
                                :pending="busy"
                                :disabled="viewer.is_staff || phase_data.mini_game.has_answered || questionExpired"
                                @spin="spinWheel"
                            />
                        </div>

                        <RpsDuelGame
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'rock_paper_scissors' &&
                                phase_data.mini_game.rps
                            "
                            v-model="answer"
                            class="mt-7"
                            :players="phase_data.mini_game.rps.players"
                            :scores="phase_data.mini_game.rps.scores"
                            :reveal="phase_data.mini_game.rps.reveal"
                            :viewer-participant-id="viewer.participant_id"
                            :all-answered="phase_data.mini_game.all_answered"
                            :can-continue="!viewer.is_staff"
                            :disabled="busy || viewer.is_staff || phase_data.mini_game.has_answered || questionExpired"
                            @submit="submitAnswer"
                            @continue="continueRps('inauguration')"
                        />

                        <RoyalDuelGame
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'royal_duel' &&
                                phase_data.mini_game.royal_duel
                            "
                            v-model="answer"
                            class="mt-7"
                            :players="phase_data.mini_game.royal_duel.players"
                            :scores="phase_data.mini_game.royal_duel.scores"
                            :inventory="phase_data.mini_game.royal_duel.inventory"
                            :submitted-participant-ids="phase_data.mini_game.royal_duel.submitted_participant_ids"
                            :reveal="phase_data.mini_game.royal_duel.reveal"
                            :viewer-participant-id="viewer.participant_id"
                            :round="phase_data.mini_game.position"
                            :game="phase_data.mini_game.royal_duel.game"
                            :games="phase_data.mini_game.royal_duel.games"
                            :confrontation="phase_data.mini_game.royal_duel.confrontation"
                            :all-answered="phase_data.mini_game.all_answered"
                            :can-continue="viewer.is_staff"
                            :disabled="busy || viewer.is_staff || phase_data.mini_game.has_answered || questionExpired"
                            @submit="submitAnswer"
                            @continue="continueRoyalDuel"
                        />

                        <RoyalNumberGame
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'royal_number' &&
                                phase_data.mini_game.royal_number
                            "
                            class="mt-7"
                            :players="phase_data.mini_game.royal_number.players"
                            :participant-scores="phase_data.mini_game.royal_number.participant_scores"
                            :eligible-participant-ids="phase_data.mini_game.royal_number.eligible_participant_ids"
                            :submitted-participant-ids="phase_data.mini_game.royal_number.submitted_participant_ids"
                            :reveal="phase_data.mini_game.royal_number.reveal"
                            :target="phase_data.mini_game.royal_number.target"
                            :sudden-death="phase_data.mini_game.royal_number.sudden_death"
                            :round="phase_data.mini_game.position"
                            :viewer-participant-id="viewer.participant_id"
                            :all-answered="phase_data.mini_game.all_answered"
                            :disabled="busy || viewer.is_staff || phase_data.mini_game.has_answered || questionExpired"
                            @answer="submitRoyalChoice"
                            @continue="continueRoyalChance('royal-number')"
                        />

                        <RoyalCoinFlipGame
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'royal_coin_flip' &&
                                phase_data.mini_game.royal_coin_flip
                            "
                            class="mt-7"
                            :players="phase_data.mini_game.royal_coin_flip.players"
                            :scores="phase_data.mini_game.royal_coin_flip.scores"
                            :submitted-participant-ids="phase_data.mini_game.royal_coin_flip.submitted_participant_ids"
                            :reveal="phase_data.mini_game.royal_coin_flip.reveal"
                            :result="phase_data.mini_game.royal_coin_flip.result"
                            :sudden-death="phase_data.mini_game.royal_coin_flip.sudden_death"
                            :round="phase_data.mini_game.position"
                            :viewer-participant-id="viewer.participant_id"
                            :all-answered="phase_data.mini_game.all_answered"
                            :disabled="busy || viewer.is_staff || phase_data.mini_game.has_answered || questionExpired"
                            @answer="submitRoyalChoice"
                            @continue="continueRoyalChance('royal-coin-flip')"
                        />

                        <ColorWarGame
                            :team-label="teamLabel"
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'color_war' &&
                                phase_data.mini_game.color_war
                            "
                            class="mt-7"
                            :teams="phase_data.mini_game.color_war.teams"
                            :assignments="phase_data.mini_game.color_war.assignments"
                            :red-clicks="phase_data.mini_game.color_war.red_clicks"
                            :blue-clicks="phase_data.mini_game.color_war.blue_clicks"
                            :personal-clicks="phase_data.mini_game.color_war.personal_clicks"
                            :viewer-color="phase_data.mini_game.color_war.viewer_color"
                            :presented-at="phase_data.mini_game.presented_at"
                            :duration-seconds="phase_data.mini_game.color_war.duration_seconds"
                            :disabled="questionExpired"
                            @click="submitColorClicks"
                        />

                        <RoyalSecretCodeGame
                            :team-label="teamLabel"
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'royal_secret_code' &&
                                phase_data.mini_game.royal_secret_code &&
                                phase_data.mini_game.question
                            "
                            class="mt-7"
                            :images="phase_data.mini_game.question.metadata?.images ?? []"
                            :state="phase_data.mini_game.royal_secret_code.own"
                            :progress="phase_data.mini_game.royal_secret_code.progress"
                            :remaining-seconds="remainingSeconds"
                            :disabled="busy || viewer.is_staff || questionExpired || phase_data.mini_game.royal_secret_code.own?.completed"
                            @submit="submitSecretCode"
                        />

                        <div
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'mystery_images' &&
                                phase_data.mini_game.question
                            "
                            class="mt-7"
                        >
                            <MysteryImagesGame
                                :metadata="(phase_data.mini_game.question.metadata ?? {}) as MysteryImagesMetadata"
                                :state="phase_data.mini_game.mystery_images"
                                :round="phase_data.mini_game.position"
                                :rounds="phase_data.mini_game.question_count"
                                :disabled="busy || viewer.is_staff"
                                :team-label="teamLabel"
                                @guess="submitMysteryGuess"
                                @expired="refresh"
                            />
                            <p
                                v-if="actionError"
                                class="mt-3 rounded-xl border border-rose-300/30 bg-rose-300/10 p-3 text-sm font-bold text-rose-200"
                            >
                                {{ actionError }}
                            </p>
                        </div>

                        <div
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'royal_reflex' &&
                                phase_data.mini_game.royal_reflex
                            "
                            class="mt-7"
                        >
                            <RoyalReflexGame
                                :state="phase_data.mini_game.royal_reflex"
                                :round="phase_data.mini_game.position"
                                :rounds="phase_data.mini_game.question_count"
                                :viewer-team-id="viewer.team_id"
                                :is-staff="viewer.is_staff"
                                :team-label="teamLabel"
                                @press="pressReflex"
                            />
                            <p
                                v-if="actionError"
                                class="mt-3 rounded-xl border border-rose-300/30 bg-rose-300/10 p-3 text-sm font-bold text-rose-200"
                            >
                                {{ actionError }}
                            </p>
                        </div>

                        <div
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'royal_sequence' &&
                                phase_data.mini_game.royal_sequence
                            "
                            class="mt-7"
                        >
                            <RoyalSequenceGame
                                :state="phase_data.mini_game.royal_sequence"
                                :position="phase_data.mini_game.position"
                                :rounds="phase_data.mini_game.question_count"
                                :is-staff="viewer.is_staff"
                                :disabled="busy"
                                :team-label="teamLabel"
                                @submit="submitSequence"
                                @expired="refresh"
                            />
                            <p
                                v-if="actionError"
                                class="mt-3 rounded-xl border border-rose-300/30 bg-rose-300/10 p-3 text-sm font-bold text-rose-200"
                            >
                                {{ actionError }}
                            </p>
                        </div>

                        <div
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'royal_minefield' &&
                                phase_data.mini_game.royal_minefield
                            "
                            class="mt-7"
                        >
                            <RoyalMinefieldGame
                                :state="phase_data.mini_game.royal_minefield"
                                :viewer-team-id="viewer.team_id"
                                :is-staff="viewer.is_staff"
                                :team-label="teamLabel"
                                @pick="pickMinefieldCell"
                                @expired="refresh"
                            />
                            <p
                                v-if="actionError"
                                class="mt-3 rounded-xl border border-rose-300/30 bg-rose-300/10 p-3 text-sm font-bold text-rose-200"
                            >
                                {{ actionError }}
                            </p>
                        </div>

                        <LettersInFolieGame
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'word_scramble' &&
                                phase_data.mini_game.question
                            "
                            class="mt-7"
                            :metadata="phase_data.mini_game.question.metadata ?? {}"
                            :state="phase_data.mini_game.word"
                            :remaining-seconds="remainingSeconds"
                            :attempt-url="route('games.letters.attempt', { game: game.code })"
                            :disabled="viewer.is_staff || phase_data.mini_game.has_answered"
                        />

                        <div
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'count_words' &&
                                phase_data.mini_game.question
                            "
                            class="mt-7"
                        >
                            <CountWordsRoyalGame
                                v-model="answer"
                                :metadata="phase_data.mini_game.question.metadata ?? {}"
                                :remaining-seconds="remainingSeconds"
                                :disabled="busy || viewer.is_staff || phase_data.mini_game.has_answered || questionExpired"
                                :revealed="phase_data.mini_game.all_answered"
                                :correct-count="phase_data.mini_game.count_words?.correct_count"
                                :results="phase_data.mini_game.count_words?.results ?? []"
                                @submit="submitAnswer"
                            />
                            <button
                                v-if="phase_data.mini_game.all_answered && !viewer.is_staff"
                                type="button"
                                class="royal-button royal-button--gold mt-5 w-full"
                                :disabled="busy"
                                @click="continueRevealGame('count-words')"
                            >
                                {{ phase_data.mini_game.position === 3 ? 'Voir le classement final' : 'Manche suivante' }}
                            </button>
                        </div>

                        <MysteryTimerGame
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'mystery_timer' &&
                                phase_data.mini_game.question
                            "
                            class="mt-7"
                            :metadata="phase_data.mini_game.question.metadata ?? {}"
                            :presented-at="phase_data.mini_game.presented_at"
                            :has-stopped="phase_data.mini_game.has_answered"
                            :all-answered="phase_data.mini_game.all_answered"
                            :results="phase_data.mini_game.mystery_timer?.results ?? []"
                            :disabled="busy || viewer.is_staff || questionExpired"
                            :can-continue="!viewer.is_staff"
                            @stop="stopMysteryTimer"
                            @continue="continueRevealGame('mystery-timer')"
                        />

                        <RoyalPuzzleGame
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'royal_puzzle' &&
                                phase_data.mini_game.question
                            "
                            class="mt-7"
                            :metadata="phase_data.mini_game.question.metadata ?? {}"
                            :presented-at="phase_data.mini_game.presented_at"
                            :has-answered="phase_data.mini_game.has_answered"
                            :all-answered="phase_data.mini_game.all_answered"
                            :results="phase_data.mini_game.royal_puzzle?.results ?? []"
                            :disabled="viewer.is_staff"
                            :can-continue="!viewer.is_staff"
                            @finish="finishRoyalPuzzle"
                            @continue="continueRevealGame('royal-puzzle')"
                        />

                        <ClickRoyalGame
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                phase_data.mini_game.type.slug === 'click_royal' &&
                                phase_data.mini_game.question
                            "
                            class="mt-7"
                            :metadata="phase_data.mini_game.question.metadata ?? {}"
                            :presented-at="phase_data.mini_game.presented_at"
                            :has-answered="phase_data.mini_game.has_answered"
                            :all-answered="phase_data.mini_game.all_answered"
                            :eligible="phase_data.mini_game.click_royal?.eligible ?? true"
                            :results="phase_data.mini_game.click_royal?.results ?? []"
                            :disabled="viewer.is_staff"
                            :can-continue="!viewer.is_staff"
                            @finish="finishClickRoyal"
                            @continue="continueRevealGame('click-royal')"
                        />

                        <div
                            v-if="
                                phase_data.mini_game.status === 'active' &&
                                ![
                                    'visual_memory',
                                    'royal_pyramid',
                                    'royal_baccalaureate',
                                    'extreme_wheel',
                                    'rock_paper_scissors',
                                    'royal_duel',
                                    'royal_number',
                                    'royal_coin_flip',
                                    'color_war',
                                    'royal_secret_code',
                                    'mystery_images',
                                    'royal_reflex',
                                    'royal_sequence',
                                    'royal_minefield',
                                    'word_scramble',
                                    'count_words',
                                    'mystery_timer',
                                    'royal_puzzle',
                                    'click_royal',
                                ].includes(phase_data.mini_game.type.slug) &&
                                !viewer.is_staff &&
                                !phase_data.mini_game.has_answered
                            "
                            class="mt-7"
                        >
                            <LogicPuzzleInteraction
                                v-if="phase_data.mini_game.question && phase_data.mini_game.type.slug === 'logic'"
                                v-model="answer"
                                :question="phase_data.mini_game.question"
                                :disabled="busy || questionExpired"
                                @submit="submitAnswer"
                            />
                            <MiniGameInteraction
                                v-else-if="phase_data.mini_game.question"
                                v-model="answer"
                                :mechanic="phase_data.mini_game.type.mechanic"
                                :input-type="phase_data.mini_game.type.input_type"
                                :question="phase_data.mini_game.question"
                                :cover-image="phase_data.mini_game.type.cover_image"
                                :disabled="busy || questionExpired"
                                @submit="submitAnswer"
                            />
                            <button
                                class="royal-button royal-button--gold mt-5 w-full sm:w-auto"
                                :disabled="busy || answer === '' || questionExpired"
                                @click="submitAnswer"
                            >
                                {{ phase_data.mini_game.type.slug === 'logic' ? 'Valider ma solution' : 'Verrouiller ma réponse' }}
                            </button>
                            <p
                                v-if="actionError"
                                class="mt-3 rounded-xl border border-rose-300/30 bg-rose-300/10 p-3 text-sm font-bold text-rose-200"
                            >
                                {{ actionError }}
                            </p>
                        </div>
                        <div
                            v-else-if="
                                phase_data.mini_game.status === 'active' &&
                                ![
                                    'visual_memory',
                                    'royal_pyramid',
                                    'rock_paper_scissors',
                                    'royal_duel',
                                    'royal_number',
                                    'royal_coin_flip',
                                    'color_war',
                                    'royal_secret_code',
                                    'mystery_images',
                                    'royal_reflex',
                                    'royal_sequence',
                                    'royal_minefield',
                                    'word_scramble',
                                    'count_words',
                                    'mystery_timer',
                                    'royal_puzzle',
                                    'click_royal',
                                ].includes(phase_data.mini_game.type.slug) &&
                                phase_data.mini_game.has_answered
                            "
                            class="mt-7 flex items-center gap-3 rounded-2xl border border-emerald-300/20 bg-emerald-300/10 p-5 text-emerald-200"
                        >
                            <LockKeyhole class="h-6 w-6" /><strong>Réponse enregistrée. En attente des autres joueurs.</strong>
                        </div>
                    </article>
                    <aside class="royal-glass p-6">
                        <template v-if="phase_data.mini_game.status === 'active' && phase_data.mini_game.type.slug === 'visual_memory'">
                            <p class="text-sm font-bold uppercase tracking-[0.18em] text-violet-200/60">Classement des joueurs</p>
                            <div class="mt-4 space-y-3">
                                <div
                                    v-for="(entry, index) in phase_data.mini_game.memory_leaderboard"
                                    :key="entry.participant.id"
                                    class="flex items-center gap-2 rounded-xl bg-white/5 p-2.5"
                                >
                                    <span class="w-5 text-center text-sm font-black text-amber-200">{{ index + 1 }}</span>
                                    <PlayerAvatar :avatar="entry.participant.avatar" size="sm" />
                                    <div class="min-w-0 flex-1">
                                        <strong class="block truncate text-sm">{{ entry.participant.nickname }}</strong>
                                        <small class="text-violet-100/45"
                                            >{{ entry.matched_pairs }}/8 · {{ entry.error_count }} erreur{{ entry.error_count > 1 ? 's' : '' }}</small
                                        >
                                    </div>
                                    <span class="text-xs font-bold text-cyan-200">{{
                                        entry.duration_ms === null ? 'En jeu' : `${(entry.duration_ms / 1000).toFixed(1)} s`
                                    }}</span>
                                </div>
                            </div>
                            <p class="mt-4 text-xs leading-relaxed text-violet-100/45">
                                Classement : paires correctes, puis moins d'erreurs, puis temps le plus rapide.
                            </p>
                        </template>
                        <template
                            v-else-if="
                                phase_data.mini_game.status === 'active' &&
                                ['mystery_images', 'royal_reflex', 'royal_sequence', 'royal_minefield'].includes(phase_data.mini_game.type.slug)
                            "
                        >
                            <p class="text-sm font-bold uppercase tracking-[0.18em] text-violet-200/60">Règles express</p>
                            <ul v-if="phase_data.mini_game.type.slug === 'mystery_images'" class="mt-4 space-y-2 text-sm text-violet-100/65">
                                <li>Le nombre de cases indique le nombre de lettres.</li>
                                <li>Un mot correct termine la manche pour toute votre équipe.</li>
                                <li>Chaque mauvaise proposition compte comme une erreur.</li>
                                <li>Le mot est révélé à la fin de chaque manche.</li>
                            </ul>
                            <ul v-else-if="phase_data.mini_game.type.slug === 'royal_sequence'" class="mt-4 space-y-2 text-sm text-violet-100/65">
                                <li>Les éléments apparaissent un par un, puis disparaissent.</li>
                                <li>Une seule réponse collective par équipe.</li>
                                <li>100 points par élément à sa position exacte.</li>
                                <li>Une même couleur ou un même objet peut revenir dans les niveaux avancés.</li>
                            </ul>
                            <ul v-else-if="phase_data.mini_game.type.slug === 'royal_minefield'" class="mt-4 space-y-2 text-sm text-violet-100/65">
                                <li>Les équipes jouent à tour de rôle ; le capitaine choisit la case.</li>
                                <li>Une bombe remet le score de l’équipe à zéro.</li>
                                <li>Sans choix à temps, une case est ouverte au hasard.</li>
                                <li>Égalité en tête : petite grille avec une seule bombe.</li>
                            </ul>
                            <ul v-else class="mt-4 space-y-2 text-sm text-violet-100/65">
                                <li>Un seul clic compté par joueur et par manche.</li>
                                <li>Le bouton gris reste cliquable : un clic trop tôt est un faux départ.</li>
                                <li>Le serveur fixe le signal et départage les clics.</li>
                                <li>Égalité finale : manche supplémentaire entre les équipes ex æquo.</li>
                            </ul>
                        </template>
                        <template v-else>
                            <p class="text-sm font-bold uppercase tracking-[0.18em] text-violet-200/60">
                                {{ phase_data.mini_game.status === 'briefing' ? 'Joueurs prêts' : 'Réponses reçues' }}
                            </p>
                            <p class="mt-3 text-4xl font-black">
                                {{
                                    phase_data.mini_game.status === 'briefing' ? phase_data.mini_game.ready_count : phase_data.mini_game.answer_count
                                }}
                                <span class="text-lg text-violet-100/40">/ {{ phase_data.mini_game.participant_count }}</span>
                            </p>
                            <p class="mt-4 text-sm text-violet-100/50">
                                {{
                                    phase_data.mini_game.status === 'briefing'
                                        ? "L'organisateur peut lancer l'épreuve même si tout le monde n'est pas prêt."
                                        : phase_data.mini_game.type.slug === 'royal_duel'
                                          ? 'Les capitaines jouent pour leur équipe ; les cartes restent secrètes jusqu’au double dépôt.'
                                          : playersMode
                                            ? 'Chaque joueur répond pour lui-même : il est classé seul et ses points vont à son équipe.'
                                            : "La majorité décide pour l'équipe. En cas d'égalité, la réponse du capitaine tranche."
                                }}
                            </p>
                        </template>
                    </aside>
                </section>

                <section v-else-if="game.current_phase?.value === 'ranking' && phase_data.players" class="royal-glass mt-5 p-6 sm:p-8">
                    <Trophy class="h-10 w-10 text-amber-300" />
                    <h2 class="mt-3 text-3xl font-black">Classement des joueurs · {{ phase_data.mini_game_name }}</h2>
                    <p class="mt-2 text-sm text-violet-100/55">
                        Chaque joueur marque des points pour son équipe : 1ᵉʳ +300 · 2ᵉ +200 · 3ᵉ +100 · les autres joueurs +50. Un joueur qui n’a pas
                        joué ne marque rien.
                    </p>
                    <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div
                            v-for="(entry, index) in phase_data.players.teams"
                            :key="entry.team.id"
                            class="ranking-reveal rounded-2xl border p-4"
                            :class="index === 0 ? 'ranking-reveal--first border-amber-300/50 bg-amber-300/10' : 'border-white/10 bg-white/5'"
                        >
                            <div class="flex items-center gap-2">
                                <TeamAvatar :avatar="teamAvatar(entry.team)" :color="entry.team.color" size="sm" />
                                <strong class="min-w-0 flex-1 truncate">{{ teamLabel(entry.team) }}</strong>
                            </div>
                            <p class="mt-2 text-2xl font-black text-amber-200">+{{ entry.points }} pts</p>
                            <small v-if="index === 0" class="text-amber-100/80">Désigne le joueur envoyé en liquidation</small>
                        </div>
                    </div>
                    <div class="mt-6 space-y-2">
                        <div
                            v-for="(entry, index) in phase_data.players.entries"
                            :key="entry.participant_id"
                            class="ranking-reveal flex items-center gap-3 rounded-2xl border border-white/10 bg-white/5 p-3"
                            :style="{ animationDelay: `${Math.min(2.4, (phase_data.players.entries.length - 1 - index) * 0.12)}s` }"
                        >
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-black/20 font-black">{{
                                entry.position ?? '—'
                            }}</span>
                            <TeamAvatar :avatar="entry.avatar" :color="entry.team.color" size="sm" />
                            <span class="min-w-0 flex-1">
                                <strong class="block truncate" :class="{ 'text-amber-200': entry.participant_id === viewer.participant_id }">{{
                                    entry.nickname
                                }}</strong>
                                <small class="block truncate" :style="{ color: entry.team.color }">{{ teamLabel(entry.team) }}</small>
                            </span>
                            <span
                                v-if="entry.cancelled"
                                class="shrink-0 rounded-full bg-rose-500/20 px-2.5 py-1 text-xs font-black text-rose-200"
                                title="Carton Rouge : ses points ne comptent pas"
                                >Carton rouge</span
                            >
                            <span v-else-if="entry.position === null" class="shrink-0 text-xs font-bold text-violet-100/40">n’a pas joué</span>
                            <b class="shrink-0 text-lg text-amber-200">+{{ entry.points }}</b>
                        </div>
                    </div>
                </section>

                <section v-else-if="game.current_phase?.value === 'ranking' && phase_data.ranking" class="royal-glass mt-5 p-6 sm:p-8">
                    <Trophy class="h-10 w-10 text-amber-300" />
                    <h2 class="mt-3 text-3xl font-black">Classement · {{ phase_data.mini_game_name }}</h2>
                    <p class="mt-2 text-sm text-violet-100/55">
                        Bonus de classement pour chaque équipe : 1ʳᵉ +300 · 2ᵉ +200 · 3ᵉ +100 · suivantes +50 points.
                    </p>
                    <div
                        v-if="phase_data.auction_advantage"
                        class="mt-4 flex items-center gap-3 rounded-2xl border border-amber-300/30 bg-amber-300/10 p-4"
                    >
                        <TeamAvatar
                            :avatar="teamAvatar(phase_data.auction_advantage.team)"
                            :color="phase_data.auction_advantage.team.color"
                            size="sm"
                        />
                        <p class="min-w-0 text-sm text-violet-100/75">
                            <b class="text-amber-200">{{ phase_data.auction_advantage.name }}</b> pour
                            {{ teamLabel(phase_data.auction_advantage.team) }} :
                            {{ phase_data.auction_advantage.description }}
                        </p>
                    </div>
                    <div class="mt-6 space-y-3">
                        <div
                            v-for="(entry, index) in phase_data.ranking"
                            :key="entry.id"
                            class="ranking-reveal flex items-center gap-4 rounded-2xl border border-white/10 bg-white/5 p-4"
                            :class="{ 'ranking-reveal--first': index === 0 }"
                            :style="{ animationDelay: `${(phase_data.ranking.length - 1 - index) * rankingStep}s` }"
                        >
                            <span class="grid h-10 w-10 place-items-center rounded-full bg-black/20 text-lg font-black">{{ index + 1 }}</span>
                            <span
                                class="shrink-0 rounded-full bg-amber-300/15 px-2.5 py-1 text-xs font-black text-amber-200"
                                :title="'Bonus de classement crédité à la fin du classement'"
                                >+{{ rankingBonus(index, entry.team_id) }}</span
                            >
                            <TeamAvatar :avatar="teamAvatar(entry.team)" :color="entry.team.color" size="sm" />
                            <strong class="flex-1">{{ teamLabel(entry.team) }}</strong>
                            <span v-if="phase_data.mini_game_slug === 'visual_memory'" class="text-right">
                                <b class="text-xl text-amber-200">{{ entry.correct_answers }}/8</b>
                                <small class="ml-1 text-violet-100/40"
                                    >paires · {{ entry.error_count }} erreur{{ entry.error_count > 1 ? 's' : '' }} ·
                                    {{ (entry.response_time_ms / 1000).toFixed(1) }} s</small
                                >
                            </span>
                            <span v-else-if="phase_data.mini_game_slug === 'word_scramble'" class="text-right">
                                <b class="text-xl text-amber-200">{{ entry.correct_answers }}/3 mots</b>
                                <small class="ml-1 text-violet-100/40"
                                    >· {{ entry.error_count }} erreur{{ entry.error_count > 1 ? 's' : '' }} ·
                                    {{ (entry.response_time_ms / 1000).toFixed(1) }} s</small
                                >
                            </span>
                            <span v-else-if="phase_data.mini_game_slug === 'rock_paper_scissors'" class="text-right">
                                <b class="text-xl text-amber-200">{{ entry.score }} victoire{{ entry.score > 1 ? 's' : '' }}</b>
                            </span>
                            <span v-else-if="phase_data.mini_game_slug === 'royal_duel'" class="text-right">
                                <b class="text-xl text-amber-200">{{ entry.score }} point{{ entry.score > 1 ? 's' : '' }} / 5</b>
                                <small class="ml-1 text-violet-100/40">5 confrontations</small>
                            </span>
                            <span v-else-if="phase_data.mini_game_slug === 'count_words'" class="text-right">
                                <b class="text-xl text-amber-200">{{ entry.correct_answers }}/3 exactes · {{ entry.score }} pts</b>
                                <small class="ml-1 text-violet-100/40"
                                    >écart cumulé {{ entry.error_count }} · {{ (entry.response_time_ms / 1000).toFixed(1) }} s</small
                                >
                            </span>
                            <span v-else-if="phase_data.mini_game_slug === 'mystery_timer'" class="text-right">
                                <b class="text-xl text-amber-200">écart {{ (entry.error_count / 1000).toFixed(2) }} s</b>
                                <small class="ml-1 text-violet-100/40">arrêt à {{ (entry.response_time_ms / 1000).toFixed(2) }} s</small>
                            </span>
                            <span v-else-if="phase_data.mini_game_slug === 'royal_puzzle'" class="text-right">
                                <b class="text-xl text-amber-200">{{ 16 - entry.error_count }}/16 pièces · {{ entry.score }} pts</b>
                                <small class="ml-1 text-violet-100/40"
                                    >{{ (entry.response_time_ms / 1000).toFixed(1) }} s · {{ entry.moves_count }} déplacements</small
                                >
                            </span>
                            <span v-else-if="phase_data.mini_game_slug === 'click_royal'" class="text-right">
                                <b class="text-xl text-amber-200">{{ entry.score }} clics</b>
                                <small v-if="entry.tie_break_score" class="ml-1 text-violet-100/40">duel : {{ entry.tie_break_score }} clics</small>
                            </span>
                            <span v-else-if="phase_data.mini_game_slug === 'color_war'" class="text-right">
                                <b class="text-xl text-amber-200">{{ entry.correct_answers }} clics</b>
                                <small class="ml-1 text-violet-100/40">{{ entry.score >= 100000 ? 'camp gagnant' : 'camp adverse' }}</small>
                            </span>
                            <span v-else-if="phase_data.mini_game_slug === 'mystery_images'" class="text-right">
                                <b class="text-xl text-amber-200">{{ entry.correct_answers }}/3 mots</b>
                                <small class="ml-1 text-violet-100/40"
                                    >{{ entry.error_count }} erreur{{ entry.error_count > 1 ? 's' : '' }} ·
                                    {{ (entry.response_time_ms / 1000).toFixed(1) }} s</small
                                >
                            </span>
                            <span v-else-if="phase_data.mini_game_slug === 'royal_reflex'" class="text-right">
                                <b class="text-xl text-amber-200">{{ entry.score - 100000 }} pts</b>
                                <small class="ml-1 text-violet-100/40"
                                    >{{ entry.correct_answers }} manche(s) gagnée(s) · {{ entry.error_count }} faux départ(s)</small
                                >
                            </span>
                            <span v-else-if="phase_data.mini_game_slug === 'royal_sequence'" class="text-right">
                                <b class="text-xl text-amber-200">{{ entry.correct_answers }} positions · {{ entry.score }} pts</b>
                                <small class="ml-1 text-violet-100/40"
                                    >{{ entry.tie_break_score }} parfaite(s) · {{ (entry.response_time_ms / 1000).toFixed(1) }} s</small
                                >
                            </span>
                            <span v-else-if="phase_data.mini_game_slug === 'royal_minefield'" class="text-right">
                                <b class="text-xl text-amber-200">{{ entry.score }} pts</b>
                                <small class="ml-1 text-violet-100/40">{{ entry.correct_answers }} case(s) · {{ entry.error_count }} bombe(s)</small>
                            </span>
                            <span v-else-if="phase_data.mini_game_slug === 'royal_secret_code'" class="text-right">
                                <b class="text-xl text-amber-200">{{ entry.correct_answers }}/5 positions</b>
                                <small class="ml-1 text-violet-100/40"
                                    >{{ entry.error_count }} tentative(s) · {{ (entry.response_time_ms / 1000).toFixed(1) }} s</small
                                >
                            </span>
                            <span v-else class="text-right"
                                ><b class="text-xl text-amber-200">{{ entry.score }}</b
                                ><small class="ml-1 text-violet-100/40">pts · {{ (entry.response_time_ms / 1000).toFixed(1) }} s</small></span
                            >
                        </div>
                    </div>
                    <div v-if="phase_data.secret_code_reveal" class="mt-7 rounded-3xl border border-amber-300/20 bg-amber-300/5 p-5">
                        <p class="text-sm font-black uppercase tracking-[.18em] text-amber-200">Combinaison révélée</p>
                        <div class="mt-4 grid grid-cols-5 gap-2">
                            <div
                                v-for="imageId in phase_data.secret_code_reveal.order"
                                :key="imageId"
                                class="overflow-hidden rounded-2xl border border-amber-300/25 bg-white/10"
                            >
                                <img
                                    :src="phase_data.secret_code_reveal.images.find((image) => image.id === imageId)?.src"
                                    :alt="phase_data.secret_code_reveal.images.find((image) => image.id === imageId)?.label"
                                    class="aspect-square w-full object-cover"
                                />
                            </div>
                        </div>
                    </div>
                </section>

                <section v-else-if="game.current_phase?.value === 'rewards'" class="royal-glass mt-5 p-7 text-center sm:p-10">
                    <Sparkles class="mx-auto h-12 w-12 text-amber-300" />
                    <template v-if="phase_data.revenge">
                        <p class="mt-4 text-sm font-black uppercase tracking-[0.22em] text-rose-200">Revanche du Dernier</p>
                        <TeamAvatar
                            class="mx-auto mt-5"
                            :avatar="teamAvatar(phase_data.revenge.recipient)"
                            :color="phase_data.revenge.recipient?.color"
                            size="lg"
                        />
                        <h2 class="mt-3 text-3xl font-black">{{ teamLabel(phase_data.revenge.recipient) }} reçoit une carte gratuite</h2>
                        <p class="mt-3 text-violet-100/60">{{ phase_data.revenge.reward_payload.card_name ?? 'Le stock disponible est épuisé.' }}</p>
                    </template>
                    <template v-else>
                        <h2 class="mt-4 text-3xl font-black">Récompenses de l’inauguration</h2>
                        <p class="mt-3 text-violet-100/60">
                            Le classement est verrouillé. La Boutique des Pouvoirs va maintenant accueillir les équipes qualifiées.
                        </p>
                    </template>
                </section>

                <section v-else-if="game.current_phase?.value === 'surprise_event'" class="royal-glass mt-5 overflow-hidden p-7 text-center sm:p-10">
                    <PackageOpen class="royal-gift mx-auto h-14 w-14 text-amber-300" />
                    <template v-if="!phase_data.surprise">
                        <h2 class="mt-4 text-3xl font-black">Aucun événement cette manche</h2>
                        <p class="mt-3 text-violet-100/60">L’arène reste calme… pour le moment.</p>
                    </template>
                    <template v-else-if="phase_data.surprise.status === 'voting'">
                        <p class="mt-4 text-sm font-black uppercase tracking-[0.22em] text-amber-200">Cadeau du Destin</p>
                        <h2 class="mt-3 text-3xl font-black">Choisissez secrètement une équipe</h2>
                        <p class="mt-3 text-violet-100/60">Le vote pour soi-même est autorisé. Seul le nombre de votes reçus est public.</p>
                        <div v-if="phase_data.surprise.can_vote" class="mx-auto mt-7 grid max-w-2xl gap-3 sm:grid-cols-2">
                            <button
                                v-for="team in game.teams.filter((item) => item.status === 'active')"
                                :key="team.id"
                                class="rounded-2xl border p-4 text-left font-black"
                                :class="surpriseTargetId === team.id ? 'border-amber-300 bg-amber-300/10' : 'border-white/10 bg-white/5'"
                                @click="surpriseTargetId = team.id"
                            >
                                <span class="flex items-center gap-3"
                                    ><TeamAvatar :avatar="teamAvatar(team)" :color="team.color" />{{ teamLabel(team) }}</span
                                >
                            </button>
                            <button
                                class="royal-button royal-button--gold sm:col-span-2"
                                :disabled="busy || !surpriseTargetId"
                                @click="submitSurpriseVote"
                            >
                                Verrouiller mon vote
                            </button>
                        </div>
                        <p v-else-if="phase_data.surprise.own_vote_team_id" class="mt-7 font-bold text-emerald-300">Vote secret enregistré.</p>
                        <p class="mt-5 text-sm text-violet-100/45">
                            {{ phase_data.surprise.vote_count }} / {{ phase_data.surprise.eligible_team_count }} équipes ont voté
                        </p>
                    </template>
                    <template v-else-if="phase_data.surprise.status === 'ready_to_open'">
                        <p class="mt-4 text-sm font-black uppercase tracking-[0.22em] text-amber-200">Le vote a parlé</p>
                        <TeamAvatar
                            class="mx-auto mt-5"
                            :avatar="teamAvatar(phase_data.surprise.recipient)"
                            :color="phase_data.surprise.recipient?.color"
                            size="lg"
                        />
                        <h2 class="mt-3 text-3xl font-black">{{ teamLabel(phase_data.surprise.recipient) }} reçoit le cadeau</h2>
                        <button
                            v-if="phase_data.surprise.can_open"
                            class="royal-button royal-button--gold mt-7"
                            :disabled="busy"
                            @click="openDestinyGift"
                        >
                            Ouvrir la boîte mystère
                        </button>
                        <p v-else class="mt-5 text-violet-100/60">Le capitaine bénéficiaire doit ouvrir la boîte.</p>
                    </template>
                    <template v-else>
                        <p class="mt-4 text-sm font-black uppercase tracking-[0.22em] text-amber-200">Destin révélé</p>
                        <TeamAvatar
                            class="mx-auto mt-5"
                            :avatar="teamAvatar(phase_data.surprise.recipient)"
                            :color="phase_data.surprise.recipient?.color"
                            size="lg"
                        />
                        <h2 class="mt-3 text-3xl font-black">{{ teamLabel(phase_data.surprise.recipient) }}</h2>
                        <p class="mt-4 text-xl font-bold">{{ rewardLabel(phase_data.surprise.reward_type, phase_data.surprise.reward_payload) }}</p>
                    </template>
                </section>

                <section v-else-if="game.current_phase?.value === 'power_shop' && phase_data.shop" class="mt-5 grid gap-5 lg:grid-cols-[1fr_300px]">
                    <article class="royal-glass p-6 sm:p-8">
                        <WandSparkles class="h-11 w-11 text-amber-300" />
                        <h2 class="mt-4 text-3xl font-black">Boutique des Pouvoirs</h2>
                        <p class="mt-2 text-violet-100/60">
                            Chaque exemplaire est unique. Votre équipe peut acheter une carte ou quitter la boutique.
                        </p>
                        <div v-if="phase_data.shop.can_shop" class="mt-7 grid gap-4 sm:grid-cols-2">
                            <button
                                v-for="card in phase_data.shop.visible_cards"
                                :key="card.id"
                                class="rounded-3xl border border-violet-300/20 bg-gradient-to-b from-violet-400/15 to-black/10 p-5 text-left transition hover:border-amber-300/50"
                                :disabled="busy"
                                @click="buyCard(card.id)"
                            >
                                <Sparkles class="h-7 w-7 text-amber-300" />
                                <h3 class="mt-4 text-xl font-black">{{ card.definition.name }}</h3>
                                <p class="mt-2 min-h-16 text-sm text-violet-100/55">{{ card.definition.description }}</p>
                                <p class="mt-4 text-lg font-black text-amber-200">{{ card.price }} pts</p>
                            </button>
                            <button
                                v-if="phase_data.shop.mystery_available"
                                class="rounded-3xl border border-amber-300/25 bg-amber-300/10 p-5 text-left"
                                :disabled="busy"
                                @click="buyCard(null, true)"
                            >
                                <PackageOpen class="h-8 w-8 text-amber-300" />
                                <h3 class="mt-4 text-xl font-black">Boîte Mystère</h3>
                                <p class="mt-2 min-h-16 text-sm text-violet-100/55">Une carte aléatoire, différente des deux cartes visibles.</p>
                                <p class="mt-4 text-lg font-black text-amber-200">{{ phase_data.shop.mystery_price }} pts</p>
                            </button>
                        </div>
                        <div v-else class="mt-7 rounded-2xl border border-white/10 bg-white/5 p-5 text-violet-100/60">
                            {{
                                phase_data.shop.visit_status === 'waiting'
                                    ? 'Une autre équipe choisit avant vous.'
                                    : 'Votre équipe ne visite pas la boutique cette manche.'
                            }}
                        </div>
                        <button v-if="phase_data.shop.can_shop" class="mt-5 text-sm font-bold text-violet-200/70" :disabled="busy" @click="skipShop">
                            Quitter sans acheter
                        </button>
                    </article>
                    <aside class="royal-glass p-6">
                        <p class="text-sm font-bold uppercase tracking-wider text-violet-100/45">Inventaire</p>
                        <p class="mt-3 text-4xl font-black">
                            {{ phase_data.shop.inventory_count }}
                            <span class="text-lg text-violet-100/35">/ {{ phase_data.shop.inventory_limit }}</span>
                        </p>
                        <p class="mt-4 text-sm text-violet-100/50">Les prix et les stocks ont été figés au lancement de la partie.</p>
                    </aside>
                </section>

                <section
                    v-else-if="game.current_phase?.value === 'store_distribution' && phase_data.distribution"
                    class="mt-5 grid gap-5 lg:grid-cols-[1fr_300px]"
                >
                    <article class="royal-glass p-6 sm:p-8">
                        <Store class="h-10 w-10 text-amber-300" />
                        <h2 class="mt-4 text-3xl font-black">Répartition des boutiques</h2>
                        <p class="mt-2 text-violet-100/60">
                            {{ teamLabel(phase_data.distribution.winner) }} répartit le lot :
                            {{ storesPerTeam === 1 ? 'une seule boutique par équipe' : `${storesPerTeam} boutiques au plus par équipe` }}, la sienne
                            comprise. Une seule boutique confère l’immunité à son bénéficiaire.
                        </p>
                        <div class="mt-7 space-y-4">
                            <div
                                v-for="allocation in phase_data.distribution.allocations"
                                :key="allocation.id"
                                class="rounded-2xl border border-white/10 bg-white/5 p-4"
                            >
                                <div class="flex flex-wrap items-center gap-3">
                                    <div class="min-w-0 flex-1">
                                        <p class="font-black">{{ allocation.store.name }}</p>
                                        <p class="text-xs uppercase tracking-wider text-violet-100/40">{{ allocation.store.category }}</p>
                                    </div>
                                    <template v-if="phase_data.distribution.can_distribute">
                                        <select
                                            v-model.number="distributionTeams[allocation.store_id]"
                                            class="rounded-xl border border-white/10 bg-slate-950 px-3 py-2 font-bold"
                                        >
                                            <option
                                                v-for="team in game.teams.filter((item) => item.status === 'active')"
                                                :key="team.id"
                                                :value="team.id"
                                                :disabled="
                                                    distributionTeams[allocation.store_id] !== team.id && distributionCount(team.id) >= storesPerTeam
                                                "
                                            >
                                                {{ teamLabel(team) }}
                                            </option>
                                        </select>
                                        <label
                                            class="flex cursor-pointer items-center gap-2 rounded-xl border border-amber-300/20 px-3 py-2 text-sm font-bold text-amber-200"
                                        >
                                            <input v-model.number="immuneStoreId" type="radio" :value="allocation.store_id" />
                                            <Shield class="h-4 w-4" /> Immunité
                                        </label>
                                    </template>
                                    <div v-else-if="allocation.recipient" class="flex items-center gap-2 font-bold">
                                        <TeamAvatar :avatar="teamAvatar(allocation.recipient)" :color="allocation.recipient.color" />
                                        {{ teamLabel(allocation.recipient) }}
                                        <Shield
                                            v-if="phase_data.distribution.immune_store_id === allocation.store_id"
                                            class="h-4 w-4 text-amber-300"
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>
                        <p
                            v-if="distributionError"
                            class="mt-5 rounded-xl border border-rose-300/30 bg-rose-300/10 p-3 text-sm font-bold text-rose-100"
                        >
                            {{ distributionError }}
                        </p>
                        <button
                            v-if="phase_data.distribution.can_distribute"
                            class="royal-button royal-button--gold mt-6 w-full sm:w-auto"
                            :disabled="busy || !immuneStoreId || !distributionIsValid"
                            @click="submitDistribution"
                        >
                            Valider la répartition
                        </button>
                    </article>
                    <aside class="royal-glass p-6">
                        <Shield class="h-8 w-8 text-amber-300" />
                        <h3 class="mt-3 font-black">Règle d’immunité</h3>
                        <p class="mt-2 text-sm text-violet-100/55">
                            L’équipe bénéficiaire ne peut pas être envoyée en liquidation cette manche, sauf s’il ne reste que deux équipes. Son
                            capitaine désignera l’équipe qui part en liquidation.
                        </p>
                    </aside>
                </section>

                <section
                    v-else-if="
                        ['first_liquidation_selection', 'opponent_selection'].includes(game.current_phase?.value ?? '') &&
                        phase_data.liquidation?.players_mode
                    "
                    class="royal-glass mt-5 p-6 sm:p-8"
                >
                    <Swords class="h-11 w-11 text-rose-300" />
                    <h2 class="mt-4 text-3xl font-black">
                        {{ game.current_phase?.value === 'first_liquidation_selection' ? 'Désigner un joueur adverse' : 'Choisir son adversaire' }}
                    </h2>
                    <p class="mt-2 text-violet-100/60" v-if="game.current_phase?.value === 'first_liquidation_selection'">
                        {{ teamLabel(phase_data.liquidation.selector) }} a marqué le plus de points. Son capitaine envoie un joueur d’une autre équipe
                        en liquidation.
                    </p>
                    <p class="mt-2 text-violet-100/60" v-else>
                        <b>{{ phase_data.liquidation.first_player?.nickname }}</b> est envoyé en liquidation et choisit son adversaire dans une autre
                        équipe. Le gagnant prend à l’équipe adverse les points que le perdant a marqués pendant cette manche.
                    </p>
                    <p
                        v-if="!phase_data.liquidation.can_choose"
                        class="mt-5 rounded-2xl border border-violet-300/15 bg-violet-300/10 p-4 font-bold text-violet-100/70"
                    >
                        {{
                            game.current_phase?.value === 'first_liquidation_selection'
                                ? `En attente du capitaine de ${teamLabel(phase_data.liquidation.selector)}.`
                                : `En attente de ${phase_data.liquidation.first_player?.nickname ?? 'du joueur désigné'}.`
                        }}
                        Sans choix à la fin du chrono, un joueur est tiré au sort.
                    </p>
                    <div class="mt-7 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <button
                            v-for="player in phase_data.liquidation.eligible_players ?? []"
                            :key="player.id"
                            class="flex items-center gap-3 rounded-2xl border p-4 text-left transition"
                            :class="
                                selectedPlayerId === player.id
                                    ? 'border-rose-300 bg-rose-300/10'
                                    : 'border-white/10 bg-white/5 hover:border-rose-300/40'
                            "
                            :disabled="!phase_data.liquidation.can_choose"
                            @click="selectedPlayerId = player.id"
                        >
                            <TeamAvatar :avatar="player.avatar" :color="teamOf(player.team_id)?.color ?? '#a78bfa'" size="sm" />
                            <span class="min-w-0 flex-1">
                                <strong class="block truncate">{{ player.nickname }}</strong>
                                <small class="block truncate" :style="{ color: teamOf(player.team_id)?.color }">{{
                                    teamLabel(teamOf(player.team_id))
                                }}</small>
                            </span>
                            <span class="shrink-0 rounded-full bg-amber-300/15 px-2.5 py-1 text-xs font-black text-amber-200"
                                >{{ player.round_points }} pts</span
                            >
                        </button>
                    </div>
                    <button
                        v-if="phase_data.liquidation.can_choose"
                        class="royal-button royal-button--gold mt-6"
                        :disabled="busy || !selectedPlayerId"
                        @click="selectLiquidationPlayer(game.current_phase?.value === 'first_liquidation_selection' ? 'first' : 'opponent')"
                    >
                        Confirmer ce choix
                    </button>
                </section>

                <section
                    v-else-if="
                        ['first_liquidation_selection', 'opponent_selection'].includes(game.current_phase?.value ?? '') && phase_data.liquidation
                    "
                    class="royal-glass mt-5 p-6 sm:p-8"
                >
                    <Swords class="h-11 w-11 text-rose-300" />
                    <h2 class="mt-4 text-3xl font-black">
                        {{ game.current_phase?.value === 'first_liquidation_selection' ? 'Désigner la première équipe' : 'Choisir son adversaire' }}
                    </h2>
                    <p class="mt-2 text-violet-100/60" v-if="game.current_phase?.value === 'first_liquidation_selection'">
                        {{ teamLabel(phase_data.liquidation.selector) }} a reçu le magasin immunisé. Son capitaine doit désigner l’équipe qui part en
                        liquidation.
                    </p>
                    <p class="mt-2 text-violet-100/60" v-else>
                        {{ teamLabel(phase_data.liquidation.first_team) }} a été envoyée en liquidation. Son capitaine choisit maintenant l’équipe
                        qu’elle affrontera.
                    </p>
                    <p
                        v-if="!phase_data.liquidation.can_choose"
                        class="mt-5 rounded-2xl border border-violet-300/15 bg-violet-300/10 p-4 font-bold text-violet-100/70"
                    >
                        En attente du capitaine de
                        {{
                            game.current_phase?.value === 'first_liquidation_selection'
                                ? teamLabel(phase_data.liquidation.selector)
                                : teamLabel(phase_data.liquidation.first_team)
                        }}.
                    </p>
                    <div class="mt-7 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <button
                            v-for="team in phase_data.liquidation.eligible_teams"
                            :key="team.id"
                            class="rounded-2xl border p-5 text-left transition"
                            :class="
                                selectedTeamId === team.id ? 'border-rose-300 bg-rose-300/10' : 'border-white/10 bg-white/5 hover:border-rose-300/40'
                            "
                            :disabled="!phase_data.liquidation.can_choose"
                            @click="selectedTeamId = team.id"
                        >
                            <TeamAvatar class="mb-3" :avatar="teamAvatar(team)" :color="team.color" size="sm" />
                            <strong>{{ teamLabel(team) }}</strong>
                            <small v-if="!playersMode" class="mt-1 block text-violet-100/45">{{ team.stores_count ?? 0 }} boutique(s)</small>
                        </button>
                    </div>
                    <button
                        v-if="phase_data.liquidation.can_choose"
                        class="royal-button royal-button--gold mt-6"
                        :disabled="busy || !selectedTeamId"
                        @click="selectLiquidationTeam(game.current_phase?.value === 'first_liquidation_selection' ? 'first' : 'opponent')"
                    >
                        Confirmer ce choix
                    </button>
                </section>

                <section
                    v-else-if="game.current_phase?.value === 'liquidation' && phase_data.liquidation"
                    class="mt-5 grid gap-5 lg:grid-cols-[1fr_300px]"
                >
                    <article class="royal-glass p-6 sm:p-8">
                        <div class="flex flex-wrap items-center justify-between gap-4">
                            <div class="flex items-center gap-3 text-lg font-black">
                                <span class="flex items-center gap-2" :style="{ color: phase_data.liquidation.first_team?.color }"
                                    ><TeamAvatar
                                        :avatar="teamAvatar(phase_data.liquidation.first_team)"
                                        :color="phase_data.liquidation.first_team?.color"
                                    />{{ phase_data.liquidation.first_player?.nickname ?? teamLabel(phase_data.liquidation.first_team) }}</span
                                >
                                <span class="text-rose-300">VS</span>
                                <span class="flex items-center gap-2" :style="{ color: phase_data.liquidation.second_team?.color }"
                                    ><TeamAvatar
                                        :avatar="teamAvatar(phase_data.liquidation.second_team)"
                                        :color="phase_data.liquidation.second_team?.color"
                                    />{{ phase_data.liquidation.second_player?.nickname ?? teamLabel(phase_data.liquidation.second_team) }}</span
                                >
                            </div>
                            <span class="rounded-full bg-white/5 px-3 py-2 font-bold"
                                >{{ phase_data.liquidation.position }}/{{ phase_data.liquidation.question_count }}</span
                            >
                        </div>
                        <RpsDuelGame
                            v-if="phase_data.liquidation.duel_mode === 'rps' && phase_data.liquidation.rps_players"
                            v-model="answer"
                            class="mt-7"
                            :players="phase_data.liquidation.rps_players"
                            :scores="{
                                [phase_data.liquidation.first_team?.id ?? 0]: phase_data.liquidation.first_score,
                                [phase_data.liquidation.second_team?.id ?? 0]: phase_data.liquidation.second_score,
                            }"
                            :reveal="phase_data.liquidation.rps_reveal ?? []"
                            :viewer-participant-id="viewer.participant_id"
                            :all-answered="phase_data.liquidation.answer_count >= 2"
                            :can-continue="phase_data.liquidation.can_play"
                            :disabled="busy || !phase_data.liquidation.can_play || phase_data.liquidation.has_answered || questionExpired"
                            @submit="submitLiquidationAnswer"
                            @continue="continueRps('liquidation')"
                        />
                        <ColorWarGame
                            :team-label="teamLabel"
                            v-else-if="phase_data.liquidation.duel_mode === 'color_war' && phase_data.liquidation.color_war"
                            class="mt-7"
                            :teams="phase_data.liquidation.color_war.teams"
                            :assignments="phase_data.liquidation.color_war.assignments"
                            :red-clicks="phase_data.liquidation.color_war.red_clicks"
                            :blue-clicks="phase_data.liquidation.color_war.blue_clicks"
                            :personal-clicks="phase_data.liquidation.color_war.personal_clicks"
                            :viewer-color="phase_data.liquidation.color_war.viewer_color"
                            :presented-at="phase_data.liquidation.color_war.presented_at"
                            :duration-seconds="30"
                            :disabled="questionExpired"
                            @click="submitColorClicks"
                        />
                        <h2 v-else class="mt-8 text-2xl font-black leading-tight sm:text-4xl">{{ phase_data.liquidation.question?.prompt }}</h2>
                        <div
                            v-if="
                                !['rps', 'color_war'].includes(phase_data.liquidation.duel_mode ?? '') &&
                                phase_data.liquidation.is_duelist &&
                                !phase_data.liquidation.has_answered
                            "
                            class="mt-7"
                        >
                            <MiniGameInteraction
                                v-if="phase_data.liquidation.question"
                                v-model="answer"
                                :mechanic="phase_data.liquidation.type?.mechanic ?? 'choice-grid'"
                                :input-type="phase_data.liquidation.type?.input_type ?? (phase_data.liquidation.question.options ? 'choice' : 'text')"
                                :question="phase_data.liquidation.question"
                                :cover-image="phase_data.liquidation.type?.cover_image"
                                :disabled="busy || questionExpired"
                                @submit="submitLiquidationAnswer"
                            />
                            <button
                                class="royal-button royal-button--gold mt-5"
                                :disabled="busy || answer === '' || questionExpired"
                                @click="submitLiquidationAnswer"
                            >
                                Verrouiller ma réponse
                            </button>
                            <p
                                v-if="actionError"
                                class="mt-3 rounded-xl border border-rose-300/30 bg-rose-300/10 p-3 text-sm font-bold text-rose-200"
                            >
                                {{ actionError }}
                            </p>
                        </div>
                        <div
                            v-else-if="!['rps', 'color_war'].includes(phase_data.liquidation.duel_mode ?? '') && phase_data.liquidation.has_answered"
                            class="mt-7 rounded-2xl border border-emerald-300/20 bg-emerald-300/10 p-5 font-bold text-emerald-200"
                        >
                            Réponse enregistrée.
                        </div>
                    </article>
                    <aside class="royal-glass p-6 text-center">
                        <p class="text-sm font-bold uppercase tracking-wider text-violet-100/50">Score du duel</p>
                        <p class="mt-4 text-5xl font-black">
                            {{ phase_data.liquidation.first_score }} <span class="text-violet-100/25">—</span>
                            {{ phase_data.liquidation.second_score }}
                        </p>
                        <p class="mt-5 text-sm text-violet-100/50">
                            {{ phase_data.liquidation.answer_count }} / {{ phase_data.liquidation.participant_count }} réponses
                        </p>
                        <p class="mt-2 text-xs text-violet-100/40">
                            Départage temps : {{ (phase_data.liquidation.first_response_time_ms / 1000).toFixed(1) }} s ·
                            {{ (phase_data.liquidation.second_response_time_ms / 1000).toFixed(1) }} s
                        </p>
                    </aside>
                </section>

                <section v-else-if="game.current_phase?.value === 'resolution' && phase_data.liquidation" class="royal-glass mt-5 p-8 text-center">
                    <Trophy class="mx-auto h-12 w-12 text-amber-300" />
                    <h2 class="mt-4 text-3xl font-black">
                        {{ duelistOf(phase_data.liquidation.winner?.id)?.nickname ?? teamLabel(phase_data.liquidation.winner) }} remporte le duel
                    </h2>
                    <p
                        class="mx-auto mt-3 w-fit rounded-full px-4 py-1.5 font-bold"
                        :class="
                            phase_data.liquidation.transfer?.outcome === 'bankrupt'
                                ? 'bg-amber-400/15 text-amber-100'
                                : phase_data.liquidation.transfer?.outcome === 'saved'
                                  ? 'bg-sky-400/15 text-sky-100'
                                  : 'bg-rose-500/15 text-rose-100'
                        "
                    >
                        {{
                            phase_data.liquidation.transfer?.outcome === 'player'
                                ? `${duelistOf(phase_data.liquidation.loser?.id)?.nickname ?? teamLabel(phase_data.liquidation.loser)} perd le duel : ${phase_data.liquidation.transfer.points} points passent de ${teamLabel(phase_data.liquidation.loser)} à ${teamLabel(phase_data.liquidation.winner)}. Les deux joueurs restent dans leur équipe.`
                                : phase_data.liquidation.transfer?.outcome === 'bankrupt'
                                  ? `${teamLabel(phase_data.liquidation.loser)} fait faillite : elle perd tout mais reste en jeu.`
                                  : phase_data.liquidation.transfer?.outcome === 'saved'
                                    ? `${teamLabel(phase_data.liquidation.loser)} est sauvée par l’Ange Gardien, mais perd ses biens.`
                                    : `${teamLabel(phase_data.liquidation.loser)} est éliminée.`
                        }}
                    </p>
                    <p v-if="game.rules?.liquidation_mode === 'bankruptcy'" class="mt-2 text-sm text-violet-100/55">
                        Objectif : {{ game.rules.stores_to_win }} boutiques pour gagner la partie.
                    </p>
                    <div v-if="phase_data.liquidation.winner && phase_data.liquidation.loser" class="mx-auto mt-6 grid max-w-xl gap-3">
                        <TransferEffect
                            :from="{
                                name: teamLabel(phase_data.liquidation.loser),
                                avatar: teamAvatar(phase_data.liquidation.loser),
                                color: phase_data.liquidation.loser.color,
                            }"
                            :to="{
                                name: teamLabel(phase_data.liquidation.winner),
                                avatar: teamAvatar(phase_data.liquidation.winner),
                                color: phase_data.liquidation.winner.color,
                            }"
                            kind="stores"
                            :amount="`+${phase_data.liquidation.transfer?.stores ?? 0} boutique${(phase_data.liquidation.transfer?.stores ?? 0) > 1 ? 's' : ''}`"
                            label="Les boutiques du perdant passent au vainqueur"
                        />
                        <TransferEffect
                            size="sm"
                            :from="{
                                name: teamLabel(phase_data.liquidation.loser),
                                avatar: teamAvatar(phase_data.liquidation.loser),
                                color: phase_data.liquidation.loser.color,
                            }"
                            :to="{
                                name: teamLabel(phase_data.liquidation.winner),
                                avatar: teamAvatar(phase_data.liquidation.winner),
                                color: phase_data.liquidation.winner.color,
                            }"
                            kind="points"
                            :amount="`+${phase_data.liquidation.transfer?.points ?? 0} pts`"
                            label="Les points du perdant passent au vainqueur"
                        />
                    </div>
                    <div v-if="phase_data.liquidation.standings?.length" class="mx-auto mt-8 max-w-2xl text-left">
                        <p class="text-center text-xs font-black uppercase tracking-[0.22em] text-amber-200">Classement après la liquidation</p>
                        <div class="mt-4 space-y-2">
                            <div
                                v-for="team in phase_data.liquidation.standings"
                                :key="team.id"
                                class="flex items-center gap-3 rounded-2xl border p-3"
                                :class="
                                    team.status === 'eliminated'
                                        ? 'border-white/5 bg-white/[0.02] opacity-50'
                                        : team.position === 1
                                          ? 'border-amber-300/40 bg-amber-300/10'
                                          : 'border-white/10 bg-white/5'
                                "
                            >
                                <b class="w-6 shrink-0 text-center text-lg text-amber-200">{{
                                    team.status === 'eliminated' ? '—' : team.position
                                }}</b>
                                <TeamAvatar :avatar="team.avatar" :color="team.color" size="sm" />
                                <div class="min-w-0 flex-1">
                                    <strong class="block truncate">{{ team.name }}</strong>
                                    <small v-if="team.status === 'eliminated'" class="text-rose-200">Éliminée</small>
                                    <small v-else-if="team.is_immune" class="inline-flex items-center gap-1 text-amber-200"
                                        ><Shield class="h-3 w-3" /> Immunisée</small
                                    >
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="font-black"><Store class="mr-1 inline h-4 w-4 text-amber-300" />{{ team.stores_count }}</p>
                                    <p class="text-sm text-violet-100/60">{{ team.points }} pts</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section v-else class="royal-glass mt-5 p-8 text-center">
                    <Crown class="mx-auto h-12 w-12 text-amber-300" />
                    <h2 class="mt-4 text-2xl font-black">Préparation de la phase</h2>
                    <p class="mt-2 text-violet-100/60">
                        Les mécaniques de cette étape seront activées dans la phase de développement correspondante.
                    </p>
                </section>
            </div>

            <section v-if="cards.recent_activations?.length" class="royal-glass mt-5 p-5 sm:p-6">
                <div class="flex items-center gap-3">
                    <Sparkles class="h-6 w-6 text-amber-300" />
                    <h2 class="text-lg font-black">Pouvoirs joués cette manche</h2>
                </div>
                <ul class="mt-4 space-y-2">
                    <li
                        v-for="activation in cards.recent_activations"
                        :key="activation.id"
                        class="rounded-xl border p-3 text-sm"
                        :class="activation.failed ? 'border-rose-300/25 bg-rose-300/5' : 'border-white/10 bg-white/5'"
                    >
                        <strong class="text-amber-100">{{ activation.source }}</strong> · {{ activation.card
                        }}<span v-if="activation.targets.length"> → {{ activation.targets.join(', ') }}</span>
                        <span class="mt-1 block" :class="activation.failed ? 'text-rose-200' : 'text-violet-100/60'">{{ activation.result }}</span>
                    </li>
                </ul>
            </section>

            <section v-if="cards.pending_activations.length" class="royal-glass mt-5 border-rose-300/25 p-5 sm:p-6">
                <div v-for="activation in cards.pending_activations" :key="activation.id" class="border-b border-white/10 py-4 last:border-0">
                    <div class="flex flex-wrap items-center gap-3">
                        <Shield class="h-7 w-7 text-rose-300" />
                        <div class="min-w-0 flex-1">
                            <p class="font-black">{{ teamLabel(activation.source_team) }} active {{ activation.definition.name }}</p>
                            <p class="text-sm text-violet-100/50">{{ activation.definition.description }}</p>
                        </div>
                    </div>
                    <div v-if="!activation.has_reacted && viewer.is_captain" class="mt-4 flex flex-wrap gap-2">
                        <template v-for="counter in cards.inventory.filter((card) => card.definition.counter_card)" :key="counter.id">
                            <button
                                v-for="targetId in activation.target_team_ids"
                                :key="`${counter.id}-${targetId}`"
                                class="rounded-xl border border-white/10 px-3 py-2 text-sm font-bold"
                                :disabled="busy"
                                @click="
                                    reactToCard(
                                        activation,
                                        targetId,
                                        counter.id,
                                        counter.definition.key === 'return_to_sender' ? 'reflect' : 'cancel',
                                    )
                                "
                            >
                                {{ counter.definition.name }} · {{ teamLabel(game.teams.find((team) => team.id === targetId)) }}
                            </button>
                        </template>
                        <button
                            v-if="activation.can_refuse && viewer.team_id"
                            class="rounded-xl border border-amber-300/30 px-3 py-2 text-sm font-bold text-amber-200"
                            :disabled="busy"
                            @click="reactToCard(activation, viewer.team_id, null, 'refuse')"
                        >
                            Refuser le cadeau
                        </button>
                    </div>
                    <button class="mt-3 text-sm font-bold text-amber-200" :disabled="busy" @click="resolveCard(activation)">
                        Résoudre après la fenêtre de 10 s
                    </button>
                </div>
            </section>

            <section v-if="cards.latest_reveal" class="royal-glass mt-5 border-cyan-300/25 p-5 sm:p-6">
                <p class="text-xs font-black uppercase tracking-[0.2em] text-cyan-200">
                    Rapport de l’Espion Royal · visible par votre équipe seulement
                </p>
                <h2 class="mt-2 text-xl font-black">{{ cards.latest_reveal.team }}</h2>
                <p class="mt-1 text-lg font-black text-cyan-100">
                    {{ cards.latest_reveal.points }} points<template v-if="!playersMode">
                        · {{ cards.latest_reveal.stores_count }} boutique(s)</template
                    >
                </p>
                <p class="mt-1 text-sm text-cyan-100/70">
                    Cartes : {{ cards.latest_reveal.cards.map((card) => card.name).join(', ') || 'aucune carte' }}
                </p>
            </section>

            <section v-if="cards.inventory.length" class="royal-glass mt-5 p-5 sm:p-6">
                <div class="flex items-center gap-3">
                    <WandSparkles class="h-7 w-7 text-amber-300" />
                    <h2 class="text-xl font-black">Inventaire de l’équipe</h2>
                </div>
                <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <article v-for="card in cards.inventory" :key="card.id" class="rounded-2xl border border-white/10 bg-white/5 p-4">
                        <p class="font-black text-amber-100">{{ card.definition.name }}</p>
                        <p class="mt-2 text-sm text-violet-100/50">{{ card.definition.description }}</p>
                        <p v-if="card.status === 'pending'" class="mt-3 text-xs font-bold text-amber-200">
                            En cours : les cibles peuvent réagir pendant 10 s.
                        </p>
                        <p v-else-if="!card.can_activate && card.windows_label" class="mt-3 text-xs text-violet-100/45">
                            Utilisable pendant : {{ card.windows_label }}
                        </p>
                        <button
                            v-if="card.can_activate && card.status !== 'pending'"
                            class="mt-4 rounded-xl bg-violet-500/25 px-3 py-2 text-sm font-bold"
                            @click="toggleCardPanel(card)"
                        >
                            {{ activeCardId === card.id ? 'Fermer' : 'Activer' }}
                        </button>
                        <div v-if="card.can_activate && activeCardId === card.id" class="mt-4 space-y-3 border-t border-white/10 pt-4">
                            <div v-if="['team', 'two_teams', 'team_store'].includes(card.definition.target_mode ?? '')" class="space-y-2">
                                <label
                                    v-for="team in cards.targets.filter((item) => item.id !== viewer.team_id)"
                                    :key="team.id"
                                    class="flex items-center gap-2 text-sm"
                                    ><input v-model="cardTargetTeams" type="checkbox" :value="team.id" /> {{ teamLabel(team) }}</label
                                >
                            </div>
                            <div
                                v-if="['two_stores', 'team_store'].includes(card.definition.target_mode ?? '')"
                                class="max-h-40 space-y-2 overflow-auto"
                            >
                                <label v-for="storeItem in cardStores(card)" :key="storeItem.id" class="flex items-center gap-2 text-sm"
                                    ><input v-model="cardTargetStores" type="checkbox" :value="storeItem.id" /> {{ storeItem.name }}</label
                                >
                            </div>
                            <p v-if="cardTargetNeeds(card).teams || cardTargetNeeds(card).stores" class="text-xs text-violet-100/50">
                                Choisissez
                                {{
                                    [
                                        cardTargetNeeds(card).teams ? `${cardTargetNeeds(card).teams} équipe(s)` : '',
                                        cardTargetNeeds(card).stores ? `${cardTargetNeeds(card).stores} boutique(s)` : '',
                                    ]
                                        .filter(Boolean)
                                        .join(' et ')
                                }}.
                            </p>
                            <p v-if="cardError" class="rounded-xl border border-rose-300/30 bg-rose-300/10 p-3 text-sm font-bold text-rose-100">
                                {{ cardError }}
                            </p>
                            <button
                                class="royal-button royal-button--gold w-full"
                                :disabled="busy || !cardTargetsReady(card)"
                                @click="activateCard(card)"
                            >
                                Confirmer l’activation
                            </button>
                        </div>
                    </article>
                </div>
            </section>

            <section v-if="viewer.is_staff" class="royal-glass mt-5 flex flex-wrap items-center gap-3 p-4">
                <span class="mr-auto text-sm font-bold text-violet-100/60">Console organisateur · état {{ game.state_version }}</span>
                <button
                    v-if="game.status === 'in_progress'"
                    class="royal-button border border-white/10 bg-white/10"
                    :disabled="busy"
                    @click="control('pause')"
                >
                    <Pause class="mr-2 inline h-4 w-4" /> Pause
                </button>
                <button v-if="game.status === 'paused'" class="royal-button royal-button--gold" :disabled="busy" @click="control('resume')">
                    <Play class="mr-2 inline h-4 w-4" /> Reprendre
                </button>
                <button v-if="game.status === 'in_progress'" class="royal-button royal-button--gold" :disabled="busy" @click="control('advance')">
                    Clore / continuer
                </button>
                <button
                    v-if="!['cancelled', 'completed'].includes(game.status)"
                    class="px-3 text-sm font-bold text-rose-300"
                    :disabled="busy"
                    @click="control('cancel')"
                >
                    Annuler
                </button>
                <button class="royal-button border border-white/10 bg-white/10" :disabled="busy" @click="control('restart')">
                    <RotateCcw class="mr-2 inline h-4 w-4" /> Relancer la partie
                </button>
            </section>

            <section v-if="viewer.is_staff && game.status !== 'completed' && game.settings" class="royal-glass mt-5 overflow-hidden">
                <button
                    type="button"
                    class="flex w-full items-center justify-between gap-3 p-4 text-left"
                    :aria-expanded="showSettings"
                    @click="showSettings = !showSettings"
                >
                    <strong
                        >Règles et équipes :
                        {{
                            playersMode
                                ? `Mode Joueurs, ${game.rules?.round_limit ?? '?'} manches`
                                : game.rules?.liquidation_mode === 'bankruptcy'
                                  ? `mode faillite, ${game.rules.stores_to_win} boutiques pour gagner`
                                  : 'mode élimination'
                        }}</strong
                    >
                    <span class="text-sm font-bold text-amber-200">{{ showSettings ? 'Masquer' : 'Modifier' }}</span>
                </button>
                <div v-if="showSettings" class="space-y-6 border-t border-white/10 p-4">
                    <div>
                        <h3 class="mb-3 text-lg font-black text-amber-200">Équipes</h3>
                        <TeamRosterManager :game-code="game.code" :teams="rosterTeams" started />
                    </div>
                    <div>
                        <h3 class="mb-3 text-lg font-black text-amber-200">Règles</h3>
                        <GameSettingsPanel :game-code="game.code" :game-name="game.name" :settings="game.settings" started />
                    </div>
                </div>
            </section>

            <section v-if="viewer.is_staff && game.status !== 'completed'" class="royal-glass mt-5 overflow-hidden">
                <button
                    type="button"
                    class="flex w-full items-center justify-between gap-3 p-4 text-left"
                    :aria-expanded="showAmbiance"
                    @click="showAmbiance = !showAmbiance"
                >
                    <strong>Ambiance : {{ landscapeOf(game.landscape).name }}</strong>
                    <span class="text-sm font-bold text-amber-200">{{ showAmbiance ? 'Masquer' : 'Changer' }}</span>
                </button>
                <div v-if="showAmbiance" class="border-t border-white/10 p-4">
                    <AmbianceSettings :game-code="game.code" :ambiance="game.ambiance" :current-round="game.current_round" />
                </div>
            </section>
        </div>
        <Teleport to="body">
            <PhaseCurtain :title="curtain?.title ?? null" :subtitle="curtain?.subtitle" />
            <FinalCeremony
                v-if="showCeremony && podium.length && !liquidationShow"
                :podium="podium"
                @count="sfx('tick')"
                @podium="onPodium"
                @crown="onCrown"
                @close="showCeremony = false"
            />
            <PointsToast :delta="pointsDelta" :stores="storesDelta" />
            <PhoneJolt v-if="!viewer.is_staff" :jolt="jolt" />
            <LiquidationVictory
                v-if="liquidationShow"
                :winner="liquidationShow.winner"
                :loser="liquidationShow.loser"
                :points="liquidationShow.points"
                :stores="liquidationShow.stores"
                :outcome="liquidationShow.outcome"
                :character-style="game.ambiance.character_style"
                @beat="onLiquidationBeat"
                @close="liquidationShow = null"
            />
            <StoreCapture
                v-if="shownCapture"
                :key="shownCapture.id"
                :capture="shownCapture"
                :character-style="game.ambiance.character_style"
                @arrive="sfx('cash')"
                @done="onCaptureDone"
            />
            <DuelIntro
                v-if="duelIntro"
                :first="duelIntro.first"
                :second="duelIntro.second"
                :title="duelIntro.title"
                :subtitle="duelIntro.subtitle"
                :bankruptcy="game.rules?.liquidation_mode === 'bankruptcy'"
                :players-mode="playersMode"
                :character-style="game.ambiance.character_style"
                @beat="onDuelBeat"
                @close="duelIntro = null"
            />
            <!-- Main screen: the card played, full screen, between the team that plays it and the teams it targets. -->
            <PowerCinematic
                v-if="cardAnnouncement && viewer.is_staff"
                :key="`power-${cardAnnouncement.id}`"
                :source="{
                    name: cardAnnouncement.source,
                    color: cardAnnouncement.source_team?.color,
                    avatar: cardAnnouncement.source_team?.avatar,
                }"
                :targets="cardAnnouncement.target_teams ?? []"
                :card-key="cardAnnouncement.card_key"
                :card-name="cardAnnouncement.card"
                :description="cardAnnouncement.description"
                :hostile="cardAnnouncement.hostile"
                :status="cardAnnouncement.status"
                :failed="cardAnnouncement.failed"
                :result="cardAnnouncement.result"
                :transfer="cardAnnouncement.transfer"
                :seconds="announcementSeconds"
                :character-style="game.ambiance.character_style"
                @beat="onPowerBeat"
                @close="dismissedAnnouncement = announcementKey(cardAnnouncement)"
            />

            <!-- Players' phones: a notification at the top, louder when it targets the player's team. -->
            <Transition name="card-popup">
                <div
                    v-if="cardAnnouncement && !viewer.is_staff"
                    :key="announcementKey(cardAnnouncement)"
                    class="fixed inset-x-0 top-3 z-[60] flex justify-center px-3 sm:top-6"
                    role="alertdialog"
                    aria-live="assertive"
                    :aria-label="`Carte pouvoir : ${cardAnnouncement.card}`"
                >
                    <div
                        class="card-toast relative w-full max-w-lg overflow-hidden rounded-3xl border-2 bg-[#1b0b2e]/95 text-white shadow-2xl shadow-black/60 backdrop-blur-xl"
                        :class="
                            announcementTargetsMe
                                ? 'card-toast--targeted border-rose-300'
                                : cardAnnouncement.failed
                                  ? 'border-rose-300/60'
                                  : 'border-amber-300/80'
                        "
                    >
                        <div class="flex items-start gap-3 p-4">
                            <CardSignature :key="cardAnnouncement.id" :card-key="cardAnnouncement.card_key" size="sm" class="shrink-0" />
                            <div class="min-w-0 flex-1">
                                <p
                                    class="text-[11px] font-black uppercase tracking-[0.2em]"
                                    :class="announcementTargetsMe ? 'text-rose-200' : 'text-amber-200'"
                                >
                                    {{
                                        announcementTargetsMe
                                            ? '⚠ Votre équipe est visée'
                                            : cardAnnouncement.source_team?.id === viewer.team_id
                                              ? 'Votre équipe joue une carte'
                                              : 'Carte pouvoir jouée'
                                    }}
                                </p>
                                <h2 class="mt-0.5 text-lg font-black leading-snug">{{ cardAnnouncement.card }}</h2>
                                <p class="mt-1 flex items-center gap-1.5 text-sm text-violet-100/70">
                                    <TeamAvatar :avatar="cardAnnouncement.source_team?.avatar" :color="cardAnnouncement.source_team?.color" />
                                    <span class="truncate">{{ cardAnnouncement.source }}</span>
                                    <template v-if="cardAnnouncement.target_teams?.length">
                                        <span class="text-rose-300" aria-hidden="true">➜</span>
                                        <span class="truncate font-bold text-rose-100">{{
                                            cardAnnouncement.target_teams.map((target) => target.name).join(', ')
                                        }}</span>
                                    </template>
                                </p>
                            </div>
                            <button
                                type="button"
                                class="-mr-1 -mt-1 rounded-full p-2 text-violet-100/60 hover:bg-white/10 hover:text-white"
                                aria-label="Fermer la notification"
                                @click="dismissedAnnouncement = announcementKey(cardAnnouncement)"
                            >
                                <X class="h-5 w-5" />
                            </button>
                        </div>
                        <div class="px-4 pb-4">
                            <p class="text-sm text-violet-100/75">{{ cardAnnouncement.description }}</p>
                            <div v-if="cardAnnouncement.status === 'pending_reaction'" class="mt-3">
                                <p class="flex items-center text-sm font-bold text-amber-100">
                                    <Timer class="mr-2 h-4 w-4 shrink-0" />
                                    {{
                                        announcementSeconds <= 0
                                            ? 'Application de l’effet…'
                                            : announcementTargetsMe
                                              ? `Contrez-la avec un bouclier : ${announcementSeconds} s`
                                              : `Les équipes visées peuvent réagir : ${announcementSeconds} s`
                                    }}
                                </p>
                                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-white/10">
                                    <div
                                        class="h-full rounded-full bg-gradient-to-r from-rose-400 to-amber-300 transition-[width] duration-1000 ease-linear"
                                        :style="{ width: `${Math.min(100, (announcementSeconds / 10) * 100)}%` }"
                                    />
                                </div>
                            </div>
                            <p
                                v-else-if="cardAnnouncement.result"
                                class="mt-3 flex items-center gap-2 rounded-2xl px-4 py-2.5 text-base font-black"
                                :class="cardAnnouncement.failed ? 'bg-rose-500/15 text-rose-100' : 'bg-emerald-400/15 text-emerald-100'"
                            >
                                <span aria-hidden="true">{{ cardAnnouncement.failed ? '✖' : '✔' }}</span> {{ cardAnnouncement.result }}
                            </p>
                            <TransferEffect
                                v-if="cardAnnouncement.transfer"
                                class="mt-3"
                                size="sm"
                                :from="cardAnnouncement.transfer.from"
                                :to="cardAnnouncement.transfer.to"
                                :kind="cardAnnouncement.transfer.kind"
                                :amount="cardAnnouncement.transfer.amount"
                            />
                            <div v-if="cardAnnouncement.report" class="mt-3 rounded-2xl border border-cyan-300/30 bg-cyan-300/10 p-4">
                                <p class="text-xs font-black uppercase tracking-[0.18em] text-cyan-200">
                                    Rapport secret · {{ cardAnnouncement.report.team }}
                                </p>
                                <p class="mt-2 text-lg font-black">
                                    {{ cardAnnouncement.report.points }} points<template v-if="!playersMode">
                                        · {{ cardAnnouncement.report.stores_count }} boutique(s)</template
                                    >
                                </p>
                                <p class="mt-1 text-sm text-cyan-100/80">
                                    Cartes : {{ cardAnnouncement.report.cards.map((card) => card.name).join(', ') || 'aucune carte' }}
                                </p>
                            </div>
                        </div>
                        <span
                            v-if="cardAnnouncement.status !== 'pending_reaction'"
                            class="absolute bottom-0 left-0 h-1 bg-amber-300/70 transition-[width] duration-1000 ease-linear"
                            :style="{ width: `${announcementLife}%` }"
                            aria-hidden="true"
                        />
                    </div>
                </div>
            </Transition>

            <!-- An action refused because the game changed meanwhile. -->
            <Transition name="card-popup">
                <div v-if="conflictMessage" class="fixed inset-x-0 bottom-4 z-[70] flex justify-center px-3">
                    <p
                        class="relative flex max-w-lg items-center gap-3 overflow-hidden rounded-2xl border border-amber-300/40 bg-[#1b0b2e]/95 py-3 pl-3 pr-2 text-sm font-bold text-amber-100 shadow-2xl backdrop-blur-xl"
                        role="status"
                    >
                        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-amber-300/15 text-lg" aria-hidden="true">⏳</span>
                        <span class="flex-1">{{ conflictMessage }}</span>
                        <button
                            type="button"
                            class="rounded-full p-1.5 text-violet-100/60 hover:bg-white/10 hover:text-white"
                            aria-label="Fermer"
                            @click="conflictMessage = ''"
                        >
                            <X class="h-4 w-4" />
                        </button>
                        <span class="toast-life absolute bottom-0 left-0 h-0.5 bg-amber-300/70" aria-hidden="true" />
                    </p>
                </div>
            </Transition>
        </Teleport>
    </main>
</template>

<style scoped>
/* The last ten seconds of a timer. */
.timer-tense {
    animation: timer-tense 1s ease-in-out infinite;
}
@keyframes timer-tense {
    0%,
    100% {
        transform: scale(1);
        box-shadow: 0 0 0 0 rgba(244, 63, 94, 0.5);
    }
    50% {
        transform: scale(1.08);
        box-shadow: 0 0 22px 4px rgba(244, 63, 94, 0.45);
    }
}
/* A mini-game ranking, revealed from the last team to the first. */
.ranking-reveal {
    animation: ranking-reveal 0.5s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.ranking-reveal--first {
    animation-name: ranking-reveal-first;
    animation-duration: 0.9s;
    border-color: rgba(252, 211, 77, 0.6);
}
@keyframes ranking-reveal {
    from {
        opacity: 0;
        transform: translateX(-40px);
    }
}
@keyframes ranking-reveal-first {
    0% {
        opacity: 0;
        transform: scale(0.6);
    }
    60% {
        opacity: 1;
        transform: scale(1.05);
        box-shadow: 0 0 40px rgba(252, 211, 77, 0.5);
    }
    100% {
        transform: scale(1);
    }
}
/* A store that changes hands flips to its new owner's colour. */
.royal-store--flip {
    animation: store-flip 1.2s ease-in-out;
}
@keyframes store-flip {
    0% {
        transform: rotateY(0);
    }
    50% {
        transform: rotateY(90deg);
    }
    100% {
        transform: rotateY(0);
        box-shadow: 0 0 26px currentColor;
    }
}
@media (prefers-reduced-motion: reduce) {
    .timer-tense,
    .ranking-reveal,
    .royal-store--flip {
        animation: none;
    }
}
.final-banner {
    box-shadow: 0 0 60px rgba(252, 211, 77, 0.2);
}
.final-banner__team {
    animation: final-slide-left 0.8s cubic-bezier(0.2, 0.9, 0.3, 1.2) both;
}
.final-banner__team--right {
    animation-name: final-slide-right;
}
.final-banner__versus {
    animation: final-versus 1.4s ease-in-out infinite;
}
@keyframes final-slide-left {
    from {
        transform: translateX(-60px);
        opacity: 0;
    }
    to {
        transform: none;
        opacity: 1;
    }
}
@keyframes final-slide-right {
    from {
        transform: translateX(60px);
        opacity: 0;
    }
    to {
        transform: none;
        opacity: 1;
    }
}
@keyframes final-versus {
    0%,
    100% {
        transform: scale(1);
    }
    50% {
        transform: scale(1.18);
    }
}
@media (prefers-reduced-motion: reduce) {
    .final-banner__team,
    .final-banner__versus {
        animation: none;
    }
}
.card-popup-enter-active {
    transition:
        transform 0.45s cubic-bezier(0.34, 1.56, 0.64, 1),
        opacity 0.3s ease;
}
.card-popup-leave-active {
    transition:
        transform 0.3s ease,
        opacity 0.3s ease;
}
.card-popup-enter-from {
    transform: translateY(-40px) scale(0.92);
    opacity: 0;
}
.card-popup-leave-to {
    transform: translateY(-16px);
    opacity: 0;
}
/* The phone of a targeted team: the popup pulses red. */
.card-toast--targeted {
    animation: card-toast-alert 1.2s ease-in-out 3;
}
.toast-life {
    width: 100%;
    transform-origin: left;
    animation: toast-life 6s linear both;
}
@keyframes card-toast-alert {
    50% {
        box-shadow:
            0 0 0 4px rgba(251, 113, 133, 0.5),
            0 0 40px rgba(244, 63, 94, 0.5);
    }
}
@keyframes toast-life {
    to {
        transform: scaleX(0);
    }
}
@media (prefers-reduced-motion: reduce) {
    .card-toast--targeted,
    .toast-life {
        animation: none;
    }
}
</style>
