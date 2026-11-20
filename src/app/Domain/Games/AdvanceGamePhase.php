<?php

namespace App\Domain\Games;

use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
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

            if ($current === GamePhaseType::Inauguration) {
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

            $auctionResult = $current === GamePhaseType::Auction
                ? $this->auctions->resolve($game)
                : null;
            $game->phases()->whereNull('completed_at')->latest('id')->firstOrFail()->update(['completed_at' => $now]);
            $next = GamePhasePlan::next($current);
            $roundNumber = $game->current_round;

            if (! $next) {
                $game->rounds()->where('number', $roundNumber)->firstOrFail()->update(['completed_at' => $now]);
                $roundNumber++;
                $round = $game->rounds()->create(['number' => $roundNumber, 'started_at' => $now]);
                $next = GamePhasePlan::first();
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
