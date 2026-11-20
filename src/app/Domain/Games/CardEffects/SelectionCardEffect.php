<?php

namespace App\Domain\Games\CardEffects;

use App\Enums\GamePhaseType;
use App\Enums\LiquidationStatus;
use App\Models\CardActivation;
use App\Models\GameSession;
use App\Models\LiquidationMatch;
use App\Models\StoreDistributionBatch;
use Illuminate\Validation\ValidationException;

final class SelectionCardEffect implements CardEffect
{
    public function apply(CardActivation $activation, array $blockedTeamIds = [], array $reflectedTeamIds = []): array
    {
        $activation->loadMissing('instance.stock.definition');
        $key = $activation->instance->stock->definition->key;
        if (array_intersect($activation->target_team_ids ?? [], $blockedTeamIds)) {
            return ['cancelled_for_team_ids' => array_values($blockedTeamIds)];
        }
        if ($key === 'coup_detat') {
            $batch = StoreDistributionBatch::query()->where('game_session_id', $activation->game_session_id)->latest('id')->firstOrFail();
            $batch->update(['winner_team_id' => $activation->source_team_id]);

            return ['distribution_controller_team_id' => $activation->source_team_id];
        }
        $match = LiquidationMatch::query()->where('game_session_id', $activation->game_session_id)->latest('id')->firstOrFail();
        if ($key === 'veto_right') {
            if ($match->first_team_id !== $activation->source_team_id) {
                throw ValidationException::withMessages(['card' => "Cette équipe n'est pas la première désignée."]);
            }
            $match->update(['first_team_id' => null, 'status' => LiquidationStatus::SelectingFirst]);
            $game = GameSession::query()->findOrFail($activation->game_session_id);
            $game->phases()->whereNull('completed_at')->where('phase', GamePhaseType::OpponentSelection->value)->delete();
            $game->phases()->where('game_round_id', $match->game_round_id)->where('phase', GamePhaseType::FirstLiquidationSelection->value)
                ->update(['completed_at' => null]);
            $game->update(['current_phase' => GamePhaseType::FirstLiquidationSelection]);

            return ['vetoed_team_id' => $activation->source_team_id];
        }
        $targetId = $activation->target_team_ids[0] ?? null;
        if (! $targetId) {
            throw ValidationException::withMessages(['card' => 'Une équipe de remplacement est requise.']);
        }
        $match->update(['first_team_id' => $targetId]);

        return ['replacement_team_id' => $targetId];
    }
}
