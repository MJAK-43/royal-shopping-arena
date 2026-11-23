<?php

namespace App\Http\Controllers;

use App\Domain\Games\AdvanceGamePhase;
use App\Domain\Games\ParticipantSession;
use App\Enums\MiniGameStatus;
use App\Models\Answer;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PyramidGameController extends Controller
{
    public function continue(
        Request $request,
        GameSession $game,
        ParticipantSession $sessions,
        AdvanceGamePhase $advance,
    ): RedirectResponse {
        $validated = $request->validate([
            'expected_version' => ['required', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        $participant = $sessions->resolve($request, $game);
        abort_unless($participant, 403);

        $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
            ->where('status', MiniGameStatus::Active)->latest('id')->firstOrFail();
        if ($session->type->slug !== 'royal_pyramid') {
            throw ValidationException::withMessages(['pyramid' => "La Pyramide Royale n'est pas ouverte."]);
        }
        $usage = $session->usages()->whereNull('resolved_at')->latest('position')->firstOrFail();
        $expected = $game->participants()->whereIn('team_id', $session->scores()->pluck('team_id'))->count();
        $received = Answer::query()->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)->distinct()->count('participant_id');
        if ($expected === 0 || $received < $expected) {
            throw ValidationException::withMessages(['pyramid' => 'La correction sera disponible lorsque tous les joueurs auront validé.']);
        }

        $advance->handle($game->fresh(), (int) $validated['expected_version'], $validated['idempotency_key']);

        return back(303)->with('success', 'Niveau suivant de la Pyramide Royale.');
    }
}
