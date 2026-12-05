<?php

namespace App\Domain\Games;

use App\Enums\GamePhaseType;
use App\Enums\GameStatus;
use App\Enums\MiniGameStatus;
use App\Events\GameStateChanged;
use App\Models\GameSession;
use App\Models\MiniGameSession;
use App\Models\Participant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * La Roue Extrême, drawn by the server: a player asks for a turn, the server spins (×2 and ÷2 spin again and
 * multiply the next value) and keeps the turns, so the phone only animates the wheel to the drawn segments.
 * Reloading the page shows the turns already played, and nobody can send a total of their own.
 */
final class ExtremeWheel
{
    public const SEGMENTS = [100, -100, 200, -200, 300, -300, 500, -500, 1000, -1000, 0, '*2', '/2'];

    /** Safety stop for an endless series of ×2 / ÷2. */
    private const MAX_SPINS_PER_TURN = 12;

    public function __construct(
        private readonly GameEventRecorder $events,
        private readonly SubmitMiniGameAnswer $answers,
    ) {}

    /**
     * Plays the player's next turn.
     *
     * @return array{turns: list<array{chain: list<int|string>, indexes: list<int>, value: float}>, total: float, complete: bool}
     */
    public function spin(GameSession $game, Participant $participant, string $idempotencyKey): array
    {
        [$state, $complete, $total] = DB::transaction(function () use ($game, $participant, $idempotencyKey) {
            $game = GameSession::query()->lockForUpdate()->findOrFail($game->id);
            $session = $this->activeSession($game);
            if ($this->events->find($game, $idempotencyKey)) {
                $state = self::stateOf($session, $participant->id);

                return [$state, false, $state['total']];
            }
            if ($game->phase_deadline_at && $game->phase_deadline_at->copy()->addSeconds(3)->isPast()) {
                throw ValidationException::withMessages(['wheel' => 'Le temps de la roue est écoulé.']);
            }
            $usage = $session->usages()->whereNull('resolved_at')->with('content')->latest('position')->firstOrFail();
            $segments = data_get($usage->content->metadata, 'segments') ?: self::SEGMENTS;
            $turnCount = max(1, (int) data_get($usage->content->metadata, 'turns', 3));
            $state = self::stateOf($session, $participant->id);
            if (count($state['turns']) >= $turnCount) {
                throw ValidationException::withMessages(['wheel' => 'Vous avez déjà joué vos trois tours.']);
            }

            $chain = [];
            $indexes = [];
            $multiplier = 1.0;
            do {
                $index = random_int(0, count($segments) - 1);
                $landed = $segments[$index];
                $chain[] = $landed;
                $indexes[] = $index;
                $respin = $landed === '*2' || $landed === '/2';
                if ($respin) {
                    $multiplier *= $landed === '*2' ? 2 : 0.5;
                }
            } while ($respin && count($chain) < self::MAX_SPINS_PER_TURN);
            $value = is_numeric($landed) ? round((float) $landed * $multiplier, 2) : 0.0;
            $state['turns'][] = ['chain' => $chain, 'indexes' => $indexes, 'value' => $value];
            $state['total'] = round(array_sum(array_column($state['turns'], 'value')), 2);

            $runtime = $session->runtime_state ?? [];
            $runtime['wheel'][(string) $participant->id] = $state;
            $session->update(['runtime_state' => $runtime]);
            $game->increment('state_version');
            $this->events->record($game, 'mini_game.wheel_spun', [
                'mini_game_session_id' => $session->id,
                'participant_id' => $participant->id,
                'turn' => count($state['turns']),
                'chain' => $chain,
                'value' => $value,
            ], $idempotencyKey, $participant);

            return [$state, count($state['turns']) >= $turnCount, $state['total']];
        });

        if ($complete) {
            // The total drawn by the server becomes the player's answer.
            $this->answers->handle($game->fresh(), $participant, self::format($total), "wheel-total:{$participant->id}:".$idempotencyKey);
        } else {
            GameStateChanged::dispatch($game->fresh());
        }

        return $state + ['complete' => $complete];
    }

    /**
     * The turns a player has played in a wheel game.
     *
     * @return array{turns: list<array{chain: list<int|string>, indexes: list<int>, value: float}>, total: float}
     */
    public static function stateOf(MiniGameSession $session, int $participantId): array
    {
        $state = data_get($session->runtime_state, 'wheel.'.$participantId);

        return [
            'turns' => array_values($state['turns'] ?? []),
            'total' => (float) ($state['total'] ?? 0),
        ];
    }

    /** The total as an answer: an integer when it is one ("150"), else with its decimals ("12.5"). */
    public static function format(float $total): string
    {
        return floor($total) === $total ? (string) (int) $total : rtrim(rtrim(number_format($total, 2, '.', ''), '0'), '.');
    }

    private function activeSession(GameSession $game): MiniGameSession
    {
        if ($game->status !== GameStatus::InProgress || $game->current_phase !== GamePhaseType::Inauguration) {
            throw ValidationException::withMessages(['wheel' => 'La roue ne tourne pas en ce moment.']);
        }
        $session = MiniGameSession::query()->with('type')->where('game_session_id', $game->id)
            ->where('status', MiniGameStatus::Active)->lockForUpdate()->latest('id')->first();
        if (! $session || $session->type->slug !== 'extreme_wheel') {
            throw ValidationException::withMessages(['wheel' => 'La roue ne tourne pas en ce moment.']);
        }

        return $session;
    }
}
