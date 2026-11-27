<?php

namespace App\Http\Controllers;

use App\Domain\Games\GameEventRecorder;
use App\Domain\Games\MiniGameEngine;
use App\Domain\Games\ParticipantSession;
use App\Enums\GamePhaseType;
use App\Enums\MiniGameStatus;
use App\Enums\UserRole;
use App\Events\GameStateChanged;
use App\Models\GameContentUsage;
use App\Models\GameSession;
use App\Models\MiniGameContent;
use App\Models\MiniGameSession;
use App\Models\ReflexPress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RoyalReflexController extends Controller
{
    /** Minimum credible human reaction time. */
    private const MIN_REACTION_MS = 80;

    /** Maximum network delay that the device-measured reaction time may compensate. */
    private const MAX_LATENCY_COMPENSATION_MS = 500;

    public function press(Request $request, GameSession $game, ParticipantSession $participants, GameEventRecorder $events): RedirectResponse
    {
        $validated = $request->validate([
            'early' => ['required', 'boolean'],
            'reaction_ms' => ['nullable', 'integer', 'min:0', 'max:60000'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        $participant = $participants->resolve($request, $game);
        abort_unless($participant, 403);

        [$press, $fresh] = DB::transaction(function () use ($game, $participant, $validated, $events) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($event = $events->find($game, $validated['idempotency_key'])) {
                return [ReflexPress::query()->findOrFail($event->payload['press_id']), $game];
            }
            abort_unless($game->current_phase === GamePhaseType::Inauguration, 409);
            $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
                ->where('status', MiniGameStatus::Active)->lockForUpdate()->latest('id')->firstOrFail();
            abort_unless($session->type->slug === 'royal_reflex', 409);
            $usage = $session->usages()->whereNull('resolved_at')->latest('position')->firstOrFail();
            $state = $session->runtime_state ?? [];
            $eligibleTeamIds = collect($state['eligible_team_ids'] ?? [])->map(fn (mixed $id) => (int) $id);
            if (! $eligibleTeamIds->contains($participant->team_id)) {
                throw ValidationException::withMessages(['reflex' => 'Votre équipe observe ce départage.']);
            }
            if (now()->lt(Carbon::parse((string) data_get($state, 'current.countdown_ends_at')))) {
                throw ValidationException::withMessages(['reflex' => 'Attendez la fin du compte à rebours.']);
            }
            if (ReflexPress::query()->where('mini_game_session_id', $session->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)->where('participant_id', $participant->id)->exists()) {
                throw ValidationException::withMessages(['reflex' => 'Votre clic est déjà enregistré pour cette manche.']);
            }

            $signalAt = Carbon::parse((string) data_get($state, 'current.signal_at'));
            $delta = (int) round($signalAt->diffInMilliseconds(now()));
            $falseStart = (bool) $validated['early'] || $delta < 0;
            if (! $falseStart && $delta > MiniGameEngine::REFLEX_WINDOW_SECONDS * 1000) {
                throw ValidationException::withMessages(['reflex' => 'Trop tard : la fenêtre de clic est fermée.']);
            }
            $reaction = null;
            if (! $falseStart) {
                // The device measures the reaction without network delay, but it can only shorten the
                // server-measured time by a bounded latency allowance.
                $claimed = (int) ($validated['reaction_ms'] ?? $delta);
                $lower = max(self::MIN_REACTION_MS, $delta - self::MAX_LATENCY_COMPENSATION_MS);
                $reaction = max($lower, min($claimed, $delta));
            }

            $press = ReflexPress::query()->create([
                'game_session_id' => $game->id,
                'mini_game_session_id' => $session->id,
                'mini_game_content_id' => $usage->mini_game_content_id,
                'team_id' => $participant->team_id,
                'participant_id' => $participant->id,
                'round' => $usage->position,
                'false_start' => $falseStart,
                'reaction_ms' => $reaction,
                'server_delta_ms' => $delta,
            ]);
            $game->increment('state_version');
            $events->record($game, 'royal_reflex.pressed', [
                'press_id' => $press->id,
                'team_id' => $participant->team_id,
                'position' => $usage->position,
                'false_start' => $falseStart,
                'reaction_ms' => $reaction,
            ], $validated['idempotency_key'], $participant);

            $expected = $game->participants()->whereIn('team_id', $eligibleTeamIds)->count();
            $received = ReflexPress::query()->where('mini_game_session_id', $session->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)->count();
            if ($received >= $expected) {
                $this->shortenDeadline($game, $signalAt);
            }

            return [$press, $game->fresh()];
        });
        GameStateChanged::dispatch($fresh);

        return back(303)->with('success', $press->false_start ? 'Faux départ !' : "Clic valide en {$press->reaction_ms} ms.");
    }

    public function configure(Request $request, GameSession $game): RedirectResponse
    {
        $validated = $request->validate([
            'rounds' => ['required', 'integer', 'min:3', 'max:9'],
            'first_points' => ['required', 'integer', 'min:0', 'max:1000'],
            'second_points' => ['required', 'integer', 'min:0', 'max:1000'],
            'false_start_penalty' => ['required', 'integer', 'min:0', 'max:1000'],
        ]);
        $user = $request->user();
        abort_unless($user && ($game->organizer_id === $user->id || $user->role === UserRole::Admin), 403);

        $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)->latest('id')->firstOrFail();
        abort_unless($session->status === MiniGameStatus::Briefing && $session->type->slug === 'royal_reflex', 409);
        $available = MiniGameContent::query()->where('mini_game_type_id', $session->mini_game_type_id)->where('active', true)
            ->whereNotIn('id', GameContentUsage::query()->where('game_session_id', $game->id)->select('mini_game_content_id'))->count();
        if ($available < $validated['rounds']) {
            throw ValidationException::withMessages(['rounds' => "La banque ne contient que {$available} manches inédites."]);
        }

        $state = $session->runtime_state ?? [];
        $state['config'] = [
            'rounds' => (int) $validated['rounds'],
            'first_points' => (int) $validated['first_points'],
            'second_points' => (int) $validated['second_points'],
            'false_start_penalty' => (int) $validated['false_start_penalty'],
        ];
        $session->update(['runtime_state' => $state, 'question_count' => (int) $validated['rounds']]);
        $game->increment('state_version');
        GameStateChanged::dispatch($game->fresh());

        return back(303)->with('success', 'Configuration du Réflexe Royal enregistrée.');
    }

    private function shortenDeadline(GameSession $game, Carbon $signalAt): void
    {
        // Everyone pressed: show the round result for 3 seconds, but never close before the signal itself.
        $deadline = now()->max($signalAt)->addSeconds(3);
        if ($game->phase_deadline_at && $deadline->gte($game->phase_deadline_at)) {
            return;
        }
        $game->update(['phase_deadline_at' => $deadline]);
        $game->phases()->whereNull('completed_at')->latest('id')->first()?->update(['deadline_at' => $deadline]);
    }
}
