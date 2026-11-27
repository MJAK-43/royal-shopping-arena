<?php

namespace App\Http\Controllers;

use App\Domain\Games\GameEventRecorder;
use App\Domain\Games\MiniGameEngine;
use App\Domain\Games\ParticipantSession;
use App\Enums\GamePhaseType;
use App\Enums\MiniGameStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\MysteryImageAttempt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MysteryImagesController extends Controller
{
    public function guess(Request $request, GameSession $game, ParticipantSession $participants, GameEventRecorder $events): RedirectResponse
    {
        $validated = $request->validate([
            'guess' => ['required', 'string', 'max:60'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        $participant = $participants->resolve($request, $game);
        abort_unless($participant, 403);

        [$attempt, $fresh] = DB::transaction(function () use ($game, $participant, $validated, $events) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($event = $events->find($game, $validated['idempotency_key'])) {
                return [MysteryImageAttempt::query()->findOrFail($event->payload['attempt_id']), $game];
            }
            abort_unless($game->current_phase === GamePhaseType::Inauguration, 409);
            $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
                ->where('status', MiniGameStatus::Active)->lockForUpdate()->latest('id')->firstOrFail();
            abort_unless($session->type->slug === 'mystery_images', 409);
            $usage = $session->usages()->whereNull('resolved_at')->with('content')->latest('position')->firstOrFail();
            if (! $session->scores()->where('team_id', $participant->team_id)->exists()) {
                throw ValidationException::withMessages(['mystery_images' => 'Votre équipe ne participe pas à cette épreuve.']);
            }

            $seconds = (int) data_get($usage->content->metadata, 'seconds', 45);
            // One second of grace absorbs the network delay of a guess sent on the last tick.
            if (now()->gt($usage->presented_at->copy()->addSeconds($seconds + 1))) {
                throw ValidationException::withMessages(['mystery_images' => 'Le temps est écoulé pour cette manche.']);
            }
            $teamAttempts = MysteryImageAttempt::query()->where('mini_game_session_id', $session->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)->where('team_id', $participant->team_id);
            if ((clone $teamAttempts)->where('is_correct', true)->exists()) {
                throw ValidationException::withMessages(['mystery_images' => 'Votre équipe a déjà trouvé le mot de cette manche.']);
            }

            $guess = self::normalize($validated['guess']);
            $length = (int) data_get($usage->content->metadata, 'length', 0);
            if ($guess === '' || ($length > 0 && mb_strlen($guess) !== $length)) {
                throw ValidationException::withMessages(['mystery_images' => "Le mot doit contenir exactement {$length} lettres."]);
            }
            $accepted = collect(explode('|', (string) data_get($usage->content->correct_answer, 'value', '')))
                ->map(fn (string $word) => self::normalize($word))->filter();
            $correct = $accepted->contains(fn (string $word) => hash_equals($word, $guess));

            $attempt = MysteryImageAttempt::query()->create([
                'game_session_id' => $game->id,
                'mini_game_session_id' => $session->id,
                'mini_game_content_id' => $usage->mini_game_content_id,
                'team_id' => $participant->team_id,
                'participant_id' => $participant->id,
                'guess' => $guess,
                'is_correct' => $correct,
                'elapsed_ms' => max(0, (int) $usage->presented_at->diffInMilliseconds(now())),
            ]);
            $game->increment('state_version');
            $events->record($game, 'mystery_images.guessed', [
                'attempt_id' => $attempt->id,
                'team_id' => $participant->team_id,
                'position' => $usage->position,
                'correct' => $correct,
            ], $validated['idempotency_key'], $participant);

            $teamIds = $session->scores()->pluck('team_id');
            $foundTeams = MysteryImageAttempt::query()->where('mini_game_session_id', $session->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)->where('is_correct', true)
                ->distinct()->count('team_id');
            if ($correct && $foundTeams >= $teamIds->count()) {
                // Every team found the word: keep only the reveal pause before the next round.
                $deadline = now()->addSeconds(MiniGameEngine::MYSTERY_IMAGES_REVEAL_SECONDS);
                if (! $game->phase_deadline_at || $deadline->lt($game->phase_deadline_at)) {
                    $game->update(['phase_deadline_at' => $deadline]);
                    $game->phases()->whereNull('completed_at')->latest('id')->first()?->update(['deadline_at' => $deadline]);
                }
            }

            return [$attempt, $game->fresh()];
        });
        GameStateChanged::dispatch($fresh);

        return back(303)->with('success', $attempt->is_correct ? 'Bravo, mot trouvé !' : 'Ce n’est pas le bon mot.');
    }

    public static function normalize(string $value): string
    {
        return (string) preg_replace('/[^A-Z]/', '', mb_strtoupper(Str::ascii(trim($value)), 'UTF-8'));
    }
}
