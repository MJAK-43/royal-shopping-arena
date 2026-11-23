<?php

namespace App\Http\Controllers;

use App\Domain\Games\AdvanceGamePhase;
use App\Domain\Games\ParticipantSession;
use App\Domain\Games\SubmitMiniGameAnswer;
use App\Enums\GamePhaseType;
use App\Enums\MiniGameStatus;
use App\Models\Answer;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\WordGameAttempt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WordGameController extends Controller
{
    public function attempt(
        Request $request,
        GameSession $game,
        ParticipantSession $participants,
        SubmitMiniGameAnswer $answers,
        AdvanceGamePhase $advance,
    ): JsonResponse {
        $validated = $request->validate([
            'word' => ['nullable', 'string', 'max:40'],
            'finish' => ['sometimes', 'boolean'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);
        $participant = $participants->resolve($request, $game);
        abort_unless($participant, 403);
        $finish = (bool) ($validated['finish'] ?? false);

        if ($game->current_phase !== GamePhaseType::Inauguration) {
            throw ValidationException::withMessages(['word' => "L'épreuve Lettres en Folie n'est pas ouverte."]);
        }
        $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
            ->where('status', MiniGameStatus::Active)->latest('id')->firstOrFail();
        if ($session->type->slug !== 'word_scramble') {
            throw ValidationException::withMessages(['word' => "L'épreuve Lettres en Folie n'est pas ouverte."]);
        }
        $usage = $session->usages()->whereNull('resolved_at')->with('content')->latest('position')->firstOrFail();

        $attempt = DB::transaction(function () use ($validated, $finish, $game, $participant, $session, $usage) {
            if ($existing = WordGameAttempt::query()
                ->where('game_session_id', $game->id)
                ->where('idempotency_key', $validated['idempotency_key'])
                ->first()) {
                return $existing;
            }
            $attempts = WordGameAttempt::query()
                ->where('mini_game_session_id', $session->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)
                ->where('participant_id', $participant->id)
                ->lockForUpdate()
                ->get();
            if ($attempts->contains('is_correct', true) || $attempts->where('is_correct', false)->count() >= 5) {
                return $attempts->last();
            }

            $submitted = $this->normalize((string) ($validated['word'] ?? ''));
            $correct = $this->normalize((string) data_get($usage->content->correct_answer, 'value', ''));
            if (! $finish && mb_strlen($submitted) !== mb_strlen($correct)) {
                throw ValidationException::withMessages(['word' => 'Placez toutes les lettres avant de valider.']);
            }
            $wellPlaced = 0;
            $correctLetters = mb_str_split($correct);
            foreach (mb_str_split($submitted) as $index => $letter) {
                if (($correctLetters[$index] ?? null) === $letter) {
                    $wellPlaced++;
                }
            }

            return WordGameAttempt::query()->create([
                'game_session_id' => $game->id,
                'mini_game_session_id' => $session->id,
                'mini_game_content_id' => $usage->mini_game_content_id,
                'team_id' => $participant->team_id,
                'participant_id' => $participant->id,
                'attempt_number' => $attempts->count() + 1,
                'submitted_word' => $submitted === '' ? '—' : $submitted,
                'well_placed' => $wellPlaced,
                'is_correct' => $submitted !== '' && hash_equals($correct, $submitted),
                'elapsed_ms' => max(0, (int) $usage->presented_at->diffInMilliseconds(now())),
                'idempotency_key' => $validated['idempotency_key'],
            ]);
        });

        $attempts = WordGameAttempt::query()
            ->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)
            ->where('participant_id', $participant->id)
            ->orderBy('attempt_number')->get();
        $correct = $attempts->contains('is_correct', true);
        $errors = $attempts->where('is_correct', false)->count();
        $bestPlaced = (int) $attempts->max('well_placed');
        $complete = $correct || $errors >= 5 || $finish;
        $allAnswered = false;

        if ($complete && ! Answer::query()
            ->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $usage->mini_game_content_id)
            ->where('participant_id', $participant->id)->exists()) {
            $result = $answers->handle(
                $game->fresh(),
                $participant,
                'found:'.($correct ? 1 : 0).";placed:{$bestPlaced};errors:{$errors};elapsed:{$attempt->elapsed_ms}",
                'word-final:'.$validated['idempotency_key'],
            );
            $allAnswered = $result['all_answered'];
            if ($allAnswered) {
                $advance->handle(
                    $game->fresh(),
                    $result['state_version'],
                    "word-all-answered:{$session->id}:{$usage->mini_game_content_id}",
                );
            }
        }

        return response()->json([
            'correct' => $correct,
            'well_placed' => (int) $attempt->well_placed,
            'best_well_placed' => $bestPlaced,
            'error_count' => $errors,
            'attempts_remaining' => max(0, 5 - $errors),
            'complete' => $complete,
            'all_answered' => $allAnswered,
        ]);
    }

    private function normalize(string $value): string
    {
        return mb_strtoupper(Str::ascii(trim($value)), 'UTF-8');
    }
}
