<?php

namespace App\Http\Controllers;

use App\Domain\Games\ParticipantSession;
use App\Enums\GameStatus;
use App\Events\PlayerEmoted;
use App\Models\GameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class PlayerEmoteController extends Controller
{
    /** The emotes a player can send. */
    public const EMOTES = ['👏', '😂', '😮', '😤', '💪', '🔥', '😭', '🎉'];

    public function store(Request $request, GameSession $game, ParticipantSession $participants): RedirectResponse|Response
    {
        $validated = $request->validate(['emote' => ['required', 'string', Rule::in(self::EMOTES)]]);
        $participant = $participants->resolve($request, $game);
        abort_unless($participant && ! $participant->is_bot, 403);
        abort_unless(in_array($game->status, [GameStatus::Lobby, GameStatus::InProgress, GameStatus::Paused], true), 403);
        PlayerEmoted::dispatch($game, $participant, $validated['emote']);

        // The game page sends emotes in the background: nothing to reload.
        return $request->expectsJson() ? response()->noContent() : back(303);
    }
}
