<?php

namespace App\Http\Controllers;

use App\Domain\Games\JoinGame;
use App\Domain\Games\ParticipantSession;
use App\Enums\GameStatus;
use App\Http\Requests\JoinGameRequest;
use App\Models\GameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class JoinGameController extends Controller
{
    public function create(Request $request, ParticipantSession $sessions): Response|RedirectResponse
    {
        if ($participant = $sessions->resolve($request)) {
            if ($participant->gameSession?->status === GameStatus::Lobby) {
                return to_route('games.lobby', $participant->gameSession);
            }
        }

        $code = preg_replace('/\D/', '', (string) $request->query('code'));
        $game = strlen($code) === 6
            ? GameSession::query()->where('code', $code)->where('status', GameStatus::Lobby)->with('teams:id,game_session_id,name,color,emblem')->first()
            : null;

        return Inertia::render('Join', [
            'code' => $code,
            'game' => $game ? [
                'name' => $game->name,
                'code' => $game->code,
                'teams' => $game->teams,
            ] : null,
        ]);
    }

    public function store(JoinGameRequest $request, JoinGame $joiner): RedirectResponse
    {
        $game = GameSession::query()->where('code', $request->validated('code'))->firstOrFail();
        [, $token] = $joiner->handle($game, $request->validated());

        $cookie = cookie(
            ParticipantSession::COOKIE,
            $token,
            60 * 24 * 30,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'lax',
        );

        return to_route('games.lobby', $game)->withCookie($cookie);
    }
}
