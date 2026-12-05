<?php

namespace App\Domain\Games;

use App\Enums\CardActivationStatus;
use App\Enums\CardInstanceStatus;
use App\Enums\GameStatus;
use App\Enums\LiquidationStatus;
use App\Events\GameStateChanged;
use App\Models\CardActivation;
use App\Models\CardInstance;
use App\Models\CardReaction;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\Participant;
use App\Models\Store;
use App\Models\StoreDistributionBatch;
use App\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class CardActivationEngine
{
    public function __construct(
        private readonly CardEffectEngine $effects,
        private readonly GameEventRecorder $events,
        private readonly VictoryEvaluator $victory,
    ) {}

    public function activate(GameSession $game, Participant $actor, int $instanceId, array $teamIds, array $storeIds, string $idempotencyKey): CardActivation
    {
        $activation = DB::transaction(function () use ($game, $actor, $instanceId, $teamIds, $storeIds, $idempotencyKey) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($event = $this->events->find($game, $idempotencyKey)) {
                if ($event->event_type !== 'card.activated') {
                    throw new ConflictHttpException("Cette clé d'idempotence appartient à une autre commande.");
                }

                return CardActivation::query()->findOrFail($event->payload['activation_id']);
            }
            if ($game->status !== GameStatus::InProgress || ! $game->current_phase || ! $actor->is_captain) {
                throw ValidationException::withMessages(['card' => 'Cette carte ne peut pas être activée maintenant.']);
            }
            $instance = CardInstance::query()->with('stock.definition')->lockForUpdate()->findOrFail($instanceId);
            $definition = $instance->stock->definition;
            if ($instance->game_session_id !== $game->id || $instance->owner_team_id !== $actor->team_id || $instance->status !== CardInstanceStatus::Owned) {
                throw ValidationException::withMessages(['card' => "Cette carte n'appartient pas à votre équipe."]);
            }
            if (! $definition->usableIn($game->current_phase)) {
                throw ValidationException::withMessages(['card' => "La fenêtre d'utilisation de cette carte est fermée."]);
            }
            if ($definition->key === 'coup_detat') {
                $teamIds = [StoreDistributionBatch::query()->where('game_session_id', $game->id)->latest('id')->value('winner_team_id')];
            }
            [$teamIds, $storeIds] = $this->validateTargets($game, $actor, $definition->target_mode, $teamIds, $storeIds, $definition->key);
            $this->ensureEffectIsPossible($game, $actor, $definition->key, $teamIds, $storeIds);
            if ($definition->key === 'devils_pact' && $game->teams()->where('status', 'active')->count() < 4) {
                throw ValidationException::withMessages(['card' => 'Pacte avec le Diable exige au moins quatre équipes actives.']);
            }
            if (in_array($definition->key, ['guardian_angel', 'second_chance'], true)) {
                $match = LiquidationMatch::query()->where('game_session_id', $game->id)->latest('id')->firstOrFail();
                $protectedId = $definition->key === 'guardian_angel' ? ($teamIds[0] ?? null) : $actor->team_id;
                if ($match->loser_team_id !== $protectedId || $match->rematch_count > 0) {
                    throw ValidationException::withMessages(['card' => 'Cette carte ne peut viser que le perdant du duel courant.']);
                }
            }
            if ($definition->key === 'rock_paper_scissors') {
                $match = LiquidationMatch::query()->where('game_session_id', $game->id)->latest('id')->firstOrFail();
                if (! in_array($actor->team_id, [$match->first_team_id, $match->second_team_id], true) || $match->questions()->whereHas('answers')->exists()) {
                    throw ValidationException::withMessages(['card' => 'Le Pierre-Feuille-Ciseaux doit être joué par un duelliste avant toute réponse.']);
                }
            }
            $roundId = $game->rounds()->where('number', $game->current_round)->value('id');
            $activation = CardActivation::query()->create([
                'game_session_id' => $game->id,
                'game_round_id' => $roundId,
                'card_instance_id' => $instance->id,
                'source_team_id' => $actor->team_id,
                'participant_id' => $actor->id,
                'target_team_ids' => $teamIds,
                'target_store_ids' => $storeIds,
                'status' => $definition->hostile ? CardActivationStatus::PendingReaction : CardActivationStatus::Resolved,
                'reaction_deadline_at' => $definition->hostile ? now()->addSeconds(10) : null,
                'idempotency_key' => $idempotencyKey,
            ]);
            $instance->update(['status' => $definition->hostile ? CardInstanceStatus::Pending : CardInstanceStatus::Used, 'used_at' => $definition->hostile ? null : now()]);
            if (! $definition->hostile) {
                $payload = $this->effects->apply($activation);
                $activation->update(['effect_payload' => $payload, 'resolved_at' => now()]);
            }
            $game->increment('state_version');
            $this->events->record($game, 'card.activated', [
                'activation_id' => $activation->id,
                'card_key' => $definition->key,
                'source_team_id' => $actor->team_id,
                'target_team_ids' => $teamIds,
                'reaction_deadline_at' => $activation->reaction_deadline_at?->toIso8601String(),
            ], $idempotencyKey, $actor);

            return $activation->fresh('instance.stock.definition');
        });
        GameStateChanged::dispatch($game->fresh());

        return $activation;
    }

    public function react(GameSession $game, Participant $actor, int $activationId, ?int $counterInstanceId, int $protectedTeamId, string $reactionType, string $idempotencyKey): CardReaction
    {
        $reaction = DB::transaction(function () use ($game, $actor, $activationId, $counterInstanceId, $protectedTeamId, $reactionType, $idempotencyKey) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($event = $this->events->find($game, $idempotencyKey)) {
                return CardReaction::query()->findOrFail($event->payload['reaction_id']);
            }
            $activation = CardActivation::query()->with('instance.stock.definition')->lockForUpdate()->findOrFail($activationId);
            if ($activation->game_session_id !== $game->id || $activation->status !== CardActivationStatus::PendingReaction || $activation->reaction_deadline_at->isPast() || ! $actor->is_captain) {
                throw ValidationException::withMessages(['reaction' => 'La fenêtre de réaction est fermée.']);
            }
            if (! in_array($protectedTeamId, $activation->target_team_ids ?? [], true)) {
                throw ValidationException::withMessages(['reaction' => "Cette équipe n'est pas ciblée."]);
            }
            $counter = null;
            if ($reactionType === 'refuse') {
                if ($activation->instance->stock->definition->key !== 'poisoned_gift' || $actor->team_id !== $protectedTeamId) {
                    throw ValidationException::withMessages(['reaction' => 'Ce refus est invalide.']);
                }
            } else {
                $counter = CardInstance::query()->with('stock.definition')->lockForUpdate()->findOrFail($counterInstanceId);
                $key = $counter->stock->definition->key;
                if ($counter->owner_team_id !== $actor->team_id || $counter->status !== CardInstanceStatus::Owned || ! $counter->stock->definition->counter_card) {
                    throw ValidationException::withMessages(['reaction' => 'Cette contre-carte est invalide.']);
                }
                if ($key === 'royal_shield' && $protectedTeamId !== $actor->team_id) {
                    throw ValidationException::withMessages(['reaction' => 'Le Bouclier Royal ne protège que votre équipe.']);
                }
                if ($key === 'royal_intervention' && $protectedTeamId === $actor->team_id) {
                    throw ValidationException::withMessages(['reaction' => "L'Intervention Royale protège une autre équipe."]);
                }
                if ($key === 'return_to_sender' && $protectedTeamId !== $actor->team_id) {
                    throw ValidationException::withMessages(['reaction' => "Le Retour à l'Envoyeur protège son détenteur."]);
                }
                $reactionType = $key === 'return_to_sender' ? 'reflect' : 'cancel';
                $counter->update(['status' => CardInstanceStatus::Used, 'used_at' => now()]);
            }
            $reaction = CardReaction::query()->create([
                'card_activation_id' => $activation->id,
                'card_instance_id' => $counter?->id,
                'participant_id' => $actor->id,
                'responder_team_id' => $actor->team_id,
                'protected_team_id' => $protectedTeamId,
                'reaction_type' => $reactionType,
            ]);
            $game->increment('state_version');
            $this->events->record($game, 'card.reacted', ['reaction_id' => $reaction->id, 'activation_id' => $activation->id, 'protected_team_id' => $protectedTeamId, 'type' => $reactionType], $idempotencyKey, $actor);

            return $reaction;
        });
        GameStateChanged::dispatch($game->fresh());

        return $reaction;
    }

    public function resolve(CardActivation $activation): CardActivation
    {
        return DB::transaction(function () use ($activation) {
            $activation = CardActivation::query()->with('instance.stock.definition')->lockForUpdate()->findOrFail($activation->id);
            if ($activation->status !== CardActivationStatus::PendingReaction) {
                return $activation;
            }
            if ($activation->reaction_deadline_at->isFuture()) {
                throw ValidationException::withMessages(['reaction' => 'La fenêtre de réaction est encore ouverte.']);
            }
            $blocked = $activation->reactions()->whereIn('reaction_type', ['cancel', 'refuse'])->pluck('protected_team_id')->all();
            $reflected = $activation->reactions()->where('reaction_type', 'reflect')->pluck('protected_team_id')->all();
            try {
                $payload = $this->effects->apply($activation, $blocked, $reflected);
                $activation->instance()->update(['status' => CardInstanceStatus::Used, 'used_at' => now()]);
            } catch (ValidationException $exception) {
                // The situation changed during the reaction window: the card has no effect and goes back to its
                // team, and the game never stays blocked on a card that cannot apply.
                $payload = ['failed' => collect($exception->errors())->flatten()->first() ?? "L'effet n'a pas pu s'appliquer."];
                $activation->instance()->update(['status' => CardInstanceStatus::Owned, 'used_at' => null]);
            }
            $activation->update(['status' => CardActivationStatus::Resolved, 'effect_payload' => $payload, 'resolved_at' => now()]);
            $game = $activation->sourceTeam->gameSession()->firstOrFail();
            $game->increment('state_version');
            // In bankruptcy mode, a stolen store can be the one that reaches the target.
            if (! empty($payload['stores_transferred']) && $game->settings?->isBankruptcyMode()) {
                $this->victory->evaluate($game);
            }
            $this->events->record($game, 'card.resolved', ['activation_id' => $activation->id, 'blocked_team_ids' => $blocked, 'reflected_team_ids' => $reflected]);
            GameStateChanged::dispatch($game->fresh());

            return $activation->fresh();
        });
    }

    /** Refuses a card whose effect could not apply now, before it is spent. */
    private function ensureEffectIsPossible(GameSession $game, Participant $actor, string $key, array $teamIds, array $storeIds): void
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['card' => $message]);
        $target = $teamIds !== [] ? Team::query()->find($teamIds[0]) : null;
        $match = in_array($key, ['veto_right', 'royal_reversal'], true)
            ? LiquidationMatch::query()->where('game_session_id', $game->id)->latest('id')->first()
            : null;

        match ($key) {
            'black_market' => CardInstance::query()->where('game_session_id', $game->id)->where('owner_team_id', $target?->id)
                ->where('status', CardInstanceStatus::Owned->value)->exists()
                    ?: $fail("{$target?->name} ne possède aucune carte inutilisée à voler."),
            'total_robbery' => (int) $target?->points > 0 ?: $fail("{$target?->name} n'a aucun point à prendre."),
            'half_and_half' => (int) $target?->points >= 2 ?: $fail("{$target?->name} n'a pas assez de points à partager."),
            'royal_exchange' => (int) $target?->points !== (int) $actor->team->points ?: $fail('Les deux équipes ont déjà le même nombre de points.'),
            'royal_tax' => $game->teams()->where('status', 'active')->whereKeyNot($actor->team_id)->where('points', '>=', 100)->exists()
                ?: $fail('Aucune équipe adverse ne possède 100 points.'),
            'double_heist' => Store::query()->whereIn('id', $storeIds)->where('owner_team_id', $actor->team_id)->doesntExist()
                ?: $fail('Choisissez deux boutiques adverses.'),
            'veto_right' => ($match && $match->status === LiquidationStatus::SelectingOpponent && $match->first_team_id === $actor->team_id)
                ?: $fail("Le Droit de Veto ne sert qu'à l'équipe désignée pour la liquidation."),
            'royal_reversal' => ($match && $match->status === LiquidationStatus::SelectingOpponent && $match->first_team_id && $target
                && $target->id !== $match->first_team_id && ! ($target->is_immune && $game->teams()->where('status', 'active')->count() > 2))
                ?: $fail('Choisissez une autre équipe non immunisée pour remplacer la première désignée.'),
            'coup_detat' => StoreDistributionBatch::query()->where('game_session_id', $game->id)->latest('id')->first()?->winner_team_id !== $actor->team_id
                ?: $fail('Votre équipe contrôle déjà la distribution.'),
            default => true,
        };
    }

    private function validateTargets(GameSession $game, Participant $actor, string $mode, array $teamIds, array $storeIds, string $key): array
    {
        $teamIds = array_values(array_unique(array_map('intval', $teamIds)));
        $storeIds = array_values(array_unique(array_map('intval', $storeIds)));
        $count = match ($mode) {
            'team', 'team_store' => 1, 'two_teams' => 2, default => null
        };
        if ($count !== null && count($teamIds) !== $count) {
            throw ValidationException::withMessages(['targets' => "Le nombre d'équipes ciblées est invalide."]);
        }
        if ($mode === 'all_opponents') {
            $teamIds = $game->teams()->where('status', 'active')->whereKeyNot($actor->team_id)->pluck('id')->all();
        }
        if ($teamIds && Team::query()->where('game_session_id', $game->id)->where('status', 'active')->whereIn('id', $teamIds)->count() !== count($teamIds)) {
            throw ValidationException::withMessages(['targets' => 'Une équipe ciblée est invalide.']);
        }
        if ($key !== 'guardian_angel' && in_array($actor->team_id, $teamIds, true)) {
            throw ValidationException::withMessages(['targets' => 'Votre équipe ne peut pas être ciblée.']);
        }
        $storeCount = match ($mode) {
            'two_stores' => 2, 'team_store' => 1, default => 0
        };
        if (count($storeIds) !== $storeCount || ($storeIds && Store::query()->where('game_session_id', $game->id)->whereNotNull('owner_team_id')->whereIn('id', $storeIds)->count() !== count($storeIds))) {
            throw ValidationException::withMessages(['targets' => 'Les boutiques ciblées sont invalides.']);
        }
        if ($mode === 'two_stores' && Store::query()->whereIn('id', $storeIds)->distinct()->count('owner_team_id') !== 2) {
            throw ValidationException::withMessages(['targets' => 'Les deux boutiques doivent appartenir à deux équipes différentes.']);
        }
        if ($key === 'poisoned_gift' && Store::query()->whereKey($storeIds[0] ?? 0)->value('owner_team_id') !== $actor->team_id) {
            throw ValidationException::withMessages(['targets' => 'Le magasin offert doit appartenir à votre équipe.']);
        }

        return [$teamIds, $storeIds];
    }
}
