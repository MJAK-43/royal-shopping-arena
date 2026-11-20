<?php

namespace App\Domain\Games;

use App\Models\GameEventLog;
use App\Models\GameSession;
use Illuminate\Database\Eloquent\Model;

final class GameEventRecorder
{
    public function find(GameSession $game, string $idempotencyKey): ?GameEventLog
    {
        return $game->events()->where('idempotency_key', $idempotencyKey)->first();
    }

    public function record(
        GameSession $game,
        string $type,
        array $payload = [],
        ?string $idempotencyKey = null,
        ?Model $actor = null,
    ): GameEventLog {
        return $game->events()->create([
            'sequence' => ((int) $game->events()->max('sequence')) + 1,
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor?->getKey(),
            'event_type' => $type,
            'payload' => $payload,
            'idempotency_key' => $idempotencyKey,
            'occurred_at' => now(),
        ]);
    }
}
