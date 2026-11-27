<?php

namespace App\Http\Controllers;

use App\Domain\Games\AdvanceGamePhase;
use App\Domain\Games\ControlGameState;
use App\Domain\Games\LaunchMiniGame;
use App\Domain\Games\RestartGame;
use App\Domain\Games\StartGame;
use App\Http\Requests\GameControlRequest;
use App\Models\GameSession;
use Illuminate\Http\RedirectResponse;

class GameControlController extends Controller
{
    public function start(GameControlRequest $request, GameSession $game, StartGame $action): RedirectResponse
    {
        $action->handle(
            $game,
            $request->user(),
            $request->integer('expected_version'),
            $request->validated('idempotency_key'),
        );

        return back(303)->with('success', 'La partie est lancée.');
    }

    public function pause(GameControlRequest $request, GameSession $game, ControlGameState $action): RedirectResponse
    {
        $action->pause($game, $request->integer('expected_version'), $request->validated('idempotency_key'), $request->user());

        return back(303)->with('success', 'La partie est en pause.');
    }

    public function resume(GameControlRequest $request, GameSession $game, ControlGameState $action): RedirectResponse
    {
        $action->resume($game, $request->integer('expected_version'), $request->validated('idempotency_key'), $request->user());

        return back(303)->with('success', 'La partie reprend.');
    }

    public function cancel(GameControlRequest $request, GameSession $game, ControlGameState $action): RedirectResponse
    {
        $action->cancel($game, $request->integer('expected_version'), $request->validated('idempotency_key'), $request->user());

        return back(303)->with('success', 'La partie est annulée.');
    }

    public function restart(GameControlRequest $request, GameSession $game, RestartGame $action): RedirectResponse
    {
        $new = $action->handle($game, $request->user(), $request->integer('expected_version'), $request->validated('idempotency_key'));

        return to_route('games.lobby', $new, 303)->with('success', 'La partie est relancée : tous les joueurs sont dans le nouveau salon.');
    }

    public function advance(GameControlRequest $request, GameSession $game, AdvanceGamePhase $action): RedirectResponse
    {
        $action->handle(
            $game,
            $request->integer('expected_version'),
            $request->validated('idempotency_key'),
            $request->user(),
        );

        return back(303)->with('success', 'La phase suivante est ouverte.');
    }

    public function launchMiniGame(GameControlRequest $request, GameSession $game, LaunchMiniGame $action): RedirectResponse
    {
        $action->handle(
            $game,
            $request->integer('expected_version'),
            $request->validated('idempotency_key'),
            $request->user(),
        );

        return back(303)->with('success', "L'épreuve est lancée.");
    }
}
