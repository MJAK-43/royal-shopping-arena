<?php

namespace App\Http\Controllers;

use App\Domain\Games\GameEventRecorder;
use App\Domain\Games\ParticipantSession;
use App\Domain\Games\RoyalSequence;
use App\Enums\GamePhaseType;
use App\Enums\MiniGameStatus;
use App\Enums\UserRole;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\RoyalSequenceAnswer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoyalSequenceController extends Controller
{
    public function submit(Request $request, GameSession $game, ParticipantSession $participants, GameEventRecorder $events): RedirectResponse
    {
        $validated = $request->validate([
            'sequence' => ['required', 'array', 'min:1', 'max:12'],
            'sequence.*' => ['required', 'string', 'max:20'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        $participant = $participants->resolve($request, $game);
        abort_unless($participant, 403);

        [$answer, $fresh] = DB::transaction(function () use ($game, $participant, $validated, $events) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($event = $events->find($game, $validated['idempotency_key'])) {
                return [RoyalSequenceAnswer::query()->findOrFail($event->payload['answer_id']), $game];
            }
            abort_unless($game->current_phase === GamePhaseType::Inauguration, 409);
            $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
                ->where('status', MiniGameStatus::Active)->lockForUpdate()->latest('id')->firstOrFail();
            abort_unless($session->type->slug === 'royal_sequence', 409);
            $usage = $session->usages()->whereNull('resolved_at')->latest('position')->firstOrFail();
            $state = $session->runtime_state ?? [];
            $current = $state['current'] ?? [];
            $eligible = collect($state['eligible_team_ids'] ?? [])->map(fn (mixed $id) => (int) $id);
            if (! $eligible->contains($participant->team_id)) {
                throw ValidationException::withMessages(['sequence' => 'Votre équipe observe cette manche de départage.']);
            }
            $displayEndsAt = Carbon::parse($current['display_ends_at']);
            if (now()->lt($displayEndsAt)) {
                throw ValidationException::withMessages(['sequence' => 'Mémorisez d’abord toute la séquence.']);
            }
            // One second of grace absorbs the network delay of an answer sent on the last tick.
            if (now()->gt(Carbon::parse($current['answer_ends_at'])->addSecond())) {
                throw ValidationException::withMessages(['sequence' => 'Le temps de réponse est écoulé.']);
            }
            if (RoyalSequenceAnswer::query()->where('mini_game_session_id', $session->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)->where('team_id', $participant->team_id)->exists()) {
                throw ValidationException::withMessages(['sequence' => 'Votre équipe a déjà validé sa séquence.']);
            }
            $submitted = array_values(array_map('strval', $validated['sequence']));
            $palette = RoyalSequence::palette($current['mode']);
            if (count($submitted) !== (int) $current['length'] || array_diff($submitted, $palette) !== []) {
                throw ValidationException::withMessages(['sequence' => "Placez exactement {$current['length']} éléments de la palette."]);
            }

            $correct = RoyalSequence::correctPositions($current['sequence'], $submitted);
            $answer = RoyalSequenceAnswer::query()->create([
                'game_session_id' => $game->id,
                'mini_game_session_id' => $session->id,
                'mini_game_content_id' => $usage->mini_game_content_id,
                'team_id' => $participant->team_id,
                'participant_id' => $participant->id,
                'round' => $usage->position,
                'sequence' => $submitted,
                'correct_positions' => $correct,
                'correct_count' => count($correct),
                'perfect' => count($correct) === count($current['sequence']),
                'elapsed_ms' => max(0, (int) round($displayEndsAt->diffInMilliseconds(now()))),
            ]);
            $game->increment('state_version');
            $events->record($game, 'royal_sequence.submitted', [
                'answer_id' => $answer->id,
                'team_id' => $participant->team_id,
                'position' => $usage->position,
            ], $validated['idempotency_key'], $participant);

            $answered = RoyalSequenceAnswer::query()->where('mini_game_session_id', $session->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)->distinct()->count('team_id');
            if ($answered >= $eligible->count()) {
                // Every team answered: keep only the reveal pause before the next round.
                $deadline = now()->addSeconds(RoyalSequence::REVEAL_SECONDS);
                if (! $game->phase_deadline_at || $deadline->lt($game->phase_deadline_at)) {
                    $game->update(['phase_deadline_at' => $deadline]);
                    $game->phases()->whereNull('completed_at')->latest('id')->first()?->update(['deadline_at' => $deadline]);
                }
            }

            return [$answer, $game->fresh()];
        });
        GameStateChanged::dispatch($fresh);

        return back(303)->with('success', 'Séquence validée pour votre équipe.');
    }

    public function configure(Request $request, GameSession $game): RedirectResponse
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::in(RoyalSequence::MODES)],
            'rounds' => ['required', 'array', 'size:3'],
            'rounds.*.length' => ['required', 'integer', 'min:3', 'max:12'],
            'rounds.*.display_ms' => ['required', 'integer', 'min:500', 'max:3000'],
            'rounds.*.answer_seconds' => ['required', 'integer', 'min:15', 'max:120'],
        ]);
        $user = $request->user();
        abort_unless($user && ($game->organizer_id === $user->id || $user->role === UserRole::Admin), 403);
        $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)->latest('id')->firstOrFail();
        abort_unless($session->status === MiniGameStatus::Briefing && $session->type->slug === 'royal_sequence', 409);

        $state = $session->runtime_state ?? [];
        $state['config'] = [
            'mode' => $validated['mode'],
            'rounds' => array_map(fn (array $round) => [
                'length' => (int) $round['length'],
                'display_ms' => (int) $round['display_ms'],
                'answer_seconds' => (int) $round['answer_seconds'],
            ], array_values($validated['rounds'])),
        ];
        $session->update(['runtime_state' => $state]);
        $game->increment('state_version');
        GameStateChanged::dispatch($game->fresh());

        return back(303)->with('success', 'Configuration de la Séquence Royale enregistrée.');
    }
}
