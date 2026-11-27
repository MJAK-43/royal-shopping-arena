<?php

namespace App\Domain\Games\Bots;

use App\Enums\GameStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\Participant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Adds computer players to the empty teams of a lobby, or removes them. */
final class BotRoster
{
    public const LEVELS = ['easy' => 'Facile', 'medium' => 'Moyen', 'hard' => 'Difficile'];

    private const NAMES = ['Ordi Rubis', 'Ordi Saphir', 'Ordi Émeraude', 'Ordi Topaze', 'Ordi Onyx', 'Ordi Perle', 'Ordi Ambre', 'Ordi Jade'];

    /** @return int The number of computer players added. */
    public function fill(GameSession $game, string $level, ?int $count = null): int
    {
        if (! array_key_exists($level, self::LEVELS)) {
            throw ValidationException::withMessages(['level' => 'Choisissez un niveau Facile, Moyen ou Difficile.']);
        }

        $added = DB::transaction(function () use ($game, $level, $count) {
            $game = GameSession::query()->with('settings')->lockForUpdate()->findOrFail($game->id);
            $this->ensureLobby($game);
            $emptyTeams = $game->teams()->orderBy('id')->whereDoesntHave('participants')->get();
            $seats = max(0, $game->settings->max_participants - $game->participants()->count());
            $teams = $emptyTeams->take(min($count ?? $emptyTeams->count(), $seats));
            if ($teams->isEmpty()) {
                throw ValidationException::withMessages(['bots' => $emptyTeams->isEmpty()
                    ? 'Toutes les équipes ont déjà un joueur.'
                    : 'Le nombre maximum de joueurs est atteint.']);
            }

            $usedNames = $game->participants()->pluck('nickname')->all();
            $names = array_values(array_diff(self::NAMES, $usedNames));
            foreach ($teams->values() as $index => $team) {
                $bot = $game->participants()->create([
                    'team_id' => $team->id,
                    'nickname' => $names[$index] ?? 'Ordi '.($index + 1),
                    'avatar' => 'robot',
                    'session_token_hash' => hash('sha256', bin2hex(random_bytes(32))),
                    'is_captain' => true,
                    'is_ready' => true,
                    'is_bot' => true,
                    'bot_level' => $level,
                    'last_seen_at' => now(),
                ]);
                $bot->update(['session_token_hash' => hash('sha256', BotClient::token($bot))]);
            }
            $game->increment('state_version');

            return $teams->count();
        });
        GameStateChanged::dispatch($game->fresh());

        return $added;
    }

    public function clear(GameSession $game): int
    {
        $removed = DB::transaction(function () use ($game) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            $this->ensureLobby($game);
            $removed = Participant::query()->where('game_session_id', $game->id)->where('is_bot', true)->delete();
            $game->increment('state_version');

            return $removed;
        });
        GameStateChanged::dispatch($game->fresh());

        return $removed;
    }

    private function ensureLobby(GameSession $game): void
    {
        if ($game->status !== GameStatus::Lobby) {
            throw ValidationException::withMessages(['bots' => 'La partie a déjà commencé : les joueurs ordinateurs sont verrouillés.']);
        }
    }
}
