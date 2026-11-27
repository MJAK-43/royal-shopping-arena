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

class RoyalChanceGameController extends Controller
{
    public function continueNumber(Request $request, GameSession $game, ParticipantSession $participants, AdvanceGamePhase $advance): RedirectResponse
    {
        return $this->continue($request, $game, $participants, $advance, 'royal_number');
    }

    public function continueCoin(Request $request, GameSession $game, ParticipantSession $participants, AdvanceGamePhase $advance): RedirectResponse
    {
        return $this->continue($request, $game, $participants, $advance, 'royal_coin_flip');
    }

    private function continue(Request $request, GameSession $game, ParticipantSession $participants, AdvanceGamePhase $advance, string $slug): RedirectResponse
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
        if ($session->type->slug !== $slug) {
            throw ValidationException::withMessages(['answer' => "Ce jeu n'est pas ouvert."]);
        }

        $usage = $session->usages()->whereNull('resolved_at')->latest('position')->firstOrFail();
        $eligibleIds = $slug === 'royal_number'
            ? collect($session->runtime_state['eligible_participant_ids'] ?? [])
            : $game->participants()->whereIn('team_id', $session->scores()->pluck('team_id'))->where('is_captain', true)->pluck('id');
        $received = Answer::query()->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)
            ->whereIn('participant_id', $eligibleIds)
            ->distinct()->count('participant_id');
        if ($eligibleIds->isEmpty() || $received < $eligibleIds->count()) {
            throw ValidationException::withMessages(['answer' => 'Tous les choix attendus doivent être verrouillés avant la révélation.']);
        }

        $advance->handle($game->fresh(), (int) $validated['expected_version'], $validated['idempotency_key']);

        return back(303)->with('success', 'Résultat révélé.');
    }
}
