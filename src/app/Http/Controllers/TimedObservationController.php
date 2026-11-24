<?php

namespace App\Http\Controllers;

use App\Domain\Games\AdvanceGamePhase;
use App\Domain\Games\ParticipantSession;
use App\Domain\Games\SubmitMiniGameAnswer;
use App\Enums\MiniGameStatus;
use App\Models\Answer;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TimedObservationController extends Controller
{
    public function stopTimer(
        Request $request,
        GameSession $game,
        ParticipantSession $participants,
        SubmitMiniGameAnswer $answers,
    ): RedirectResponse {
        $validated = $request->validate(['idempotency_key' => ['required', 'string', 'max:100']]);
        $participant = $participants->resolve($request, $game);
        abort_unless($participant, 403);
        $session = $this->activeSession($game, 'mystery_timer');
        $usage = $session->usages()->whereNull('resolved_at')->with('content')->latest('position')->firstOrFail();
        $countdownMs = ((int) data_get($usage->content->metadata, 'countdown_seconds', 3)) * 1000;
        $startedAt = $usage->presented_at->copy()->addMilliseconds($countdownMs);
        if (now()->lessThan($startedAt)) {
            throw ValidationException::withMessages(['timer' => 'Attendez le signal GO avant d’arrêter le chronomètre.']);
        }
        $targetMs = (int) data_get($usage->content->metadata, 'target_ms', 30000);
        $safetyMs = ((int) data_get($usage->content->metadata, 'safety_seconds', 30)) * 1000;
        $networkToleranceMs = 100;
        $elapsedMs = max(0, min($targetMs + $safetyMs, (int) $startedAt->diffInMilliseconds(now()) - $networkToleranceMs));
        $answers->handle($game->fresh(), $participant, (string) $elapsedMs, $validated['idempotency_key']);

        return back(303)->with('success', 'Chronomètre arrêté définitivement.');
    }

    public function continueCountWords(Request $request, GameSession $game, ParticipantSession $participants, AdvanceGamePhase $advance): RedirectResponse
    {
        return $this->continueAfterReveal($request, $game, $participants, $advance, 'count_words');
    }

    public function continueTimer(Request $request, GameSession $game, ParticipantSession $participants, AdvanceGamePhase $advance): RedirectResponse
    {
        return $this->continueAfterReveal($request, $game, $participants, $advance, 'mystery_timer');
    }

    private function continueAfterReveal(
        Request $request,
        GameSession $game,
        ParticipantSession $participants,
        AdvanceGamePhase $advance,
        string $slug,
    ): RedirectResponse {
        $validated = $request->validate([
            'expected_version' => ['required', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        abort_unless($participants->resolve($request, $game), 403);
        $session = $this->activeSession($game, $slug);
        $usage = $session->usages()->whereNull('resolved_at')->latest('position')->firstOrFail();
        $expected = $game->participants()->whereIn('team_id', $session->scores()->pluck('team_id'))->count();
        $received = Answer::query()->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)->distinct()->count('participant_id');
        if ($expected === 0 || $received < $expected) {
            throw ValidationException::withMessages(['reveal' => 'Tous les joueurs doivent avoir validé avant de continuer.']);
        }
        $advance->handle($game->fresh(), (int) $validated['expected_version'], $validated['idempotency_key']);

        return back(303);
    }

    private function activeSession(GameSession $game, string $slug): MiniGameSession
    {
        $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
            ->where('status', MiniGameStatus::Active)->latest('id')->firstOrFail();
        if ($session->type->slug !== $slug) {
            throw ValidationException::withMessages(['game' => 'Cette épreuve n’est pas ouverte.']);
        }

        return $session;
    }
}
