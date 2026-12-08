<?php

namespace App\Domain\Games;

use App\Enums\CardInstanceStatus;
use App\Enums\GamePhaseType;
use App\Enums\TeamStatus;
use App\Events\GameStateChanged;
use App\Models\CardInstance;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\PlayerRoundScore;
use App\Models\Participant;
use App\Models\SurpriseEvent;
use App\Models\SurpriseVote;
use App\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SpecialEventEngine
{
    public function __construct(
        private readonly GameEventRecorder $events,
        private readonly AdjustTeamPoints $points,
        private readonly TransferStoreOwnership $stores,
        private readonly VictoryEvaluator $victory,
    ) {}

    public function startDestinyGift(GameSession $game): ?SurpriseEvent
    {
        $game->loadMissing('settings');
        if (! $game->settings->destiny_gift_enabled) {
            return null;
        }

        $activeCount = $game->teams()->where('status', TeamStatus::Active->value)->count();
        if ($game->settings->keepsEveryTeam()) {
            // Nobody is eliminated: the gift comes back every N rounds (3, 6, 9… by default).
            $interval = max(1, (int) ($game->settings->destiny_gift_interval ?: 3));
            if ($activeCount < 2 || $game->current_round < $interval || $game->current_round % $interval !== 0) {
                return null;
            }
            $triggerKey = "destiny:round:{$game->current_round}";
        } else {
            if (! in_array($activeCount, [5, 3], true)) {
                return null;
            }
            $triggerKey = "destiny:{$activeCount}";
        }

        $round = $game->rounds()->where('number', $game->current_round)->firstOrFail();
        $event = SurpriseEvent::query()->firstOrCreate(
            ['game_session_id' => $game->id, 'trigger_key' => $triggerKey],
            [
                'game_round_id' => $round->id,
                'type' => 'destiny_gift',
                'active_team_threshold' => $activeCount,
                'status' => 'voting',
            ],
        );

        if ($event->wasRecentlyCreated) {
            $this->events->record($game, 'surprise.destiny_started', [
                'surprise_event_id' => $event->id,
                'active_team_threshold' => $activeCount,
            ]);
        }

        return $event;
    }

    public function vote(GameSession $game, Participant $participant, int $targetTeamId, string $idempotencyKey): SurpriseEvent
    {
        $event = DB::transaction(function () use ($game, $participant, $targetTeamId, $idempotencyKey) {
            $game = GameSession::query()->lockForUpdate()->with('settings')->findOrFail($game->id);
            if ($existing = $this->events->find($game, $idempotencyKey)) {
                return SurpriseEvent::query()->findOrFail($existing->payload['surprise_event_id']);
            }
            if ($game->current_phase !== GamePhaseType::SurpriseEvent || ! $participant->is_captain) {
                throw ValidationException::withMessages(['vote' => 'Seul le capitaine peut voter pendant cet événement.']);
            }

            $event = SurpriseEvent::query()->where('game_session_id', $game->id)
                ->where('game_round_id', $game->rounds()->where('number', $game->current_round)->value('id'))
                ->where('type', 'destiny_gift')->lockForUpdate()->firstOrFail();
            if ($event->status !== 'voting') {
                throw ValidationException::withMessages(['vote' => 'Le vote est déjà clos.']);
            }

            $voter = Team::query()->whereKey($participant->team_id)->where('game_session_id', $game->id)
                ->where('status', TeamStatus::Active->value)->firstOrFail();
            Team::query()->whereKey($targetTeamId)->where('game_session_id', $game->id)
                ->where('status', TeamStatus::Active->value)->firstOrFail();

            if ($event->votes()->where('voter_team_id', $voter->id)->exists()) {
                throw ValidationException::withMessages(['vote' => 'Le vote de cette équipe est déjà verrouillé.']);
            }
            SurpriseVote::query()->create([
                'surprise_event_id' => $event->id,
                'voter_team_id' => $voter->id,
                'participant_id' => $participant->id,
                'target_team_id' => $targetTeamId,
                'submitted_at' => now(),
            ]);
            $game->increment('state_version');
            $this->events->record($game, 'surprise.vote_submitted', [
                'surprise_event_id' => $event->id,
                'voter_team_id' => $voter->id,
            ], $idempotencyKey, $participant);

            $activeCount = $game->teams()->where('status', TeamStatus::Active->value)->count();
            if ($event->votes()->count() >= $activeCount) {
                $event = $this->resolveVotes($game, $event);
            }

            return $event->fresh();
        });

        GameStateChanged::dispatch($game->fresh());

        return $event;
    }

    public function resolveCurrentVote(GameSession $game): ?SurpriseEvent
    {
        $event = SurpriseEvent::query()->where('game_session_id', $game->id)
            ->where('game_round_id', $game->rounds()->where('number', $game->current_round)->value('id'))
            ->where('type', 'destiny_gift')->lockForUpdate()->first();

        return $event && $event->status === 'voting' ? $this->resolveVotes($game, $event) : $event;
    }

    public function openDestinyGift(GameSession $game, Participant $participant, string $idempotencyKey): SurpriseEvent
    {
        $event = DB::transaction(function () use ($game, $participant, $idempotencyKey) {
            $game = GameSession::query()->lockForUpdate()->with('settings')->findOrFail($game->id);
            if ($existing = $this->events->find($game, $idempotencyKey)) {
                return SurpriseEvent::query()->findOrFail($existing->payload['surprise_event_id']);
            }
            $event = SurpriseEvent::query()->where('game_session_id', $game->id)->where('type', 'destiny_gift')
                ->where('game_round_id', $game->rounds()->where('number', $game->current_round)->value('id'))
                ->lockForUpdate()->firstOrFail();
            if ($game->current_phase !== GamePhaseType::SurpriseEvent || $event->status !== 'ready_to_open') {
                throw ValidationException::withMessages(['gift' => "Le cadeau n'est pas prêt à être ouvert."]);
            }
            if (! $participant->is_captain || $participant->team_id !== $event->recipient_team_id) {
                throw ValidationException::withMessages(['gift' => "Seul le capitaine de l'équipe bénéficiaire peut ouvrir le cadeau."]);
            }

            $team = Team::query()->lockForUpdate()->findOrFail($event->recipient_team_id);
            $candidates = [];
            if ($team->points > 0) {
                $candidates[] = 'point_penalty';
            }
            if ($this->availableCard($game) && $team->cards()->whereIn('status', ['owned', 'pending'])->count() < $game->settings->card_inventory_limit) {
                $candidates[] = 'power_card';
            }
            if ($game->stores()->whereNull('owner_team_id')->exists()) {
                $candidates[] = 'neutral_store';
            }

            $rewardType = $candidates ? $candidates[random_int(0, count($candidates) - 1)] : 'no_reward';
            $payload = $this->applyDestinyReward($game, $event, $team, $rewardType);
            $event->update([
                'status' => 'resolved',
                'reward_type' => $rewardType,
                'reward_payload' => $payload,
                'opened_at' => now(),
                'resolved_at' => now(),
            ]);
            $game->increment('state_version');
            $this->events->record($game, 'surprise.destiny_opened', [
                'surprise_event_id' => $event->id,
                'recipient_team_id' => $team->id,
                'reward_type' => $rewardType,
                'reward_payload' => $payload,
            ], $idempotencyKey, $participant);
            $this->victory->evaluate($game);

            return $event->fresh(['recipient']);
        });

        GameStateChanged::dispatch($game->fresh());

        return $event;
    }

    public function resolveLastPlaceRevenge(GameSession $game): ?SurpriseEvent
    {
        $game->loadMissing('settings');
        if (! $game->settings->last_place_revenge_enabled || $game->settings->last_place_revenge_round !== $game->current_round) {
            return null;
        }
        if ($existing = $game->surpriseEvents()->where('trigger_key', 'last_place_revenge')->first()) {
            return $existing;
        }

        $round = $game->rounds()->where('number', $game->current_round)->firstOrFail();
        $session = MiniGameSession::query()->where('game_round_id', $round->id)->firstOrFail();
        $scores = $session->scores()->whereHas('team', fn ($query) => $query->where('status', TeamStatus::Active->value))
            ->orderBy('score')->orderBy('team_id')->get();
        // Players mode: the last team is the one whose players brought the fewest points in the round.
        if ($game->settings->isPlayersMode()) {
            $totals = PlayerRoundScore::query()->where('game_round_id', $round->id)->get()->groupBy('team_id')->map->sum('points');
            $scores->each(fn ($score) => $score->score = (int) ($totals[$score->team_id] ?? 0));
        }
        $last = $scores->where('score', $scores->min('score'))->values();
        [$selected, $tieBreak] = $this->securePick($last);
        $team = Team::query()->findOrFail($selected->team_id);

        $event = $game->surpriseEvents()->create([
            'game_round_id' => $round->id,
            'trigger_key' => 'last_place_revenge',
            'type' => 'last_place_revenge',
            'status' => 'resolved',
            'recipient_team_id' => $team->id,
            'tie_break' => $tieBreak,
            'resolved_at' => now(),
        ]);

        $card = $team->cards()->whereIn('status', ['owned', 'pending'])->count() < $game->settings->card_inventory_limit
            ? $this->availableCard($game)
            : null;
        $payload = [];
        if ($card) {
            $card->update(['owner_team_id' => $team->id, 'status' => CardInstanceStatus::Owned, 'acquired_at' => now()]);
            $payload = ['card_instance_id' => $card->id, 'card_name' => $card->stock->definition->name];
        }
        $event->update(['reward_type' => $card ? 'power_card' : 'no_reward', 'reward_payload' => $payload]);
        $this->events->record($game, 'surprise.last_place_revenge', [
            'surprise_event_id' => $event->id,
            'recipient_team_id' => $team->id,
            'reward_type' => $event->reward_type,
            'reward_payload' => $payload,
            'tie_break' => $tieBreak,
        ]);

        return $event->fresh(['recipient']);
    }

    private function resolveVotes(GameSession $game, SurpriseEvent $event): SurpriseEvent
    {
        $counts = $event->votes()->select('target_team_id', DB::raw('count(*) as total'))
            ->groupBy('target_team_id')->orderBy('target_team_id')->get();
        $candidates = $counts->isEmpty()
            ? $game->teams()->where('status', TeamStatus::Active->value)->orderBy('id')->get()->map(fn ($team) => (object) ['target_team_id' => $team->id])
            : $counts->where('total', $counts->max('total'))->values();
        [$selected, $tieBreak] = $this->securePick($candidates);
        $event->update([
            'recipient_team_id' => $selected->target_team_id,
            'status' => 'ready_to_open',
            'tie_break' => $tieBreak,
        ]);
        $this->events->record($game, 'surprise.vote_resolved', [
            'surprise_event_id' => $event->id,
            'recipient_team_id' => $selected->target_team_id,
            'votes_cast' => $event->votes()->count(),
            'tie_break' => $tieBreak,
        ]);

        return $event->fresh();
    }

    private function applyDestinyReward(GameSession $game, SurpriseEvent $event, Team $team, string $rewardType): array
    {
        if ($rewardType === 'point_penalty') {
            $amount = min(200, $team->points);
            $this->points->handle($team, -$amount, 'destiny_gift_penalty', "destiny:{$event->id}:points", SurpriseEvent::class, $event->id);

            return ['amount' => -$amount];
        }
        if ($rewardType === 'power_card') {
            $card = $this->availableCard($game);
            $card->update(['owner_team_id' => $team->id, 'status' => CardInstanceStatus::Owned, 'acquired_at' => now()]);

            return ['card_instance_id' => $card->id, 'card_name' => $card->stock->definition->name];
        }
        if ($rewardType === 'neutral_store') {
            $stores = $game->stores()->whereNull('owner_team_id')->lockForUpdate()->get();
            $store = $stores->get(random_int(0, $stores->count() - 1));
            $this->stores->handle($store, $team, 'destiny_gift', "destiny:{$event->id}:store", $event);

            return ['store_id' => $store->id, 'store_name' => $store->name];
        }

        return [];
    }

    private function availableCard(GameSession $game): ?CardInstance
    {
        $cards = CardInstance::query()->where('game_session_id', $game->id)->where('status', CardInstanceStatus::Available->value)
            ->whereHas('stock', fn ($query) => $query->where('active', true))->with('stock.definition')->lockForUpdate()->get();

        return $cards->isEmpty() ? null : $cards->get(random_int(0, $cards->count() - 1));
    }

    private function securePick($candidates): array
    {
        if ($candidates->count() === 1) {
            return [$candidates->first(), null];
        }
        $nonce = random_bytes(16);
        $index = unpack('N', substr($nonce, 0, 4))[1] % $candidates->count();
        $ids = $candidates->map(fn ($candidate) => $candidate->team_id ?? $candidate->target_team_id)->values()->all();

        return [$candidates->values()->get($index), [
            'candidate_team_ids' => $ids,
            'nonce' => bin2hex($nonce),
            'selected_index' => $index,
        ]];
    }
}
