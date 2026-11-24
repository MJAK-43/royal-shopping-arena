<?php

namespace App\Http\Controllers;

use App\Domain\Games\AdvanceGamePhase;
use App\Domain\Games\ParticipantSession;
use App\Enums\MiniGameStatus;
use App\Enums\UserRole;
use App\Models\Answer;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RoyalDuelController extends Controller
{
    public function continue(Request $request, GameSession $game, ParticipantSession $participants, AdvanceGamePhase $advance): RedirectResponse
    {
        $validated = $request->validate([
            'expected_version' => ['required', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        $participant = $participants->resolve($request, $game);
        $user = $request->user();
        $canControl = $user && ($game->organizer_id === $user->id || $user->role === UserRole::Admin);
        abort_unless($participant || $canControl, 403);

        $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
            ->where('status', MiniGameStatus::Active)->latest('id')->firstOrFail();
        if ($session->type->slug !== 'royal_duel') {
            throw ValidationException::withMessages(['duel' => "Ce duel n'est pas ouvert."]);
        }
        if ($participant && ! $session->scores()->where('team_id', $participant->team_id)->exists()) {
            throw ValidationException::withMessages(['duel' => 'Vous ne participez pas à ce duel.']);
        }

        $usage = $session->usages()->whereNull('resolved_at')->latest('position')->firstOrFail();
        $received = Answer::query()->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)->distinct()->count('participant_id');
        if ($received < 2) {
            throw ValidationException::withMessages(['duel' => 'Les deux cartes doivent être verrouillées avant la révélation.']);
        }

        $advance->handle($game->fresh(), (int) $validated['expected_version'], $validated['idempotency_key']);

        return back(303)->with('success', 'Confrontation révélée.');
    }
}
