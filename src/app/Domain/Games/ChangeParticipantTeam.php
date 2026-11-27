<?php

namespace App\Domain\Games;

use App\Enums\GameStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\Participant;
use App\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ChangeParticipantTeam
{
    public function handle(GameSession $game, Participant $participant, int $teamId): Participant
    {
        [$participant, $changed] = DB::transaction(function () use ($game, $participant, $teamId) {
            $lockedGame = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($lockedGame->status !== GameStatus::Lobby) {
                throw ValidationException::withMessages([
                    'team_id' => "L'équipe ne peut plus être changée après le lancement de la partie.",
                ]);
            }

            $targetTeam = Team::query()
                ->whereKey($teamId)
                ->where('game_session_id', $lockedGame->id)
                ->lockForUpdate()
                ->first();
            if (! $targetTeam) {
                throw ValidationException::withMessages([
                    'team_id' => "Cette équipe n'appartient pas à la partie.",
                ]);
            }

            if ($targetTeam->participants()->where('is_bot', true)->exists()) {
                throw ValidationException::withMessages(['team_id' => 'Cette équipe est jouée par un ordinateur : choisissez-en une autre.']);
            }

            $lockedParticipant = Participant::query()
                ->whereKey($participant->id)
                ->where('game_session_id', $lockedGame->id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($lockedParticipant->team_id === $targetTeam->id) {
                return [$lockedParticipant, false];
            }

            $previousTeamId = $lockedParticipant->team_id;
            $wasCaptain = $lockedParticipant->is_captain;
            $targetHasCaptain = Participant::query()
                ->where('team_id', $targetTeam->id)
                ->where('is_captain', true)
                ->exists();

            $lockedParticipant->update([
                'team_id' => $targetTeam->id,
                'is_captain' => ! $targetHasCaptain,
                'is_ready' => false,
                'last_seen_at' => now(),
            ]);

            if ($wasCaptain && $previousTeamId) {
                Participant::query()
                    ->where('team_id', $previousTeamId)
                    ->whereKeyNot($lockedParticipant->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first()
                    ?->update(['is_captain' => true]);
            }

            return [$lockedParticipant->fresh(), true];
        });

        if ($changed) {
            GameStateChanged::dispatch($game->fresh());
        }

        return $participant;
    }
}
