<?php

namespace App\Http\Controllers;

use App\Domain\Games\AdvanceGamePhase;
use App\Domain\Games\ParticipantSession;
use App\Enums\MiniGameStatus;
use App\Models\Answer;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\MiniGameSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RpsGameController extends Controller
{
    public function continueInauguration(Request $request, GameSession $game, ParticipantSession $participants, AdvanceGamePhase $advance): RedirectResponse
    {
        $validated = $this->validated($request);
        abort_unless($participants->resolve($request, $game), 403);
        $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
            ->where('status', MiniGameStatus::Active)->latest('id')->firstOrFail();
        if ($session->type->slug !== 'rock_paper_scissors') {
            throw ValidationException::withMessages(['duel' => "Ce duel n'est pas ouvert."]);
        }
        $usage = $session->usages()->whereNull('resolved_at')->latest('position')->firstOrFail();
        $received = Answer::query()->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)->distinct()->count('participant_id');
        if ($received < 2) {
            throw ValidationException::withMessages(['duel' => 'Les deux choix doivent être verrouillés avant la révélation.']);
        }
        $advance->handle($game->fresh(), (int) $validated['expected_version'], $validated['idempotency_key']);

        return back(303)->with('success', 'Manche du duel révélée.');
    }

    public function continueLiquidation(Request $request, GameSession $game, ParticipantSession $participants, AdvanceGamePhase $advance): RedirectResponse
    {
        $validated = $this->validated($request);
        $participant = $participants->resolve($request, $game);
        abort_unless($participant, 403);
        $match = LiquidationMatch::query()->where('game_session_id', $game->id)->latest('id')->firstOrFail();
        if ($match->duel_mode !== 'rps' || ! $participant->is_captain || ! in_array($participant->team_id, [$match->first_team_id, $match->second_team_id], true)) {
            throw ValidationException::withMessages(['duel' => 'Vous ne pouvez pas révéler ce duel.']);
        }
        $question = $match->questions()->whereNull('resolved_at')->latest('position')->firstOrFail();
        if ($question->answers()->distinct()->count('participant_id') < 2) {
            throw ValidationException::withMessages(['duel' => 'Les deux choix doivent être verrouillés avant la révélation.']);
        }
        $advance->handle($game->fresh(), (int) $validated['expected_version'], $validated['idempotency_key']);

        return back(303)->with('success', 'Manche du duel révélée.');
    }

    /** @return array{expected_version: int, idempotency_key: string} */
    private function validated(Request $request): array
    {
        return $request->validate([
            'expected_version' => ['required', 'integer', 'min:0'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
    }
}
