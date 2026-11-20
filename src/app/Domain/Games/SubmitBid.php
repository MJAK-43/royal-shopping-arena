<?php

namespace App\Domain\Games;

use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\TeamStatus;
use App\Events\GameStateChanged;
use App\Models\Bid;
use App\Models\GameSession;
use App\Models\Participant;
use App\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class SubmitBid
{
    public function __construct(private readonly GameEventRecorder $events) {}

    public function handle(GameSession $game, Participant $participant, int $amount, string $idempotencyKey): Bid
    {
        [$bid, $game] = DB::transaction(function () use ($game, $participant, $amount, $idempotencyKey) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($event = $this->events->find($game, $idempotencyKey)) {
                if ($event->event_type !== 'auction.bid_submitted') {
                    throw new ConflictHttpException('Cette clé d’idempotence appartient à une autre commande.');
                }

                return [Bid::query()->where('game_round_id', $event->payload['game_round_id'])->where('team_id', $participant->team_id)->firstOrFail(), $game];
            }
            if ($game->status !== GameStatus::InProgress || $game->current_phase !== GamePhaseType::Auction) {
                throw ValidationException::withMessages(['bid' => 'Les enchères ne sont pas ouvertes.']);
            }
            if ($game->phase_deadline_at && $game->phase_deadline_at->isPast()) {
                throw ValidationException::withMessages(['bid' => 'Le délai des enchères est dépassé.']);
            }
            if (! $participant->is_captain) {
                throw ValidationException::withMessages(['bid' => 'Seul le capitaine peut miser.']);
            }

            $team = Team::query()->lockForUpdate()->findOrFail($participant->team_id);
            if ($team->game_session_id !== $game->id || $team->status !== TeamStatus::Active) {
                throw ValidationException::withMessages(['bid' => 'Cette équipe ne peut pas miser.']);
            }
            if ($amount < 1 || $amount > $team->points) {
                throw ValidationException::withMessages(['amount' => 'La mise doit être positive et ne pas dépasser le solde.']);
            }

            $round = $game->rounds()->where('number', $game->current_round)->firstOrFail();
            $bid = Bid::query()->updateOrCreate([
                'game_round_id' => $round->id,
                'team_id' => $team->id,
            ], [
                'game_session_id' => $game->id,
                'participant_id' => $participant->id,
                'amount' => $amount,
                'submitted_at' => now(),
                'locked_at' => null,
            ]);

            $game->increment('state_version');
            $this->events->record($game, 'auction.bid_submitted', [
                'game_round_id' => $round->id,
                'team_id' => $team->id,
            ], $idempotencyKey, $participant);

            return [$bid, $game->fresh()];
        });

        GameStateChanged::dispatch($game);

        return $bid;
    }
}
