<?php

namespace App\Domain\Games;

use App\Enums\GameStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ControlGameState
{
    public function __construct(private readonly GameEventRecorder $events) {}

    public function pause(GameSession $game, int $expectedVersion, string $key, User $actor): GameSession
    {
        return $this->mutate($game, $expectedVersion, $key, $actor, 'game.paused', function (GameSession $locked): array {
            if ($locked->status !== GameStatus::InProgress) {
                throw ValidationException::withMessages(['game' => 'Seule une partie en cours peut être mise en pause.']);
            }

            $remaining = $locked->phase_deadline_at
                ? max(0, (int) now()->diffInSeconds($locked->phase_deadline_at, false))
                : 0;

            return [
                'status' => GameStatus::Paused,
                'phase_remaining_seconds' => $remaining,
                'phase_deadline_at' => null,
                'paused_at' => now(),
            ];
        });
    }

    public function resume(GameSession $game, int $expectedVersion, string $key, User $actor): GameSession
    {
        return $this->mutate($game, $expectedVersion, $key, $actor, 'game.resumed', function (GameSession $locked): array {
            if ($locked->status !== GameStatus::Paused) {
                throw ValidationException::withMessages(['game' => 'Seule une partie en pause peut reprendre.']);
            }

            $deadline = now()->addSeconds($locked->phase_remaining_seconds ?? 0);
            $locked->phases()->whereNull('completed_at')->latest('id')->first()?->update(['deadline_at' => $deadline]);

            return [
                'status' => GameStatus::InProgress,
                'phase_deadline_at' => $deadline,
                'phase_remaining_seconds' => null,
                'paused_at' => null,
            ];
        });
    }

    public function cancel(GameSession $game, int $expectedVersion, string $key, User $actor): GameSession
    {
        return $this->mutate($game, $expectedVersion, $key, $actor, 'game.cancelled', function (GameSession $locked): array {
            if (in_array($locked->status, [GameStatus::Cancelled, GameStatus::Completed], true)) {
                throw ValidationException::withMessages(['game' => 'Cette partie est déjà terminée.']);
            }

            return [
                'status' => GameStatus::Cancelled,
                'phase_deadline_at' => null,
                'phase_remaining_seconds' => null,
                'cancelled_at' => now(),
            ];
        });
    }

    /** @param callable(GameSession): array<string, mixed> $changes */
    private function mutate(
        GameSession $game,
        int $expectedVersion,
        string $key,
        User $actor,
        string $eventType,
        callable $changes,
    ): GameSession {
        $game = DB::transaction(function () use ($game, $expectedVersion, $key, $actor, $eventType, $changes) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($this->events->find($game, $key)) {
                return $game;
            }
            if ((int) $game->state_version !== $expectedVersion) {
                throw new ConflictHttpException("L'état de la partie a changé. Rechargez la page.");
            }

            $game->update($changes($game) + ['state_version' => $game->state_version + 1]);
            $this->events->record($game, $eventType, [
                'status' => $game->status->value,
                'state_version' => $game->state_version,
            ], $key, $actor);

            return $game->fresh();
        });

        GameStateChanged::dispatch($game);

        return $game;
    }
}
