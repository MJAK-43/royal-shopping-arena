<?php

namespace App\Http\Controllers;

use App\Domain\Games\AdvanceGamePhase;
use App\Domain\Games\GameEventRecorder;
use App\Domain\Games\ParticipantSession;
use App\Enums\GamePhaseType;
use App\Enums\MiniGameStatus;
use App\Enums\UserRole;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\MiniGameSession;
use App\Models\SecretCodeAttempt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeamArenaController extends Controller
{
    public function click(Request $request, GameSession $game, ParticipantSession $participants, GameEventRecorder $events): RedirectResponse
    {
        $validated = $request->validate([
            'count' => ['required', 'integer', 'min:1', 'max:10'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        $participant = $participants->resolve($request, $game);
        abort_unless($participant, 403);

        $fresh = DB::transaction(function () use ($game, $participant, $validated, $events) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($events->find($game, $validated['idempotency_key'])) {
                return $game;
            }

            [$owner, $presentedAt, $deadline] = $this->colorWarContext($game);
            $state = $owner->runtime_state ?? [];
            $redTeamIds = collect(data_get($state, 'assignments.red', []))->map(fn (mixed $id) => (int) $id);
            $blueTeamIds = collect(data_get($state, 'assignments.blue', []))->map(fn (mixed $id) => (int) $id);
            $color = $redTeamIds->contains($participant->team_id) ? 'red' : ($blueTeamIds->contains($participant->team_id) ? 'blue' : null);
            if (! $color) {
                throw ValidationException::withMessages(['color_war' => 'Votre équipe ne participe pas à ce duel.']);
            }
            // Players mode: in a liquidation, only the two designated players click.
            if ($owner instanceof LiquidationMatch && $owner->first_participant_id
                && ! in_array($participant->id, [$owner->first_participant_id, $owner->second_participant_id], true)) {
                throw ValidationException::withMessages(['color_war' => 'Seuls les deux joueurs désignés jouent ce duel.']);
            }
            if (now()->lt($presentedAt->copy()->addSeconds(3))) {
                throw ValidationException::withMessages(['color_war' => 'Le compte à rebours est encore en cours.']);
            }
            if (now()->gt($deadline)) {
                throw ValidationException::withMessages(['color_war' => 'Le duel est terminé.']);
            }

            $count = (int) $validated['count'];
            $current = $state['current'] ?? [];
            $current["{$color}_clicks"] = (int) ($current["{$color}_clicks"] ?? 0) + $count;
            $current['team_clicks'][(string) $participant->team_id] = (int) data_get($current, 'team_clicks.'.$participant->team_id, 0) + $count;
            $current['participant_clicks'][(string) $participant->id] = (int) data_get($current, 'participant_clicks.'.$participant->id, 0) + $count;
            $state['current'] = $current;
            $owner->update(['runtime_state' => $state]);
            $game->increment('state_version');
            $events->record($game, 'color_war.clicks_recorded', [
                'context' => $game->current_phase->value,
                'color' => $color,
                'count' => $count,
                'team_id' => $participant->team_id,
                'participant_id' => $participant->id,
            ], $validated['idempotency_key'], $participant);

            return $game->fresh();
        });
        GameStateChanged::dispatch($fresh);

        return back(303);
    }

    public function assign(Request $request, GameSession $game): RedirectResponse
    {
        $validated = $request->validate([
            'red_team_ids' => ['required', 'array'],
            'red_team_ids.*' => ['integer'],
            'duration_seconds' => ['required', 'integer', 'min:10', 'max:120'],
        ]);
        $user = $request->user();
        abort_unless($user && ($game->organizer_id === $user->id || $user->role === UserRole::Admin), 403);

        $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)->latest('id')->firstOrFail();
        abort_unless($session->status === MiniGameStatus::Briefing && $session->type->slug === 'color_war', 409);
        $teamIds = $session->scores()->orderBy('team_id')->pluck('team_id');
        $red = collect($validated['red_team_ids'])->map(fn (mixed $id) => (int) $id)->unique()->values();
        if ($red->count() !== intdiv($teamIds->count(), 2) || $red->diff($teamIds)->isNotEmpty()) {
            throw ValidationException::withMessages(['red_team_ids' => 'Les camps Rouge et Bleu doivent contenir le même nombre d’équipes.']);
        }
        $state = $session->runtime_state ?? [];
        $state['assignments'] = ['red' => $red->all(), 'blue' => $teamIds->diff($red)->values()->all()];
        $state['duration_seconds'] = (int) $validated['duration_seconds'];
        $session->update(['runtime_state' => $state]);
        $game->increment('state_version');
        GameStateChanged::dispatch($game->fresh());

        return back(303)->with('success', 'Les camps Rouge et Bleu sont enregistrés.');
    }

    public function secretAttempt(
        Request $request,
        GameSession $game,
        ParticipantSession $participants,
        GameEventRecorder $events,
        AdvanceGamePhase $advance,
    ): RedirectResponse {
        $validated = $request->validate([
            'order' => ['required', 'array', 'size:5'],
            'order.*' => ['required', 'string', 'max:40'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        $participant = $participants->resolve($request, $game);
        abort_unless($participant, 403);

        [$attempt, $allCompleted, $version] = DB::transaction(function () use ($game, $participant, $validated, $events) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($event = $events->find($game, $validated['idempotency_key'])) {
                $attempt = SecretCodeAttempt::query()->findOrFail($event->payload['attempt_id']);

                return [$attempt, false, (int) $game->state_version];
            }
            abort_unless($game->current_phase === GamePhaseType::Inauguration, 409);
            $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
                ->where('status', MiniGameStatus::Active)->lockForUpdate()->latest('id')->firstOrFail();
            abort_unless($session->type->slug === 'royal_secret_code', 409);
            $usage = $session->usages()->whereNull('resolved_at')->with('content')->latest('position')->firstOrFail();
            if (now()->lt($usage->presented_at->copy()->addSeconds(3))) {
                throw ValidationException::withMessages(['secret_code' => 'Le compte à rebours est encore en cours.']);
            }
            if (now()->gt($game->phase_deadline_at)) {
                throw ValidationException::withMessages(['secret_code' => 'Le temps est écoulé.']);
            }
            $images = collect(data_get($usage->content->metadata, 'images', []))->pluck('id')->map(fn (mixed $id) => (string) $id);
            $order = collect($validated['order'])->map(fn (mixed $id) => (string) $id);
            if ($order->unique()->count() !== 5 || $order->sort()->values()->all() !== $images->sort()->values()->all()) {
                throw ValidationException::withMessages(['secret_code' => 'La proposition doit utiliser chacune des cinq images exactement une fois.']);
            }
            $previous = SecretCodeAttempt::query()->where('mini_game_session_id', $session->id)
                ->where('team_id', $participant->team_id)->latest('id')->first();
            foreach ($previous?->correct_positions ?? [] as $position) {
                if (($previous->submitted_order[$position] ?? null) !== $order->get($position)) {
                    throw ValidationException::withMessages(['secret_code' => 'Une position déjà trouvée ne peut plus être modifiée.']);
                }
            }

            $secret = collect(explode('|', (string) data_get($usage->content->correct_answer, 'value', '')));
            $correctPositions = $order->keys()->filter(fn (int $index) => $order->get($index) === $secret->get($index))->values();
            $elapsed = max(0, (int) $usage->presented_at->diffInMilliseconds(now()));
            $attempt = SecretCodeAttempt::query()->create([
                'game_session_id' => $game->id,
                'mini_game_session_id' => $session->id,
                'mini_game_content_id' => $usage->mini_game_content_id,
                'team_id' => $participant->team_id,
                'participant_id' => $participant->id,
                'submitted_order' => $order->all(),
                'correct_positions' => $correctPositions->all(),
                'correct_count' => $correctPositions->count(),
                'elapsed_ms' => $elapsed,
                'completed' => $correctPositions->count() === 5,
            ]);
            $game->increment('state_version');
            $events->record($game, 'royal_secret_code.attempted', [
                'attempt_id' => $attempt->id,
                'team_id' => $participant->team_id,
                'correct_count' => $attempt->correct_count,
                'completed' => $attempt->completed,
            ], $validated['idempotency_key'], $participant);
            $eligibleTeamIds = collect($session->runtime_state['eligible_team_ids'] ?? $session->scores()->pluck('team_id')->all());
            $completedTeams = SecretCodeAttempt::query()->where('mini_game_session_id', $session->id)->where('completed', true)
                ->whereIn('team_id', $eligibleTeamIds)->distinct()->count('team_id');

            return [$attempt, $eligibleTeamIds->isNotEmpty() && $completedTeams >= $eligibleTeamIds->count(), (int) $game->state_version];
        });
        GameStateChanged::dispatch($game->fresh());
        if ($allCompleted) {
            $advance->handle($game->fresh(), $version, "secret-code-all-completed:{$attempt->mini_game_session_id}");
        }

        return back(303)->with('success', $attempt->completed ? 'Code secret déchiffré !' : "{$attempt->correct_count} position(s) correcte(s).");
    }

    /** @return array{0: MiniGameSession|LiquidationMatch, 1: mixed, 2: mixed} */
    private function colorWarContext(GameSession $game): array
    {
        if ($game->current_phase === GamePhaseType::Inauguration) {
            $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
                ->where('status', MiniGameStatus::Active)->lockForUpdate()->latest('id')->firstOrFail();
            abort_unless($session->type->slug === 'color_war', 409);
            $usage = $session->usages()->whereNull('resolved_at')->latest('position')->firstOrFail();

            return [$session, $usage->presented_at, $game->phase_deadline_at];
        }

        abort_unless($game->current_phase === GamePhaseType::Liquidation, 409);
        $match = LiquidationMatch::query()->with('type')->where('game_session_id', $game->id)->lockForUpdate()->latest('id')->firstOrFail();
        abort_unless($match->type?->slug === 'color_war', 409);
        $question = $match->questions()->whereNull('resolved_at')->latest('position')->firstOrFail();

        return [$match, $question->opened_at, $question->deadline_at];
    }
}
