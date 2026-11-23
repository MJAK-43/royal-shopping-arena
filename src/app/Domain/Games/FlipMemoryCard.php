<?php

namespace App\Domain\Games;

use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\MiniGameStatus;
use App\Models\Answer;
use App\Models\GameSession;
use App\Models\MemoryGameAttempt;
use App\Models\MiniGameSession;
use App\Models\Participant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FlipMemoryCard
{
    public function __construct(private readonly MemoryGameDeck $decks) {}

    /** @return array{state: array<string, mixed>, all_completed: bool, state_version: int} */
    public function handle(GameSession $game, Participant $participant, int $cardIndex): array
    {
        return DB::transaction(function () use ($game, $participant, $cardIndex) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($game->status !== GameStatus::InProgress || $game->current_phase !== GamePhaseType::Inauguration) {
                throw ValidationException::withMessages(['card' => "Le jeu de mémoire n'est pas ouvert."]);
            }
            $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
                ->where('status', MiniGameStatus::Active)->lockForUpdate()->latest('id')->firstOrFail();
            if ($session->type->slug !== 'visual_memory') {
                throw ValidationException::withMessages(['card' => "Cette épreuve n'est pas un jeu de mémoire."]);
            }

            $attempt = MemoryGameAttempt::query()->where('mini_game_session_id', $session->id)
                ->where('participant_id', $participant->id)->lockForUpdate()->firstOrFail();
            if ($attempt->completed_at) {
                return $this->result($game, $session, $attempt);
            }
            if ($cardIndex < 0 || $cardIndex >= count($attempt->deck)) {
                throw ValidationException::withMessages(['card' => 'Cette carte est introuvable.']);
            }

            if ($attempt->pending_hide_at) {
                if ($attempt->pending_hide_at->isFuture()) {
                    throw ValidationException::withMessages(['card' => 'Patientez pendant que les cartes se retournent.']);
                }
                $attempt->update(['first_selected_index' => null, 'second_selected_index' => null, 'pending_hide_at' => null]);
                $attempt->refresh();
            }

            $matched = $attempt->matched_indices ?? [];
            if (in_array($cardIndex, $matched, true) || $attempt->first_selected_index === $cardIndex) {
                throw ValidationException::withMessages(['card' => 'Choisissez une autre carte.']);
            }

            if ($attempt->first_selected_index === null) {
                $attempt->update(['first_selected_index' => $cardIndex]);

                return $this->result($game, $session, $attempt->fresh());
            }

            $first = $attempt->first_selected_index;
            $isMatch = $attempt->deck[$first] === $attempt->deck[$cardIndex];
            if ($isMatch) {
                $matched[] = $first;
                $matched[] = $cardIndex;
                $pairs = $attempt->matched_pairs + 1;
                $changes = [
                    'matched_indices' => array_values($matched),
                    'matched_pairs' => $pairs,
                    'first_selected_index' => null,
                    'second_selected_index' => null,
                    'pending_hide_at' => null,
                ];
                if ($pairs === 8) {
                    $completedAt = now();
                    $changes['completed_at'] = $completedAt;
                    $changes['duration_ms'] = max(1, (int) $attempt->started_at->diffInMilliseconds($completedAt));
                }
                $attempt->update($changes);
            } else {
                $attempt->update([
                    'second_selected_index' => $cardIndex,
                    'error_count' => $attempt->error_count + 1,
                    'pending_hide_at' => now()->addSecond(),
                ]);
            }

            $attempt->refresh();
            if ($attempt->completed_at) {
                $usage = $session->usages()->whereNull('resolved_at')->latest('position')->firstOrFail();
                Answer::query()->firstOrCreate([
                    'mini_game_session_id' => $session->id,
                    'mini_game_content_id' => $usage->mini_game_content_id,
                    'participant_id' => $participant->id,
                ], [
                    'game_session_id' => $game->id,
                    'team_id' => $participant->team_id,
                    'answer' => ['value' => "memory:{$attempt->matched_pairs}:{$attempt->error_count}:{$attempt->duration_ms}"],
                    'submitted_at' => $attempt->completed_at,
                ]);
            }

            return $this->result($game, $session, $attempt);
        });
    }

    /** @return array{state: array<string, mixed>, all_completed: bool, state_version: int} */
    private function result(GameSession $game, MiniGameSession $session, MemoryGameAttempt $attempt): array
    {
        $expected = $game->participants()->whereIn('team_id', $session->scores()->pluck('team_id'))->count();
        $completed = MemoryGameAttempt::query()->where('mini_game_session_id', $session->id)->whereNotNull('completed_at')->count();

        return [
            'state' => $this->decks->state($attempt),
            'all_completed' => $expected > 0 && $completed >= $expected,
            'state_version' => (int) $game->state_version,
        ];
    }
}
