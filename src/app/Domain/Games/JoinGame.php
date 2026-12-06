<?php

namespace App\Domain\Games;

use App\Enums\GameStatus;
use App\Enums\TeamStatus;
use App\Models\GameSession;
use App\Models\Participant;
use App\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class JoinGame
{
    /** A game accepts players in its lobby, and while it is played (into a team still in the game). */
    public const OPEN_STATUSES = [GameStatus::Lobby, GameStatus::InProgress, GameStatus::Paused];

    /** @return array{0: Participant, 1: string} */
    public function handle(GameSession $game, array $data): array
    {
        return DB::transaction(function () use ($game, $data) {
            $lockedGame = GameSession::query()->with('settings')->lockForUpdate()->findOrFail($game->id);

            if (! in_array($lockedGame->status, self::OPEN_STATUSES, true)) {
                throw ValidationException::withMessages(['code' => 'Cette partie n’accepte plus de joueurs.']);
            }

            if ($lockedGame->participants()->count() >= $lockedGame->settings->max_participants) {
                throw ValidationException::withMessages(['code' => 'Le lobby est complet.']);
            }

            if ($lockedGame->participants()->where('nickname', $data['nickname'])->exists()) {
                throw ValidationException::withMessages(['nickname' => 'Ce pseudo est déjà utilisé dans cette partie.']);
            }

            $team = Team::query()
                ->whereKey($data['team_id'])
                ->where('game_session_id', $lockedGame->id)
                ->lockForUpdate()
                ->first();

            if (! $team) {
                throw ValidationException::withMessages(['team_id' => 'Cette équipe n’appartient pas à la partie.']);
            }

            if ($team->status !== TeamStatus::Active) {
                throw ValidationException::withMessages(['team_id' => 'Cette équipe ne joue plus : choisissez-en une autre.']);
            }

            if ($team->participants()->where('is_bot', true)->exists()) {
                throw ValidationException::withMessages(['team_id' => 'Cette équipe est jouée par un ordinateur : choisissez-en une autre.']);
            }

            $plainToken = bin2hex(random_bytes(32));
            $participant = $lockedGame->participants()->create([
                'team_id' => $team->id,
                'nickname' => $data['nickname'],
                'avatar' => $data['avatar'],
                'session_token_hash' => hash('sha256', $plainToken),
                'is_captain' => ! $team->participants()->exists(),
                // Joining a game already started: nobody waits for this player to be ready.
                'is_ready' => $lockedGame->status !== GameStatus::Lobby,
                'last_seen_at' => now(),
            ]);

            return [$participant, $plainToken];
        });
    }
}
