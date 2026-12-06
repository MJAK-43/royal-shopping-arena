<?php

namespace App\Http\Controllers;

use App\Domain\Games\JoinGame;
use App\Domain\Games\ParticipantSession;
use App\Enums\GameStatus;
use App\Enums\TeamStatus;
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
            if (in_array($participant->gameSession?->status, [GameStatus::InProgress, GameStatus::Paused], true)) {
                return to_route('games.play', $participant->gameSession);
            }
        }

        // Players can also join a game already started (a team added by the organiser, a late guest): only the teams
        // still in the game and not played by the computer are offered.
        $code = preg_replace('/\D/', '', (string) $request->query('code'));
        $game = strlen($code) === 6
            ? GameSession::query()->where('code', $code)->whereIn('status', JoinGame::OPEN_STATUSES)
                ->with(['teams' => fn ($query) => $query->where('status', TeamStatus::Active->value)
                    ->whereDoesntHave('participants', fn ($participants) => $participants->where('is_bot', true))
                    ->select(['id', 'game_session_id', 'name', 'color', 'emblem'])])
                ->first()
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

        $game->refresh();

        return to_route($game->status === GameStatus::Lobby ? 'games.lobby' : 'games.play', $game)->withCookie($cookie);
    }
}
