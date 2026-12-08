<?php

namespace App\Domain\Games;

use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\MiniGameStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\StoreDistributionBatch;
use App\Models\TeamCardEffect;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class AdvanceGamePhase
{
    public function __construct(
        private readonly GameEventRecorder $events,
        private readonly AuctionResolver $auctions,
        private readonly MiniGameEngine $miniGames,
        private readonly InaugurationRankingResolver $ranking,
        private readonly StoreDistributionEngine $distribution,
        private readonly LiquidationSelectionEngine $selections,
        private readonly LiquidationEngine $liquidations,
        private readonly PowerShopEngine $shop,
        private readonly SpecialEventEngine $specialEvents,
        private readonly FinalRound $finals,
        private readonly PlayersVictory $playersVictory,
    ) {}

    public function handle(GameSession $game, int $expectedVersion, string $idempotencyKey, ?User $actor = null): GameSession
    {
        $game = DB::transaction(function () use ($game, $expectedVersion, $idempotencyKey, $actor) {
            $game = GameSession::query()->lockForUpdate()->with('settings')->findOrFail($game->id);

            if ($this->events->find($game, $idempotencyKey)) {
                return $game;
            }
            if ((int) $game->state_version !== $expectedVersion) {
                throw new ConflictHttpException("L'état de la partie a changé. Rechargez la page.");
            }
            if ($game->status !== GameStatus::InProgress || ! $game->current_phase) {
                throw ValidationException::withMessages(['game' => "La phase ne peut pas avancer dans l'état actuel."]);
            }

            $now = now();
            $current = $game->current_phase;
            $playersMode = $game->settings->isPlayersMode();

            if ($game->cardActivations()->where('status', 'pending_reaction')->exists()) {
                throw ValidationException::withMessages(['card' => 'Un pouvoir doit être résolu avant de changer de phase.']);
            }

            if ($current === GamePhaseType::Inauguration) {
                $briefing = $game->miniGameSessions()->where('status', MiniGameStatus::Briefing->value)->exists();
                if ($briefing) {
                    throw ValidationException::withMessages(['mini_game' => "Lancez d'abord l'épreuve depuis la console organisateur."]);
                }
                $resolution = $this->miniGames->resolveCurrentQuestion($game);
                if (! $resolution['complete']) {
                    $game->increment('state_version');
                    $this->events->record($game, 'mini_game.question_advanced', [
                        'resolved_position' => $resolution['position'],
                        'next_position' => $resolution['position'] + 1,
                    ], $idempotencyKey, $actor);

                    return $game->fresh();
                }
            }

            $replayFinal = false;
            if ($current === GamePhaseType::Ranking) {
                $session = $this->ranking->resolve($game);
                if ($this->finals->isFinal($game)) {
                    if ($session->winner_tie_break) {
                        // A tie in the final: another final game settles it.
                        $replayFinal = true;
                    } else {
                        $game->phases()->whereNull('completed_at')->latest('id')->first()?->update(['completed_at' => $now]);
                        $game->rounds()->where('number', $game->current_round)->update(['completed_at' => $now]);
                        $playersMode
                            ? $this->playersVictory->crown($game, $game->teams()->findOrFail($session->winner_team_id))
                            : $this->finals->crown($game, $game->teams()->findOrFail($session->winner_team_id));
                        $game->increment('state_version');
                        $this->events->record($game, 'final.won', ['winner_team_id' => $session->winner_team_id], $idempotencyKey, $actor);

                        return $game->fresh();
                    }
                }
            }

            if ($current === GamePhaseType::SurpriseEvent) {
                $event = $game->surpriseEvents()->where('game_round_id', $game->rounds()->where('number', $game->current_round)->value('id'))
                    ->where('type', 'destiny_gift')->lockForUpdate()->first();
                if ($event?->status === 'voting') {
                    $event = $this->specialEvents->resolveCurrentVote($game);
                    $game->increment('state_version');
                    $this->events->record($game, 'surprise.voting_closed', [
                        'surprise_event_id' => $event?->id,
                    ], $idempotencyKey, $actor);

                    return $game->fresh();
                }
                if ($event?->status === 'ready_to_open') {
                    throw ValidationException::withMessages(['gift' => "L'équipe bénéficiaire doit ouvrir son cadeau avant de continuer."]);
                }
            }

            $round = $game->rounds()->where('number', $game->current_round)->firstOrFail();
            if ($current === GamePhaseType::StoreDistribution) {
                $batch = StoreDistributionBatch::query()->where('game_round_id', $round->id)->firstOrFail();
                if ($batch->status->value !== 'completed') {
                    throw ValidationException::withMessages(['distribution' => 'La répartition doit être validée avant de continuer.']);
                }
            }
            if ($current === GamePhaseType::PowerShop) {
                $closedVisitIds = $this->shop->closePendingVisits($game, $round->id);
                if ($closedVisitIds !== []) {
                    $this->events->record($game, 'shop.pending_visits_closed', [
                        'visit_ids' => $closedVisitIds,
                    ], actor: $actor);
                }
            }
            // Players mode: when the time is up, a player nobody designated is drawn at random.
            if ($playersMode && in_array($current, [GamePhaseType::FirstLiquidationSelection, GamePhaseType::OpponentSelection], true)) {
                $match = LiquidationMatch::query()->where('game_round_id', $round->id)->lockForUpdate()->firstOrFail();
                $this->selections->drawIfMissing($game, $match, $current === GamePhaseType::FirstLiquidationSelection);
            }
            if ($current === GamePhaseType::FirstLiquidationSelection) {
                $match = LiquidationMatch::query()->where('game_round_id', $round->id)->firstOrFail();
                if (! $match->first_team_id) {
                    throw ValidationException::withMessages(['liquidation' => 'La première équipe doit être désignée.']);
                }
            }
            if ($current === GamePhaseType::OpponentSelection) {
                $match = LiquidationMatch::query()->where('game_round_id', $round->id)->firstOrFail();
                if (! $match->second_team_id) {
                    throw ValidationException::withMessages(['liquidation' => "L'adversaire doit être désigné."]);
                }
            }
            if ($current === GamePhaseType::Liquidation) {
                $resolution = $this->liquidations->resolveCurrentQuestion($game);
                if (! $resolution['complete']) {
                    $game->increment('state_version');
                    $this->events->record($game, 'liquidation.question_advanced', [
                        'resolved_position' => $resolution['position'],
                        'next_position' => $resolution['position'] + 1,
                    ], $idempotencyKey, $actor);

                    return $game->fresh();
                }
            }
            if ($current === GamePhaseType::Resolution) {
                $match = LiquidationMatch::query()->where('game_round_id', $round->id)->firstOrFail();
                $secondChance = TeamCardEffect::query()->where('game_session_id', $game->id)
                    ->where('team_id', $match->loser_team_id)->where('effect_key', 'second_chance')->whereNull('consumed_at')->first();
                if ($secondChance && $match->rematch_count === 0) {
                    $game = $this->liquidations->beginRematch($game, $secondChance);
                    $this->events->record($game, 'liquidation.rematch_started', ['match_id' => $match->id], $idempotencyKey, $actor);

                    return $game;
                }
                $this->liquidations->transferAssets($game);
                $game->refresh();
                if ($game->status === GameStatus::Completed) {
                    $game->phases()->whereNull('completed_at')->latest('id')->firstOrFail()->update(['completed_at' => now()]);
                    $game->increment('state_version');
                    $this->events->record($game, 'phase.completed_by_victory', ['phase' => $current->value], $idempotencyKey, $actor);

                    return $game->fresh();
                }
            }

            $auctionResult = $current === GamePhaseType::Auction
                ? $this->auctions->resolve($game)
                : null;
            $game->phases()->whereNull('completed_at')->latest('id')->firstOrFail()->update(['completed_at' => $now]);
            $next = $replayFinal ? null : GamePhasePlan::next($current);
            // Players mode: there is no mall, so no store distribution.
            if ($playersMode && $next === GamePhaseType::StoreDistribution) {
                $next = GamePhasePlan::next($next);
            }
            $roundNumber = $game->current_round;

            // Players mode: after the last round, the leader wins; teams tied at the top play a decisive round.
            $contenders = null;
            if ($playersMode && ! $next && $this->playersVictory->isOver($game)) {
                $leaders = $this->playersVictory->leaders($game);
                if ($leaders->count() === 1) {
                    $game->rounds()->where('number', $roundNumber)->update(['completed_at' => $now]);
                    $this->playersVictory->crown($game, $leaders->first());
                    $game->increment('state_version');
                    $this->events->record($game, 'phase.completed_by_victory', ['phase' => $current->value], $idempotencyKey, $actor);

                    return $game->fresh();
                }
                $contenders = $leaders->pluck('id')->all();
            }

            if (! $next) {
                $game->rounds()->where('number', $roundNumber)->firstOrFail()->update(['completed_at' => $now]);
                $roundNumber++;
                $round = $game->rounds()->create(['number' => $roundNumber, 'started_at' => $now]);
                $next = GamePhasePlan::first();
                $game->teams()->update(['is_immune' => false]);
                $game->stores()->whereNotNull('immune_until_round')->where('immune_until_round', '<', $roundNumber)->update(['immune_until_round' => null]);
                if ($contenders) {
                    $this->finals->prepare($game, $round);
                    $round->update(['contender_team_ids' => $contenders]);
                    $next = GamePhaseType::Inauguration;
                }
                // Two teams left: the round is the final, straight to its decisive game.
                if (! $playersMode && $this->finals->shouldStart($game)) {
                    $this->finals->prepare($game, $round);
                    $next = GamePhaseType::Inauguration;
                }
            } else {
                $round = $game->rounds()->where('number', $roundNumber)->firstOrFail();
            }

            $deadline = $now->copy()->addSeconds($game->settings->phase_duration_seconds);
            if ($next === GamePhaseType::Auction && $game->teams()->where('status', 'active')->max('points') === 0) {
                $deadline = $now;
            }
            if ($next === GamePhaseType::AdvantageReveal && ! $auctionResult?->winner_team_id) {
                $deadline = $now;
            }
            $game->phases()->create([
                'game_round_id' => $round->id,
                'phase' => $next,
                'position' => GamePhasePlan::position($next),
                'started_at' => $now,
                'deadline_at' => $deadline,
            ]);
            $game->update([
                'current_round' => $roundNumber,
                'current_phase' => $next,
                'state_version' => $game->state_version + 1,
                'phase_deadline_at' => $deadline,
            ]);
            if ($next === GamePhaseType::Inauguration) {
                $this->miniGames->start($game);
            }
            // Players mode: the players are ranked as soon as the ranking opens, so that everyone sees their points.
            if ($playersMode && $next === GamePhaseType::Ranking) {
                $this->ranking->resolve($game);
            }
            if ($next === GamePhaseType::StoreDistribution) {
                $batch = $this->distribution->start($game);
                if ($batch->store_count === 0) {
                    $game->update(['phase_deadline_at' => $now]);
                }
            }
            if ($next === GamePhaseType::PowerShop) {
                $this->shop->start($game);
            }
            if ($next === GamePhaseType::Rewards) {
                $this->specialEvents->resolveLastPlaceRevenge($game);
            }
            if ($next === GamePhaseType::FirstLiquidationSelection) {
                $this->selections->start($game);
            }
            if ($next === GamePhaseType::Liquidation) {
                $this->liquidations->start($game);
            }
            if ($next === GamePhaseType::SurpriseEvent) {
                $this->specialEvents->startDestinyGift($game);
            }
            $this->events->record($game, 'phase.advanced', [
                'from' => $current->value,
                'to' => $next->value,
                'round' => $roundNumber,
            ], $idempotencyKey, $actor);

            return $game->fresh();
        });

        GameStateChanged::dispatch($game);

        return $game;
    }
}
