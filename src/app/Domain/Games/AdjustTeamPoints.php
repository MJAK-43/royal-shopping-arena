<?php

namespace App\Domain\Games;

use App\Models\GameSetting;
use App\Models\PointTransaction;
use App\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AdjustTeamPoints
{
    public function handle(Team $team, int $amount, string $reason, string $idempotencyKey, ?string $referenceType = null, ?int $referenceId = null): PointTransaction
    {
        // Players mode: a team earns nothing directly from an inauguration game, its players' ranks give its points.
        if (in_array($reason, PlayersMode::GAME_POINT_REASONS, true)
            && GameSetting::query()->where('game_session_id', $team->game_session_id)->value('game_mode') === 'players') {
            return new PointTransaction(['game_session_id' => $team->game_session_id, 'team_id' => $team->id, 'amount' => 0, 'reason' => $reason]);
        }

        return DB::transaction(function () use ($team, $amount, $reason, $idempotencyKey, $referenceType, $referenceId) {
            $existing = PointTransaction::query()
                ->where('game_session_id', $team->game_session_id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                return $existing;
            }

            $team = Team::query()->lockForUpdate()->findOrFail($team->id);
            $balance = $team->points + $amount;
            if ($balance < 0) {
                throw ValidationException::withMessages(['points' => 'Le solde de points ne peut pas devenir négatif.']);
            }

            $team->update(['points' => $balance]);

            return PointTransaction::query()->create([
                'game_session_id' => $team->game_session_id,
                'team_id' => $team->id,
                'amount' => $amount,
                'balance_after' => $balance,
                'reason' => $reason,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'idempotency_key' => $idempotencyKey,
                'created_at' => now(),
            ]);
        });
    }
}
