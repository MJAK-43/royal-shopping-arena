<?php

namespace App\Domain\Games;

use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\MiniGameStatus;
use App\Events\GameStateChanged;
use App\Models\Answer;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\Participant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class SubmitMiniGameAnswer
{
    public function __construct(private readonly GameEventRecorder $events) {}

    /** @return array{answer: Answer, all_answered: bool, state_version: int} */
    public function handle(GameSession $game, Participant $participant, string|int|float $value, string $idempotencyKey): array
    {
        [$result, $game] = DB::transaction(function () use ($game, $participant, $value, $idempotencyKey) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            if ($event = $this->events->find($game, $idempotencyKey)) {
                if ($event->event_type !== 'mini_game.answer_submitted') {
                    throw new ConflictHttpException('Cette clé d’idempotence appartient à une autre commande.');
                }
                $answer = Answer::query()->findOrFail($event->payload['answer_id']);

                return [[
                    'answer' => $answer,
                    'all_answered' => false,
                    'state_version' => (int) $game->state_version,
                ], $game];
            }
            if ($game->status !== GameStatus::InProgress || $game->current_phase !== GamePhaseType::Inauguration) {
                throw ValidationException::withMessages(['answer' => 'Aucune question n’est ouverte.']);
            }
            if ($game->phase_deadline_at && $game->phase_deadline_at->copy()->addSeconds(3)->isPast()) {
                throw ValidationException::withMessages(['answer' => 'Le délai de réponse est dépassé.']);
            }

            $session = MiniGameSession::query()
                ->where('game_session_id', $game->id)
                ->where('status', MiniGameStatus::Active)
                ->lockForUpdate()
                ->latest('id')
                ->firstOrFail();
            $usage = $session->usages()->whereNull('resolved_at')->with('content')->latest('position')->firstOrFail();
            if ($existing = Answer::query()
                ->where('mini_game_session_id', $session->id)
                ->where('mini_game_content_id', $usage->mini_game_content_id)
                ->where('participant_id', $participant->id)
                ->first()) {
                return [[
                    'answer' => $existing,
                    'all_answered' => $this->allAnswered($game, $session, $usage->mini_game_content_id),
                    'state_version' => (int) $game->state_version,
                ], $game];
            }

            $answer = ['value' => trim((string) $value)];
            $typeSlug = $session->type()->value('slug');
            // La Roue Extrême: the answer is the total the server drew, never a total sent by the phone.
            if ($typeSlug === 'extreme_wheel') {
                $wheel = ExtremeWheel::stateOf($session, $participant->id);
                if (count($wheel['turns']) < max(1, (int) data_get($usage->content->metadata, 'turns', 3))) {
                    throw ValidationException::withMessages(['answer' => 'Tournez la roue pour jouer vos trois tours.']);
                }
                $answer['value'] = ExtremeWheel::format($wheel['total']);
            }
            if (in_array($typeSlug, MiniGameEngine::CAPTAIN_DUELS, true) && ! $participant->is_captain) {
                throw ValidationException::withMessages(['answer' => 'Seul le capitaine joue ce duel au nom de l’équipe.']);
            }
            if ($typeSlug === 'royal_number') {
                $eligibleIds = collect($session->runtime_state['eligible_participant_ids'] ?? []);
                if (! $eligibleIds->contains($participant->id)) {
                    throw ValidationException::withMessages(['answer' => 'Vous observez ce départage : seuls les joueurs ex æquo peuvent répondre.']);
                }
                if (filter_var($answer['value'], FILTER_VALIDATE_INT) === false || (int) $answer['value'] < 0 || (int) $answer['value'] > 100) {
                    throw ValidationException::withMessages(['answer' => 'Choisissez un nombre entier entre 0 et 100.']);
                }
                $answer['value'] = (string) ((int) $answer['value']);
            }
            if ($usage->content->options && ! in_array($answer['value'], $usage->content->options, true)) {
                throw ValidationException::withMessages(['answer' => 'Cette réponse ne fait pas partie des choix proposés.']);
            }
            if ($answer['value'] === '' || mb_strlen($answer['value']) > 200) {
                throw ValidationException::withMessages(['answer' => 'La réponse est obligatoire et limitée à 200 caractères.']);
            }
            // Royal Duel: a card can only be played while it is still in the hand of the current game.
            if ($typeSlug === 'royal_duel') {
                if (! in_array($answer['value'], ['Roi', 'Citoyen', 'Esclave'], true)) {
                    throw ValidationException::withMessages(['answer' => 'Choisissez le Roi, un Citoyen ou l’Esclave.']);
                }
                $hand = data_get($session->runtime_state, 'hands.'.$participant->id, MiniGameEngine::ROYAL_DUEL_HAND);
                if ((int) ($hand[$answer['value']] ?? 0) < 1) {
                    throw ValidationException::withMessages(['answer' => "Vous n'avez plus de carte {$answer['value']} dans cette partie."]);
                }
            }

            $record = Answer::query()->create([
                'game_session_id' => $game->id,
                'mini_game_session_id' => $session->id,
                'mini_game_content_id' => $usage->mini_game_content_id,
                'team_id' => $participant->team_id,
                'participant_id' => $participant->id,
                'answer' => $answer,
                'submitted_at' => now(),
            ]);
            $game->increment('state_version');
            $this->events->record($game, 'mini_game.answer_submitted', [
                'mini_game_session_id' => $session->id,
                'answer_id' => $record->id,
                'position' => $usage->position,
                'team_id' => $participant->team_id,
            ], $idempotencyKey, $participant);

            return [[
                'answer' => $record,
                'all_answered' => $this->allAnswered($game, $session, $usage->mini_game_content_id),
                'state_version' => (int) $game->state_version,
            ], $game->fresh()];
        });

        GameStateChanged::dispatch($game);

        return $result;
    }

    private function allAnswered(GameSession $game, MiniGameSession $session, int $contentId): bool
    {
        $teamIds = $session->scores()->pluck('team_id');
        $eligibleParticipantIds = $session->type()->value('slug') === 'royal_number'
            ? collect($session->runtime_state['eligible_participant_ids'] ?? [])->map(fn (mixed $id) => (int) $id)
            : collect();
        $expected = $eligibleParticipantIds->isNotEmpty()
            ? $game->participants()->whereIn('id', $eligibleParticipantIds)->count()
            : $game->participants()->whereIn('team_id', $teamIds)
                ->when(in_array($session->type()->value('slug'), MiniGameEngine::CAPTAIN_DUELS, true), fn ($query) => $query->where('is_captain', true))
                ->count();
        $received = Answer::query()
            ->where('mini_game_session_id', $session->id)
            ->where('mini_game_content_id', $contentId)
            ->when($eligibleParticipantIds->isNotEmpty(), fn ($query) => $query->whereIn('participant_id', $eligibleParticipantIds))
            ->distinct()
            ->count('participant_id');

        return $expected > 0 && $received >= $expected;
    }
}
