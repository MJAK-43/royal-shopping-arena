<?php

namespace App\Domain\Games;

use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\MiniGameStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\MiniGameReadiness;
use App\Models\MiniGameSession;
use App\Models\Participant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ToggleMiniGameReady
{
    public function handle(GameSession $game, Participant $participant): bool
    {
        [$ready, $game] = DB::transaction(function () use ($game, $participant) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($game->status !== GameStatus::InProgress || $game->current_phase !== GamePhaseType::Inauguration) {
                throw ValidationException::withMessages(['ready' => "Aucun briefing n'est ouvert."]);
            }

            $session = MiniGameSession::query()
                ->where('game_session_id', $game->id)
                ->where('status', MiniGameStatus::Briefing)
                ->lockForUpdate()
                ->latest('id')
                ->firstOrFail();
            $existing = MiniGameReadiness::query()
                ->where('mini_game_session_id', $session->id)
                ->where('participant_id', $participant->id)
                ->first();

            if ($existing) {
                $existing->delete();
                $ready = false;
            } else {
                MiniGameReadiness::query()->create([
                    'mini_game_session_id' => $session->id,
                    'participant_id' => $participant->id,
                    'ready_at' => now(),
                ]);
                $ready = true;
            }

            $game->increment('state_version');

            return [$ready, $game->fresh()];
        });

        GameStateChanged::dispatch($game);

        return $ready;
    }
}
