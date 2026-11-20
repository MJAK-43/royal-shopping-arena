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
}
