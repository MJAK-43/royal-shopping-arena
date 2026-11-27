<?php

namespace App\Domain\Games;

use App\Enums\GameStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Starts a game over: a new game with the same settings, teams and players (people and computers)
 * waits in the lobby, and the old game is cancelled and points to it.
 */
final class RestartGame
{
    public function __construct(
        private readonly GameCodeGenerator $codes,
        private readonly GameEventRecorder $events,
    ) {}

    public function handle(GameSession $game, User $actor, int $expectedVersion, string $idempotencyKey): GameSession
    {
        [$old, $new] = DB::transaction(function () use ($game, $actor, $expectedVersion, $idempotencyKey) {
            $old = GameSession::query()->lockForUpdate()->with('settings', 'teams')->findOrFail($game->id);
            if ($old->restarted_as_id) {
                return [$old, GameSession::query()->findOrFail($old->restarted_as_id)];
            }
            if ((int) $old->state_version !== $expectedVersion) {
                throw new ConflictHttpException("L'état de la partie a changé. Rechargez la page.");
            }
            if (in_array($old->status, [GameStatus::Draft, GameStatus::Lobby], true)) {
                throw ValidationException::withMessages(['game' => "Cette partie n'a pas encore commencé."]);
            }

            $new = GameSession::query()->create([
                'organizer_id' => $old->organizer_id,
                'code' => $this->codes->generate(),
                'name' => $old->name,
                'status' => GameStatus::Lobby,
            ]);
            $settings = $old->settings->replicate(['game_session_id']);
            $settings->fill(['game_session_id' => $new->id, 'last_place_revenge_round' => null])->save();

            $teamIds = [];
            foreach ($old->teams->sortBy('id') as $team) {
                $teamIds[$team->id] = $new->teams()->create([
                    'name' => $team->name,
                    'name_customized' => $team->name_customized,
                    'color' => $team->color,
                    'emblem' => $team->emblem,
                ])->id;
            }
            // The players move to the new game: their reconnection cookie keeps working there.
            foreach ($old->participants()->get() as $participant) {
                $participant->update([
                    'game_session_id' => $new->id,
                    'team_id' => $participant->team_id ? ($teamIds[$participant->team_id] ?? null) : null,
                ]);
            }

            $old->update([
                'status' => GameStatus::Cancelled,
                'restarted_as_id' => $new->id,
                'phase_deadline_at' => null,
                'phase_remaining_seconds' => null,
                'cancelled_at' => $old->cancelled_at ?? now(),
                'state_version' => $old->state_version + 1,
            ]);
            $this->events->record($old, 'game.restarted', ['new_game_id' => $new->id, 'new_code' => $new->code], $idempotencyKey, $actor);
            $this->events->record($new, 'game.created_from_restart', ['previous_game_id' => $old->id], actor: $actor);

            return [$old, $new];
        });
        GameStateChanged::dispatch($old->fresh());
        GameStateChanged::dispatch($new->fresh());

        return $new;
    }
}
