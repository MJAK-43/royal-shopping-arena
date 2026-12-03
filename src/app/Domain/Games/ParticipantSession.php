<?php

namespace App\Domain\Games;

use App\Models\GameSession;
use App\Models\Participant;
use Illuminate\Http\Request;

final class ParticipantSession
{
    public const COOKIE = 'rsa_reconnect';

    public function resolve(Request $request, ?GameSession $game = null): ?Participant
    {
        $token = $request->cookie(self::COOKIE);

        if (! is_string($token) || strlen($token) !== 64) {
            return null;
        }

        return Participant::query()
            ->when($game, fn ($query) => $query->where('game_session_id', $game->id))
            ->where('session_token_hash', hash('sha256', $token))
            ->first();
    }

    /**
     * Whether the screen shows the organiser's view. An organiser or admin who also joined the game as a player
     * sees the player's screen on that device; "?vue=organisateur" switches it to the organiser's view and
     * "?vue=joueur" back.
     */
    public function viewsAsOrganizer(Request $request, GameSession $game, bool $canManage, ?Participant $participant): bool
    {
        if (! $canManage) {
            return false;
        }
        if (! $participant) {
            return true;
        }
        $key = "organizer_view.{$game->id}";
        match ($request->query('vue')) {
            'organisateur' => $request->session()->put($key, true),
            'joueur' => $request->session()->forget($key),
            default => null,
        };

        return (bool) $request->session()->get($key, false);
    }
}
