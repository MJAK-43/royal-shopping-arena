<?php

namespace App\Http\Middleware;

use App\Domain\Games\ParticipantSession;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Rate limits each player and each action separately.
 *
 * Players are not logged in: the default limiter keys guests by IP address only, so every phone on the
 * venue's Wi-Fi shared one counter across all game actions and quickly received "429 Too Many Requests".
 */
class ThrottlePerPlayer extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();
        $action = $route?->getName() ?? $route?->uri() ?? 'route';
        if ($user = $request->user()) {
            return sha1($action.'|user|'.$user->getAuthIdentifier());
        }
        $player = $request->cookie(ParticipantSession::COOKIE);
        if (is_string($player) && $player !== '') {
            return sha1($action.'|player|'.$player);
        }

        return sha1($action.'|ip|'.$request->ip());
    }
}
