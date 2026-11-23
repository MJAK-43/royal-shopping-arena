<?php

namespace App\Domain\Games;

use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\MiniGameStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class LaunchMiniGame
{
    public function __construct(
        private readonly MiniGameEngine $engine,
        private readonly GameEventRecorder $events,
    ) {}

    public function handle(GameSession $game, int $expectedVersion, string $idempotencyKey, User $actor): GameSession
    {
        $game = DB::transaction(function () use ($game, $expectedVersion, $idempotencyKey, $actor) {
            $game = GameSession::query()->with('settings')->lockForUpdate()->findOrFail($game->id);
            if ($this->events->find($game, $idempotencyKey)) {
                return $game;
            }
            if ((int) $game->state_version !== $expectedVersion) {
                throw new ConflictHttpException("L'état de la partie a changé. Rechargez la page.");
            }
            if ($game->status !== GameStatus::InProgress || $game->current_phase !== GamePhaseType::Inauguration) {
                throw ValidationException::withMessages(['mini_game' => "L'épreuve ne peut pas être lancée maintenant."]);
            }
            $session = MiniGameSession::query()
                ->where('game_session_id', $game->id)
                ->where('status', MiniGameStatus::Briefing)
                ->lockForUpdate()
                ->latest('id')
                ->firstOrFail();

            $this->engine->launch($game, $session);
            $game->increment('state_version');
            $this->events->record($game, 'mini_game.launched', [
                'mini_game_session_id' => $session->id,
                'ready_count' => $session->readiness()->count(),
                'participant_count' => $game->participants()->count(),
                'forced' => $session->readiness()->count() < $game->participants()->count(),
            ], $idempotencyKey, $actor);

            return $game->fresh();
        });

        GameStateChanged::dispatch($game);

        return $game;
    }
}
