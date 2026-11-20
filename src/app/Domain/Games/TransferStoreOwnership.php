<?php

namespace App\Domain\Games;

use App\Enums\StoreStatus;
use App\Models\Store;
use App\Models\StoreOwnershipHistory;
use App\Models\Team;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TransferStoreOwnership
{
    public function handle(Store $store, ?Team $newOwner, string $reason, string $idempotencyKey, ?Model $actor = null, array $metadata = []): StoreOwnershipHistory
    {
        return DB::transaction(function () use ($store, $newOwner, $reason, $idempotencyKey, $actor, $metadata) {
            $existing = StoreOwnershipHistory::query()
                ->where('game_session_id', $store->game_session_id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                return $existing;
            }

            $store = Store::query()->lockForUpdate()->findOrFail($store->id);
            if ($newOwner && $newOwner->game_session_id !== $store->game_session_id) {
                throw ValidationException::withMessages(['owner' => "L'équipe n'appartient pas à cette partie."]);
            }

            $fromTeamId = $store->owner_team_id;
            $store->update([
                'owner_team_id' => $newOwner?->id,
                'status' => $newOwner ? StoreStatus::Owned : StoreStatus::Neutral,
                'assigned_at' => now(),
            ]);

            return StoreOwnershipHistory::query()->create([
                'store_id' => $store->id,
                'game_session_id' => $store->game_session_id,
                'from_team_id' => $fromTeamId,
                'to_team_id' => $newOwner?->id,
                'reason' => $reason,
                'actor_type' => $actor?->getMorphClass(),
                'actor_id' => $actor?->getKey(),
                'idempotency_key' => $idempotencyKey,
                'metadata' => $metadata,
                'transferred_at' => now(),
            ]);
        });
    }
}
